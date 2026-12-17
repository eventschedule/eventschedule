<?php

namespace App\Services\Support;

use App\Http\Controllers\Api\SelfhostSupportController;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Support chat for selfhost admins, the install's side: an admin of this install asks Event
 * Schedule a question from Admin > System > Support, and THIS SERVER sends it to the nexus
 * (Api\SelfhostSupportController), so the browser never talks to eventschedule.com and never
 * holds a secret.
 *
 * Two gates, both of which must be open, because the published selfhosting terms list every way
 * an install talks to eventschedule.com:
 *
 * 1. config('app.selfhost_support_chat') (SELFHOST_SUPPORT_CHAT), off by default. While off this
 *    class reaches nothing: no route answers, the sidebar and the admin navigation are as before,
 *    and no request is ever made.
 * 2. The nexus's own answer, which is "not taking questions" unless the nexus sets
 *    SELFHOST_SUPPORT_ACCEPTING=true. Nothing here calls the nexus on a page view or by itself:
 *    the first call is an admin opening the Support page. A "not taking questions" answer (404)
 *    hides the feature for OFF_HOURS, and the page points at the support email. Unreachable is
 *    not "off": a network blip must not hide it.
 *
 * The identity is a key pair of its own (support_instance_id / support_secret), minted when an
 * admin sends the first message, never federation's: minting federation's id would stop the
 * federation invitation on this install, and federation's sender refuses while federation is off.
 *
 * Every failure becomes one short code (UNREACHABLE and the rest), never the exception's text.
 */
class SelfhostSupport
{
    public const UNREACHABLE = 'unreachable';

    public const UNAVAILABLE = 'unavailable';

    public const BLOCKED = 'blocked';

    public const CLOCK = 'clock';

    public const BUSY = 'busy';

    public const INVALID = 'invalid';

    /** Set when the nexus says it is not taking questions; the feature is hidden while it lasts. */
    public const OFF_KEY = 'selfhost_support_off';

    public const OFF_HOURS = 24;

    /** The unread replies the last check saw, for the sidebar's badge. */
    public const UNREAD_KEY = 'selfhost_support_unread';

    /** Seconds the nexus's clock is ahead of this one, learned from a clock refusal. */
    public const CLOCK_KEY = 'selfhost_support_clock_offset';

    /** Set when the nexus answered that this install is blocked. */
    public const BLOCKED_KEY = 'selfhost_support_blocked';

    /** A lost identity is replaced at most once a day, so a refusal can never become a loop. */
    public const REREGISTER_KEY = 'selfhost_support_reregistered';

    /** After a message, the scheduler checks for the answer for this long (app:support-chat-sync). */
    public const ACTIVE_DAYS = 14;

    public const CONNECT_TIMEOUT = 4;

    public const TIMEOUT = 8;

    public const SIGNATURE_HEADER = 'X-Support-Signature';

    /** The release switch, on a plain selfhost install, and never on a demo. */
    public static function switchedOn(): bool
    {
        return (bool) config('app.selfhost_support_chat')
            && ! config('app.hosted')
            && ! config('app.is_nexus')
            && ! is_demo_mode();
    }

    /** Is the Support page offered to this person right now? Never makes a request. */
    public static function offeredTo(?User $user): bool
    {
        return self::switchedOn() && $user?->isAdmin() && ! self::cached(self::OFF_KEY);
    }

    public static function unreadCount(): int
    {
        return (int) self::cached(self::UNREAD_KEY, 0);
    }

    public static function registered(): bool
    {
        return (bool) Setting::get('support_registered') && Setting::get('support_instance_id') && Setting::get('support_secret');
    }

    /** Is a question waiting on an answer recently enough for the scheduler to look? */
    public static function active(): bool
    {
        $until = Setting::get('support_chat_active_until');

        return is_numeric($until) && (int) $until > time();
    }

    /**
     * The thread as the page shows it. Before this install has ever written, it only asks whether
     * the nexus takes questions (a GET that carries nothing from this install).
     *
     * @return array{ok: bool, error?: string, minutes?: int, messages?: array, unread?: int}
     */
    public function thread(bool $read = false, bool $looking = false): array
    {
        if (! self::registered()) {
            return $this->status();
        }

        // A read never mints a new identity (that is a send's to do): reading is a GET.
        $result = $this->call('/api/selfhost-support/thread', array_filter([
            'read' => $read ?: null,
            'looking' => $looking ?: null,
        ]), mayReregister: false);

        if (! $result['ok']) {
            return $result;
        }

        $unread = (int) ($result['body']['unread'] ?? 0);
        self::remember(self::UNREAD_KEY, $unread, now()->addDay());

        return [
            'ok' => true,
            'messages' => self::messages($result['body']['messages'] ?? []),
            'unread' => $unread,
        ];
    }

    /**
     * Send one message. Registers this install first if it never has.
     *
     * @return array{ok: bool, error?: string, minutes?: int, message?: array}
     */
    public function send(string $body, ?string $attachment, ?string $name, ?string $email, ?string $locale, string $clientId): array
    {
        if (! self::registered()) {
            $registered = $this->register();
            if (! $registered['ok']) {
                return $registered;
            }
        }

        $result = $this->call('/api/selfhost-support/messages', [
            'client_id' => $clientId,
            'body' => $body,
            'logs' => $attachment,
            'name' => $name,
            'email' => $email,
            'locale' => $locale,
        ]);

        if (! $result['ok']) {
            return $result;
        }

        Setting::set('support_chat_active_until', (string) now()->addDays(self::ACTIVE_DAYS)->timestamp);

        return ['ok' => true, 'message' => self::messages([$result['body']['message'] ?? []])[0] ?? null];
    }

    /** Does the nexus take questions? The one request made before an admin has written. */
    public function status(): array
    {
        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT)->timeout(self::TIMEOUT)
                ->acceptJson()
                ->get(self::nexus('/api/selfhost-support/status'));
        } catch (ConnectionException $e) {
            return ['ok' => false, 'error' => self::UNREACHABLE];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => self::UNREACHABLE];
        }

        if ($response->status() === 404 || ($response->successful() && ($response->json('accepting') !== true))) {
            return $this->closed();
        }

        if (! $response->successful()) {
            return ['ok' => false, 'error' => self::UNREACHABLE];
        }

        return ['ok' => true, 'messages' => [], 'unread' => 0];
    }

    private function register(): array
    {
        if (! Setting::get('support_instance_id') || ! Setting::get('support_secret')) {
            Setting::set('support_instance_id', (string) Str::uuid());
            Setting::set('support_secret', bin2hex(random_bytes(32)));
        }

        $result = $this->call('/api/selfhost-support/register', ['secret' => (string) Setting::get('support_secret')], mayReregister: false);

        if ($result['ok']) {
            Setting::set('support_registered', '1');
        }

        return $result;
    }

    /**
     * One signed request, with the refusals the nexus can give turned into what to do: a clock
     * refusal is retried once on the nexus's time (registration too: a skewed clock is the one
     * thing its first request is sure to meet), a lost identity is replaced and retried once and
     * at most once a day (never from inside a registration), a block is final.
     */
    private function call(string $path, array $payload, bool $mayReregister = true): array
    {
        $result = $this->post($path, $payload);

        if (! $result['ok'] && ($result['error'] ?? null) === self::CLOCK && isset($result['now'])) {
            $offset = (int) $result['now'] - time();
            self::remember(self::CLOCK_KEY, $offset, now()->addDay());
            $result = $this->post($path, $payload);

            if (! $result['ok'] && ($result['error'] ?? null) === self::CLOCK) {
                return ['ok' => false, 'error' => self::CLOCK, 'minutes' => max(1, (int) round(abs($offset) / 60))];
            }
        }

        // Only these two answers say the nexus does not know this key; anything else (a proxy's
        // 401, an HTML page) must not throw away the thread. Cache::add() so two tabs and the
        // cron meeting the same refusal mint one identity between them.
        if (! $result['ok'] && ($result['error'] ?? null) === 'identity' && $mayReregister
            && self::claim(self::REREGISTER_KEY, now()->addDay())) {
            Setting::set('support_registered', null);
            Setting::set('support_instance_id', null);
            Setting::set('support_secret', null);

            $registered = $this->register();
            $result = $registered['ok'] ? $this->post($path, $payload) : $registered;
        }

        if (! $result['ok'] && in_array($result['error'] ?? null, ['identity', self::CLOCK], true)) {
            return ($result['error'] === self::CLOCK && isset($result['minutes'])) ? $result : ['ok' => false, 'error' => self::UNREACHABLE];
        }

        return $result;
    }

    private function post(string $path, array $payload): array
    {
        $payload += [
            'instance_id' => (string) Setting::get('support_instance_id'),
            'ts' => time() + (int) self::cached(self::CLOCK_KEY, 0),
            'site_url' => rtrim((string) config('app.url'), '/'),
            'app_version' => (string) config('self-update.version_installed'),
            'php_version' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION,
        ];
        $body = (string) json_encode($payload);
        $secret = (string) Setting::get('support_secret');

        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT)->timeout(self::TIMEOUT)
                ->withHeaders([
                    self::SIGNATURE_HEADER => 'sha256='.hash_hmac('sha256', SelfhostSupportController::signedString($path, $body), $secret),
                    'Accept' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post(self::nexus($path));
        } catch (ConnectionException $e) {
            // The network, not a bug: reported, it would land in the very log an admin attaches.
            return ['ok' => false, 'error' => self::UNREACHABLE];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => self::UNREACHABLE];
        }

        if ($response->successful()) {
            return ['ok' => true, 'body' => $response->json() ?: []];
        }

        $code = (string) $response->json('error');

        return match (true) {
            $response->status() === 404 => $this->closed(),
            $response->status() === 403 && $code === 'blocked' => $this->blocked(),
            $response->status() === 401 && $code === 'clock' => ['ok' => false, 'error' => self::CLOCK, 'now' => (int) $response->json('now')],
            $response->status() === 401 && in_array($code, ['unknown_install', 'bad_signature'], true) => ['ok' => false, 'error' => 'identity'],
            $response->status() === 429 => ['ok' => false, 'error' => self::BUSY],
            $response->status() === 422 => ['ok' => false, 'error' => self::INVALID],
            default => ['ok' => false, 'error' => self::UNREACHABLE],
        };
    }

    /** Refused for good: the background check stops asking (the page still says why). */
    private function blocked(): array
    {
        self::remember(self::BLOCKED_KEY, true, now()->addDays(self::ACTIVE_DAYS));

        return ['ok' => false, 'error' => self::BLOCKED];
    }

    /** Is there any point in the background check asking right now? */
    public static function worthChecking(): bool
    {
        return ! self::cached(self::OFF_KEY) && ! self::cached(self::BLOCKED_KEY);
    }

    /** The nexus is not taking questions: hidden for a day, and the page says so. */
    private function closed(): array
    {
        self::remember(self::OFF_KEY, true, now()->addHours(self::OFF_HOURS));

        return ['ok' => false, 'error' => self::UNAVAILABLE];
    }

    /**
     * Only the fields the page draws, each forced to a plain value: this is another server's
     * answer, and the page prints it as text.
     */
    private static function messages(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_filter(array_map(function ($row) {
            if (! is_array($row) || ! is_string($row['body'] ?? null)) {
                return null;
            }

            return [
                'id' => is_string($row['id'] ?? null) ? $row['id'] : (string) Str::uuid(),
                'from' => ($row['from'] ?? null) === 'us' ? 'us' : 'you',
                'body' => $row['body'],
                'has_logs' => (bool) ($row['has_logs'] ?? false),
                'at' => is_string($row['at'] ?? null) ? $row['at'] : null,
            ];
        }, $rows)));
    }

    private static function nexus(string $path): string
    {
        return rtrim((string) config('app.nexus_url'), '/').$path;
    }

    /** The cache may be down or not migrated; this feature must never be why a page fails. */
    private static function cached(string $key, mixed $default = null): mixed
    {
        try {
            return Cache::get($key, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /** True for the one caller that set the key; false when it was set already, or the cache is down. */
    private static function claim(string $key, \DateTimeInterface $until): bool
    {
        try {
            return Cache::add($key, true, $until);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function remember(string $key, mixed $value, \DateTimeInterface $until): void
    {
        try {
            Cache::put($key, $value, $until);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
