<?php

namespace App\Console\Commands;

use App\Jobs\SendQueuedEmail;
use App\Mail\ActivationNudge;
use App\Models\DismissedNextStep;
use App\Models\Role;
use App\Services\Demo\DemoService;
use App\Services\Events\LinkRights;
use App\Services\Mail\OwnerLocalTime;
use App\Utils\UrlUtils;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Emails schedules that activated and then stalled.
 *
 * SendOnboardingNudges stops dead at whereDoesntHave('roles'), and so does everything else:
 * the dashboard "Get Started" panel is gated on having no schedules, and the step indicator
 * ends at "create event". The product went silent exactly when someone became interesting.
 *
 * The 2026-08-30 growth export is what this is aimed at. Of 438 schedules that publish an
 * event, 144 ever create a ticket type and 27 ever take money - and a schedule that has sold
 * in the last six months is a real paying customer 55.6% of the time against 0.47% for one
 * that has never sold. Selling is the whole conversion mechanism and nothing pointed at it.
 *
 * Each key is an INDEPENDENT trigger, not a stage: a schedule can go idle without ever having
 * reached the tickets state. Delivery is recorded per (role, key) in schedule_nudges, where the
 * unique index is the claim - see the migration.
 */
class SendActivationNudges extends Command
{
    protected $signature = 'app:send-activation-nudges
        {--apply : Send the emails. Without this the command only reports.}
        {--key= : Run one nudge only, for testing.}
        {--now : Ignore the owner\'s local-morning window. For hand runs and tests; the scheduler never passes it.}';

    protected $description = 'Nudge schedules that stalled after creating their first schedule';

    /**
     * Every time-triggered nudge is bounded at BOTH ends, and that is the load-bearing part.
     *
     * A lower bound stops us nagging someone who is mid-task. The UPPER bound is what stops the
     * first run emailing the entire historical base: 226 schedules have never had an event and
     * 542 are dormant, so an unbounded no_event or idle query is a mailshot to every account
     * this app has ever had. SendOnboardingNudges learned the same lesson with MAX_AGE_DAYS.
     * The setup asks (tickets, gateway) carry only a lower bound: their upper bound is the
     * upcoming-event condition, which ends them when the date passes.
     *
     * The existing backlog is reached by the dashboard next-steps panel instead, which nobody
     * has to receive.
     */
    private const WINDOWS = [
        // Schedule created between 1 and 14 days ago, still with no event at all.
        'no_event' => ['min_hours' => 24, 'max_days' => 14],
        // The setup asks wait a day after the thing that makes them due, like no_event: someone
        // who has just published their first event is usually about to add tickets to it, and an
        // email telling them to, sent at the next run, lands in the middle of that session. No
        // upper bound needed - the upcoming-event condition already ends them.
        'no_ticket_type' => ['min_hours' => 24],
        'no_ticket_type_free' => ['min_hours' => 24],
        // Measured from when the priced ticket row was created. Tickets are updated in place, so a
        // $0 row priced today keeps its older created_at and is not held back - acceptable, since
        // that ticket was set up more than a day ago.
        'no_gateway' => ['min_hours' => 24],
        // A free schedule whose upcoming event has paid tickets its plan cannot sell, so nobody can
        // buy them. A day after the priced row, like no_gateway; the date ends it.
        'paid_blocked' => ['min_hours' => 24],
        // A one-off paid event inside its last stretch with nothing sold. min_days is the event's
        // age (a page published this morning has had no chance to sell), within_days how close
        // the date is: near enough that sharing the link is the thing to do this week.
        'no_orders_soon' => ['min_days' => 3, 'within_days' => 10],
        // First paid sale landed in the last 7 days. Congratulating someone on a sale from
        // last year reads as a bug, not a nudge.
        'first_sale' => ['max_days' => 7],
        // Most recent event sat this far in the past. Two separate windows so idle_60 cannot
        // also match everything idle_30 already covered.
        'idle_30' => ['min_days' => 30, 'max_days' => 60],
        'idle_60' => ['min_days' => 60, 'max_days' => 90],
    ];

    /**
     * At most one activation email per OWNER in this many days, across every schedule and key
     * (first_sale excepted - see base()). Scheduled hourly, the per-run cap alone would mail an
     * owner of 17 stalled schedules once a day for weeks.
     */
    private const OWNER_COOLDOWN_DAYS = 7;

    /** No activation email this soon after the owner's weekly digest, which already covers it. */
    private const DIGEST_QUIET_DAYS = 2;

    /**
     * No activation email this soon after an onboarding nudge (users.onboarding_nudge_sent_at).
     * The two programmes reach the same person at the hand-over: someone who creates their first
     * schedule the day after onboarding stage 2 is due no_event a day later, which made three of
     * our emails on three consecutive days. no_event's 14-day window outlasts the wait.
     */
    private const ONBOARDING_QUIET_DAYS = 3;

    /**
     * How many candidates each trigger fetches. Deliberately larger than the send budget: the
     * owner's local-morning gate and no_gateway's gateway check run after the fetch, so fetching
     * only as many as can be sent let owners outside their morning (lowest ids first) hide the
     * ones inside it.
     */
    private const CANDIDATE_LIMIT = 1000;

    /** Ceiling on one run, so a backlog drains over several passes instead of in one burst. */
    private function batch(): int
    {
        return max(1, (int) config('usage.activation_nudge_batch', 200));
    }

    public function handle(): int
    {
        if (! config('app.hosted')) {
            $this->info('Skipping: not in hosted mode.');

            return 0;
        }

        $apply = (bool) $this->option('apply');
        $only = $this->option('key');
        $budget = $this->batch();
        $sent = 0;

        // At most ONE nudge per OWNER per run, whatever the batch allows.
        //
        // Every trigger is per-schedule and the only other ceiling is the global batch, so a
        // single owner could be handed a run's worth of mail at once: one account on this
        // install owns 37 schedules, 34 of them dormant with history. The nudges() order below
        // is what decides which one they get - tickets and payments before idle reminders.
        //
        // A skipped role is NOT claimed, so it stays due; base()'s per-owner cooldown then spaces
        // the backlog out to one email a week. For an owner with dozens of stalled schedules that
        // is the intended outcome, not a limitation to engineer around.
        $seenUsers = [];
        $ignoreLocalTime = (bool) $this->option('now');

        foreach ($this->nudges() as $key => $resolver) {
            if ($budget <= 0) {
                break;
            }

            if ($only && $only !== $key) {
                continue;
            }

            foreach ($resolver(self::CANDIDATE_LIMIT) as $role) {
                if ($budget <= 0) {
                    break;
                }

                if (isset($seenUsers[$role->user_id])) {
                    continue;
                }

                // Hourly runs, local-morning sends (OwnerLocalTime). Not claimed when outside the
                // window, so a later run in the owner's morning picks it up. This filter runs after
                // the fetch, which is why the fetch is CANDIDATE_LIMIT and not the send budget.
                //
                // Never on the owner's local Monday either: that is the weekly digest's morning,
                // and this command runs first in the same hourly tick, so DIGEST_QUIET_DAYS (which
                // only sees digests already sent) could not keep the two apart. first_sale is a
                // congratulation and goes out whatever the day.
                if (! $ignoreLocalTime) {
                    $localNow = OwnerLocalTime::now($role->user);
                    if ($localNow->hour < OwnerLocalTime::MORNING_FROM || $localNow->hour > OwnerLocalTime::MORNING_TO) {
                        continue;
                    }
                    // Sunday too: a nudge on Sunday is followed by the digest on Monday morning,
                    // and DIGEST_QUIET_DAYS only looks back from a digest already sent.
                    if ($key !== 'first_sale' && ($localNow->isMonday() || $localNow->isSunday())) {
                        continue;
                    }
                }

                if (! $apply) {
                    $seenUsers[$role->user_id] = true;
                    $this->line("  would send {$key} for {$role->name} to {$role->user->email}");
                    $sent++;
                    $budget--;

                    continue;
                }

                // Claim BEFORE sending. routes/console.php and AppController::translateData
                // hold different mutexes, so a concurrent run can otherwise read the same rows
                // and email everyone twice. insertOrIgnore against the unique index is atomic,
                // so exactly one runner claims each (role, key).
                $claimed = DB::table('schedule_nudges')->insertOrIgnore([
                    'role_id' => $role->id,
                    'nudge_key' => $key,
                    'created_at' => now(),
                ]);

                // Seen either way. A claim that fails means the other scheduler rail (its own
                // mutex) got this schedule first and is emailing this owner now; carrying on to
                // their next due schedule would send them a second nudge from this run.
                $seenUsers[$role->user_id] = true;

                if ($claimed === 0) {
                    continue;
                }

                $budget--;

                try {
                    // Queued, and in the recipient's own language. Sending inline blocks the
                    // scheduled chain (this also runs inside a web request), and Mail::to()
                    // with a bare address renders in the CLI locale.
                    // roleId NULL, deliberately, so this goes out on the PLATFORM mailer.
                    // Passing the schedule id routes SendQueuedEmail through
                    // RoleMailerService::sendForRole(), which sends via the schedule's own SMTP
                    // when it has one - our message, from their domain - meters it as
                    // EMAIL_TICKET against their allowance, and worst, DROPS it silently while
                    // their SMTP is inside its 24h failure window. The claim above is already
                    // written by then, so that nudge would never be sent or retried.
                    // Same rule as SendOnboardingNudges and WindDownReminder.
                    SendQueuedEmail::dispatch(
                        new ActivationNudge($role, $key, $this->ticketsUrlFor($role, $key), $this->eventFor($role, $key)),
                        $role->user->email,
                        null,
                        $role->user->language_code ?? app()->getLocale()
                    );

                    $this->info("Sent {$key} nudge for {$role->name}.");
                    $sent++;
                } catch (\Exception $e) {
                    // The claim STANDS, for the same reason it does in SendOnboardingNudges:
                    // the row is the only record that this nudge was attempted, and deleting it
                    // would let a concurrent runner send the same email again on the next tick.
                    // "Sent at most once" is worth more than retrying one nudge.
                    $this->error("Failed {$key} nudge for {$role->name}: {$e->getMessage()}");
                    Log::error('Failed to send activation nudge', [
                        'role_id' => $role->id,
                        'nudge_key' => $key,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->newLine();
        $this->info($apply ? "Activation nudges: {$sent} sent." : "DRY RUN - {$sent} would be sent. Re-run with --apply.");

        return 0;
    }

    /**
     * Ordered by how much the nudge is worth if it lands, so a run that hits the batch ceiling
     * spends it on the tickets and payment asks rather than on idle reminders.
     */
    private function nudges(): array
    {
        return [
            'no_ticket_type' => fn (int $limit) => $this->dueForNoTicketType($limit),
            'no_ticket_type_free' => fn (int $limit) => $this->dueForNoTicketTypeFree($limit),
            'no_gateway' => fn (int $limit) => $this->dueForNoGateway($limit),
            'paid_blocked' => fn (int $limit) => $this->dueForPaidBlocked($limit),
            'no_orders_soon' => fn (int $limit) => $this->dueForNoOrdersSoon($limit),
            'first_sale' => fn (int $limit) => $this->dueForFirstSale($limit),
            'no_event' => fn (int $limit) => $this->dueForNoEvent($limit),
            'idle_30' => fn (int $limit) => $this->dueForIdle('idle_30', $limit),
            'idle_60' => fn (int $limit) => $this->dueForIdle('idle_60', $limit),
        ];
    }

    /**
     * Every nudge shares this: a live schedule, a real owner who still wants email, no delivery
     * of this key already recorded, and no in-app dismissal of the step that asks the same thing.
     */
    private function base(string $key)
    {
        $query = Role::query()
            ->with('user')
            ->where('is_deleted', false)
            ->whereNotNull('user_id')
            // Demo data is not a customer. Both halves are needed: the shared demo account owns
            // the seeded schedules, and demo-* subdomains are handed out per visitor.
            ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
            ->where('subdomain', 'not like', 'demo-%')
            // is_subscribed is the account-wide email opt-out the unsubscribe link sets.
            ->whereHas('user', fn ($q) => $q->where('is_subscribed', true)
                ->whereNotNull('email')
                ->where('email', '!=', DemoService::DEMO_EMAIL))
            ->whereNotExists(function ($q) use ($key) {
                $q->select(DB::raw(1))
                    ->from('schedule_nudges')
                    ->whereColumn('schedule_nudges.role_id', 'roles.id')
                    ->where('schedule_nudges.nudge_key', $key);
            });

        // Per-OWNER pacing, now that this runs on a timer: one activation email a week per
        // person across all their schedules, and none within two days of their weekly digest,
        // so nobody gets two of our emails at once. first_sale is exempt from both - it is a
        // congratulation with its own 7-day window, and holding it back makes it read late.
        if ($key !== 'first_sale') {
            $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('schedule_nudges')
                ->join('roles as nudged', 'nudged.id', '=', 'schedule_nudges.role_id')
                ->whereColumn('nudged.user_id', 'roles.user_id')
                ->where('schedule_nudges.created_at', '>=', now()->subDays(self::OWNER_COOLDOWN_DAYS)))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                    ->from('owner_digests')
                    ->whereColumn('owner_digests.user_id', 'roles.user_id')
                    ->where('owner_digests.created_at', '>=', now()->subDays(self::DIGEST_QUIET_DAYS)))
                // NULL (never sent one, or sent before the column existed) passes, so this can only
                // hold mail back, never drop an owner.
                ->whereHas('user', fn ($q) => $q->where(fn ($w) => $w->whereNull('onboarding_nudge_sent_at')
                    ->orWhere('onboarding_nudge_sent_at', '<', now()->subDays(self::ONBOARDING_QUIET_DAYS))));
        }

        // An in-app dismissal is an answer. The dashboard panel offers the same steps, and if
        // the person this would go to has already turned one down, do not then email it to them.
        //
        // The two halves are keyed differently and the correlation below is the rule that
        // resolves it: a dismissal is per USER, because several editors share a schedule and
        // one of them saying no does not decide for the others, while a nudge is per schedule
        // and is addressed to roles.user_id ($role->user->email in handle()). So only the
        // RECIPIENT'S own dismissal silences it - a co-admin clearing their own dashboard must
        // not silence mail to an owner who never saw the panel.
        //
        // One-way by design: an already-claimed schedule_nudges row is unaffected by a later
        // dismissal, because that mail is long gone, and a sent email writes no dismissal,
        // because an unread email is not an answer.
        $steps = DismissedNextStep::stepTypesForNudge($key);

        // Split by how far the answer reaches. Most steps are about ONE schedule's own page, so
        // the dismissal has to name that schedule. The gateway is one per account, so turning
        // that ask down on any schedule answers it for all of them - keeping the role_id
        // correlation there would mail an owner about schedule B a step they just declined on
        // schedule A, which is the "not listening" failure this exclusion exists to prevent.
        $perSchedule = array_values(array_diff($steps, DismissedNextStep::ACCOUNT_WIDE_STEP_TYPES));
        $accountWide = array_values(array_intersect($steps, DismissedNextStep::ACCOUNT_WIDE_STEP_TYPES));

        if ($steps) {
            $query->whereNotExists(function ($q) use ($perSchedule, $accountWide) {
                $q->select(DB::raw(1))
                    ->from('dismissed_next_steps')
                    ->whereColumn('dismissed_next_steps.user_id', 'roles.user_id')
                    ->where(function ($w) use ($perSchedule, $accountWide) {
                        if ($perSchedule) {
                            $w->orWhere(fn ($s) => $s->whereIn('dismissed_next_steps.step_type', $perSchedule)
                                ->whereColumn('dismissed_next_steps.role_id', 'roles.id'));
                        }

                        if ($accountWide) {
                            $w->orWhereIn('dismissed_next_steps.step_type', $accountWide);
                        }
                    });
            });
        }

        // "Turn off suggestions" (users.suggestions_off_at) is deliberately NOT read here. It
        // hides the setup guide and the dashboard's next steps, which is a choice about what the
        // app shows. Whether mail is sent is the other switch, "Email updates" (is_subscribed,
        // above), and the unsubscribe link in every one of these. The two were one switch for a
        // day (2026-10-05), and someone who only wanted a quieter dashboard lost the reminders.
        // A step somebody dismissed, and "No tickets needed", are answers and still count.

        if (in_array('next_step_tickets', $steps, true)) {
            // "No tickets needed", answered in the setup guide, is an answer here too
            // (SetupGuide::declinedTicketsFor() is the same question in PHP).
            //
            // NOT EXISTS over three POSITIVE conditions, never a negated test inside
            // whereHas('user'): for an owner with no guide the column is NULL, and for one who
            // answered nothing there is no `skipped`, and NOT over either is NULL - which drops
            // exactly the owners this mail is for (the trap dueForNoTicketTypeFree() describes).
            // The candidate is a quoted JSON string; unquoted, MySQL rejects it and the run dies.
            $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('users')
                ->whereColumn('users.id', 'roles.user_id')
                ->whereRaw('JSON_EXTRACT(users.setup_guide, \'$.role_id\') = roles.id')
                ->whereRaw('JSON_CONTAINS(users.setup_guide, \'"tickets"\', \'$.skipped\')'));
        }

        return $query->orderBy('id');
    }

    /**
     * Where a ticket nudge's button goes: the Tickets section of the next upcoming public event
     * this schedule CREATED, or null for the schedule admin page.
     *
     * Created, not merely owned. ownedEvents() also counts an event a venue accepted from another
     * schedule, and that is right for deciding WHO to nudge, but the event's Tickets section follows
     * its ticketingRole() - the creator's plan and the creator's trial button - so a Pro venue would
     * land on a free talent's paywall, and the no_ticket_type_free "try it free for 7 days" mail on
     * a page with no trial button. Those fall back to the admin page.
     *
     * A plain query, not ownedEvents(): that reads roles.type, which only exists inside a whereHas
     * on roles, and $role->events() joins event_role alone.
     */
    private function ticketsUrlFor(Role $role, string $key): ?string
    {
        if (! in_array($key, ['no_ticket_type', 'no_ticket_type_free'], true)) {
            return null;
        }

        // The same day-old, not-cancelled event the trigger is about, so the button lands on the
        // event the email means rather than one added an hour ago or called off.
        $event = $this->publicEvents($role->events()->where('events.creator_role_id', $role->id))
            ->where('events.is_cancelled', false)
            ->where('events.created_at', '<=', now()->subHours(self::WINDOWS[$key]['min_hours']))
            ->hasUpcomingOccurrence()
            // One with no way in before one that takes registrations.
            ->orderBy('events.rsvp_enabled')->orderBy('events.starts_at')
            ->first(['events.id']);

        if (! $event) {
            return null;
        }

        return app_url(route('event.edit', [
            'subdomain' => $role->subdomain,
            'hash' => UrlUtils::encodeId($event->id),
        ], false).'#section-tickets');
    }

    /**
     * The paid event a selling nudge is about, as plain values for the email to name: its name,
     * its own link (on the schedule's custom domain where it has one) and when it starts. Values,
     * not the Event, for the reason ticketsUrlFor() gives. Null when the key names no event.
     *
     * @return array{name: string, url: string, starts_at: string, timezone: string}|null
     */
    private function eventFor(Role $role, string $key): ?array
    {
        if (! in_array($key, ['paid_blocked', 'no_orders_soon'], true)) {
            return null;
        }

        $event = $this->sellingEvents($role->events()->where('events.creator_role_id', $role->id), $key)
            ->orderBy('events.starts_at')
            ->first(['events.*']);

        if (! $event) {
            return null;
        }

        return [
            'name' => (string) $event->name,
            'url' => (string) $event->getGuestUrl($role->subdomain, null, true),
            'starts_at' => (string) $event->getRawOriginal('starts_at'),
            'timezone' => (string) ($role->timezone ?: config('app.timezone')),
        ];
    }

    /**
     * The events a selling nudge is about: public, on sale, not called off, a date still to come,
     * and a priced ticket that has existed for a day. Each key adds its own condition. The caller
     * scopes them to the schedule's own events (creator_role_id), because a paid ticket belongs to
     * the schedule that made the event (EventSelling::ticketingRole()).
     */
    private function sellingEvents($query, string $key)
    {
        $query = $this->publicEvents($query)
            ->where('events.is_cancelled', false)
            ->where('events.tickets_enabled', true)
            ->whereNull('events.appointment_type_id')
            ->hasUpcomingOccurrence()
            ->whereHas('tickets', fn ($t) => $t->where('tickets.is_deleted', false)
                ->where('tickets.is_addon', false)
                ->where('tickets.price', '>', 0)
                ->where('tickets.created_at', '<=', now()->subHours(24)));

        if ($key === 'paid_blocked') {
            // A grandfathered event can still sell on a free plan, so it is not blocked.
            return $query->whereNull('events.tickets_grandfathered_at');
        }

        // no_orders_soon: one-off events only. A series' starts_at is its first night, weeks back,
        // and "your event is in N days with no orders" cannot be said of it from one column.
        $w = self::WINDOWS['no_orders_soon'];

        return $query->whereNull('events.days_of_week')
            ->where('events.starts_at', '>', now())
            ->where('events.starts_at', '<=', now()->addDays($w['within_days']))
            ->where('events.created_at', '<=', now()->subDays($w['min_days']))
            // Not one order of any kind: a cash order waiting to be paid is somebody coming.
            ->whereDoesntHave('sales', fn ($s) => $s->where('sales.is_deleted', false));
    }

    /** Events on this schedule that the public can actually see. */
    private function publicEvents($query)
    {
        return $query->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false);
    }

    /**
     * Events this schedule is actually responsible for, mirroring Event::scopeManagedThrough().
     *
     * The `events` relation is a plain pivot, so without this a schedule is nudged about events
     * it does not own. Two cases, both real:
     *
     * 1. A DECLINE does not detach. EventListingController::decline() and ::uncurate() leave the row at
     *    is_accepted = false, so a venue that turned an event down would be told to put tickets
     *    on it.
     * 2. A CURATOR that merely lists someone else's event would be told to price it - and since
     *    the editor's Tickets panel follows canViewEventData(), which has a curator exception,
     *    the email would link to a page where they cannot act.
     *
     * The accepted branch is NOT narrowed to events the schedule created. A venue that accepted
     * a talent's event can manage its tickets and is exactly who this is for; scoping on
     * creator_role_id alone would silently stop nudging the main persona.
     */
    private function ownedEvents($query)
    {
        return $query->where(function ($q) {
            // My own schedule's event: mine whatever the pivot says.
            $q->whereColumn('event_role.role_id', 'events.creator_role_id')
                // Somebody else's: only once this schedule accepted it, and never for a curator,
                // which owns only what it created.
                ->orWhere(fn ($w) => $w->where('event_role.is_accepted', true)
                    ->where('roles.type', '!=', 'curator')
                    ->tap(fn ($given) => LinkRights::constrain($given)));
        });
    }

    /**
     * Events that appear on this schedule's page, which is a different question from
     * ownedEvents(): is_accepted is the gate the guest page reads, for every schedule type.
     *
     * The two only differ for a curator. A curator does not own what it lists, so it is never
     * asked to price it, but those listed events are its page. Asking ownedEvents() whether a
     * curator has anything coming up told one whose calendar was full of events that it listed
     * from other schedules that its page was empty. Those keep the other schedule's
     * creator_role_id: events pulled from a source, auto-curated through default_curator_ids or
     * curated by hand, and submissions to a require_account curator, which save onto the
     * submitter's own talent schedule. An anonymous submission is the curator's own.
     *
     * The creator branch is kept so a schedule's own event counts whatever its pivot says, as in
     * ownedEvents(). A declined or uncurated row (is_accepted false, someone else's event) is not
     * on the page and does not count.
     */
    private function listedEvents($query)
    {
        return $query->where(fn ($q) => $q->whereColumn('event_role.role_id', 'events.creator_role_id')
            ->orWhere('event_role.is_accepted', true));
    }

    /** A schedule created recently that still has nothing on its page. */
    private function dueForNoEvent(int $limit)
    {
        $w = self::WINDOWS['no_event'];

        return $this->base('no_event')
            ->where('created_at', '<=', now()->subHours($w['min_hours']))
            ->where('created_at', '>=', now()->subDays($w['max_days']))
            ->whereDoesntHave('events')
            ->limit($limit)->get();
    }

    /**
     * The one that matters most: a page with something upcoming on it and no way to buy.
     *
     * Scoped to an UPCOMING public event, so it reaches someone with a date still to sell
     * rather than someone whose season ended. Plan-gated since paid selling went back to
     * Pro/Enterprise: mailing a free schedule "you can sell from this page" is an unsolicited
     * upsell, not activation, because the thing the mail asks them to set up will not sell.
     */
    private function dueForNoTicketType(int $limit)
    {
        return $this->base('no_ticket_type')
            ->whereCanSellPaidTickets()
            ->whereHas('events', fn ($q) => $this->ownedEvents($this->publicEvents($q))
                ->hasUpcomingOccurrence()
                ->where('events.created_at', '<=', now()->subHours(self::WINDOWS['no_ticket_type']['min_hours']))
                // The dashboard's rule (NextSteps::offerTickets()): free entry on everything coming
                // up is an answer, unless people asked to be told when tickets go on sale.
                ->where(fn ($open) => $open->where('events.rsvp_enabled', false)
                    ->orWhereExists(fn ($waiting) => $waiting->from('event_interests')
                        ->whereColumn('event_interests.event_id', 'events.id')
                        ->whereNotNull('event_interests.confirmed_at'))))
            // Any ticket type on any event this schedule owns counts as "they know how".
            ->whereDoesntHave('events', fn ($q) => $this->ownedEvents($q)
                ->whereHas('tickets', fn ($t) => $t->where('tickets.is_deleted', false)))
            ->whereDoesntHave('events', fn ($q) => $this->sellsElsewhere($this->ownedEvents($q)))
            ->limit($limit)->get();
    }

    /**
     * The same moment on a schedule that cannot sell a priced ticket: something upcoming on the
     * page and no way to sign up for it. That is where the ticket cliff is, and no_ticket_type
     * cannot reach it. The ask is different, so the key and the copy are too: free registration
     * and $0 tickets, which every plan has without limit, with the selling trial as the way to
     * charge.
     *
     * The plan test is a NOT IN over the can-sell set, never whereNot(wherePro()): that scope
     * compares plan_expires, which is NULL on most free schedules, and NOT over a NULL comparison
     * drops the row - the free schedules this exists for.
     */
    private function dueForNoTicketTypeFree(int $limit)
    {
        return $this->base('no_ticket_type_free')
            ->whereNotIn('roles.id', Role::query()->whereCanSellPaidTickets()->select('roles.id'))
            ->whereHas('events', fn ($q) => $this->ownedEvents($this->publicEvents($q))
                ->hasUpcomingOccurrence()
                ->where('events.created_at', '<=', now()->subHours(self::WINDOWS['no_ticket_type_free']['min_hours'])))
            ->whereDoesntHave('events', fn ($q) => $this->ownedEvents($q)
                ->whereHas('tickets', fn ($t) => $t->where('tickets.is_deleted', false)))
            // Registration is the free way to sign up, so a schedule taking it has done this.
            ->whereDoesntHave('events', fn ($q) => $this->ownedEvents($q)->where('events.rsvp_enabled', true))
            ->whereDoesntHave('events', fn ($q) => $this->sellsElsewhere($this->ownedEvents($q)))
            ->limit($limit)->get();
    }

    /**
     * Events that send people to another site for tickets ("Tickets elsewhere", registration_url).
     * A schedule with one already has its way to sign up: the two ticket nudges told a theatre that
     * sells on its own website that its page had "no way to sign up", and it wrote back asking what
     * it was meant to do.
     */
    private function sellsElsewhere($query)
    {
        return $query->whereNotNull('events.registration_url')->where('events.registration_url', '!=', '');
    }

    /**
     * Paid tickets set up, but nothing connected to take the money with.
     *
     * The "connected" test is payment_gateways()->connectedFor(), whose docblock says it is what
     * the event form keys this same nudge off. It is a PHP-side check, so the SQL only
     * pre-filters to schedules with a paid ticket type and the collection is filtered after -
     * that candidate set is under a hundred schedules on this install.
     *
     * Testing the credential columns by hand got it wrong in BOTH directions. It missed
     * users.payment_url, so an organizer taking money through a payment link was told to connect
     * something; and it read stripe_account_id, which is written when Connect onboarding STARTS,
     * where canAcceptStripePayments() reads stripe_completed_at, written only once Stripe
     * confirms charges_enabled - so someone who abandoned onboarding halfway could not take money
     * and was skipped by the very nudge meant for them.
     */
    private function dueForNoGateway(int $limit)
    {
        // A priced row on a public event with a date still to come. Without the date this reached
        // every Pro schedule that EVER priced a ticket: on 2026-09-28 that was 67 schedules, 59 of
        // them with no event in 90 days and 61 of them admin comps - a mailshot about payments to
        // dormant accounts.
        $sellingEvent = fn ($q) => $this->ownedEvents($this->publicEvents($q))
            ->where('events.is_cancelled', false)
            ->hasUpcomingOccurrence()
            ->whereHas('tickets', fn ($t) => $t->where('tickets.is_deleted', false)
                ->where('tickets.price', '>', 0)
                ->where('tickets.created_at', '<=', now()->subHours(self::WINDOWS['no_gateway']['min_hours'])));

        return $this->base('no_gateway')
            // Only where that event can actually take money. Same reasoning as
            // dueForNoTicketType(): urging a free schedule to connect a gateway it cannot take
            // money through is an upsell wearing an activation email's clothes. The plan can
            // allow it, or the SAME event can be grandfathered - any old stamp on some other
            // event is not enough, or a free schedule with a 2025 grandfathered event is told to
            // connect payments for a new event that cannot sell.
            ->where(fn ($q) => $q
                ->where(fn ($plan) => $plan->whereCanSellPaidTickets()->whereHas('events', $sellingEvent))
                ->orWhereHas('events', fn ($e) => $sellingEvent($e)
                    ->whereColumn('events.creator_role_id', 'roles.id')
                    ->whereNotNull('events.tickets_grandfathered_at')))
            ->limit($limit)->get()
            ->filter(fn (Role $role) => empty(payment_gateways()->connectedFor($role->user)))
            ->values();
    }

    /**
     * A free schedule with paid tickets on an upcoming event that its plan cannot sell, so the
     * page shows them and nobody can buy one. The 2026-10-31 growth read found three, one of them
     * just after its selling trial ended. no_ticket_type_free cannot reach them (they HAVE a
     * ticket type) and no_gateway skips them (the plan cannot sell, so a gateway would not help).
     *
     * The plan test is the NOT IN that dueForNoTicketTypeFree() explains.
     */
    private function dueForPaidBlocked(int $limit)
    {
        return $this->base('paid_blocked')
            ->whereNotIn('roles.id', Role::query()->whereCanSellPaidTickets()->select('roles.id'))
            ->whereHas('events', fn ($q) => $this->sellingEvents($q, 'paid_blocked')
                ->whereColumn('events.creator_role_id', 'roles.id'))
            ->limit($limit)->get();
    }

    /**
     * Paid tickets on sale, a way to get paid connected, the date close, and not one order. The
     * sellers who sell share their own link; this says so about the event in question, with the
     * link in the email. A schedule with no gateway is no_gateway's, which comes first.
     *
     * The plan half is no_gateway's: the plan sells, or the same event is grandfathered.
     */
    private function dueForNoOrdersSoon(int $limit)
    {
        $event = fn ($q) => $this->sellingEvents($q, 'no_orders_soon')
            ->whereColumn('events.creator_role_id', 'roles.id');

        return $this->base('no_orders_soon')
            ->where(fn ($q) => $q
                ->where(fn ($plan) => $plan->whereCanSellPaidTickets()->whereHas('events', $event))
                ->orWhereHas('events', fn ($e) => $event($e)->whereNotNull('events.tickets_grandfathered_at')))
            ->limit($limit)->get()
            ->filter(fn (Role $role) => ! empty(payment_gateways()->connectedFor($role->user)))
            ->values();
    }

    /**
     * The FIRST money in, recently enough that saying so still makes sense.
     *
     * Both halves are load-bearing. "A paid sale in the last 7 days" alone is not "first": the
     * once-per-(role, key) claim only makes it read that way for a schedule that had never sold
     * when this shipped. On the first run every established seller qualifies, and the four
     * schedules carrying 89% of all ticket volume - 328, 127, 85 and 36 lifetime sales - would
     * each be congratulated on their first.
     *
     * So the second clause requires that no qualifying sale exists OUTSIDE the window. It repeats
     * every filter from the first, or an old RSVP row would disqualify a genuine first sale, and
     * it counts a null paid_at as old: SaleObserver::saving() stamps it so nulls are legacy only, but
     * `paid_at < $cut` is false for null and an undated old sale would otherwise slip through.
     */
    private function dueForFirstSale(int $limit)
    {
        $cutoff = now()->subDays(self::WINDOWS['first_sale']['max_days']);

        $paidSale = fn ($q) => $q->where('sales.status', 'paid')
            ->where('sales.is_deleted', false)
            ->whereNotIn('sales.payment_method', ['rsvp', 'import']);

        return $this->base('first_sale')
            ->whereHas('events', fn ($q) => $this->ownedEvents($q)
                ->whereHas('sales', fn ($s) => $paidSale($s)->where('sales.paid_at', '>=', $cutoff)))
            ->whereDoesntHave('events', fn ($q) => $this->ownedEvents($q)
                ->whereHas('sales', fn ($s) => $paidSale($s)
                    ->where(fn ($w) => $w->whereNull('sales.paid_at')
                        ->orWhere('sales.paid_at', '<', $cutoff))))
            ->limit($limit)->get();
    }

    /**
     * Published before, nothing upcoming, and the last thing on the page fell inside this
     * window. The window is what keeps idle_60 from re-sending to everyone idle_30 reached,
     * and keeps the first run from mailing every dormant schedule in the database.
     */
    private function dueForIdle(string $key, int $limit)
    {
        $w = self::WINDOWS[$key];

        return $this->base($key)
            ->whereHas('events', fn ($q) => $this->ownedEvents($this->publicEvents($q))
                ->whereBetween('events.starts_at', [now()->subDays($w['max_days']), now()->subDays($w['min_days'])]))
            // Anything upcoming at all means the page is working, draft included - someone
            // mid-edit is not idle.
            // Recurring-aware (Event::scopeHasUpcomingOccurrence): a running series' starts_at is
            // its anchor, weeks in the past, and a bare starts_at test mailed a schedule in the
            // middle of a weekly run "nothing coming up".
            // listedEvents(), not ownedEvents(): the email says the PAGE is empty, and a curator's
            // page is the events it lists. The trigger half above stays on ownedEvents(), so this
            // only stops false alarms and does not start mailing curators that never created one.
            ->whereDoesntHave('events', fn ($q) => $this->listedEvents($q)
                ->hasUpcomingOccurrence())
            ->limit($limit)->get();
    }
}
