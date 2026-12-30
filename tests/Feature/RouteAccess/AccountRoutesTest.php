<?php

namespace Tests\Feature\RouteAccess;

use App\Models\BackupJob;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\RouteAccess\World;

/** An account's own settings: what somebody signed in does to their own account, and to nobody else's. */
class AccountRoutesTest extends RouteAccessTestCase
{
    private const PHONE = '+12125550100';

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    protected function settings(): void
    {
        Storage::fake('backups');
        config([
            'mail.default' => 'smtp', 'mail.from.address' => 'install@people.dev', 'queue.default' => 'database',
            'services.stripe.key' => 'sk_test_walk', 'services.onesignal.app_id' => 'app', 'services.onesignal.rest_api_key' => 'key',
            'services.twilio.sid' => 'AC1', 'services.twilio.token' => 'token', 'services.twilio.from' => '+12125550199', 'services.twilio.verify_sid' => null,
            'services.google.client_id' => 'id', 'services.facebook.client_id' => 'id', 'services.facebook.client_secret' => 'secret',
        ]);
    }

    protected function furnish(World $world): void
    {
        $world->hook = (new Webhook)->forceFill(['user_id' => $world->owner->id, 'url' => 'https://1.1.1.1/'.$world->secret('hook'), 'secret' => 'shh', 'is_active' => true]);
        $world->hook->save();
        WebhookDelivery::create(['webhook_id' => $world->hook->id, 'event_type' => 'sale.created', 'payload' => ['name' => $world->secret('payload')], 'success' => true, 'created_at' => now()]);

        foreach (['export' => 'zip', 'personal' => 'json'] as $type => $as) {
            Storage::disk('backups')->put($path = "backups/{$world->owner->id}/{$type}.{$as}", $world->secret($type));
            $world->{$type} = BackupJob::create(['user_id' => $world->owner->id, 'type' => $type, 'status' => 'completed', 'role_ids' => [$world->role->id], 'file_path' => $path, 'file_expires_at' => now()->addDay()]);
        }
        $world->waiting = BackupJob::create(['user_id' => $world->owner->id, 'type' => 'export', 'status' => 'pending', 'role_ids' => [$world->role->id]]);
        $world->upload = "backups/{$world->owner->id}/import-1.zip";
        Storage::disk('local')->put($world->upload, (string) file_get_contents(self::backup()->getPathname()));
    }

    private static function backup(): UploadedFile
    {
        $zip = new \ZipArchive;
        $zip->open($path = tempnam(sys_get_temp_dir(), 'walk'), \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('backup.json', (string) json_encode(['meta' => ['version' => '1.0'], 'schedules' => [['role' => ['name' => 'Back', 'type' => 'venue'], 'events' => []]]]));
        $zip->close();

        return new UploadedFile($path, 'backup.zip', 'application/zip', null, true);
    }

    /** What the account asking has, where the page wants it to have something first. */
    private static function asker(array $with): \Closure
    {
        return fn () => User::where('name', 'stranger-of-nobody')->firstOrFail()->forceFill($with)->save();
    }

    public static function asks(): array
    {
        // Only the account the row belongs to, whoever else is on its team.
        $owner = ['may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']];
        $hook = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['webhookHash' => $its->hash('hook')]] + $more + $owner;
        $me = fn (array $with = [], array $more = []) => fn () => ['with' => $with] + $more;
        $is = fn (array $columns, array $with = []) => fn () => ['first' => self::asker($columns), 'with' => $with];
        $signed = function (string $route, int $job): array {
            parse_str((string) parse_url(URL::temporarySignedRoute($route, now()->addHour(), ['backupJob' => $job]), PHP_URL_QUERY), $query);

            return $query;
        };

        return [
            'GET /settings' => $me([], ['gives' => 'stranger-of-nobody@people.dev']),
            'PATCH /settings' => $me(['name' => 'Moved', 'email' => 'moved@people.dev', 'timezone' => 'Europe/Paris', 'language_code' => 'en']),
            'DELETE /settings' => $me(['password' => 'password']),
            'DELETE /settings/profile-image' => $is(['profile_image_url' => 'profile_1.png']),
            'POST /settings/data-export' => $me(),
            'GET /settings/data-export/{backupJob}' => fn (World $at, World $its) => ['to' => ['backupJob' => $its->personal->id], 'with' => $signed('profile.data_export.download', $its->personal->id), 'gives' => $its->secret('personal')] + $owner,
            'POST /settings/push/subscribe' => $me(),
            'POST /settings/push/unsubscribe' => $me(),
            'POST /settings/push/test' => $me(),
            'PUT /password' => $me(['current_password' => 'password', 'password' => 'another-password']),
            'POST /two-factor/enable' => $me(['current_password' => 'password']),
            'POST /two-factor/confirm' => $is(['two_factor_secret' => self::SECRET], ['code' => (new Google2FA)->getCurrentOtp(self::SECRET)]),
            'POST /two-factor/disable' => $is(['two_factor_secret' => self::SECRET, 'two_factor_confirmed_at' => now()], ['current_password' => 'password']),
            'POST /two-factor/recovery-codes' => $is(['two_factor_secret' => self::SECRET, 'two_factor_confirmed_at' => now()]),
            'POST /phone/send-code' => fn () => ['first' => self::asker(['phone' => self::PHONE]), 'with' => ['phone' => self::PHONE], 'json' => true, 'http' => ['*' => Http::response(['sid' => 'SM1'], 201)]],
            'POST /phone/verify-code' => fn () => ['with' => ['code' => '123456'], 'json' => true, 'first' => function (): void {
                User::where('name', 'stranger-of-nobody')->update(['phone' => self::PHONE, 'phone_verified_at' => null]);
                Cache::put('phone_verify_code_'.self::PHONE, '123456', 600);
            }],
            'POST /auth/google/disconnect' => $is(['google_oauth_id' => 'g-1']),
            'POST /auth/facebook/disconnect' => $is(['facebook_id' => 'f-1']),
            'POST /email/verification-notification' => $is(['email_verified_at' => null]),
            'GET /confirm-password' => $me([], ['gives' => 'name="password"']),

            // The schedules in the export are ones the account runs.
            'POST /settings/backup/export' => fn (World $at, World $its) => ['with' => ['role_ids' => [$its->role->id]], 'json' => true, 'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival', 'closed'], 'first' => fn () => BackupJob::query()->update(['status' => 'completed'])],
            'POST /settings/backup/import' => fn () => ['files' => ['file' => self::backup()]],
            'POST /settings/backup/import/confirm' => fn (World $at, World $its) => ['with' => ['file_path' => $its->upload, 'selected_indices' => [0]], 'json' => true, 'no' => __('messages.backup_invalid_file')] + $owner,
            'POST /settings/backup/import/cancel' => fn (World $at, World $its) => ['with' => ['file_path' => $its->upload], 'json' => true] + $owner,
            'POST /settings/backup/cancel/{backupJob}' => fn (World $at, World $its) => ['to' => ['backupJob' => $its->waiting->id]] + $owner,
            'GET /settings/backup/status/{backupJob}' => fn (World $at, World $its) => ['to' => ['backupJob' => $its->export->id], 'gives' => 'download_url'] + $owner,
            'GET /settings/backup/download/{backupJob}' => fn (World $at, World $its) => ['to' => ['backupJob' => $its->export->id], 'with' => $signed('backup.download', $its->export->id), 'gives' => $its->secret('export')] + $owner,

            'PATCH /settings/payments' => $me(['payment_url' => 'https://pay.people.dev/me']),
            'POST /payment_url/unlink' => $is(['payment_url' => 'https://pay.people.dev/me']),
            'PATCH /settings/invoiceninja-mode' => $me(['invoiceninja_mode' => 'payment_link']),
            'POST /invoiceninja/unlink' => $is(['invoiceninja_api_key' => 'key', 'invoiceninja_api_url' => 'https://1.1.1.1']),
            'POST /payments/{gateway}/connect' => fn () => ['to' => ['gateway' => 'paypal'], 'with' => ['paypal_client_id' => 'client', 'paypal_client_secret' => 'secret']],
            'POST /payments/{gateway}/disconnect' => fn () => ['to' => ['gateway' => 'paypal'], 'first' => self::asker(['paypal_client_id' => 'client'])],
            'GET /stripe/link' => $me(),
            'GET /stripe/complete' => fn () => ['first' => self::asker(['stripe_account_id' => 'acct_1']), 'stripe' => ['account' => ['charges_enabled' => true, 'business_profile' => ['name' => 'Me']]]],
            'POST /stripe/unlink' => $is(['stripe_account_id' => 'acct_1', 'stripe_completed_at' => now()]),

            'PATCH /api-settings' => $is(['api_key' => null, 'api_key_hash' => null], ['enable_api' => '1']),
            'POST /webhooks' => $me(['url' => 'https://1.1.1.1/in']),
            'PUT /webhooks/{webhookHash}' => $hook(['with' => ['url' => 'https://1.0.0.1/in']]),
            'DELETE /webhooks/{webhookHash}' => $hook(),
            'POST /webhooks/{webhookHash}/toggle' => $hook(),
            'POST /webhooks/{webhookHash}/regenerate-secret' => $hook(),
            'POST /webhooks/{webhookHash}/test' => $hook(),
            'GET /webhooks/{webhookHash}/deliveries' => fn (World $at, World $its) => ['to' => ['webhookHash' => $its->hash('hook')], 'gives' => $its->secret('payload')] + $owner,
        ];
    }
}
