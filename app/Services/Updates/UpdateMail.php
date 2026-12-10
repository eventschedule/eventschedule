<?php

namespace App\Services\Updates;

use App\Mail\AppUpdateAvailable;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Demo\DemoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * The email that tells a selfhost install's admins a new version is out: once for each version, to
 * each admin who has not turned it off (Settings > App Update, Admin > App Update), through the
 * install's own mail settings. Sent by the daily version check (app:check-version, on both cron
 * rails), and never on the nexus.
 *
 * What it keeps is a Setting and not a table of its own: App Update is the page that says a
 * migration has not run, so nothing it reads may wait for one.
 */
class UpdateMail
{
    /** A JSON object: `wanted`, each admin's own choice by user id; `told`, the version each was last mailed about. */
    public const SETTING = 'app_update_mail';

    public const LOCK_KEY = 'app_update.mail';

    public function __construct(private readonly AppUpdateService $updates) {}

    /** Whether this admin is mailed: what they chose, or as their account is about other optional mail. */
    public function wanted(User $user): bool
    {
        return (bool) ($this->kept('wanted')[$user->id] ?? $user->is_subscribed ?? true);
    }

    public function want(User $user, bool $wanted): void
    {
        $this->keep('wanted', $user, $wanted);
    }

    /** Whether this install sends mail at all: a new one only writes it to its log. */
    public static function canSend(): bool
    {
        return ! in_array(config('mail.default'), [null, '', 'log', 'array'], true);
    }

    /**
     * Mails each admin who is to be told of the version that is waiting; returns how many.
     *
     * While automatic updates are on, the daily check sends nothing: that night's update tells the
     * admins itself, and an admin had two mails, "available" and then "updated itself". When it
     * does not go through (AppAutoUpdated with a reason), the version is still waiting and the mail
     * is still owed, so AutomaticUpdates sends it then ($evenWhenAutomatic).
     */
    public function send(bool $evenWhenAutomatic = false): int
    {
        if (config('app.is_nexus') || ! self::canSend() || ! $this->updates->isUpdateAvailable()) {
            return 0;
        }

        if (! $evenWhenAutomatic && app(AutomaticUpdates::class)->on()) {
            return 0;
        }

        // Both rails may run the daily check at once.
        $lock = Cache::lock(self::LOCK_KEY, 600);

        if (! $lock->get()) {
            return 0;
        }

        $sent = 0;

        try {
            foreach ($this->admins((string) $this->updates->cachedVersionAvailable()) as $admin) {
                $sent += $this->sendTo($admin);
            }
        } finally {
            $lock->release();
        }

        return $sent;
    }

    /** @return list<User> the admins who want the mail and were not mailed about this version, or a later one */
    private function admins(string $version): array
    {
        $told = $this->kept('told');

        return User::where('is_admin', true)->whereNull('blocked_at')->whereNotNull('email')->where('email', '!=', DemoService::DEMO_EMAIL)->get()
            ->filter(fn (User $admin) => $this->wanted($admin)
                && version_compare(ltrim((string) ($told[$admin->id] ?? '0'), 'v'), ltrim($version, 'v'), '<'))
            ->values()->all();
    }

    private function sendTo(User $admin): int
    {
        $version = (string) $this->updates->cachedVersionAvailable();
        $notes = ReleaseNotes::of($this->updates->cachedRelease()->notes ?? [], $version);

        try {
            Mail::to($admin->email)
                ->locale($admin->language_code ?: config('app.locale'))
                ->send(new AppUpdateAvailable($version, $this->updates->versionInstalled(), $this->updates->releaseNotesUrl($version), $notes[0]['html'] ?? ''));

            // Only once it has left: a mail server that is down today is tried again tomorrow.
            $this->keep('told', $admin, $version);

            return 1;
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** @return array<int, mixed> by user id */
    private function kept(string $what): array
    {
        $kept = json_decode((string) Setting::get(self::SETTING), true);

        return is_array($kept) && is_array($kept[$what] ?? null) ? $kept[$what] : [];
    }

    private function keep(string $what, User $user, mixed $value): void
    {
        $all = ['wanted' => $this->kept('wanted'), 'told' => $this->kept('told')];
        $all[$what][$user->id] = $value;

        // As objects: a list of users that happens to be numbered 0, 1, 2 is still by id.
        Setting::set(self::SETTING, json_encode(array_map(fn (array $byUser) => (object) $byUser, $all)));
    }
}
