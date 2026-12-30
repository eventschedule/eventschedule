<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedback;
use App\Models\Role;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a place on a team gives, and what is left of it afterwards.
 *
 *   - a VIEWER reads the calendar, marks their own days and scans tickets. Newsletters (writing,
 *     sending, importing addresses, reading recipient lists) and the tabs that hold other
 *     people's details (followers, bookings, requests, team, plan) are for owners and admins,
 *     and that is asked on the server, not only hidden in the tab strip;
 *   - a person who LEAVES a team (or is made a viewer) keeps no rights over the events they made
 *     there. Those events pass to the schedule's owner, except one that has already taken money:
 *     refunds look up the maker's payment account, so that row is left as it is, and only the
 *     rights go;
 *   - on hosted, a team belongs to the Enterprise plan. After a downgrade only the owner changes
 *     things: the tab page already said so, and every save now agrees with it (isEditor()).
 */
class TeamRolesAndLeaversTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @return array{0: User, 1: Role, 2: User} the owner, the schedule, and a member at $level */
    private function team(string $level, bool $free = false, string $type = 'venue'): array
    {
        $owner = $this->createOwner();
        $role = $free ? $this->createFreeRole($owner, $type) : $this->createRole($owner, $type);
        $member = $this->createOwner();
        $role->users()->attach($member->id, ['level' => $level]);

        return [$owner, $role, $member->fresh()];
    }

    // ---- a viewer ------------------------------------------------------------------------------

    public function test_a_viewer_does_not_reach_newsletters(): void
    {
        [, $role, $viewer] = $this->team('viewer');
        $rid = UrlUtils::encodeId($role->id);

        $this->assertContains($this->actingAs($viewer)->get(route('newsletter.index', ['role_id' => $rid]))->status(), [403, 404]);
        $this->assertContains($this->actingAs($viewer)->post(route('newsletter.store').'?role_id='.$rid, ['subject' => 'Hello'])->status(), [403, 404]);
        $this->assertSame(0, DB::table('newsletters')->where('role_id', $role->id)->count());
    }

    /** The sidebar offers Newsletters to the people the page lets in, and to nobody it answers 403. */
    public function test_the_sidebar_offers_newsletters_where_the_page_opens(): void
    {
        config(['app.hosted' => true]);

        $offers = function (User $user): array {
            // One app serves every request of a test, and the sidebar's schedules are kept on it.
            app()->forgetInstance('userRoles');
            $page = $this->actingAs($user)->get(route('following'))->assertOk()->getContent();

            return [str_contains($page, 'href="'.route('newsletter.index').'"'), $this->get(route('newsletter.index'))->status()];
        };
        [$owner, , $viewer] = $this->team('viewer');
        [, , $admin] = $this->team('admin');
        [$freeOwner, , $downgraded] = $this->team('admin', free: true);
        [, , $follower] = $this->team('follower');

        $this->assertSame([
            'owner' => [true, 200],
            'admin' => [true, 200],
            'owner on Free' => [true, 200],
            'admin of a schedule that left Enterprise' => [false, 403],
            'viewer' => [false, 403],
            'follower' => [false, 403],
        ], [
            'owner' => $offers($owner),
            'admin' => $offers($admin),
            'owner on Free' => $offers($freeOwner),
            'admin of a schedule that left Enterprise' => $offers($downgraded),
            'viewer' => $offers($viewer),
            'follower' => $offers($follower),
        ]);
    }

    public function test_a_viewer_opens_the_calendar_and_none_of_the_tabs_that_hold_peoples_details(): void
    {
        [, $role, $viewer] = $this->team('viewer');

        $this->actingAs($viewer)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))->assertOk();

        foreach (['followers', 'team', 'requests', 'appointments', 'templates'] as $tab) {
            $this->actingAs($viewer)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => $tab]))
                ->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']));
        }

        // The third tab a viewer opens: Participants, whose contacts and notes they never see
        // (ParticipantBookingsTest holds what the page shows them).
        $this->actingAs($viewer)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'participants']))->assertOk();
    }

    /**
     * A viewer marks their OWN days on the Availability tab, and only their own: the save writes the
     * caller's team row and nobody else's.
     */
    public function test_a_viewer_marks_their_own_days_and_nobody_elses(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);
        $other = $this->createOwner();
        $role->users()->attach($other->id, ['level' => 'admin', 'dates_unavailable' => json_encode(['2030-01-02'])]);

        $page = $this->actingAs($viewer)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'availability']))->assertOk()->getContent();
        $this->assertStringContainsString('id="availability_form"', $page, 'the viewer is given the form');
        $this->assertStringContainsString('id="saveButton"', $page);

        $this->actingAs($viewer)->post(route('role.availability', ['subdomain' => $role->subdomain]), [
            'unavailable_days' => json_encode(['2030-01-05']),
            'available_days' => json_encode(['2030-01-02']),
            'month' => 1,
            'year' => 2030,
        ])->assertRedirect();

        $dates = fn (User $user) => json_decode((string) DB::table('role_user')->where('role_id', $role->id)->where('user_id', $user->id)->value('dates_unavailable'), true);
        $this->assertSame(['2030-01-05'], $dates($viewer), 'the viewer\'s own day is saved');
        $this->assertSame(['2030-01-02'], $dates($other), 'another member\'s day is not cleared by the viewer');
        $this->assertNull(DB::table('role_user')->where('role_id', $role->id)->where('user_id', $owner->id)->value('dates_unavailable'));
    }

    public function test_an_admin_still_reaches_both(): void
    {
        [, $role, $admin] = $this->team('admin');

        $this->actingAs($admin)->get(route('newsletter.index', ['role_id' => UrlUtils::encodeId($role->id)]))->assertOk();
        $this->actingAs($admin)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))->assertOk();
    }

    // ---- leaving a team ---------------------------------------------------------------------------

    public function test_a_removed_members_events_pass_to_the_owner_and_their_rights_end(): void
    {
        [$owner, $role, $admin] = $this->team('admin');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'user_id' => $admin->id]);
        $this->assertTrue($admin->canEditEvent($event), 'sanity check: on the team, they edit what they made');

        $this->actingAs($owner)->delete(route('role.remove_member', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($admin->id)]));

        $event = Event::find($event->id);
        $this->assertSame($owner->id, (int) $event->user_id);
        $this->assertFalse($admin->fresh()->canEditEvent($event));
        $this->assertFalse($admin->fresh()->runsEvent($event));
        $this->assertFalse($admin->fresh()->canViewEventData($event));
    }

    public function test_an_event_that_has_taken_money_keeps_its_row_and_the_leaver_still_loses_the_rights(): void
    {
        [$owner, $role, $admin] = $this->team('admin');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'user_id' => $admin->id]);
        $this->createSale($event, $role, ['status' => 'paid']);

        $this->actingAs($owner)->delete(route('role.remove_member', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($admin->id)]));

        $event = Event::find($event->id);
        $this->assertSame($admin->id, (int) $event->user_id, 'refunds look up the maker\'s payment account');
        $this->assertFalse($admin->fresh()->canEditEvent($event));
        $this->assertFalse($admin->fresh()->canViewEventData($event));
    }

    /**
     * The same rule where the lists are read: Event::managedBy() and scannableBy() kept "I made it"
     * for good, so the row above, which still names its maker, went on listing its buyers to them.
     */
    public function test_the_leaver_no_longer_sees_who_bought(): void
    {
        [$owner, $role, $admin] = $this->team('admin');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'user_id' => $admin->id, 'tickets_enabled' => true]);
        $sale = $this->createSale($event, $role, ['status' => 'paid', 'name' => 'Bea Buyer', 'email' => 'bea@people.dev'], $this->createTicket($event));
        $waiting = TicketWaitlist::create(['event_id' => $event->id, 'event_date' => $sale->event_date, 'name' => 'Wes Waiting', 'email' => 'wes@people.dev', 'subdomain' => $role->subdomain, 'status' => 'waiting']);
        // A schedule of their own, so that every page opens; an event made there, and one with no schedule at all.
        $own = $this->createRole($admin, 'venue');
        $mine = $this->createEvent($own, ['creator_role_id' => $own->id, 'user_id' => $admin->id]);
        $loose = $this->createEvent($own, ['user_id' => $admin->id]);
        DB::table('event_role')->where('event_id', $loose->id)->delete();
        $lists = fn (User $user) => [
            Event::managedBy($user->fresh())->orderBy('id')->pluck('id')->all(),
            Event::scannableBy($user->fresh())->orderBy('id')->pluck('id')->all(),
        ];
        $this->assertSame(array_fill(0, 2, [$event->id, $mine->id, $loose->id]), $lists($admin), 'on the team');

        $this->actingAs($owner)->delete(route('role.remove_member', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($admin->id)]));

        $this->assertSame(array_fill(0, 2, [$mine->id, $loose->id]), $lists($admin));
        $this->assertSame(array_fill(0, 2, [$event->id]), $lists($owner));
        foreach ([route('sales') => 'Bea Buyer', route('sales.export') => 'Bea Buyer', route('waitlist.index') => 'Wes Waiting'] as $url => $name) {
            $read = function (User $user) use ($url): string {
                app()->forgetInstance('userRoles'); // one app serves every request of a test
                $page = $this->actingAs($user->fresh())->get($url)->assertOk();

                return $page->baseResponse instanceof StreamedResponse ? $page->streamedContent() : $page->getContent();
            };
            $this->assertStringContainsString($name, $read($owner), $url);
            $this->assertStringNotContainsString($name, $read($admin), $url);
        }
        $this->actingAs($admin->fresh())->postJson(route('waitlist.remove', ['id' => UrlUtils::encodeId($waiting->id)]))->assertNotFound();
        $this->assertModelExists($waiting);
    }

    /**
     * The three ways a place on a team ends, for an event the person made there that has sold: taken
     * off the team, made a viewer, or the plan closes the team. Every list, export and API read of
     * its buyers is asked, first while they are on the team, so that a page which shows nobody
     * anything cannot pass. A viewer keeps the door: /scan still offers them the event.
     */
    public function test_every_read_of_a_sold_events_buyers_closes_with_the_place_on_the_team(): void
    {
        config(['app.hosted' => true, 'app.is_nexus' => true]);

        $ends = [
            'removed' => fn (User $owner, Role $role, User $maker) => $this->actingAs($owner)->delete(route('role.remove_member', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($maker->id)])),
            'made a viewer' => fn (User $owner, Role $role, User $maker) => $this->actingAs($owner)->patch(route('role.update_member_level', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($maker->id)]), ['level' => 'viewer']),
            'plan closed the team' => fn (User $owner, Role $role) => $role->fresh()->forceFill(['plan_type' => 'free', 'plan_expires' => null])->save(),
        ];

        foreach ($ends as $how => $end) {
            [$owner, $role, $maker] = $this->team('admin');
            $this->createRole($maker, 'venue'); // a paid schedule of their own, so that every page opens
            $event = $this->createEvent($role, ['name' => 'Sold night', 'creator_role_id' => $role->id, 'user_id' => $maker->id, 'tickets_enabled' => true, 'starts_at' => now()->setTime(12, 0)->format('Y-m-d H:i:s')]);
            $sale = $this->createSale($event, $role, ['status' => 'paid', 'name' => 'Bea Buyer', 'email' => 'bea@people.dev'], $this->createTicket($event));
            TicketWaitlist::create(['event_id' => $event->id, 'event_date' => $sale->event_date, 'name' => 'Wes Waiting', 'email' => 'wes@people.dev', 'subdomain' => $role->subdomain, 'status' => 'waiting']);
            EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => 5, 'comment' => 'Fine praise']);
            $key = 'leaver_'.Str::random(24);
            $maker->forceFill(['api_key' => substr(hash('sha256', $key), 0, 8), 'api_key_hash' => Hash::make($key)])->save();

            $reads = [
                route('sales') => 'Bea Buyer', route('sales.export') => 'bea@people.dev', route('sales.export_feedback') => 'Fine praise',
                route('waitlist.index') => 'Wes Waiting', route('checkin.index') => 'Sold night', route('ticket.scan') => 'Sold night',
                '/api/sales' => 'bea@people.dev', '/api/feedback' => 'Fine praise',
            ];
            $shows = function () use ($reads, $maker, $key): array {
                return array_map(function (string $url, string $words) use ($maker, $key): bool {
                    app()->forgetInstance('userRoles'); // one app serves every request of a test
                    $page = str_starts_with($url, '/api/')
                        ? $this->getJson($url, ['X-API-Key' => $key])->assertOk()
                        : $this->actingAs($maker->fresh())->get($url)->assertOk();

                    return str_contains($page->baseResponse instanceof StreamedResponse ? $page->streamedContent() : $page->getContent(), $words);
                }, array_keys($reads), $reads);
            };

            $this->assertSame(array_fill(0, 8, true), $shows(), "{$how}: before");
            $end($owner, $role, $maker);
            $this->assertSame($maker->id, (int) Event::find($event->id)->user_id, "{$how}: a sold event still names its maker");
            $this->assertSame([false, false, false, false, false, $how === 'made a viewer', false, false], $shows(), "{$how}: after");
        }
    }

    public function test_being_made_a_viewer_ends_the_same_rights(): void
    {
        [$owner, $role, $admin] = $this->team('admin');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'user_id' => $admin->id]);

        $this->actingAs($owner)->patch(route('role.update_member_level', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($admin->id)]), ['level' => 'viewer']);

        $event = Event::find($event->id);
        $this->assertSame($owner->id, (int) $event->user_id);
        $this->assertFalse($admin->fresh()->canEditEvent($event));
    }

    // ---- a downgrade (hosted) ---------------------------------------------------------------------

    public function test_after_a_downgrade_only_the_owner_changes_things(): void
    {
        [$owner, $role, $admin] = $this->team('admin', free: true);
        $this->assertFalse($role->fresh()->isEnterprise(), 'sanity check: a plan without a team');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'user_id' => $owner->id]);

        $this->assertFalse($admin->isEditor($role->subdomain));
        $this->assertFalse($admin->canEditEvent($event));
        $this->assertFalse($admin->canViewEventData($event));

        $this->actingAs($admin)->from(route('home'))->put(route('role.update', ['subdomain' => $role->subdomain]), [
            'name' => 'Renamed By A Team Admin', 'email' => $role->email, 'timezone' => $role->timezone, 'new_subdomain' => $role->subdomain,
        ]);
        $this->assertNotSame('Renamed By A Team Admin', $role->fresh()->name);

        $this->assertTrue($owner->isEditor($role->subdomain));
        $this->assertTrue($owner->canEditEvent($event));
    }

    public function test_an_enterprise_teams_admin_is_unchanged(): void
    {
        config(['app.hosted' => true]);
        [, $role, $admin] = $this->team('admin');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->assertTrue($role->fresh()->isEnterprise());
        $this->assertTrue($admin->isEditor($role->subdomain));
        $this->assertTrue($admin->canEditEvent($event));
    }

    /** The calendar's data, the videos and the event graphic follow the schedule's tab page (viewAdmin()). */
    public function test_after_a_downgrade_the_schedules_pages_are_the_owners(): void
    {
        config(['app.hosted' => true, 'app.is_nexus' => true]);
        $statuses = function (User $user, Role $role): array {
            $at = ['subdomain' => $role->subdomain];

            return array_map(fn (string $page) => $this->actingAs($user->fresh())->getJson(route($page, $at + ['requestId' => 'x', 'q' => 'x']))->status(), [
                'calendar' => 'role.admin_calendar_events',
                'videos' => 'role.talent_roles_without_videos',
                'search' => 'role.search_youtube',
                'graphic' => 'event.generate_graphic',
                'picture' => 'event.generate_graphic_data',
                'words' => 'event.graphic_ai_poll',
            ]);
        };
        // The page itself sends people elsewhere; the poll of a caption nobody asked for finds nothing.
        $closed = ['calendar' => 403, 'videos' => 403, 'search' => 403, 'graphic' => 302, 'picture' => 403, 'words' => 403];
        $open = ['calendar' => 200, 'videos' => 200, 'search' => 200, 'graphic' => 200, 'picture' => 200, 'words' => 404];

        foreach (['admin', 'viewer'] as $level) {
            [$owner, $role, $member] = $this->team($level, free: true, type: 'curator'); // only a curator matches videos
            $this->assertSame($closed, $statuses($member, $role), "{$level} on a plan without a team");
            $this->assertSame($open, $statuses($owner, $role), 'the owner on any plan');
            $member->forceFill(['is_admin' => true])->save();
            $this->assertSame($open, $statuses($member, $role), 'an operator on the team');

            [, $enterprise, $colleague] = $this->team($level, type: 'curator');
            $this->assertSame($open, $statuses($colleague, $enterprise), "{$level} on Enterprise");
        }

        // A selfhost install has no plan to close a team.
        foreach (['admin', 'viewer'] as $level) {
            [, $role, $member] = $this->team($level, free: true, type: 'curator');
            config(['app.hosted' => false, 'app.is_nexus' => false]); // createFreeRole() sets hosted
            $this->assertSame($open, $statuses($member, $role), "{$level} on selfhost");
        }
    }

    public function test_after_a_downgrade_a_team_admin_does_not_reach_the_schedules_feeds(): void
    {
        [$owner, $role, $admin] = $this->team('admin', free: true);
        $url = 'https://calendar.example.org/'.Str::random(8).'.ics';
        $feed = EventFeed::create([
            'role_id' => $role->id, 'name' => 'A feed', 'url' => $url, 'url_hash' => EventFeed::hashOf($url), 'host' => 'calendar.example.org',
            'kind' => EventFeed::KIND_CALENDAR, 'source_timezone' => 'Europe/Vienna', 'baseline_done_at' => now(), 'last_success_at' => now(), 'next_check_at' => now()->addHour(),
        ]);
        $hash = UrlUtils::encodeId($feed->id);

        // What the owner may still do with a feed on a plan without feeds is ApFeedPageTest's.
        $this->actingAs($admin)->delete(route('role.feeds.destroy', ['subdomain' => $role->subdomain, 'hash' => $hash]), ['its_events' => 'delete'])->assertSessionHas('error');
        $this->assertNotNull(EventFeed::find($feed->id));

        $this->actingAs($owner)->post(route('role.feeds.pause', ['subdomain' => $role->subdomain, 'hash' => $hash]))->assertSessionMissing('error');
    }

    // ---- selfhost: signing up with an address that is already waiting -----------------------------

    public function test_a_selfhost_sign_up_does_not_take_over_an_invited_account(): void
    {
        config(['app.hosted' => false, 'app.allow_registration' => true]);
        [, $role] = $this->team('viewer');
        $invited = User::factory()->create(['email' => 'invited.person@gmail.com', 'password' => null, 'email_verified_at' => null]);
        $role->users()->attach($invited->id, ['level' => 'admin']);
        $this->assertTrue($invited->fresh()->isStub(), 'sanity check: invited, with no password yet');

        $this->post('/sign_up', ['terms' => '1', 'name' => 'Somebody Else', 'email' => 'invited.person@gmail.com', 'password' => 'password123']);

        $this->assertGuest();
        $this->assertNull($invited->fresh()->password);
        $this->assertSame($invited->fresh()->name === 'Somebody Else', false);
    }
}
