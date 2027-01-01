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
use App\Models\Role;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Mail\InstallMail;
use App\Services\Newsletters\NewsletterSendGates;
use App\Services\Newsletters\NewsletterService;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Schedules\SchedulePlan;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * Sending a schedule's newsletter: now, on a schedule or as a repeat, cancelling a schedule, a
 * test to the writer or the schedule, the builder's audience line, and asking for mail to be let
 * through again.
 *
 * Moved verbatim out of NewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class NewsletterSendController extends Controller
{
    use Traits\ChecksNewsletterSends;
    use Traits\ScopesNewsletterToSchedule;
    use Traits\WordsNewsletterRefusals;

    public function send(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // One variant of a test on its own would reach everyone, and the other variant would then
        // reach them all again (NewsletterSendGates::AB_VARIANT). The trust gate is scaled to the
        // size of the send, so it is asked once the recipients are counted.
        $outcome = app(SendNewsletter::class)->handle(new SendNewsletterInput(
            newsletter: $newsletter,
            role: $role,
            user: auth()->user(),
            checks: NewsletterSendGates::SEND_ORDER,
        ));

        if ($outcome instanceof NewsletterRefused) {
            return back()->with('error', $this->newsletterRefusal($outcome));
        }

        $result = $outcome->result;

        if ($result === false) {
            return back()->with('error', __('messages.newsletter_send_failed'));
        }

        if (is_array($result) && in_array($result[0], ['no_events', 'picked_passed'], true)) {
            return back()->with('error', __('messages.newsletter_repeat_reason_'.$result[0]));
        }

        if (is_array($result) && $result[0] === 'no_recipients') {
            return back()->with('error', __('messages.newsletter_no_recipients'));
        }

        if (is_array($result) && $result[0] === 'mail_paused') {
            return back()->with('error', __('messages.mail_paused_send'));
        }

        if (is_array($result) && $result[0] === 'imported_unpaid') {
            return back()->with('error', __('messages.newsletter_imported_unpaid'));
        }

        // Held for a quick review (AudienceMailGuard, rule B): said plainly, on the list where
        // the newsletter now waits.
        if (is_array($result) && $result[0] === 'review') {
            return redirect()->route('newsletter.index', $this->roleIdParam($role))
                ->with('status', __('messages.newsletter_held_for_review'));
        }

        if (is_array($result) && $result[0] === 'requires_verification') {
            return back()->with('error', __('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]));
        }

        if (is_array($result) && $result[0] === 'limit_exceeded') {
            $recipientCount = $result[1];
            $limit = (new ScheduleLimits($role))->newsletterLimit();
            $used = (new ScheduleLimits($role))->newslettersSentThisMonth();
            $remaining = max(0, $limit - $used);

            return back()->with('error', __('messages.newsletter_email_limit_exceeded', [
                'count' => $recipientCount,
                'remaining' => $remaining,
            ]));
        }

        return redirect()->route('newsletter.index', $this->roleIdParam($role))
            ->with('status', __('messages.newsletter_sending'));
    }

    public function schedule(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // The newsletter's status first, then the audience gates, as Send now asks them. The
        // gates are scaled the same way as send(): the deferred send runs through
        // NewsletterService::send(), which applies the same gates, so refusing a small send here
        // would be inconsistent.
        $outcome = app(ScheduleNewsletter::class)->handle(new ScheduleNewsletterInput(
            newsletter: $newsletter,
            role: $role,
            user: auth()->user(),
            typed: $request->only(['scheduled_at', 'repeat']),
            singleSendZone: $this->scheduleTimezone($role),
            checks: NewsletterSendGates::SEND_ORDER,
            offersRepeat: true,
        ));

        if ($outcome instanceof NewsletterRefused) {
            return $outcome->code === NewsletterRefused::IN_PAST
                ? back()->withErrors(['scheduled_at' => __('messages.newsletter_schedule_in_past')])
                : back()->with('error', $this->newsletterRefusal($outcome));
        }

        if (! $outcome->every) {
            return back()->with('status', __('messages.newsletter_scheduled'));
        }

        return back()->with('status', __('messages.newsletter_repeat_started_'.$outcome->every, [
            'date' => $outcome->local->copy()->locale(app()->getLocale())->translatedFormat(get_use_24_hour_time($role) ? 'M j, Y H:i' : 'M j, Y g:i A'),
        ]));
    }

    public function cancel(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $result = app(CancelNewsletterSchedule::class)->handle(new CancelNewsletterScheduleInput($newsletter, clearRepeat: true));

        if ($result instanceof NewsletterRefused) {
            return back()->with('error', __('messages.newsletter_not_scheduled'));
        }

        return back()->with('status', __($result->wasRepeating ? 'messages.newsletter_repeat_stopped' : 'messages.newsletter_cancelled'));
    }

    public function testSend(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        // The builder asks with fetch and shows the answer in its dialog; a plain post is answered
        // on the page it came from, as before.
        $answer = function (string $message, int $status) use ($request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], $status);
            }

            return back()->with($status === 200 ? 'status' : 'error', $message);
        };

        // Only an address the app already knows: the person's own, or the schedule's contact
        // address. A typed address would make Send a test a way to mail anyone. The newsletter is
        // looked up after the gates, the address and the rate limit, as before.
        $outcome = app(TestSendNewsletter::class)->handle(new TestSendNewsletterInput(
            newsletterId: UrlUtils::decodeId($hash),
            role: $role,
            user: auth()->user(),
            toSchedule: $request->input('to') === 'schedule',
            rateKey: 'test-newsletter-'.$role->id,
            asksAudienceGates: true,
            findsNewsletterFirst: false,
        ));

        if ($outcome instanceof NewsletterRefused) {
            return $answer($this->newsletterRefusal($outcome), $this->testRefusalStatus($outcome));
        }

        return $answer(__('messages.newsletter_test_sent_to', ['email' => $outcome]), 200);
    }

    /**
     * Who a newsletter would reach, and whether it may go now or later: what the builder shows
     * under the subject and in Review and send. The checks are send()'s and schedule()'s own, in
     * their order, so a refusal is read before the button is pressed; both still check again.
     */
    public function audience(Request $request, NewsletterService $service)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segments = NewsletterSegment::where('role_id', $role->id)
            ->whereIn('id', array_map('intval', (array) $request->input('segment_ids', [])))
            ->get();

        $newsletter = $request->filled('newsletter')
            ? Newsletter::where('role_id', $role->id)->where('id', UrlUtils::decodeId($request->input('newsletter')))->first()
            : null;

        // A test goes to variant A's audience whichever variant sends it (sendAbTest()).
        $abTest = $newsletter && $this->isPendingAbVariant($newsletter) ? $newsletter->abTest : null;
        if ($abTest && $newsletter->ab_variant !== 'A') {
            $variantA = $abTest->newsletters->firstWhere('ab_variant', 'A');
            $segments = NewsletterSegment::where('role_id', $role->id)->whereIn('id', $variantA->segment_ids ?? [])->get();
        }

        $count = $service->resolveRecipients($role, $segments->pluck('id')->all())->count();
        $limit = (new ScheduleLimits($role))->newsletterLimit();
        $used = $limit !== null ? (new ScheduleLimits($role))->newslettersSentThisMonth() : 0;

        $segmentIds = $segments->pluck('id')->all();
        $leftOut = $service->unsolicitedLeftOut($role, $segmentIds);

        // What stops it altogether, then what stops only an immediate send.
        $refusal = $this->whatStopsIt($role, $service, $segmentIds, $count, $limit, $used);

        $nowRefusal = null;
        if (! $refusal && $limit !== null && $used + $count > $limit) {
            $nowRefusal = __('messages.newsletter_email_limit_exceeded', ['count' => $count, 'remaining' => max(0, $limit - $used)]);
        } elseif (! $refusal && $abTest && config('queue.default') === 'sync') {
            // The winner is picked by a job that waits for hours; on the sync driver it would run
            // at once, before anyone could open either variant.
            $refusal = ['message' => __('messages.ab_test_needs_queue'), 'links' => []];
        } elseif (! $refusal && config('queue.default') === 'sync' && $count > 50) {
            $nowRefusal = __('messages.newsletter_sync_queue_limit');
        }

        // What will happen that the owner should know before pressing Send, without stopping it:
        // addresses left out under rule A, and a review under rule B.
        $notices = [];
        // On a trial the allowance is the free plan's (ScheduleLimits::newsletterLimit()): said, with the
        // way to start paying, which is on the Plan tab.
        if ($limit !== null && (new SchedulePlan($role))->onSubscriptionTrial()) {
            $notices[] = __('messages.newsletter_trial_limit', ['limit' => number_format($limit), 'plan_limit' => number_format((int) (new ScheduleLimits($role))->planNewsletterLimit())]);
            if ($refusal && (int) $role->user_id === (int) auth()->id() && (new SchedulePlan($role))->canEndTrial()) {
                $refusal['links'][] = ['label' => __('messages.end_trial_now'), 'url' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'plan'])];
            }
        }
        if (! $refusal && $leftOut > 0) {
            $notices[] = trans_choice('messages.newsletter_imported_left_out', $leftOut, ['count' => number_format($leftOut)]);
        }
        if (! $refusal) {
            $probe = $newsletter ?? (new Newsletter(['type' => 'schedule']))->setRelation('role', $role);
            $probe->setRelation('role', $role);
            if (AudienceMailGuard::reviewReason($probe, $count, auth()->user())) {
                $notices[] = __('messages.newsletter_will_be_reviewed');
            }
        }

        $ab = null;
        if ($abTest) {
            $sample = (int) ceil($count * ($abTest->sample_percentage / 100));
            $ab = [
                'sample_a' => (int) ceil($sample / 2),
                'sample_b' => $sample - (int) ceil($sample / 2),
                'rest' => max(0, $count - $sample),
                'hours' => (int) $abTest->winner_wait_hours,
                'criteria' => $abTest->winner_criteria === 'click_rate' ? __('messages.click_rate') : __('messages.open_rate'),
            ];
        }

        return response()->json([
            'count' => $count,
            'label' => $segments->isEmpty()
                ? __('messages.newsletter_audience_everyone', ['name' => $role->name])
                : $segments->pluck('name')->implode(', '),
            'allowance' => $limit !== null ? ['used' => $used, 'limit' => $limit, 'after' => max(0, $limit - $used - $count)] : null,
            'refusal' => $refusal,
            'now_refusal' => $nowRefusal,
            'notices' => $notices,
            'ab' => $ab,
            'timezone' => self::scheduleTimezone($role),
            // A repeat runs on the schedule's clock, whoever sets it (Newsletter::repeatZone()).
            'schedule_timezone' => Newsletter::zoneOf($role),
            // Per cadence, why a repeat to this audience could never go: null when it could.
            'repeat_refusal' => [
                'week' => $this->repeatTooBig($role, $count, 'week'),
                'month' => $this->repeatTooBig($role, $count, 'month'),
            ],
        ]);
    }

    /**
     * "Request access": the person whose email sending is paused asks to have it back. Once a day
     * at most; an operator answers it on /admin/mail-review.
     */
    public function requestMailAccess(Request $request)
    {
        $this->authorizeAccess();
        $user = $request->user();

        // A watched word the page only reported ("would pause") is recorded now, on this POST,
        // so the request has a pause to answer.
        AudienceMailGuard::accountPaused($user);
        $user->refresh();

        if (! $user->mail_disabled_at) {
            return back();
        }

        if (! AudienceMailGuard::requestAccess($user)) {
            return back()->with('error', __('messages.mail_access_requested_recently'));
        }

        return back()->with('status', __('messages.mail_access_requested'));
    }

    /**
     * What keeps a newsletter to these segments from being sent at all, with the way out of it, or null.
     *
     * @return ?array{message: string, links: list<array{label: string, url: string}>}
     */
    private function whatStopsIt(Role $role, NewsletterService $service, array $segmentIds, int $count, ?int $limit, int $used): ?array
    {
        // Read-only: a GET never records a pause (AudienceMailGuard::mailPausedForDisplay()).
        if (! InstallMail::sends()) {
            return auth()->user()->isAdmin()
                ? ['message' => __('messages.no_mail_newsletter'), 'links' => [['label' => __('messages.how_to_set_up_email'), 'url' => InstallMail::setupUrl()]]]
                : ['message' => __('messages.no_mail_newsletter').' '.__('messages.no_mail_ask_admin'), 'links' => []];
        }

        if (AudienceMailGuard::mailPausedForDisplay($role, auth()->user())) {
            return ['message' => __('messages.mail_paused_send'), 'links' => [
                ['label' => __('messages.mail_access_request'), 'url' => route('newsletter.index', ['role_id' => UrlUtils::encodeId($role->id)])],
            ]];
        }

        if ($service->onlyUnsolicited($role, $segmentIds)) {
            return ['message' => __('messages.newsletter_imported_unpaid'), 'links' => array_values(array_filter([
                config('cashier.key') ? ['label' => __('messages.newsletter_upgrade_plan'), 'url' => route('role.subscribe', ['subdomain' => $role->subdomain])] : null,
                ['label' => __('messages.newsletter_use_own_email'), 'url' => route('role.edit', ['subdomain' => $role->subdomain]).'#integration-tab-email'],
            ]))];
        }

        if (! (new ScheduleLimits($role))->canSendNewsletter()) {
            return [
                'message' => __('messages.newsletter_limit_reached', ['used' => $used, 'limit' => $limit]),
                'links' => config('cashier.key') && (new SchedulePlan($role))->actualPlanTier() !== 'enterprise'
                    ? [['label' => __('messages.newsletter_upgrade_plan'), 'url' => route('role.subscribe', ['subdomain' => $role->subdomain])]]
                    : [],
            ];
        }

        if ($count === 0) {
            return ['message' => __('messages.newsletter_no_recipients'), 'links' => [
                ['label' => __('messages.import_emails'), 'url' => route('newsletter.import', ['role_id' => UrlUtils::encodeId($role->id)])],
            ]];
        }

        if ($this->requiresNewsletterVerification($role, $count)) {
            return ['message' => __('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]), 'links' => [
                ['label' => __('messages.newsletter_verify_phone'), 'url' => route('profile.edit').'?highlight=phone#section-profile'],
                ['label' => __('messages.newsletter_use_own_email'), 'url' => route('role.edit', ['subdomain' => $role->subdomain]).'#integration-tab-email'],
            ]];
        }

        return null;
    }
}
