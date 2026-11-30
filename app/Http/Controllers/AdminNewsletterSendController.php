<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\CancelNewsletterSchedule;
use App\Actions\Newsletters\CancelNewsletterScheduleInput;
use App\Actions\Newsletters\NewsletterRefused;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Services\NewsletterService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sending a platform newsletter: now or on a schedule, cancelling a schedule, a test to the admin,
 * and the builder's audience line.
 *
 * Moved verbatim out of AdminNewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class AdminNewsletterSendController extends Controller
{
    public function send(string $hash, NewsletterService $service)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (! in_array($newsletter->status, ['draft', 'scheduled'])) {
            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        // On sync queue, large sends would timeout the HTTP request - advise scheduling instead
        if (config('queue.default') === 'sync') {
            $estimatedCount = $service->resolveAdminRecipients($newsletter->segment_ids ?? [])->count();

            if ($estimatedCount > 50) {
                return back()->with('error', __('messages.newsletter_sync_queue_limit'));
            }
        }

        $result = $service->send($newsletter);

        if ($result === false) {
            return back()->with('error', __('messages.newsletter_send_failed'));
        }

        if (is_array($result) && $result[0] === 'no_recipients') {
            return back()->with('error', __('messages.newsletter_no_recipients'));
        }

        return redirect()->route('admin.newsletters.index')
            ->with('status', __('messages.newsletter_sending'));
    }

    public function schedule(Request $request, string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (! in_array($newsletter->status, ['draft', 'scheduled'])) {
            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        $request->validate([
            'scheduled_at' => 'required|date',
        ]);

        $timezone = NewsletterController::scheduleTimezone(null);
        $scheduledAtUtc = Carbon::parse($request->scheduled_at, $timezone)->setTimezone('UTC');

        if ($scheduledAtUtc->lte(now())) {
            return back()->withErrors(['scheduled_at' => __('messages.newsletter_schedule_in_past')]);
        }

        $newsletter->update([
            'status' => 'scheduled',
            'scheduled_at' => $scheduledAtUtc,
        ]);

        return back()->with('status', __('messages.newsletter_scheduled'));
    }

    public function cancel(string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $result = app(CancelNewsletterSchedule::class)->handle(new CancelNewsletterScheduleInput($newsletter, clearRepeat: false));

        if ($result instanceof NewsletterRefused) {
            return back()->with('error', __('messages.newsletter_not_scheduled'));
        }

        return back()->with('status', __('messages.newsletter_cancelled'));
    }

    public function testSend(Request $request, string $hash, NewsletterService $service)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // The builder asks with fetch and shows the answer in its dialog.
        $answer = function (string $message, int $status) use ($request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], $status);
            }

            return back()->with($status === 200 ? 'status' : 'error', $message);
        };

        $adminEmail = auth()->user()->email;
        if (empty($adminEmail)) {
            return $answer(__('messages.email_required'), 422);
        }

        $rateLimitKey = 'test-admin-newsletter-'.auth()->id();
        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            return $answer(__('messages.please_wait').'...', 429);
        }

        $recipient = new NewsletterRecipient([
            'newsletter_id' => $newsletter->id,
            'user_id' => auth()->id(),
            'email' => $adminEmail,
            'name' => auth()->user()->name,
            'token' => Str::random(64),
            'status' => 'pending',
        ]);
        $recipient->save();

        $result = $service->sendToRecipient($newsletter, $recipient, isTest: true);

        if (! $result) {
            $recipient->delete();
            RateLimiter::hit($rateLimitKey, 60);

            return $answer(__('messages.test_email_failed'), 422);
        }

        $recipient->update(['status' => 'test']);
        RateLimiter::hit($rateLimitKey, 60);

        return $answer(__('messages.newsletter_test_sent_to', ['email' => $adminEmail]), 200);
    }

    /**
     * Who a platform newsletter would reach, for the builder's audience line and its Review and
     * send. A platform newsletter has no monthly allowance and no verification step; only the
     * sync queue holds an immediate send back, as send() does.
     */
    public function audience(Request $request, NewsletterService $service)
    {
        $segments = NewsletterSegment::whereNull('role_id')
            ->whereIn('id', array_map('intval', (array) $request->input('segment_ids', [])))
            ->get();

        $count = $service->resolveAdminRecipients($segments->pluck('id')->all())->count();

        return response()->json([
            'count' => $count,
            'label' => $segments->isEmpty() ? __('messages.all_platform_users') : $segments->pluck('name')->implode(', '),
            'allowance' => null,
            'refusal' => $count === 0 ? ['message' => __('messages.newsletter_no_recipients'), 'links' => []] : null,
            'now_refusal' => config('queue.default') === 'sync' && $count > 50 ? __('messages.newsletter_sync_queue_limit') : null,
            'ab' => null,
            'timezone' => NewsletterController::scheduleTimezone(null),
        ]);
    }
}
