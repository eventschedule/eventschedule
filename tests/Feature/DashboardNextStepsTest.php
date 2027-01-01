<?php

namespace Tests\Feature;

use App\Models\DismissedNextStep;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The in-app half of the activation nudges.
 *
 * The email half is bounded at both ends so a first run cannot mailshot the whole base, which
 * leaves every schedule that stalled before those windows reachable only here - and that is
 * most of them: 12 of the 401 schedules created up to 2026-02 have had any event in the last
 * 90 days.
 *
 * The other property under test is separation. PendingActions::items() is a reactive queue and
 * its own comment says a to-do list is for things that need doing; a suggestion leaking into it
 * would make the queue impossible to trust.
 */
class DashboardNextStepsTest extends TestCase
{
    use CreatesScheduleData {
        createRole as createRoleWithoutAccounts;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    /**
     * Every schedule here has an Instagram unless the test says otherwise, so the social accounts
     * row (the last of them) is not what answers a test about the others. The social tests below
     * pass 'social_links' => null.
     */
    protected function createRole(User $user, string $type = 'venue', array $attrs = []): Role
    {
        return $this->createRoleWithoutAccounts($user, $type, $attrs + [
            'social_links' => json_encode([['url' => 'https://www.instagram.com/fixture']]),
        ]);
    }

    private function nextSteps($user): array
    {
        $response = $this->actingAs($user)->get(route('home'));
        $response->assertOk();

        return $response->viewData('nextStepItems')->all();
    }

    private function types($user): array
    {
        return array_column($this->nextSteps($user), 'type');
    }

    private function dismiss($user, Role $role, string $type)
    {
        return $this->actingAs($user)->post(route('home.next_steps_dismiss'), [
            'schedule' => UrlUtils::encodeId($role->id),
            'type' => $type,
        ]);
    }

    private function dismissAll($user)
    {
        return $this->actingAs($user)->post(route('home.next_steps_dismiss_all'));
    }

    /** The step that matters most: a date on the page and no way to buy. */
    public function test_a_published_schedule_with_no_ticket_type_is_told_to_add_one(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_tickets'], $this->types($user));
    }

    public function test_a_schedule_with_a_ticket_type_is_not_told_to_add_one(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 10]);

        $this->assertNotContains('next_step_tickets', $this->types($user));
    }

    /** A draft is not on anyone's page, so it is not a reason to sell. */
    public function test_a_draft_event_does_not_ask_for_tickets(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, [
            'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'is_draft' => true,
        ]);

        // Not "add your next date" either: the page is empty because the date that exists is
        // unpublished, and the ask is to publish it.
        $this->assertSame(['next_step_publish_event'], $this->types($user), 'a draft is not a reason to sell');
    }

    /** The publish step opens the draft it is about, not the add-event form. */
    public function test_an_upcoming_draft_is_asked_to_be_published(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $later = $this->createEvent($role, [
            'starts_at' => now()->addDays(20)->format('Y-m-d H:i:s'),
            'is_draft' => true,
        ]);
        $sooner = $this->createEvent($role, [
            'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'is_draft' => true,
        ]);

        $steps = $this->nextSteps($user);

        $this->assertSame(['next_step_publish_event'], array_column($steps, 'type'));
        $this->assertSame(__('messages.next_step_publish_event'), $steps[0]['title']);
        $this->assertSame(route('event.edit', [
            'subdomain' => $role->subdomain,
            'hash' => UrlUtils::encodeId($sooner->id),
        ]), $steps[0]['url'], 'the soonest draft, since that is the one about to be missed');
    }

    /** A past draft is history, not something to publish: the schedule is asked for a new date. */
    public function test_a_past_draft_is_not_asked_to_be_published(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, [
            'starts_at' => now()->subDays(5)->format('Y-m-d H:i:s'),
            'is_draft' => true,
        ]);

        $this->assertSame(['next_step_next_event'], $this->types($user));
    }

    /** Internal events are meant to stay off the page, so there is nothing to publish. */
    public function test_an_internal_event_is_not_asked_to_be_published(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, [
            'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'is_draft' => true,
            'is_internal' => true,
        ]);

        $this->assertNotContains('next_step_publish_event', $this->types($user));
    }

    /**
     * Turning the publish step down keeps the schedule's slot: it must not fall through to
     * "add your next date" on the same row, which reads as the button not working.
     */
    public function test_dismissing_the_publish_step_keeps_the_slot(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, [
            'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'is_draft' => true,
        ]);

        $this->dismiss($user, $role, 'next_step_publish_event')->assertRedirect();

        $this->assertSame([], $this->types($user));
        $this->assertDatabaseHas('dismissed_next_steps', [
            'user_id' => $user->id,
            'role_id' => $role->id,
            'step_type' => 'next_step_publish_event',
        ]);
    }

    public function test_paid_tickets_without_a_gateway_ask_for_one(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $role = $this->createRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $this->assertSame(['next_step_payments'], $this->types($user->fresh()));
    }

    /**
     * A free schedule's priced rows cannot sell, and the to-do list already says so. Telling it
     * to connect a gateway as well was two contradictory messages on one dashboard.
     */
    public function test_a_free_schedule_is_not_told_to_connect_payments_it_cannot_take(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $role = $this->createFreeRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $this->assertNotContains('next_step_payments', $this->types($user->fresh()));
    }

    /** A grandfathered event still sells on a free schedule, so it still needs a gateway. */
    public function test_a_grandfathered_free_seller_is_asked_for_payments(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $role = $this->createFreeRole($user->fresh());
        $event = $this->createEvent($role, [
            'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'creator_role_id' => $role->id,
        ]);
        $event->forceFill(['tickets_grandfathered_at' => now()])->save();
        $this->createTicket($event, ['price' => 25]);

        $this->assertSame(['next_step_payments'], $this->types($user->fresh()));
    }

    /** An OLD grandfathered event does not make a new priced event on a free schedule sellable. */
    public function test_an_old_grandfathered_event_does_not_ask_for_payments(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $role = $this->createFreeRole($user->fresh());
        $old = $this->createEvent($role, ['starts_at' => now()->subDays(300)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        $old->forceFill(['tickets_grandfathered_at' => now()->subYear()])->save();
        $this->createTicket($old, ['price' => 25]);
        $new = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        $this->createTicket($new, ['price' => 25]);

        $this->assertNotContains('next_step_payments', $this->types($user->fresh()));
    }

    /** "So people can buy" is not true on Free; registration is what that schedule can offer. */
    public function test_a_free_schedule_is_asked_for_registration_not_a_sale(): void
    {
        $user = $this->createOwner();
        $role = $this->createFreeRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $steps = $this->nextSteps($user);

        $this->assertSame(['next_step_tickets'], array_column($steps, 'type'));
        $this->assertSame(__('messages.next_step_add_registration'), $steps[0]['title']);
    }

    /** stripe_completed_at, not stripe_account_id - see canAcceptStripePayments(). */
    public function test_a_connected_gateway_clears_the_payment_step(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => 'acct_123', 'stripe_completed_at' => now()])->save();
        $role = $this->createRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $this->assertSame([], $this->types($user->fresh()));
    }

    /** A half-finished Stripe onboarding cannot take money, so the step must stand. */
    public function test_an_unfinished_stripe_onboarding_still_asks_for_payments(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => 'acct_123', 'stripe_completed_at' => null])->save();
        $role = $this->createRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $this->assertSame(['next_step_payments'], $this->types($user->fresh()));
    }

    /** A payment link is a gateway. */
    public function test_a_payment_link_clears_the_payment_step(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['payment_url' => 'https://paypal.me/someone'])->save();
        $role = $this->createRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $this->assertSame([], $this->types($user->fresh()));
    }

    /** A paid ADD-ON is not a ticket type, and the email half never counted it as one. */
    public function test_a_paid_addon_is_not_a_ticket_type(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25, 'is_addon' => true]);

        $this->assertSame(['next_step_tickets'], $this->types($user));
    }

    /**
     * A curator that only lists someone else's event is offered nothing for it.
     *
     * Not tickets, because it cannot price an event it does not own. And not "add an event"
     * either: the listed event IS on its page, and this test used to assert that step, which is
     * how a curator with a full calendar was told its page had no upcoming dates.
     */
    public function test_a_curator_listing_someone_elses_event_is_offered_nothing(): void
    {
        $curatorUser = $this->curatorListingAnEvent(true);

        $this->assertSame([], $this->types($curatorUser));
    }

    /** An uncurated row is off the curator's page, so it is still asked for an event of its own. */
    public function test_a_curator_whose_listed_event_was_uncurated_is_asked_for_one(): void
    {
        $curatorUser = $this->curatorListingAnEvent(false);

        $this->assertSame(['next_step_first_event'], $this->types($curatorUser));
    }

    /**
     * Once everything it listed has passed, a curator's page went quiet rather than never started,
     * so it gets the "next date" ask. Reading only what it created called that its first.
     */
    public function test_a_curator_whose_listed_events_have_passed_is_asked_for_the_next_one(): void
    {
        $curatorUser = $this->curatorListingAnEvent(true, -10);

        $this->assertSame(['next_step_next_event'], $this->types($curatorUser));
    }

    private function curatorListingAnEvent(bool $accepted, int $inDays = 10): User
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($venue, [
            'starts_at' => now()->addDays($inDays)->format('Y-m-d H:i:s'),
            'creator_role_id' => $venue->id,
        ]);

        $curatorUser = $this->createOwner();
        $curator = $this->createRole($curatorUser, 'curator');
        $event->roles()->attach($curator->id, ['is_accepted' => $accepted]);

        return $curatorUser;
    }

    /** But a venue that accepted a talent's event can price it, so it is asked to. */
    public function test_a_venue_that_accepted_someone_elses_event_is_asked_for_tickets(): void
    {
        $talent = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($talent, [
            'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'creator_role_id' => $talent->id,
        ]);

        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue');
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->assertSame(['next_step_tickets'], $this->types($venueOwner));
    }

    public function test_an_empty_schedule_is_asked_for_its_first_event(): void
    {
        $user = $this->createOwner();
        $this->createRole($user);

        $steps = $this->nextSteps($user);

        $this->assertSame(['next_step_first_event'], array_column($steps, 'type'));
        $this->assertSame(__('messages.next_step_add_first_event'), $steps[0]['title']);
    }

    /**
     * A schedule that HAS published before gets different copy: "your next date", not "your
     * first event". Reaching a dormant schedule is the whole reason this panel exists.
     */
    public function test_a_schedule_whose_dates_have_all_passed_is_asked_for_the_next_one(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->subDays(200)->format('Y-m-d H:i:s')]);

        $steps = $this->nextSteps($user);

        $this->assertSame(['next_step_next_event'], array_column($steps, 'type'));
        $this->assertSame(__('messages.next_step_add_next_event'), $steps[0]['title']);
    }

    /**
     * A series' starts_at is its ANCHOR, in the past by design, so a bare starts_at test told a
     * schedule in the middle of a weekly run to "add your next date". Anchored 200 days back,
     * running, with no ticket type: the ask is tickets, the one a working page needs.
     */
    public function test_a_running_weekly_series_is_not_asked_for_its_next_date(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createRecurringEvent($role, ['starts_at' => now()->subDays(200)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_tickets'], $this->types($user));
    }

    /** And the other way: a series whose end date has passed is not running, however it recurs. */
    public function test_a_series_that_has_ended_is_asked_for_the_next_date(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createRecurringEvent($role, [
            'starts_at' => now()->subDays(200)->format('Y-m-d H:i:s'),
            'recurring_end_type' => 'on_date',
            'recurring_end_value' => now()->subDays(20)->format('Y-m-d'),
        ]);

        $this->assertSame(['next_step_next_event'], $this->types($user));
    }

    /**
     * One step per schedule. A list of chores reads as a chore, not a suggestion.
     *
     * Built on the ONE pair of branches that can both match: a schedule with a paid ticket
     * type on a past event and nothing upcoming wants a gateway AND a new date. The other
     * pairs are mutually exclusive by construction, so a test built on them proves nothing.
     */
    public function test_at_most_one_step_per_schedule(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $role = $this->createRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $steps = $this->nextSteps($user->fresh());

        $this->assertCount(1, $steps, 'it wants a gateway and a date; it may only ask for one');
        $this->assertSame('next_step_payments', $steps[0]['type'], 'and it asks for the more valuable one');
    }

    /** Suggestions must never leak into the reactive to-do queue. */
    public function test_next_steps_stay_out_of_the_needs_attention_queue(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $response = $this->actingAs($user)->get(route('home'));

        $this->assertNotEmpty($response->viewData('nextStepItems'));
        $this->assertEmpty(
            $response->viewData('pendingActionItems'),
            'a suggestion in the to-do queue makes the queue impossible to trust'
        );
    }

    /**
     * A brand-new account never reaches this panel at all.
     *
     * HomeController::home() redirects an account with no schedules to /getting-started, and
     * the onboarding nudge emails cover that stretch. This panel starts where they stop.
     */
    public function test_an_account_with_no_schedules_is_sent_to_getting_started(): void
    {
        $user = $this->createOwner();

        $this->actingAs($user)->get(route('home'))
            ->assertRedirectContains('/getting-started');
    }

    /**
     * A viewer cannot act on any of these, so offering them is noise.
     *
     * Guaranteed upstream: the dashboard passes $user->editor(), which is owner and admin
     * only. Asserted here as behaviour, because that is the contract the panel depends on.
     */
    public function test_a_viewer_is_offered_nothing(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->assertSame([], $this->types($viewer));
    }

    /** And the panel actually renders, under its own heading. */
    public function test_the_panel_renders_with_its_own_heading(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee(__('messages.next_steps'))
            ->assertSee(__('messages.next_step_add_ticket_type'));
    }

    //
    // Dismissal. A suggestion nobody wants must be answerable, and the answer is remembered
    // per (user, schedule, step) rather than as a flag on the account - this is the surface
    // that reaches everyone the email windows exclude.
    //

    public function test_dismissing_a_step_removes_it_from_the_panel(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_tickets'], $this->types($user));

        $this->dismiss($user, $role, 'next_step_tickets')->assertRedirect();

        $this->assertSame([], $this->types($user));
        $this->assertDatabaseHas('dismissed_next_steps', [
            'user_id' => $user->id,
            'role_id' => $role->id,
            'step_type' => 'next_step_tickets',
        ]);
    }

    /** No expiry window: "not interested" does not become interested again in three months. */
    public function test_a_dismissal_is_permanent(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);

        $this->dismiss($user, $role, 'next_step_first_event');
        $this->assertSame([], $this->types($user));

        $this->travel(400)->days();

        $this->assertSame([], $this->types($user), 'a dismissal must not age out');
    }

    /** Per schedule, not per account. Turning one venue down says nothing about the other. */
    public function test_a_dismissal_is_scoped_to_the_schedule(): void
    {
        $user = $this->createOwner();
        $quiet = $this->createRole($user, 'venue', ['name' => 'Quiet Room']);
        $other = $this->createRole($user, 'venue', ['name' => 'Corner Pub']);
        $this->createEvent($quiet, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createEvent($other, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->dismiss($user, $quiet, 'next_step_tickets');

        $steps = $this->nextSteps($user);

        $this->assertCount(1, $steps);
        $this->assertSame('Corner Pub', $steps[0]['subtitle']);
    }

    /**
     * Per step, not per schedule. Someone who will never sell tickets here still wants to know
     * when the page has no dates left on it, which is the whole dormant-schedule case.
     */
    public function test_a_dismissal_is_scoped_to_the_step_type(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->dismiss($user, $role, 'next_step_tickets');
        $this->assertSame([], $this->types($user));

        // The date passes and the page is now empty. A different ask, so it is still made.
        $event->forceFill(['starts_at' => now()->subDays(5)->format('Y-m-d H:i:s')])->save();

        $this->assertSame(['next_step_next_event'], $this->types($user));
    }

    /** Several editors share a schedule, and one of them saying no does not decide for another. */
    public function test_one_editors_dismissal_does_not_hide_the_row_for_another(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->dismiss($admin, $role, 'next_step_tickets');

        $this->assertSame([], $this->types($admin));
        $this->assertSame(['next_step_tickets'], $this->types($owner));
    }

    /**
     * A dismissed schedule keeps its slot for the pass rather than falling through.
     *
     * Built on the one pair of branches that can both match - a paid ticket type on a past
     * event with no gateway wants a gateway AND a new date - so a test built on any other pair
     * proves nothing. Without the continue, dismissing the payment step would swap in "add your
     * next date" on the same row, which reads as the button not working.
     */
    public function test_a_dismissed_schedule_is_not_offered_a_different_step_instead(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $role = $this->createRole($user->fresh());
        $event = $this->createEvent($role, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 25]);

        $this->assertSame(['next_step_payments'], $this->types($user->fresh()));

        $this->dismiss($user->fresh(), $role, 'next_step_payments');

        $this->assertSame([], $this->types($user->fresh()), 'it must not swap in the next-best ask');
    }

    public function test_dismiss_all_clears_every_listed_step(): void
    {
        $user = $this->createOwner();
        $withDate = $this->createRole($user);
        $this->createEvent($withDate, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createRole($user);
        $this->createRole($user);

        $this->assertCount(3, $this->nextSteps($user));

        $this->dismissAll($user)->assertRedirect();

        $this->assertSame([], $this->types($user));
        // The three rows and no social one: these schedules have an Instagram, so none was
        // waiting behind the tickets row.
        $this->assertSame(3, DB::table('dismissed_next_steps')->where('user_id', $user->id)->count());
    }

    /**
     * The panel renders at most $limit rows and folds the rest into a "show more" details, so a
     * form built from what is on screen would leave everything past the eighth schedule behind.
     * The action recomputes server-side instead.
     */
    public function test_dismiss_all_also_clears_the_rows_behind_show_more(): void
    {
        $user = $this->createOwner();
        for ($i = 0; $i < 10; $i++) {
            $this->createRole($user);
        }

        $this->assertCount(10, $this->nextSteps($user), 'more than the panel renders');

        $this->dismissAll($user);

        $this->assertSame([], $this->types($user));
        $this->assertSame(10, DB::table('dismissed_next_steps')->where('user_id', $user->id)->count());
    }

    /** Per item, so it clears what is on the panel today without silencing tomorrow. */
    public function test_a_schedule_created_after_dismiss_all_still_gets_a_suggestion(): void
    {
        $user = $this->createOwner();
        $this->createRole($user);

        $this->dismissAll($user);
        $this->assertSame([], $this->types($user));

        $this->createRole($user, 'venue', ['name' => 'Brand New']);

        $steps = $this->nextSteps($user);

        $this->assertSame(['next_step_first_event'], array_column($steps, 'type'));
        $this->assertSame('Brand New', $steps[0]['subtitle']);
    }

    public function test_a_user_cannot_dismiss_for_a_schedule_they_do_not_edit(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        // An outsider with a schedule of their own, so the dashboard does not bounce them to
        // /getting-started and the request genuinely reaches the controller.
        $outsider = $this->createOwner();
        $this->createRole($outsider);

        $this->dismiss($outsider, $role, 'next_step_tickets')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('dismissed_next_steps', 0);
        $this->assertSame(['next_step_tickets'], $this->types($owner));
    }

    /** A viewer can act on none of these steps and never sees a row, so it cannot answer one. */
    public function test_a_viewer_cannot_dismiss(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->dismiss($viewer, $role, 'next_step_tickets')->assertSessionHas('error');

        $this->assertDatabaseCount('dismissed_next_steps', 0);
        $this->assertSame(['next_step_tickets'], $this->types($owner));
    }

    /**
     * The discriminator column is a free-text string, so the only thing keeping a junk value out
     * is the validation rule. One that later collided with a real step would silently suppress
     * both a panel row and an email.
     */
    public function test_an_unknown_step_type_is_rejected(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);

        $this->dismiss($user, $role, 'requests')->assertSessionHasErrors('type');

        $this->assertDatabaseCount('dismissed_next_steps', 0);
    }

    /** decodeId() returns null on a bad hash, which must not fall through to an unkeyed write. */
    public function test_a_malformed_schedule_hash_dismisses_nothing(): void
    {
        $user = $this->createOwner();
        $this->createRole($user);

        $this->assertNull(UrlUtils::decodeId('...'), 'precondition: this really is undecodable');

        $this->actingAs($user)->post(route('home.next_steps_dismiss'), [
            'schedule' => '...',
            'type' => 'next_step_first_event',
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('dismissed_next_steps', 0);
    }

    /** Two tabs, or a double click. The unique index is what makes the second one harmless. */
    public function test_dismissing_the_same_step_twice_is_a_no_op(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);

        $this->dismiss($user, $role, 'next_step_first_event')->assertRedirect();
        $this->dismiss($user, $role, 'next_step_first_event')->assertRedirect();
        $this->dismissAll($user)->assertRedirect();

        $this->assertSame(1, DismissedNextStep::where('user_id', $user->id)->count());
    }

    public function test_demo_mode_cannot_dismiss(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        // saveQuietly, because UserObserver's updating hook nulls email_verified_at on an email
        // change while hosted. An unverified user is bounced by the verified middleware and the
        // test would pass without ever reaching the demo guard.
        $user->email = DemoService::DEMO_EMAIL;
        $user->email_verified_at = now();
        $user->saveQuietly();
        $user = $user->fresh();
        $this->assertTrue($user->hasVerifiedEmail(), 'precondition: the request must reach the controller');

        $this->dismiss($user, $role, 'next_step_tickets')->assertRedirect();
        $this->dismissAll($user)->assertRedirect();

        $this->assertDatabaseCount('dismissed_next_steps', 0);
    }

    public function test_the_panel_renders_a_dismiss_control_and_a_dismiss_all(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        // Two rows: the header action is deliberately hidden beside a single suggestion.
        $this->createRole($user);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('action="'.route('home.next_steps_dismiss').'"', false)
            ->assertSee('action="'.route('home.next_steps_dismiss_all').'"', false)
            ->assertSee(__('messages.next_steps_dismiss_all'));
    }

    /**
     * Dismissal is opt-in per caller. The to-do queue is reactive - those rows are things that
     * need doing, not suggestions - and the admin dashboard shares the same component.
     */
    public function test_the_to_do_queue_has_no_dismiss_control(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        // A pending fan comment puts exactly one row in the reactive queue.
        DB::table('event_comments')->insert([
            'event_id' => $event->id,
            'guest_name' => 'Someone',
            'comment' => 'Nice one',
            'is_approved' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertCount(1, $response->viewData('pendingActionItems'));
        $this->assertCount(1, $response->viewData('nextStepItems'));
        $this->assertSame(
            1,
            substr_count($response->getContent(), 'action="'.route('home.next_steps_dismiss').'"'),
            'only the next-step row may carry a dismiss form'
        );
    }

    /**
     * The X on a row must carry that row's OWN schedule.
     *
     * Every other dismissal test builds the POST body itself, so this is the only one that reads
     * the value the panel actually rendered. Get it wrong - a stale $role, a copy-pasted
     * $roles->first()->id - and the X on one row silences a different schedule, silently.
     */
    public function test_each_row_carries_its_own_schedule_hash(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $user = $user->fresh();

        $tickets = $this->createRole($user, 'venue', ['name' => 'Blue Note Jazz']);
        $this->createEvent($tickets, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $payments = $this->createRole($user, 'venue', ['name' => 'Corner Pub']);
        $past = $this->createEvent($payments, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]);
        $this->createTicket($past, ['price' => 25]);

        $empty = $this->createRole($user, 'talent', ['name' => 'The Wandering Trio']);

        // One schedule per branch, so a hash copied from the wrong row cannot coincide.
        $expected = [
            'next_step_tickets' => $tickets->id,
            'next_step_payments' => $payments->id,
            'next_step_first_event' => $empty->id,
        ];

        $steps = $this->nextSteps($user);
        $this->assertCount(3, $steps);

        foreach ($steps as $step) {
            $this->assertSame(
                $expected[$step['type']],
                UrlUtils::decodeId($step['dismiss_schedule']),
                $step['type'].' carries the wrong schedule, so its X would silence another row'
            );
        }
    }

    /**
     * Rows past the component's $limit are folded into a "show more" details, but they are still
     * rendered - so the route has to reach BOTH include sites, not just the visible loop.
     */
    public function test_the_rows_behind_show_more_also_carry_a_dismiss_control(): void
    {
        $user = $this->createOwner();
        for ($i = 0; $i < 10; $i++) {
            $this->createRole($user);
        }

        $response = $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertCount(10, $response->viewData('nextStepItems'), 'more than the panel shows inline');
        $this->assertSame(
            10,
            substr_count($response->getContent(), 'action="'.route('home.next_steps_dismiss').'"'),
            'the rows folded into "show more" must carry the control too'
        );
    }

    /**
     * The gateway is one per ACCOUNT, so its ask is too, and so is the answer.
     *
     * payment_gateways()->connectedFor() resolves per user: connecting one fixes every schedule
     * at once, so there is nothing schedule-specific to decline. Keeping this per schedule made
     * an owner with several ticketed schedules answer the identical question once each.
     */
    public function test_dismissing_the_payments_step_clears_it_for_every_schedule(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['stripe_account_id' => null])->save();
        $user = $user->fresh();

        foreach (['Blue Note Jazz', 'Corner Pub'] as $name) {
            $role = $this->createRole($user, 'venue', ['name' => $name]);
            $event = $this->createEvent($role, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]);
            $this->createTicket($event, ['price' => 25]);
        }

        $roles = $user->fresh()->editor()->get();
        $this->assertSame(['next_step_payments', 'next_step_payments'], $this->types($user->fresh()));

        $this->dismiss($user->fresh(), $roles->first(), 'next_step_payments');

        $this->assertSame([], $this->types($user->fresh()), 'one gateway, one answer');

        // And a schedule added afterwards inherits it, because it is the same question again.
        $later = $this->createRole($user->fresh(), 'venue', ['name' => 'New Room']);
        $this->createTicket(
            $this->createEvent($later, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]),
            ['price' => 25]
        );

        $this->assertSame([], $this->types($user->fresh()));
    }

    /**
     * "You have never published here" and "this page has gone quiet" are different asks at
     * opposite ends of a schedule's life, so they are separate step types.
     *
     * Dismissals never expire, so folding them into one let a day-one "not ready yet" silence the
     * dormancy nudge forever - on a schedule that had since run for years and stopped. That nudge
     * is the one the whole activation programme exists for.
     */
    public function test_dismissing_the_first_event_ask_does_not_silence_the_dormancy_one(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);

        $this->assertSame(['next_step_first_event'], $this->types($user));
        $this->dismiss($user, $role, 'next_step_first_event');
        $this->assertSame([], $this->types($user));

        // The schedule then runs, and later goes quiet. A different situation, so it is asked.
        $this->createEvent($role, ['starts_at' => now()->subDays(45)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_next_event'], $this->types($user));
    }

    public function test_the_panel_disappears_once_everything_is_dismissed(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->actingAs($user)->get(route('home'))->assertSee(__('messages.next_steps'));

        $this->dismissAll($user);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertDontSee(__('messages.next_steps'));
    }

    /** An event that just ended, with no photo gallery, on a schedule with nothing more pressing. */
    public function test_a_recently_ended_event_without_a_gallery_is_asked_for_photos(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $upcoming = $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($upcoming, ['price' => 0]);
        $past = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Spring Social', 'starts_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);

        $steps = $this->nextSteps($user);

        $this->assertSame(['next_step_gallery'], array_column($steps, 'type'));
        $this->assertStringContainsString('Spring Social', $steps[0]['title']);
        $this->assertStringEndsWith('#section-gallery', $steps[0]['url']);
    }

    /**
     * Dismissing "add your next event" keeps the schedule's slot: the gallery ask must not take
     * its place, which reads as the dismiss button not working.
     */
    public function test_a_dismissed_next_event_step_is_not_replaced_by_the_gallery_step(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_next_event'], $this->types($user));

        $this->dismiss($user, $role, 'next_step_next_event')->assertRedirect();

        $this->assertSame([], $this->types($user));
    }

    // ---- The card: listed dismissals, Undo, the switch -----------------------------------------

    private function pair(Role $role, string $type): array
    {
        return ['schedule' => UrlUtils::encodeId($role->id), 'type' => $type];
    }

    private function dismissedIds(User $user): array
    {
        return DismissedNextStep::where('user_id', $user->id)->orderBy('role_id')->pluck('role_id')->all();
    }

    /**
     * The card posts the rows its list holds and "Dismiss all" writes those of them that are in
     * the offer, so what goes is what was on screen. A plain recompute dismisses rows the list
     * never showed (the line inside an open setup guide; a schedule whose finished guide was
     * dismissed a moment earlier).
     */
    public function test_dismiss_all_writes_only_the_rows_the_card_listed(): void
    {
        $user = $this->createOwner();
        $first = $this->createRole($user);
        $second = $this->createRole($user);
        $stranger = $this->createRole($this->createOwner());

        $answer = $this->actingAs($user)->postJson(route('home.next_steps_dismiss_all'), ['rows' => [
            $this->pair($first, 'next_step_first_event'),
            // In the list's shape, and not in the offer: the wrong step for this schedule, and a
            // schedule this person does not edit. Neither is written.
            $this->pair($second, 'next_step_tickets'),
            $this->pair($stranger, 'next_step_first_event'),
        ]])->assertOk();

        $this->assertSame([$first->id], $this->dismissedIds($user));
        $this->assertSame([$this->pair($first, 'next_step_first_event')], $answer->json('rows'), 'it reports what it wrote, for Undo');

        // An EMPTY list writes nothing. Falling back to "everything" here would turn a card
        // with nothing left in it into a dismissal of rows it was not showing.
        $this->actingAs($user)->postJson(route('home.next_steps_dismiss_all'), ['rows' => []])->assertOk();

        $this->assertSame([$first->id], $this->dismissedIds($user));
        $this->assertSame(['next_step_first_event'], $this->types($user), 'the second schedule is still asked');
    }

    public function test_an_undo_takes_back_only_the_callers_own_dismissals(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        // A co-admin of the same schedule, who turned the same suggestion down for themselves.
        $admin = $this->createOwner();
        $admin->roles()->attach($role->id, ['level' => 'admin', 'created_at' => now()]);
        $stranger = $this->createOwner();
        $theirs = $this->createRole($stranger);

        $this->dismiss($user, $role, 'next_step_first_event');
        $this->dismiss($admin, $role, 'next_step_first_event');
        $this->dismiss($stranger, $theirs, 'next_step_first_event');
        $this->assertSame([], $this->types($user));

        // A schedule the caller does not edit, and a type that is not this panel's: nothing.
        $this->actingAs($user)->postJson(route('home.next_steps_restore'), ['rows' => [$this->pair($theirs, 'next_step_first_event')]])->assertOk();
        $this->actingAs($user)->postJson(route('home.next_steps_restore'), ['rows' => [$this->pair($role, DismissedNextStep::FEDERATION_LISTING)]])->assertStatus(422);
        $this->assertSame(3, DismissedNextStep::count());

        $this->actingAs($user)->postJson(route('home.next_steps_restore'), ['rows' => [$this->pair($role, 'next_step_first_event')]])->assertOk();

        $this->assertSame(['next_step_first_event'], $this->types($user));
        // Their own row and no other: the co-admin's answer about the same schedule stands.
        $this->assertEqualsCanonicalizing(
            [$admin->id, $stranger->id],
            DismissedNextStep::pluck('user_id')->all()
        );
    }

    /** A fetch that got a redirect would follow it into a whole dashboard render. */
    public function test_the_card_is_answered_in_json(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $stranger = $this->createRole($this->createOwner());

        $this->actingAs($user)->postJson(route('home.next_steps_dismiss'), $this->pair($role, 'next_step_first_event'))
            ->assertOk()->assertJson(['ok' => true]);
        $this->actingAs($user)->postJson(route('home.next_steps_dismiss'), $this->pair($stranger, 'next_step_first_event'))
            ->assertStatus(403);

        $this->assertSame([$role->id], DismissedNextStep::pluck('role_id')->all());
    }

    /**
     * The free plan's reminder email already stands down for a schedule that takes sign-ups
     * (SendActivationNudges::dueForNoTicketTypeFree()). The panel did not, and told it to "add
     * free registration". Nor is one that can sell, once everything it has coming up takes them:
     * a selfhosted site can always sell, and an invited member was told to undo free registration.
     */
    public function test_a_free_schedule_taking_registrations_is_not_asked_for_them(): void
    {
        $user = $this->createOwner();
        $free = $this->createFreeRole($user);
        // On ANY of its events, not only the next one: "they know how" is about the schedule.
        $this->createEvent($free, ['starts_at' => now()->subDays(40)->format('Y-m-d H:i:s'), 'rsvp_enabled' => true]);
        $this->createEvent($free, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->assertSame([], $this->types($user));

        $paid = $this->createRole($user);
        $this->createEvent($paid, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s'), 'rsvp_enabled' => true]);
        $this->assertNotContains('next_step_tickets', $this->types($user));

        // A second date with no way in is asked about again.
        $this->createEvent($paid, ['starts_at' => now()->addDays(20)->format('Y-m-d H:i:s')]);
        $steps = collect($this->nextSteps($user))->where('type', 'next_step_tickets')->values();

        $this->assertCount(1, $steps);
        $this->assertSame(UrlUtils::encodeId($paid->id), $steps[0]['dismiss_schedule']);
    }

    /**
     * The list offers "Turn off suggestions" outright to somebody who has dismissed one before:
     * the person for whom they came back. The "List on the network" prompt's dismissals share
     * the table and are a different question.
     */
    public function test_only_this_panels_dismissals_count_as_dismissed_before(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $second = $this->createRole($user);
        $before = fn () => $this->actingAs($user)->get(route('home'))->assertOk()->viewData('nextStepsDismissedBefore');

        $this->assertFalse($before());

        DismissedNextStep::create(['user_id' => $user->id, 'role_id' => $role->id, 'step_type' => DismissedNextStep::FEDERATION_LISTING]);
        $this->assertFalse($before());

        $this->dismiss($user, $second, 'next_step_first_event');
        $this->assertTrue($before());
    }

    /** "Dismiss all" clears today's rows; the switch is what ends them for a schedule made later. */
    public function test_the_switch_ends_suggestions_for_schedules_created_later_too(): void
    {
        $user = $this->createOwner();
        $this->createRole($user);

        $this->dismissAll($user);
        $this->createRole($user);
        $this->assertSame(['next_step_first_event'], $this->types($user), 'a new schedule is still suggested to');

        $this->actingAs($user)->postJson(route('home.suggestions'), ['on' => false])->assertOk();
        $this->createRole($user);

        $this->assertSame([], $this->types($user->fresh()));
        $this->actingAs($user->fresh())->get(route('home'))->assertDontSee(__('messages.next_steps'));

        $this->actingAs($user->fresh())->postJson(route('home.suggestions'), ['on' => true])->assertOk();

        $this->assertCount(2, $this->types($user->fresh()), 'back on: the two that were never dismissed');
    }

    // ---- Social accounts -------------------------------------------------------------------

    /** An upcoming event with tickets, nothing more pressing, and none of the four accounts. */
    private function sellingScheduleWithoutAccounts(User $user, array $attrs = []): Role
    {
        $role = $this->createRole($user, 'venue', $attrs + ['social_links' => null]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $this->createTicket($event, ['price' => 0]);

        return $role;
    }

    /**
     * Event Schedule tags the schedules it posts about, so a schedule with dates and none of
     * Instagram, Facebook, LinkedIn or X is asked for them, last of all. The promise to tag is
     * eventschedule.com's own; any other install asks so people can follow.
     */
    public function test_a_schedule_with_dates_and_no_accounts_is_asked_for_them(): void
    {
        $user = $this->createOwner();
        $role = $this->sellingScheduleWithoutAccounts($user);

        config(['app.is_nexus' => true]);
        $steps = $this->nextSteps($user);
        $this->assertSame(['next_step_social'], array_column($steps, 'type'));
        $this->assertSame(__('messages.next_step_add_social_tag'), $steps[0]['title']);
        $this->assertStringEndsWith('#links-tab-social_links', $steps[0]['url']);

        config(['app.is_nexus' => false]);
        $this->assertSame(__('messages.next_step_add_social'), $this->nextSteps($user)[0]['title']);

        // One of the four is enough, the website included. What comes after it is the FAQ of the
        // schedule's next event (FaqStep), not the accounts again.
        $role->forceFill(['website' => 'https://x.com/thevenue'])->saveQuietly();
        $this->assertSame(['next_step_faq'], $this->types($user));
    }

    public function test_a_schedule_with_nothing_coming_up_is_asked_for_a_date_not_for_accounts(): void
    {
        $user = $this->createOwner();
        $this->createRole($user, 'venue', ['social_links' => null]);

        $this->assertSame(['next_step_first_event'], $this->types($user));
    }

    /**
     * A dismissed row keeps its schedule's slot, with one exception: a tickets row that was
     * dismissed, or answered "No tickets needed" in the guide, hands it to the social row. Most
     * bands and venues do not sell, and would otherwise never be asked. An open tickets row still
     * comes first.
     */
    public function test_an_answered_tickets_row_hands_its_slot_to_the_social_row(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user, 'venue', ['social_links' => null]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_tickets'], $this->types($user), 'an open tickets row comes first');

        $this->dismiss($user, $role, 'next_step_tickets')->assertRedirect();
        $this->assertSame(['next_step_social'], $this->types($user));

        $this->dismiss($user, $role, 'next_step_social')->assertRedirect();
        $this->assertSame([], $this->types($user), 'and its own X is final');
        $this->assertTrue(DismissedNextStep::where('role_id', $role->id)->where('step_type', 'next_step_social')->exists());

        // "No tickets needed" in a guide long over is the same answer.
        $other = $this->createOwner();
        $theirs = $this->createRole($other, 'venue', ['social_links' => null]);
        $this->createEvent($theirs, ['creator_role_id' => $theirs->id, 'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);
        $other->forceFill(['setup_guide' => ['role_id' => $theirs->id, 'started_at' => now()->subDays(60)->toIso8601String(), 'skipped' => ['tickets']]])->save();
        $this->assertSame(['next_step_social'], $this->types($other->fresh()));
    }

    /**
     * "Dismiss all" answers the social row along with each tickets row it dismisses: otherwise
     * the schedule came back on the next load with a row nobody had been shown, and the button
     * read as not working. Undo takes both back.
     */
    public function test_dismiss_all_does_not_bring_a_social_row_in_behind_it(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user, 'venue', ['social_links' => null]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_tickets'], $this->types($user));

        $written = $this->actingAs($user)->postJson(route('home.next_steps_dismiss_all'), [
            'rows' => [['schedule' => UrlUtils::encodeId($role->id), 'type' => 'next_step_tickets']],
        ])->assertOk()->json('rows');

        $this->assertSame([], $this->types($user));
        $this->assertEqualsCanonicalizing(['next_step_tickets', 'next_step_social'], array_column($written, 'type'));

        $this->actingAs($user)->postJson(route('home.next_steps_restore'), ['rows' => $written])->assertOk();
        $this->assertSame(['next_step_tickets'], $this->types($user));
        $this->assertSame(0, DismissedNextStep::where('role_id', $role->id)->count());

        // An earlier answer about the social row is neither written again nor taken back by Undo.
        DismissedNextStep::create(['user_id' => $user->id, 'role_id' => $role->id, 'step_type' => 'next_step_social']);
        $written = $this->actingAs($user)->postJson(route('home.next_steps_dismiss_all'), [
            'rows' => [['schedule' => UrlUtils::encodeId($role->id), 'type' => 'next_step_tickets']],
        ])->assertOk()->json('rows');
        $this->assertSame(['next_step_tickets'], array_column($written, 'type'));
        $this->actingAs($user)->postJson(route('home.next_steps_restore'), ['rows' => $written])->assertOk();
        $this->assertTrue(DismissedNextStep::where('role_id', $role->id)->where('step_type', 'next_step_social')->exists());
    }

    public function test_a_recent_event_without_a_gallery_comes_before_the_accounts(): void
    {
        $user = $this->createOwner();
        $role = $this->sellingScheduleWithoutAccounts($user);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);

        $this->assertSame(['next_step_gallery'], $this->types($user));

        $this->dismiss($user, $role, 'next_step_gallery')->assertRedirect();
        $this->assertSame([], $this->types($user), 'a dismissed gallery row keeps its slot while the event is recent');
    }
}
