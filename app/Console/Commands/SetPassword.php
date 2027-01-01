<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Install\ServerCommands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Give an account a password from the server, for an install where the reset mail reaches nobody.
 *
 * It does what the reset link does (Auth\NewPasswordController): the same rule for a password, every
 * other session signed out, a line in the audit log. Refused on hosted, where the mail always goes and
 * an account is its owner's alone.
 */
class SetPassword extends Command
{
    protected $signature = 'app:set-password {email : The email address of the account}';

    protected $description = 'Set the password of an account, when a reset email cannot reach it';

    public function handle(): int
    {
        if (config('app.hosted')) {
            $this->error('This command is for a selfhosted install.');

            return self::FAILURE;
        }

        $user = User::whereEmail(strtolower(trim((string) $this->argument('email'))))->first();

        if (! $user) {
            $this->error('There is no account with that email address.');
            $this->line('To see which accounts are admins: '.ServerCommands::artisan('app:make-admin'));

            return self::FAILURE;
        }

        // Never an argument or an option: either would stay in the shell's history.
        $password = (string) $this->secret('New password (press Enter to have one made)');
        $made = $password === '';

        if ($made) {
            $password = Str::password(16, symbols: false);
        } elseif (mb_strlen($password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        } elseif ($password !== (string) $this->secret('The same password again')) {
            $this->error('The two passwords are not the same. Nothing was changed.');

            return self::FAILURE;
        }

        $this->store($user, $password);

        $this->info('The password of '.$user->email.' is set. Every device signed in to it is signed out.');

        if ($made) {
            $this->line('Password (shown only now): '.$password);
        }

        if ($user->hasTwoFactorEnabled()) {
            $this->warn('Signing in to this account also asks for its two-factor code.');
        }

        if ($user->blocked_at) {
            $this->warn('This account is blocked, so it cannot sign in until an admin unblocks it.');
        }

        return self::SUCCESS;
    }

    private function store(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
            'remember_token' => Str::random(60),
            // No mail can confirm the address here, and the person who runs the server vouches for it.
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        // A session kept elsewhere ends too: its stored hash is no longer the account's.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        AuditService::log(AuditService::AUTH_PASSWORD_RESET, $user->id, metadata: 'app:set-password');
    }
}
