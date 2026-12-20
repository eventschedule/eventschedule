<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportInstall;
use App\Models\SupportMessage;
use App\Services\Messaging\OneSignalService;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Support\SupportAdminMail;
use App\Services\Support\SupportPresence;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The nexus's side of support chat for selfhost admins: a selfhosted install's admin asks a
 * question from their own Support page, and their SERVER sends it here (the browser never talks
 * to eventschedule.com and never holds the secret). The install side is
 * App\Services\Support\SelfhostSupport.
 *
 * First contact (register) is unauthenticated by nature, like federation's: the install mints its
 * own key pair and introduces it. Everything after is signed with that secret, HMAC-SHA256 over
 * the exact raw body, and carries a timestamp that must be within TS_WINDOW_SECONDS of this clock,
 * so a captured request cannot be replayed later; a message also carries a client id that is
 * unique within its thread, so a retry (or a replay inside the window) never adds it twice.
 *
 * Fields are read from the JSON body alone, never the merged input bag: anything on the query
 * string would arrive unsigned (see ApiFederationController::validateSignedBody()).
 *
 * Every refusal is a short fixed string. Nothing an install sends is trusted as a link: site_url
 * is shown to the operator as text and never mailed.
 */
class SelfhostSupportController extends Controller
{
    public const SIGNATURE_HEADER = 'X-Support-Signature';

    /** How far a signed request's ts may sit from this clock, either way. */
    public const TS_WINDOW_SECONDS = 300;

    /**
     * New install rows in any 24 hours. First contact is unsigned, so the table needs a ceiling;
     * it is generous because a row on its own reaches nobody.
     */
    public const MAX_NEW_INSTALLS_PER_DAY = 1000;

    /**
     * New conversations in any 24 hours: the ceiling that protects the inbox. It counts installs
     * that actually WROTE, so registering rows by the thousand does not shut real installs out.
     */
    public const MAX_NEW_CONVERSATIONS_PER_DAY = 200;

    /**
     * New conversations from one address in a day, so one sender minting installs cannot use up
     * MAX_NEW_CONVERSATIONS_PER_DAY for everyone. Several installs on one shared host still fit.
     */
    public const MAX_NEW_CONVERSATIONS_PER_ADDRESS = 3;

    /** Messages one install may send, beside the per-address route limit. */
    public const MAX_MESSAGES_PER_HOUR = 20;

    public const MAX_MESSAGES_PER_DAY = 50;

    /**
     * Messages from every install together in a day: the ceiling on what the table can grow by
     * (each may carry MAX_LOGS of logs), whatever the per-thread limits add up to.
     */
    public const MAX_INSTALL_MESSAGES_PER_DAY = 1000;

    /**
     * The machine-readable reason for a refusal, which decides what the install does next:
     * re-register (unknown_install, bad_signature), retry once with the nexus's clock (clock),
     * or stop and point its admin at the support email (blocked). One status for all of them
     * once let a blocked install register itself again and start a fresh thread.
     */
    public const ERROR_UNKNOWN = 'unknown_install';

    public const ERROR_SIGNATURE = 'bad_signature';

    public const ERROR_CLOCK = 'clock';

    public const ERROR_BLOCKED = 'blocked';

    public const MAX_BODY = 2000;

    /** The scrubbed error excerpt an admin chose to attach (App\Services\Support\LogExcerpt). */
    public const MAX_LOGS = 20000;

    /** Messages a thread read returns, newest last. */
    public const THREAD_LIMIT = 50;

    /** How long a thread read counts as "they are looking at it" (the reply email waits). */
    public const PRESENCE_SECONDS = 120;

    /**
     * Is this server taking selfhost support? The nexus only, and only once the operator opens
     * it with SELFHOST_SUPPORT_ACCEPTING=true (closed when it is unset): an install that hears
     * "not accepting" hides the feature for a day and points its admin at the support email.
     */
    public static function accepting(): bool
    {
        return config('app.hosted') && config('app.is_nexus') && config('app.selfhost_support_accepting');
    }

    public function status(): JsonResponse
    {
        abort_unless(self::accepting(), 404);

        return response()->json(['accepting' => true]);
    }

    public function register(Request $request): JsonResponse
    {
        abort_unless(self::accepting(), 404);

        try {
            $data = $this->validateBody($request, [
                'instance_id' => ['required', 'uuid'],
                'secret' => ['required', 'string', 'min:32', 'max:255'],
                'ts' => ['required', 'integer'],
            ] + self::aboutRules());
        } catch (ValidationException $e) {
            return $this->refuse('validation', 422);
        }

        if (! $this->fresh($data['ts'])) {
            return $this->clockRefusal();
        }

        $instanceId = strtolower($data['instance_id']);
        $install = SupportInstall::where('instance_id', $instanceId)->first();

        if ($install) {
            // Known id: only its own secret may speak for it. The id travels in the clear.
            if (! $this->signedBy($request, (string) $install->secret)) {
                return $this->refuse(self::ERROR_SIGNATURE, 401);
            }

            if ($install->isBlocked()) {
                return $this->refuse(self::ERROR_BLOCKED, 403);
            }

            $this->noteAbout($install, $data);
            $install->save();

            return response()->json(['registered' => true]);
        }

        // Signed with the secret it introduces: proves nothing about who sent it, but turns away
        // anything that is not this protocol.
        if (! $this->signedBy($request, $data['secret'])) {
            return $this->refuse(self::ERROR_SIGNATURE, 401);
        }

        if (SupportInstall::where('created_at', '>=', now()->subDay())->count() >= self::MAX_NEW_INSTALLS_PER_DAY) {
            return $this->refuse('busy', 429);
        }

        $install = new SupportInstall([
            'instance_id' => $instanceId,
            'secret' => $data['secret'],
        ]);
        $this->noteAbout($install, $data);
        $install->save();

        return response()->json(['registered' => true], 201);
    }

    public function thread(Request $request): JsonResponse
    {
        abort_unless(self::accepting(), 404);

        $install = $this->authenticate($request, [
            'read' => ['nullable', 'boolean'],
            'looking' => ['nullable', 'boolean'],
        ]);
        if ($install instanceof JsonResponse) {
            return $install;
        }

        $conversation = $install->conversation;

        if (! $conversation) {
            return response()->json(['accepting' => true, 'messages' => [], 'unread' => 0]);
        }

        // Only the admin's open page counts as looking (it holds back the reply email while they
        // read). The install's 15-minute background check sends no `looking`, or a cron would.
        if ($request->json('looking') === true) {
            Cache::put(SupportConversation::installPresenceKeyFor($conversation->id), true, now()->addSeconds(self::PRESENCE_SECONDS));
        }

        if ($request->json('read') === true) {
            $conversation->unreadForUser()->update(['read_at' => now()]);
        }

        $messages = SupportMessage::where('support_conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->limit(self::THREAD_LIMIT)
            ->get(['id', 'body', 'is_from_admin', 'logs', 'created_at'])
            ->reverse()
            ->values()
            ->map(fn (SupportMessage $message) => self::present($message));

        return response()->json([
            'accepting' => true,
            'messages' => $messages,
            'unread' => $conversation->unreadForUser()->count(),
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        abort_unless(self::accepting(), 404);

        $install = $this->authenticate($request, [
            'client_id' => ['required', 'uuid'],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
            'logs' => ['nullable', 'string', 'max:'.self::MAX_LOGS],
            'name' => ['nullable', 'string', 'max:191'],
            // A real address with a dot in its domain: it is a mailto link in the inbox and where
            // the answer is mailed.
            'email' => ['nullable', 'email:rfc', 'max:191', 'regex:/^[^@\s"]+@[^@\s]+\.[^@\s]+$/'],
        ]);
        if ($install instanceof JsonResponse) {
            return $install;
        }

        $body = trim((string) $request->json('body'));
        if ($body === '') {
            return $this->refuse('validation', 422);
        }

        $clientId = strtolower((string) $request->json('client_id'));
        $conversation = $install->conversation;

        // A retry of a message that already arrived answers with the message, and adds nothing.
        if ($conversation && ($existing = $conversation->messages()->where('client_id', $clientId)->first())) {
            return response()->json(['message' => self::present($existing)]);
        }

        if ($conversation && $this->overMessageLimit($conversation)) {
            return $this->refuse('busy', 429);
        }

        if (SupportMessage::where('is_from_admin', false)
            ->whereHas('conversation', fn ($q) => $q->whereNotNull('support_install_id'))
            ->where('created_at', '>=', now()->subDay())
            ->count() >= self::MAX_INSTALL_MESSAGES_PER_DAY) {
            return $this->refuse('busy', 429);
        }

        if (! $conversation) {
            $addressKey = 'selfhost-support-new|'.self::senderKey($request);

            if (RateLimiter::tooManyAttempts($addressKey, self::MAX_NEW_CONVERSATIONS_PER_ADDRESS)
                || SupportConversation::whereNotNull('support_install_id')->where('created_at', '>=', now()->subDay())->count() >= self::MAX_NEW_CONVERSATIONS_PER_DAY) {
                return $this->refuse('busy', 429);
            }

            RateLimiter::hit($addressKey, 86400);

            try {
                $conversation = SupportConversation::create([
                    'support_install_id' => $install->id,
                    'status' => 'open',
                    'last_message_at' => now(),
                ]);
            } catch (QueryException $e) {
                // Two first sends at once: the unique support_install_id let one of them in.
                $conversation = $install->conversation()->first();
                if (! $conversation) {
                    report($e);

                    return $this->refuse('not_saved', 500);
                }
            }
        }

        $conversation->fill(array_filter([
            'guest_name' => self::clean($request->json('name'), 191),
            'guest_email' => self::clean($request->json('email'), 191),
        ]));
        $conversation->status = 'open';
        $conversation->last_message_at = now();
        $conversation->save();

        $logs = $request->json('logs');
        $logs = is_string($logs) ? self::stripControl($logs) : null;

        try {
            $message = SupportMessage::create([
                'support_conversation_id' => $conversation->id,
                'body' => $body,
                'is_from_admin' => false,
                'logs' => $logs !== null && trim($logs) !== '' ? $logs : null,
                'client_id' => $clientId,
            ]);
        } catch (QueryException $e) {
            // Two copies of one send racing: the unique (conversation, client_id) let one in.
            $message = $conversation->messages()->where('client_id', $clientId)->first();
            if (! $message) {
                report($e);

                return $this->refuse('not_saved', 500);
            }

            return response()->json(['message' => self::present($message)]);
        }

        // As for a signed-in customer's message (SupportChatController::sendMessage()): the
        // primary admin is emailed once per burst, and the agent pushed.
        try {
            $conversation->setRelation('install', $install);
            SupportAdminMail::send($conversation, $body);

            $agent = SupportPresence::agentUser();
            if ($agent) {
                OneSignalService::pushToUser($agent, [
                    'title_key' => 'messages.push_support_message_title',
                    'body_key' => 'messages.push_support_message_body',
                    'url' => app_url('/admin/support?c='.UrlUtils::encodeId($conversation->id)),
                ], null);
            }
        } catch (\Exception $e) {
            report($e);
        }

        return response()->json(['message' => self::present($message)], 201);
    }

    /**
     * What an install says about itself with every request: where it is, what it runs, and the
     * language its admin reads. Claims, all of them; the inbox shows them as text.
     */
    private static function aboutRules(): array
    {
        return [
            'site_url' => ['required', 'string', 'max:255', 'regex:#^https?://[^\s/$.?\#].[^\s]*$#i'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'php_version' => ['nullable', 'string', 'max:32'],
            'locale' => ['nullable'],
        ];
    }

    private function noteAbout(SupportInstall $install, array $data): void
    {
        $install->site_url = (string) $data['site_url'];
        $install->app_version = self::clean($data['app_version'] ?? null, 32) ?? $install->app_version;
        $install->php_version = self::clean($data['php_version'] ?? null, 32) ?? $install->php_version;

        $locale = is_string($data['locale'] ?? null) ? strtolower(trim($data['locale'])) : null;
        if (is_valid_language_code($locale)) {
            $install->locale = $locale;
        }

        $install->last_seen_at = now();
    }

    /**
     * The install a signed request speaks for, with its claims refreshed, or the refusal.
     */
    private function authenticate(Request $request, array $rules): SupportInstall|JsonResponse
    {
        try {
            $data = $this->validateBody($request, [
                'instance_id' => ['required', 'uuid'],
                'ts' => ['required', 'integer'],
            ] + self::aboutRules() + $rules);
        } catch (ValidationException $e) {
            return $this->refuse('validation', 422);
        }

        $install = SupportInstall::where('instance_id', strtolower($data['instance_id']))->first();

        if (! $install) {
            return $this->refuse(self::ERROR_UNKNOWN, 401);
        }

        if (! $this->signedBy($request, (string) $install->secret)) {
            return $this->refuse(self::ERROR_SIGNATURE, 401);
        }

        // After the signature, so the answer (and the clock it carries) is only for the install.
        if (! $this->fresh($data['ts'])) {
            return $this->clockRefusal();
        }

        if ($install->isBlocked()) {
            return $this->refuse(self::ERROR_BLOCKED, 403);
        }

        $this->noteAbout($install, $data);
        $install->save();

        return $install;
    }

    /** @throws ValidationException */
    private function validateBody(Request $request, array $rules): array
    {
        $body = $request->json()->all();

        return Validator::make(is_array($body) ? $body : [], $rules)->validate();
    }

    private function signedBy(Request $request, string $secret): bool
    {
        $header = (string) $request->header(self::SIGNATURE_HEADER);

        if ($header === '' || $secret === '') {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', self::signedString($request->getPathInfo(), $request->getContent()), $secret), $header);
    }

    /**
     * What the signature covers: the endpoint and the exact body, so a body captured from one
     * endpoint cannot be replayed to another inside the ts window. The install builds the same
     * string (App\Services\Support\SelfhostSupport).
     */
    public static function signedString(string $path, string $body): string
    {
        return 'POST'."\n".'/'.ltrim($path, '/')."\n".$body;
    }

    /**
     * Who is sending, for the per-sender limits: the real client address (RealtimeTracker), an
     * IPv6 one by its /64, HMAC'd so no address sits in the cache.
     */
    public static function senderKey(Request $request): string
    {
        $ip = RealtimeTracker::clientIp($request);

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            $ip = $packed === false ? $ip : bin2hex(substr($packed, 0, 8)).'::/64';
        }

        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    private function fresh(mixed $ts): bool
    {
        return is_numeric($ts) && abs(time() - (int) $ts) <= self::TS_WINDOW_SECONDS;
    }

    private function refuse(string $error, int $status): JsonResponse
    {
        return response()->json(['error' => $error], $status);
    }

    /** With this clock, so an install whose own clock drifted can say by how much, and retry. */
    private function clockRefusal(): JsonResponse
    {
        return response()->json(['error' => self::ERROR_CLOCK, 'now' => time()], 401);
    }

    private function overMessageLimit(SupportConversation $conversation): bool
    {
        $sent = fn ($since) => SupportMessage::where('support_conversation_id', $conversation->id)
            ->where('is_from_admin', false)
            ->where('created_at', '>=', $since)
            ->count();

        return $sent(now()->subHour()) >= self::MAX_MESSAGES_PER_HOUR
            || $sent(now()->subDay()) >= self::MAX_MESSAGES_PER_DAY;
    }

    /** One message as the install shows it: whose it is, never who at Event Schedule wrote it. */
    public static function present(SupportMessage $message): array
    {
        return [
            'id' => UrlUtils::encodeId($message->id),
            'from' => $message->is_from_admin ? 'us' : 'you',
            'body' => $message->body,
            'has_logs' => ! $message->is_from_admin && $message->logs !== null,
            'at' => $message->created_at?->toIso8601String(),
        ];
    }

    private static function clean(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(self::stripControl($value));

        return $value === '' ? null : Str::limit($value, $max, '');
    }

    /** Control characters out, line breaks and tabs kept. */
    private static function stripControl(string $value): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    }
}
