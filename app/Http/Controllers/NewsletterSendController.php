<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\CancelNewsletterSchedule;
use App\Actions\Newsletters\CancelNewsletterScheduleInput;
use App\Actions\Newsletters\NewsletterRefused;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\Role;
use App\Services\AudienceMailGuard;
use App\Services\NewsletterService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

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

    public function send(Request $request, string $hash, NewsletterService $service)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (! in_array($newsletter->status, ['draft', 'scheduled'])) {
            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        // One variant of a test on its own would reach everyone, and the other variant would then
        // reach them all again. A test goes out as a test, from the builder's Review and send.
        if ($this->isPendingAbVariant($newsletter)) {
            return back()->with('error', __('messages.ab_test_send_as_test'));
        }

        if ($this->mailPaused($role)) {
            return back()->with('error', __('messages.mail_paused_send'));
        }

        if (! $role->canSendNewsletter()) {
            $limit = $role->newsletterLimit();
            $used = $role->newslettersSentThisMonth();

            return back()->with('error', __('messages.newsletter_limit_reached', ['used' => $used, 'limit' => $limit]));
        }

        // Resolved once, and used by both checks below.
        $estimatedCount = $service->resolveRecipients($role, $newsletter->segment_ids ?? [])->count();

        if ($refusal = $this->onlyUnsolicited($role, $newsletter->segment_ids ?? [], $estimatedCount, $service)) {
            return back()->with('error', $refusal);
        }

        // Trust gate, scaled to the size of the send. Checked here rather than before the
        // newsletter is loaded, because the recipient count is what decides it.
        if ($this->requiresNewsletterVerification($role, $estimatedCount)) {
            return back()->with('error', __('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]));
        }

        // On sync queue, large sends would timeout the HTTP request - advise scheduling instead
        if (config('queue.default') === 'sync' && $estimatedCount > 50) {
            return back()->with('error', __('messages.newsletter_sync_queue_limit'));
        }

        // A repeating newsletter is never sent itself, which would end the series: Send now
        // sends one copy of it, by the person pressing it, and the series runs on.
        $result = $newsletter->isRepeating()
            ? $service->sendCopyNow($newsletter, auth()->user())
            : $service->send($newsletter);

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
            $limit = $role->newsletterLimit();
            $used = $role->newslettersSentThisMonth();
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

        if ($this->mailPaused($role)) {
            return back()->with('error', __('messages.mail_paused_send'));
        }

        // Scaled the same way as send(): the deferred send runs through NewsletterService::send(),
        // which applies this same gate, so refusing a small send here would be inconsistent.
        $service = app(NewsletterService::class);
        $estimatedCount = $service->resolveRecipients($role, $newsletter->segment_ids ?? [])->count();

        if ($refusal = $this->onlyUnsolicited($role, $newsletter->segment_ids ?? [], $estimatedCount, $service)) {
            return back()->with('error', $refusal);
        }

        if ($this->requiresNewsletterVerification($role, $estimatedCount)) {
            return back()->with('error', __('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]));
        }

        if (! in_array($newsletter->status, ['draft', 'scheduled'])) {
            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        if ($this->isPendingAbVariant($newsletter)) {
            return back()->with('error', __('messages.ab_test_send_as_test'));
        }

        if (! $role->canSendNewsletter()) {
            $limit = $role->newsletterLimit();
            $used = $role->newslettersSentThisMonth();

            return back()->with('error', __('messages.newsletter_limit_reached', ['used' => $used, 'limit' => $limit]));
        }

        $request->validate([
            'scheduled_at' => 'required|date',
            'repeat' => 'nullable|in:'.implode(',', Newsletter::REPEAT_EVERY),
        ]);

        $every = $request->input('repeat') ?: null;

        // A repeat runs on the schedule's clock, whoever sets it (Newsletter::repeatZone()), so
        // the time typed for one is read there; a single send is read in the person's own. A
        // newsletter that repeats now showed its time on the schedule's clock, and is read
        // there when its repeat is turned off too, or the send would move by the difference.
        $timezone = $every || $newsletter->isRepeating() ? Newsletter::zoneOf($role) : $this->scheduleTimezone($role);
        $local = Carbon::parse($request->scheduled_at, $timezone);
        $scheduledAtUtc = $local->copy()->setTimezone('UTC');

        if ($scheduledAtUtc->lte(now())) {
            return back()->withErrors(['scheduled_at' => __('messages.newsletter_schedule_in_past')]);
        }

        if (! $every) {
            $newsletter->forceFill([
                'status' => 'scheduled',
                'scheduled_at' => $scheduledAtUtc,
                'repeat' => null,
            ])->save();

            return back()->with('status', __('messages.newsletter_scheduled'));
        }

        if ($newsletter->ab_test_id) {
            return back()->with('error', __('messages.newsletter_repeat_no_ab_test'));
        }

        if ($refusal = $this->repeatTooBig($role, $estimatedCount, $every)) {
            return back()->with('error', $refusal);
        }

        // The anchor every run is counted from. Saving the dialog again with the time it shows
        // (the NEXT run) and the same cadence keeps the one already stored: a monthly anchor on
        // the 31st that shows Feb 28 must not become the 28th.
        $typed = $local->format('Y-m-d H:i');
        $stored = $newsletter->isRepeating() ? $newsletter->repeat : null;
        $shownNext = $stored ? $newsletter->scheduled_at->copy()->setTimezone($timezone)->format('Y-m-d H:i') : null;
        $anchor = $stored && $stored['every'] === $every && $shownNext === $typed ? $stored['at'] : $typed;

        $newsletter->forceFill([
            'status' => 'scheduled',
            'scheduled_at' => $scheduledAtUtc,
            'repeat' => ['every' => $every, 'at' => $anchor],
        ])->save();

        return back()->with('status', __('messages.newsletter_repeat_started_'.$every, [
            'date' => $local->copy()->locale(app()->getLocale())->translatedFormat(get_use_24_hour_time($role) ? 'M j, Y H:i' : 'M j, Y g:i A'),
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

    public function testSend(Request $request, string $hash, NewsletterService $service)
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

        if ($this->mailPaused($role)) {
            return $answer(__('messages.mail_paused_send'), 422);
        }

        if ($this->requiresNewsletterVerification($role, 1)) {
            return $answer(__('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]), 422);
        }

        // Only an address the app already knows: the person's own, or the schedule's contact
        // address. A typed address would make Send a test a way to mail anyone.
        $to = $request->input('to') === 'schedule' ? 'schedule' : 'me';
        $email = $to === 'schedule' ? $role->email : auth()->user()->email;
        $name = $to === 'schedule' ? $role->name : auth()->user()->name;

        if (empty($email)) {
            return $answer(__('messages.email_required'), 422);
        }

        $rateLimitKey = 'test-newsletter-'.$role->id;
        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            return $answer(__('messages.please_wait').'...', 429);
        }

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // Create a temporary recipient for the test
        $recipient = new NewsletterRecipient([
            'newsletter_id' => $newsletter->id,
            'user_id' => $to === 'me' ? auth()->id() : null,
            'email' => $email,
            'name' => $name,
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

        return $answer(__('messages.newsletter_test_sent_to', ['email' => $email]), 200);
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
            $segments = NewsletterSegment::where('role_id', $role->id)->whereIn('id', $variantA?->segment_ids ?? [])->get();
        }

        $count = $service->resolveRecipients($role, $segments->pluck('id')->all())->count();
        $limit = $role->newsletterLimit();
        $used = $limit !== null ? $role->newslettersSentThisMonth() : 0;
        $verificationLimit = (int) config('usage.audience_mail_unverified_max_recipients', 50);

        $segmentIds = $segments->pluck('id')->all();
        $leftOut = $service->unsolicitedLeftOut($role, $segmentIds);

        // What stops it altogether, then what stops only an immediate send.
        $refusal = null;
        // Read-only: a GET never records a pause (AudienceMailGuard::mailPausedForDisplay()).
        if (AudienceMailGuard::mailPausedForDisplay($role, auth()->user())) {
            $refusal = ['message' => __('messages.mail_paused_send'), 'links' => [
                ['label' => __('messages.mail_access_request'), 'url' => route('newsletter.index', ['role_id' => UrlUtils::encodeId($role->id)])],
            ]];
        } elseif ($service->onlyUnsolicited($role, $segmentIds)) {
            $refusal = ['message' => __('messages.newsletter_imported_unpaid'), 'links' => array_values(array_filter([
                config('cashier.key') ? ['label' => __('messages.newsletter_upgrade_plan'), 'url' => route('role.subscribe', ['subdomain' => $role->subdomain])] : null,
                ['label' => __('messages.newsletter_use_own_email'), 'url' => route('role.edit', ['subdomain' => $role->subdomain]).'#integration-tab-email'],
            ]))];
        } elseif (! $role->canSendNewsletter()) {
            $refusal = [
                'message' => __('messages.newsletter_limit_reached', ['used' => $used, 'limit' => $limit]),
                'links' => config('cashier.key') && $role->actualPlanTier() !== 'enterprise'
                    ? [['label' => __('messages.newsletter_upgrade_plan'), 'url' => route('role.subscribe', ['subdomain' => $role->subdomain])]]
                    : [],
            ];
        } elseif ($count === 0) {
            $refusal = ['message' => __('messages.newsletter_no_recipients'), 'links' => [
                ['label' => __('messages.import_emails'), 'url' => route('newsletter.import', ['role_id' => UrlUtils::encodeId($role->id)])],
            ]];
        } elseif ($this->requiresNewsletterVerification($role, $count)) {
            $refusal = ['message' => __('messages.newsletter_requires_verification', ['limit' => $verificationLimit]), 'links' => [
                ['label' => __('messages.newsletter_verify_phone'), 'url' => route('profile.edit').'?highlight=phone#section-profile'],
                ['label' => __('messages.newsletter_use_own_email'), 'url' => route('role.edit', ['subdomain' => $role->subdomain]).'#integration-tab-email'],
            ]];
        }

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
        // On a trial the allowance is the free plan's (Role::newsletterLimit()): said, with the
        // way to start paying, which is on the Plan tab.
        if ($limit !== null && $role->onSubscriptionTrial()) {
            $notices[] = __('messages.newsletter_trial_limit', ['limit' => number_format($limit), 'plan_limit' => number_format((int) $role->planNewsletterLimit())]);
            if ($refusal && (int) $role->user_id === (int) auth()->id() && $role->canEndTrial()) {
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
}
