<?php

namespace App\Services\Schedules;

use App\Models\EventPhoto;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Audience\AudienceMailGuard;

/**
 * What a schedule may still do today or this month: send audience mail (and to whom), the newsletter
 * allowance and what counts against it, the daily AI caps (images, imports, agendas, text), the two
 * event-creation caps and what is left of them, appointment types, fan photos and the boost budget.
 * appointmentTypeCount() stays on the model (memoised on an instance property, which a class built
 * per call would lose), and so does FREE_NEWSLETTER_LIMIT (the pricing page reads it). Moved verbatim
 * from App\Models\Role (REFACTOR_PLAN.md P-B); callers build it with the schedule, or call its statics.
 */
final class ScheduleLimits
{
    public function __construct(private Role $role) {}

    /**
     * May this schedule send audience mail (a newsletter, or an automatic event announcement)?
     *
     * The single answer for what used to be duplicated in NewsletterService::send() and
     * ChecksNewsletterSends::requiresNewsletterVerification(). Both now call this so the three
     * cannot drift.
     *
     * $recipients scales the gate to the size of the send. Requiring SMTP or an SMS-verified phone
     * before ANY bulk mail is very likely why only 4 of 671 schedules sent a newsletter last month
     * and no free schedule ever has; the long tail this is meant to serve has single-digit
     * audiences, where the abuse ceiling is not what the control is protecting.
     *
     * $actor is the person who pressed send. It is NOT always the owner: the newsletter composer
     * gates on the composing user, so an admin-level member with a verified phone can send today
     * and must keep being able to. A scheduled command has no actor and falls back to the owner.
     */
    public function canSendAudienceMail(int $recipients = 0, ?User $actor = null): bool
    {
        // Selfhost runs the operator's own mail server, and the test env has no reputation to
        // protect. Matches the existing gates, which both short-circuit on the same two.
        // A paused account (AudienceMailGuard) is NOT asked here: this gate also guards the
        // notices people asked for about one event (EventChangeNotifier, SendEventInterestMail),
        // which a pause must never stop. Newsletters and announcements ask mailPaused() themselves.
        if (! config('app.hosted') || config('app.is_testing')) {
            return true;
        }

        // Its own SMTP: the consequences land on the schedule's domain, not the platform's.
        if ($this->role->hasEmailSettings()) {
            return true;
        }

        // Ownerless schedules (roles.user_id is nullable - AI-imported claimable venues, which can
        // still accumulate followers) fail CLOSED.
        $actor = $actor ?: $this->role->user;
        if (! $actor) {
            return false;
        }

        if ($actor->isAdmin() || $actor->hasVerifiedPhone()) {
            return true;
        }

        $limit = (int) config('usage.audience_mail_unverified_max_recipients', 50);

        return $recipients > 0 && $recipients <= $limit;
    }

    /**
     * May this schedule mail addresses nobody gave it themselves (an import, or typed into a
     * segment by hand)? On the hosted install, through the platform's mail, only once the owner
     * has paid. AudienceMailGuard holds the rule.
     */
    public function mayMailUnsolicitedAudience(): bool
    {
        return AudienceMailGuard::mayMailUnsolicited($this->role);
    }

    public function newsletterLimit(): ?int
    {
        if (! config('app.hosted') || $this->role->hasEmailSettings()) {
            return null;
        }

        // A trial gives the plan's features, not its mail: until the first payment the allowance
        // is the free plan's (decided 2026-11-18, after a trial account mailed a phishing list
        // through the platform's sender). Ending the trial early (SubscriptionController::
        // endTrial()) lifts it.
        if ((new SchedulePlan($this->role))->onSubscriptionTrial()) {
            return Role::FREE_NEWSLETTER_LIMIT;
        }

        return $this->planNewsletterLimit();
    }

    /** What the plan sends a month once it is paid for: the figure a trial is waiting for. */
    public function planNewsletterLimit(): ?int
    {
        if (! config('app.hosted') || $this->role->hasEmailSettings()) {
            return null;
        }

        $tier = (new SchedulePlan($this->role))->actualPlanTier();

        if ($tier === 'enterprise') {
            return 1000;
        }

        if ($tier === 'pro') {
            return 100;
        }

        return Role::FREE_NEWSLETTER_LIMIT;
    }

    public function newslettersSentThisMonth(): int
    {
        // Count emails from fully sent newsletters via sent_count
        $sentEmails = (int) $this->role->newsletters()
            ->where('status', 'sent')
            ->where('sent_at', '>=', now()->startOfMonth())
            ->sum('sent_count');

        // Every other newsletter's recipients, by each row's own status (sent, pending or failed),
        // whatever became of the newsletter: one deleted after it went out ('cancelled') still
        // spent the allowance, or deleting and sending again would refill it.
        $otherEmails = AudienceMailGuard::recipientRowsSince(
            fn ($q) => $q->where('newsletters.role_id', $this->role->id),
            now()->startOfMonth(),
            exceptSentNewsletters: true,
        )->count();

        return $sentEmails + $otherEmails;
    }

    public function canSendNewsletter(): bool
    {
        $limit = $this->newsletterLimit();

        if (is_null($limit)) {
            return true;
        }

        return $this->newslettersSentThisMonth() < $limit;
    }

    public function aiImageDailyLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        if ((new SchedulePlan($this->role))->isOnTrial()) {
            return config('usage.ai_image_daily_limit_trial');
        }

        return config('usage.ai_image_daily_limit_paid');
    }

    public function aiImageGenerationsToday(): int
    {
        return (int) UsageDaily::where('role_id', $this->role->id)
            ->where('date', now()->toDateString())
            ->whereIn('operation', [
                UsageTrackingService::GEMINI_GENERATE_FLYER,
                UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE,
            ])
            ->sum('count');
    }

    public function canGenerateAiImage(): bool
    {
        $limit = $this->aiImageDailyLimit();

        if (is_null($limit)) {
            return true;
        }

        return $this->aiImageGenerationsToday() < $limit;
    }

    public function aiParseDailyLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        // A trial gets the allowance of the plan it is a trial of. It used to get a trial cap of
        // its own (10), so starting a trial of a paid plan cut a schedule's AI import from the 50
        // a day it had on Free.
        if ($this->role->isEnterprise()) {
            return config('usage.ai_parse_daily_limit_enterprise');
        }

        return config('usage.ai_parse_daily_limit_pro');
    }

    public function canMakeAiParseRequest(): bool
    {
        $limit = $this->aiParseDailyLimit();

        if (is_null($limit)) {
            return true;
        }

        $count = (int) UsageDaily::where('role_id', $this->role->id)
            ->where('date', now()->toDateString())
            ->whereIn('operation', [UsageTrackingService::GEMINI_PARSE_EVENT, UsageTrackingService::GEMINI_PARSE_VENDOR_MAP])
            ->sum('count');

        return $count < $limit;
    }

    public function eventCreateDailyLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        if ((new SchedulePlan($this->role))->isOnTrial()) {
            return config('usage.event_create_daily_limit_trial');
        }

        if ($this->role->isEnterprise()) {
            return config('usage.event_create_daily_limit_enterprise');
        }

        return config('usage.event_create_daily_limit_pro');
    }

    public function eventCreateUserDailyLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        if ((new SchedulePlan($this->role))->isOnTrial()) {
            return config('usage.event_create_user_daily_limit_trial');
        }

        if ($this->role->isEnterprise()) {
            return config('usage.event_create_user_daily_limit_enterprise');
        }

        return config('usage.event_create_user_daily_limit_pro');
    }

    /**
     * Anti-abuse guard: whether another event may be created against this schedule right now.
     * Both limits are hosted-only (the limit helpers return null on selfhost = unlimited). Two
     * independent daily caps must each pass:
     *   - Per-schedule: events created today against THIS schedule.
     *   - Per-user backstop: events created today across every schedule the acting user is an
     *     editor (owner/admin) of - stops one account spreading volume across many schedules.
     *     Skipped for anonymous guests, who are bounded by the per-schedule cap plus the per-IP
     *     route throttle.
     */
    public function canCreateEvent(?User $actingUser = null): bool
    {
        return $this->eventCreateAllowance($actingUser) !== 0;
    }

    /**
     * How many more events may be created against this schedule today: what is left of the
     * two caps canCreateEvent() describes, whichever is less. Null when neither applies
     * (selfhost, where the limit helpers answer null), never below zero.
     *
     * canCreateEvent() is "this is not zero" and stays the gate saveEvent() checks. This is for
     * a caller that creates many at once (a feed's first read) and has to stop while there is
     * still room for the owner to add an event by hand, instead of finding the gate shut.
     */
    public function eventCreateAllowance(?User $actingUser = null): ?int
    {
        $today = now()->toDateString();
        $operation = UsageTrackingService::EVENT_CREATE;
        $left = null;

        $scheduleLimit = $this->eventCreateDailyLimit();

        if (! is_null($scheduleLimit)) {
            $scheduleCount = (int) UsageDaily::where('role_id', $this->role->id)
                ->where('date', $today)
                ->where('operation', $operation)
                ->sum('count');

            $left = max(0, $scheduleLimit - $scheduleCount);
        }

        if ($actingUser) {
            $userLimit = $this->eventCreateUserDailyLimit();

            if (! is_null($userLimit)) {
                $roleIds = $actingUser->editor()->pluck('roles.id');

                if ($roleIds->isNotEmpty()) {
                    $userCount = (int) UsageDaily::whereIn('role_id', $roleIds)
                        ->where('date', $today)
                        ->where('operation', $operation)
                        ->sum('count');

                    $userLeft = max(0, $userLimit - $userCount);
                    $left = is_null($left) ? $userLeft : min($left, $userLeft);
                }
            }
        }

        return $left;
    }

    /**
     * Free-plan appointment allowance: how many appointment types this schedule may have.
     * Null means unlimited. The single free type books normally and takes no commission; what it
     * cannot do is carry a price (AppointmentType::canTakePayment()) or raise the advanced
     * scheduling fields (AppointmentTypeController::clampAdvanced()).
     */
    public function appointmentTypeLimit(): ?int
    {
        if (! config('app.hosted') || is_demo_role($this->role) || $this->role->isPro()) {
            return null;
        }

        return (int) config('usage.appointment_type_limit_free');
    }

    public function canCreateAppointmentType(): bool
    {
        $limit = $this->appointmentTypeLimit();

        if (is_null($limit)) {
            return true;
        }

        return $this->role->appointmentTypeCount() < $limit;
    }

    public function aiAgendaDailyLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        return config('usage.ai_agenda_daily_limit_enterprise');
    }

    public function canMakeAiAgendaRequest(): bool
    {
        $limit = $this->aiAgendaDailyLimit();

        if (is_null($limit)) {
            return true;
        }

        $count = (int) UsageDaily::where('role_id', $this->role->id)
            ->where('date', now()->toDateString())
            ->where('operation', UsageTrackingService::GEMINI_PARSE_PARTS)
            ->sum('count');

        return $count < $limit;
    }

    public function aiContentDailyLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        return config('usage.ai_content_daily_limit_enterprise');
    }

    public function canMakeAiContentRequest(): bool
    {
        $limit = $this->aiContentDailyLimit();

        if (is_null($limit)) {
            return true;
        }

        $count = (int) UsageDaily::where('role_id', $this->role->id)
            ->where('date', now()->toDateString())
            ->whereIn('operation', [
                UsageTrackingService::GEMINI_GENERATE_STYLE,
                UsageTrackingService::GEMINI_GENERATE_SCHEDULE_DETAILS,
                UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS,
                UsageTrackingService::GEMINI_SUGGEST_EVENT_FAQS,
            ])
            ->sum('count');

        return $count < $limit;
    }

    public function photoLimit(): ?int
    {
        if (! config('app.hosted')) {
            return null;
        }

        if ($this->role->isPro()) {
            return null;
        }

        return 25;
    }

    public function photoCount(): int
    {
        return EventPhoto::whereIn('event_id',
            $this->role->events()->select('events.id')
        )->count();
    }

    public function canUploadPhoto(): bool
    {
        $limit = $this->photoLimit();

        if (is_null($limit)) {
            return true;
        }

        return $this->photoCount() < $limit;
    }

    /**
     * Get the maximum budget allowed per boost campaign for this role.
     * Selfhosted: returns global max_budget (no graduated restriction).
     * Hosted: returns role-specific override or config default.
     */
    public function getBoostMaxBudget(): float
    {
        if (! config('app.hosted')) {
            return (float) config('services.meta.max_budget', 1000);
        }

        if ($this->role->boost_max_budget !== null) {
            return (float) $this->role->boost_max_budget;
        }

        return (float) config('services.meta.boost_default_limit', 10);
    }

    /**
     * Calculate the budget limit tier for a given number of completed campaigns.
     */
    public static function calculateBoostLimitForCompletedCount(int $count): float
    {
        return match (true) {
            $count >= 50 => 1000,
            $count >= 20 => 500,
            $count >= 10 => 250,
            $count >= 5 => 100,
            $count >= 3 => 50,
            $count >= 1 => 25,
            default => (float) config('services.meta.boost_default_limit', 10),
        };
    }

    /**
     * Calculate the max concurrent campaigns for a given number of completed campaigns.
     */
    public static function calculateBoostMaxConcurrentForCompletedCount(int $count): int
    {
        return match (true) {
            $count >= 10 => 3,
            $count >= 3 => 2,
            default => 1,
        };
    }
}
