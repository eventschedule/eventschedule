<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\CancelNewsletterSchedule;
use App\Actions\Newsletters\CancelNewsletterScheduleInput;
use App\Actions\Newsletters\NewsletterRefused;
use App\Actions\Newsletters\ScheduleNewsletter;
use App\Actions\Newsletters\ScheduleNewsletterInput;
use App\Actions\Newsletters\SendNewsletter;
use App\Actions\Newsletters\SendNewsletterInput;
use App\Actions\Newsletters\TestSendNewsletter;
use App\Actions\Newsletters\TestSendNewsletterInput;
use App\Models\Newsletter;
use App\Models\NewsletterSegment;
use App\Services\Newsletters\NewsletterSendGates;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * Sending a platform newsletter: now or on a schedule, cancelling a schedule, a test to the admin,
 * and the builder's audience line.
 *
 * Moved verbatim out of AdminNewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class AdminNewsletterSendController extends Controller
{
    use Traits\WordsNewsletterRefusals;

    public function send(string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $outcome = app(SendNewsletter::class)->handle(new SendNewsletterInput(
            newsletter: $newsletter,
            role: null,
            user: auth()->user(),
            checks: NewsletterSendGates::PLATFORM_ORDER,
        ));

        if ($outcome instanceof NewsletterRefused) {
            return back()->with('error', $this->newsletterRefusal($outcome));
        }

        $result = $outcome->result;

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

        $outcome = app(ScheduleNewsletter::class)->handle(new ScheduleNewsletterInput(
            newsletter: $newsletter,
            role: null,
            user: auth()->user(),
            typed: $request->only(['scheduled_at']),
            singleSendZone: NewsletterController::scheduleTimezone(null),
            checks: NewsletterSendGates::PLATFORM_ORDER,
            offersRepeat: false,
        ));

        if ($outcome instanceof NewsletterRefused) {
            return $outcome->code === NewsletterRefused::IN_PAST
                ? back()->withErrors(['scheduled_at' => __('messages.newsletter_schedule_in_past')])
                : back()->with('error', $this->newsletterRefusal($outcome));
        }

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

    public function testSend(Request $request, string $hash)
    {
        // The builder asks with fetch and shows the answer in its dialog.
        $answer = function (string $message, int $status) use ($request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], $status);
            }

            return back()->with($status === 200 ? 'status' : 'error', $message);
        };

        // To the admin's own address, and the newsletter is looked up first.
        $outcome = app(TestSendNewsletter::class)->handle(new TestSendNewsletterInput(
            newsletterId: UrlUtils::decodeId($hash),
            role: null,
            user: auth()->user(),
            toSchedule: false,
            rateKey: 'test-admin-newsletter-'.auth()->id(),
            asksAudienceGates: false,
            findsNewsletterFirst: true,
        ));

        if ($outcome instanceof NewsletterRefused) {
            return $answer($this->newsletterRefusal($outcome), $this->testRefusalStatus($outcome));
        }

        return $answer(__('messages.newsletter_test_sent_to', ['email' => $outcome]), 200);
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
