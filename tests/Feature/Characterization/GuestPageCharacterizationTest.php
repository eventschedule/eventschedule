<?php

namespace Tests\Feature\Characterization;

use App\Models\EventFeedback;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleAccess;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The guest page (RoleGuestController::viewGuest()) as it answers before S2.5 moves it into
 * ResolveGuestPage and GuestSchedulePage (docs/REFACTOR_PLAN.md): the public feedback block, the
 * trailing slash on an event, ?graphic=, the ticket and RSVP embeds, the videos carousel, the past
 * events ?graphic= draws, and an unclaimed schedule. The rendered pages themselves are held by the
 * S0.2 snapshot harness (tests/Snapshot/urls.php lists S2.5's variants, flat and hosted).
 */
class GuestPageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function eventUrl($role, $event, string $suffix = ''): string
    {
        return '/'.$role->subdomain.'/'.$event->slug.$suffix;
    }

    /** Paid attendees' reviews show on the event page only when the schedule publishes them. */
    public function test_the_public_feedback_block(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['feedback_enabled' => true, 'feedback_public' => true]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Reviewed Night', 'starts_at' => now()->subDays(3)]);
        $ticket = $this->createTicket($event, ['price' => 0]);
        foreach ([[5, 'paid', false, 'Best night out all year'], [3, 'paid', false, 'Fine'], [1, 'unpaid', false, 'Never paid'], [1, 'paid', true, 'Deleted sale']] as $n => [$rating, $status, $deleted, $comment]) {
            $sale = $this->createSale($event, $role, ['name' => 'Fan '.$n, 'email' => 'fan'.$n.'@gmail.com', 'status' => $status, 'is_deleted' => $deleted], $ticket);
            EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => $rating, 'comment' => $comment]);
        }

        $html = $this->get($this->eventUrl($role, $event))->assertOk()->getContent();
        $this->assertStringContainsString(__('messages.feedback_reviews'), $html);
        $this->assertStringContainsString('Best night out all year', $html);
        $this->assertStringContainsString('>4<', str_replace(' ', '', preg_replace('/\s+/', ' ', $html)) ?: '', 'the average of the paid reviews');
        $this->assertStringContainsString(trans_choice('messages.feedback_review_count', 2, ['count' => 2]), $html);
        $this->assertStringNotContainsString('Never paid', $html);
        $this->assertStringNotContainsString('Deleted sale', $html);

        $role->forceFill(['feedback_public' => false])->save();
        $html = $this->get($this->eventUrl($role, $event))->assertOk()->getContent();
        $this->assertStringNotContainsString(__('messages.feedback_reviews'), $html);
        $this->assertStringNotContainsString('Best night out all year', $html);
    }

    /**
     * An event's address with a trailing slash goes to its registration link, unless a password
     * stands in the way. On selfhost (and on a schedule's own host when hosted: on the app's host a
     * trailing slash is sent to the address without it first, by DetectTrailingSlash).
     */
    public function test_the_trailing_slash_goes_to_the_registration_link(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'registration_url' => 'https://tickets.example.org/night']);
        $locked = $this->createEvent($role, ['creator_role_id' => $role->id, 'registration_url' => 'https://tickets.example.org/locked', 'event_password' => 'opensesame']);
        $plain = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->assertSame('https://tickets.example.org/night', $this->withSlash($role, $event)->headers->get('Location'));
        $this->assertSame(302, $this->withSlash($role, $event)->getStatusCode());
        $this->get($this->eventUrl($role, $event))->assertOk();
        $locked = $this->withSlash($role, $locked);
        $this->assertSame(200, $locked->getStatusCode(), 'the password gate answers instead');
        $this->assertStringNotContainsString('tickets.example.org/locked', $locked->getContent());
        $this->assertSame(200, $this->withSlash($role, $plain)->getStatusCode());
    }

    /**
     * The test client trims a trailing slash before it makes the request (it builds the address
     * with url()), so the slash is sent through the HTTP kernel as a browser sends it.
     */
    private function withSlash($role, $event)
    {
        $request = Request::create(rtrim(url($this->eventUrl($role, $event)), '/').'/', 'GET');
        $response = $this->app->make(Kernel::class)->handle($request);
        $this->app->make(Kernel::class)->terminate($request, $response);

        return $response;
    }

    /** ?graphic= draws the month and the past events before it, and leaves out unlisted and password events. */
    public function test_graphic_draws_past_events_without_unlisted_or_password_ones(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Coming Gig', 'starts_at' => now()->addDays(3)]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Old Gig', 'starts_at' => now()->subDays(40)]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Hidden Gig', 'starts_at' => now()->subDays(41), 'is_private' => true]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Locked Gig', 'starts_at' => now()->addDays(4), 'event_password' => 'opensesame']);

        $html = $this->get('/'.$role->subdomain.'?graphic=true')->assertOk()->getContent();
        $this->assertStringContainsString('Coming Gig', $html);
        $this->assertStringContainsString('Old Gig', $html);
        $this->assertStringNotContainsString('Hidden Gig', $html);
        $this->assertStringNotContainsString('Locked Gig', $html);

        $role->forceFill(['hide_past_events' => true])->save();
        $this->assertStringNotContainsString('Old Gig', $this->get('/'.$role->subdomain.'?graphic=true')->assertOk()->getContent());
    }

    /** The ticket and RSVP embeds draw the event's embed view; without ?embed they are the event page. */
    public function test_the_ticket_and_rsvp_embeds(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $gala = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Ticketed Gala', 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $this->createTicket($gala, ['type' => 'General', 'price' => 25, 'quantity' => 100]);
        $party = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Free Party', 'rsvp_enabled' => true]);

        $embed = $this->get($this->eventUrl($role, $gala, '?embed=true&tickets=true'))->assertOk();
        $full = $this->get($this->eventUrl($role, $gala))->assertOk();
        $this->assertNotSame($full->getContent(), $embed->getContent());
        $this->assertStringContainsString('General', $embed->getContent());

        $rsvp = $this->get($this->eventUrl($role, $party, '?embed=true&rsvp=true'))->assertOk();
        $this->assertNotSame($this->get($this->eventUrl($role, $party))->getContent(), $rsvp->getContent());
    }

    /** A venue's page carries the upcoming events whose performers have videos; a talent page does not. */
    public function test_the_videos_carousel(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $band = $this->createRole($this->createOwner(), 'talent', ['name' => 'Video Band', 'youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'name' => 'Live']])]);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'name' => 'Band Night', 'starts_at' => now()->addDays(5)]);
        $event->roles()->attach($band->id, ['is_accepted' => true]);

        $venueHtml = $this->get('/'.$venue->subdomain)->assertOk()->getContent();
        $this->assertStringContainsString('dQw4w9WgXcQ', $venueHtml);

        $venue->forceFill(['hide_videos' => true])->save();
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $this->get('/'.$venue->subdomain)->assertOk()->getContent());
    }

    /** An unclaimed schedule nobody may claim is not shown: a 404, or the app for one of its own people. */
    public function test_an_unclaimed_schedule(): void
    {
        $owner = $this->createOwner();
        $claimable = new Role;
        $claimable->subdomain = 'act'.strtolower(Str::random(10));
        $claimable->type = 'talent';
        $claimable->name = 'Placeholder Act';
        $claimable->timezone = 'America/New_York';
        $claimable->save();
        $unpublished = $this->createRole($owner, 'talent', ['name' => 'Unverified Act', 'email_verified_at' => null]);
        $this->assertTrue((new ScheduleAccess($claimable->fresh()))->isClaimable(), 'sanity check');
        $this->assertFalse($unpublished->fresh()->isClaimed(), 'sanity check');
        $this->assertFalse((new ScheduleAccess($unpublished->fresh()))->isClaimable(), 'sanity check');

        $this->get('/'.$claimable->subdomain)->assertOk()->assertSee('Placeholder Act');
        $this->get('/'.$unpublished->subdomain)->assertNotFound();
        $this->actingAs($owner)->get('/'.$unpublished->subdomain)->assertRedirect(app_url());
        auth()->logout();
        $stranger = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($stranger)->get('/'.$unpublished->subdomain)->assertNotFound();
    }
}
