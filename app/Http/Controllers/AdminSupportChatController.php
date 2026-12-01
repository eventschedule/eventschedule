<?php

namespace App\Http\Controllers;

use App\Services\Support\LogExcerpt;
use App\Services\Support\LogScrubber;
use App\Services\Support\SelfhostSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin > System > Support on a selfhosted install: the admin's own thread with Event Schedule
 * (App\Services\Support\SelfhostSupport). Behind the `admin` middleware, so the password
 * re-confirmation that guards /admin/logs guards the error preview here too.
 *
 * Every route 404s unless SelfhostSupport::offeredTo() holds, which is never on hosted, on the
 * nexus, on a demo, or while SELFHOST_SUPPORT_CHAT is off. The browser only ever talks to this
 * server; what reaches it from the nexus is plain text, and a failure is one translated sentence.
 */
class AdminSupportChatController extends Controller
{
    public function __construct(private SelfhostSupport $support) {}

    public function index(Request $request)
    {
        $this->ensureOffered($request);

        return view('admin.selfhost-support', [
            'supportEmail' => config('app.support_email'),
            'adminName' => (string) $request->user()->name,
            'adminEmail' => (string) $request->user()->email,
        ]);
    }

    /** Read-only: marking replies read is its own POST (an address that changes something is never a GET). */
    public function thread(Request $request): JsonResponse
    {
        $this->ensureOffered($request);

        return $this->answer($this->support->thread(false, true));
    }

    public function read(Request $request): JsonResponse
    {
        $this->ensureOffered($request);

        return $this->answer($this->support->thread(true, true));
    }

    /** The preview the admin reviews and edits: system details, then the newest distinct errors. */
    public function preview(Request $request): JsonResponse
    {
        $this->ensureOffered($request);

        $excerpt = (new LogExcerpt)->build();

        return response()->json($excerpt + [
            'label' => __('messages.selfhost_support_errors_found', ['count' => $excerpt['errors']]),
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $this->ensureOffered($request);

        $data = $request->validate([
            'client_id' => ['required', 'uuid'],
            'body' => ['required', 'string', 'max:2000'],
            'attachment' => ['nullable', 'string', 'max:'.(LogExcerpt::MAX_TOTAL + 500)],
            'name' => ['nullable', 'string', 'max:100'],
            // A real address with a dot in its domain: the answer is also mailed there.
            'email' => ['required', 'email:rfc', 'max:191', 'regex:/@[^@\s]+\.[^@\s]+$/'],
        ]);

        $body = trim($data['body']);
        if ($body === '') {
            return response()->json(['error' => __('messages.selfhost_support_error_invalid')], 422);
        }

        // Scrubbed again whatever the admin did to the preview: they may have pasted more in.
        $attachment = trim((string) ($data['attachment'] ?? ''));
        $attachment = $attachment === '' ? null : (new LogScrubber)->scrub($attachment);

        $user = $request->user();
        $locale = is_valid_language_code($user->language_code) ? $user->language_code : app()->getLocale();

        return $this->answer($this->support->send(
            $body,
            $attachment,
            trim((string) ($data['name'] ?? '')) ?: null,
            $data['email'],
            $locale,
            strtolower($data['client_id'])
        ));
    }

    private function ensureOffered(Request $request): void
    {
        abort_unless(SelfhostSupport::offeredTo($request->user()), 404);
    }

    private function answer(array $result): JsonResponse
    {
        if ($result['ok']) {
            unset($result['ok']);

            return response()->json($result);
        }

        $email = (string) config('app.support_email');
        $error = $result['error'] ?? SelfhostSupport::UNREACHABLE;

        $message = match ($error) {
            SelfhostSupport::UNAVAILABLE => __('messages.selfhost_support_error_unavailable', ['email' => $email]),
            SelfhostSupport::BLOCKED => __('messages.selfhost_support_error_blocked', ['email' => $email]),
            SelfhostSupport::CLOCK => __('messages.selfhost_support_error_clock', ['minutes' => max(1, (int) ($result['minutes'] ?? 0))]),
            SelfhostSupport::BUSY => __('messages.selfhost_support_error_busy'),
            SelfhostSupport::INVALID => __('messages.selfhost_support_error_invalid'),
            default => __('messages.selfhost_support_error_unreachable', ['email' => $email]),
        };

        // 200 with an error the page shows in place: the request to THIS server worked.
        return response()->json(['error' => $message, 'code' => $error]);
    }
}
