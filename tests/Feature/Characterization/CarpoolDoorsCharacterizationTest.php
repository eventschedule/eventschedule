<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Models\CarpoolOffer;
use App\Models\CarpoolReport;
use App\Models\CarpoolRequest;
use App\Models\CarpoolReview;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's ride board: who may offer, ask, answer, cancel, rate and report, what each writes and
 * who hears of it, before those rules left CarpoolController (docs/REFACTOR_PLAN.md, lane C2).
 *
 * An id that names nothing is written with a hyphen. Ids are spelled in letters and digits shuffled
 * by the app key, which CI makes anew each run, so any plain word is a real id now and then.
 */
class CarpoolDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    private User $driver;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();

        // The senders stop at the log and array mailers, which the suite uses.
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Queue::fake();
        // Five reviews an hour is the route's rule, held by the route: a test posts more.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['carpool_enabled' => true]);
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $this->driver = $this->person('driver@gmail.com');
        $this->rider = $this->person('rider@gmail.com');
    }

    private function person(string $email, bool $agreed = true): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'language_code' => 'en']);
        $user->carpool_agreed_at = $agreed ? now() : null;
        $user->save();

        return $user->fresh();
    }

    private function offer(array $attrs = []): CarpoolOffer
    {
        return CarpoolOffer::create($attrs + [
            'event_id' => $this->event->id, 'user_id' => $this->driver->id, 'role_id' => $this->role->id,
            'direction' => 'to_event', 'city' => 'Haifa', 'total_spots' => 2,
        ])->fresh();
    }

    private function ask(CarpoolOffer $offer, User $user, string $status = 'pending'): CarpoolRequest
    {
        return CarpoolRequest::create(['carpool_offer_id' => $offer->id, 'user_id' => $user->id, 'status' => $status])->fresh();
    }

    private function at(string $name, array $parameters = []): string
    {
        return route('carpool.'.$name, ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)] + array_map(
            fn ($value) => is_object($value) ? UrlUtils::encodeId($value->id) : $value,
            $parameters
        ));
    }

    private function as(?User $user)
    {
        $user ? $this->actingAs($user) : auth()->logout();

        return $this->from('/came/from');
    }

    private function said($response, string $key, string $with = 'error'): void
    {
        $response->assertRedirect('/came/from')->assertSessionHas($with, __('messages.'.$key));
    }

    /** Who was mailed what, in the order it was sent. */
    private function mailed(): array
    {
        return array_map(function ($pushed) {
            $read = fn (object $on, string $name) => (fn () => $this->{$name})->call($on);
            $mail = $read($pushed['job'], 'mailable');

            return [$read($mail, 'type'), $read($pushed['job'], 'recipient'), $read($mail, 'carpoolRequest')?->id, $read($pushed['job'], 'roleId'), $read($pushed['job'], 'locale')];
        }, Queue::pushedJobs()[SendQueuedEmail::class] ?? []);
    }

    private function inThePast(): void
    {
        DB::table('events')->where('id', $this->event->id)->update(['starts_at' => now()->subDays(2)->format('Y-m-d H:i:s')]);
        $this->event = $this->event->fresh();
    }

    /** Begun an hour ago, and an hour still to go. */
    private function underWay(): void
    {
        DB::table('events')->where('id', $this->event->id)->update(['starts_at' => now()->subHour()->format('Y-m-d H:i:s'), 'duration' => 2]);
        $this->event = $this->event->fresh();
    }

    private function everyDay(): void
    {
        DB::table('events')->where('id', $this->event->id)->update(['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);
        $this->event = $this->event->fresh();
    }

    public function test_the_board_is_there_only_where_the_schedule_and_the_event_are(): void
    {
        $this->get($this->at('index'))->assertOk();

        $this->role->carpool_enabled = false;
        $this->role->save();
        $this->get($this->at('index'))->assertNotFound();
        $this->as($this->rider)->post($this->at('agree_disclaimer'), ['agree' => 1])->assertNotFound();
        $this->role->carpool_enabled = true;
        $this->role->save();

        $this->event->roles()->updateExistingPivot($this->role->id, ['is_accepted' => null]);
        $this->get($this->at('index'))->assertNotFound();
        $this->event->roles()->updateExistingPivot($this->role->id, ['is_accepted' => true]);

        DB::table('events')->where('id', $this->event->id)->update(['is_draft' => true]);
        auth()->logout();
        $this->get($this->at('index'))->assertNotFound();
        $this->actingAs($this->owner)->get($this->at('index'))->assertOk();
        DB::table('events')->where('id', $this->event->id)->update(['is_draft' => false, 'is_private' => true, 'event_password' => 'sesame']);
        auth()->logout();
        $this->get($this->at('index'))->assertNotFound();
        $this->withSession(['event_password_'.$this->event->id => true])->get($this->at('index'))->assertOk();
        DB::table('events')->where('id', $this->event->id)->update(['is_private' => false, 'event_password' => null]);

        // A plan without it.
        config(['app.hosted' => true, 'app.is_testing' => false]);
        DB::table('roles')->where('id', $this->role->id)->update(['plan_type' => 'free', 'plan_expires' => now()->subYear(), 'trial_ends_at' => null]);
        $this->get($this->at('index'))->assertNotFound();
    }

    public function test_a_series_has_a_board_a_date(): void
    {
        $this->get($this->at('index_date', ['date' => now()->addDay()->format('Y-m-d')]))->assertNotFound();

        $this->everyDay();
        $day = $this->event->getStartDateTime(null, true, 'America/New_York')->addDay()->format('Y-m-d');
        $this->get($this->at('index'))->assertNotFound();
        $this->get($this->at('index_date', ['date' => '2026-13-45']))->assertNotFound();
        $this->get($this->at('index_date', ['date' => now()->subYear()->format('Y-m-d')]))->assertNotFound();

        $here = $this->offer(['event_date' => $day]);
        $this->offer(['event_date' => Carbon::parse($day)->addDay()->format('Y-m-d')]);
        $page = $this->get($this->at('index_date', ['date' => $day]))->assertOk()->original->getData();
        $this->assertSame([$here->id], $page['offers']->pluck('id')->all());
        $this->assertSame($day, $page['date']);
        $this->assertTrue($page['isRecurring']);
    }

    public function test_what_the_board_shows(): void
    {
        $old = $this->offer(['direction' => 'from_event']);
        DB::table('carpool_offers')->where('id', $old->id)->update(['created_at' => now()->subHour()]);
        $new = $this->offer(['user_id' => $this->rider->id]);
        $this->offer(['status' => 'cancelled', 'user_id' => $this->owner->id]);
        $third = $this->person('third@gmail.com');
        $fourth = $this->person('fourth@gmail.com');
        $this->ask($old, $third, 'approved');
        $mine = $this->ask($old, $this->rider, 'pending');
        $this->ask($new, $third, 'cancelled');
        foreach ([[$this->driver, 4], [$this->driver, 2], [$third, 5], [$this->rider, 3], [$fourth, 1]] as $i => [$of, $rating]) {
            CarpoolReview::create(['carpool_offer_id' => $i % 2 ? $old->id : $new->id, 'reviewer_user_id' => $i < 2 ? $this->owner->id : $fourth->id, 'reviewed_user_id' => $of->id, 'rating' => $rating]);
        }

        // What they asked for and said on another event's board is that board's.
        $elsewhere = $this->offer(['event_id' => $this->createEvent($this->role)->id]);
        $this->ask($elsewhere, $this->rider);
        CarpoolReview::create(['carpool_offer_id' => $elsewhere->id, 'reviewer_user_id' => $fourth->id, 'reviewed_user_id' => $this->rider->id, 'rating' => 3]);

        $this->assertCount(0, $this->actingAs($fourth)->get($this->at('index'))->original->getData()['myReviews'], 'nothing is rated before it is over');
        $page = $this->actingAs($this->rider)->get($this->at('index'))->assertOk()->original->getData();

        $this->assertSame([$new->id, $old->id], $page['offers']->pluck('id')->all());
        $this->assertSame([$new->id], $page['myOffers']->pluck('id')->values()->all());
        $this->assertSame([$old->id => $mine->id], $page['myRequests']->map->id->all());
        $this->assertFalse($page['eventEnded']);
        $this->assertFalse($page['isRecurring']);
        $this->assertNull($page['date']);
        $this->assertSame($this->rider->id, $page['user']->id);
        $this->assertCount(0, $page['myReviews']);
        $this->assertSame($this->role->id, $page['role']->id);
        $this->assertSame($this->event->id, $page['event']->id);
        // The people on the board, riders waiting and riders approved among them, and nobody else.
        ksort($page['carpoolRatings']);
        $this->assertSame([$this->driver->id, $this->rider->id, $third->id], array_keys($page['carpoolRatings']));
        $this->assertEquals(3, $page['carpoolRatings'][$this->driver->id]['rating']);
        $this->assertEquals(2, $page['carpoolRatings'][$this->driver->id]['count']);

        // A request that was withdrawn is as though it never was.
        $seen = $this->actingAs($third)->get($this->at('index'))->original->getData();
        $this->assertSame([$old->id], $seen['myRequests']->keys()->all());

        auth()->logout();
        $guest = $this->get($this->at('index'))->assertOk()->original->getData();
        $this->assertCount(0, $guest['myOffers']);
        $this->assertCount(0, $guest['myRequests']);

        // Once it is over, what this person has said of the others.
        $this->inThePast();
        $over = $this->actingAs($fourth)->get($this->at('index'))->original->getData();
        $this->assertTrue($over['eventEnded']);
        $this->assertCount(3, $over['myReviews']);
        $this->assertCount(2, $this->actingAs($this->owner)->get($this->at('index'))->original->getData()['myReviews']);
        auth()->logout();
        $this->assertCount(0, $this->get($this->at('index'))->original->getData()['myReviews']);
    }

    public function test_the_boards_typefaces_are_its_schedules(): void
    {
        DB::table('roles')->where('id', $this->role->id)->update(['font_family' => 'Roboto']);
        $this->assertSame(['Roboto'], array_values($this->get($this->at('index'))->original->getData()['fonts']));
    }

    public function test_agreeing_to_the_disclaimer(): void
    {
        $new = $this->person('new@gmail.com', false);

        $this->as(null)->post($this->at('agree_disclaimer'), ['agree' => 1])->assertForbidden();
        $this->as($new)->post($this->at('agree_disclaimer'), [])->assertSessionHasErrors('agree');
        $this->assertNull($new->fresh()->carpool_agreed_at);
        $this->said($this->as($new)->post($this->at('agree_disclaimer'), ['agree' => 1]), 'carpool_disclaimer_agreed', 'success');
        $this->assertNotNull($new->fresh()->carpool_agreed_at);
    }

    private const RIDE = ['direction' => 'to_event', 'city' => 'Haifa', 'total_spots' => 3, 'departure_time' => '17:30', 'meeting_point' => 'The gate', 'note' => 'No pets'];

    public function test_offering_a_ride(): void
    {
        $this->as(null)->post($this->at('store_offer'), self::RIDE)->assertForbidden();
        $this->said($this->as($this->person('new@gmail.com', false))->post($this->at('store_offer'), self::RIDE), 'carpool_must_agree');
        $this->assertSame(0, CarpoolOffer::count());

        $this->said($this->as($this->driver)->post($this->at('store_offer'), self::RIDE + ['event_date' => now()->addDay()->format('Y-m-d')]), 'carpool_offer_created', 'success');
        $this->assertTrue(session('has_carpool_activity'));
        $offer = CarpoolOffer::sole();
        $this->assertSame([$this->event->id, $this->driver->id, $this->role->id, null, 'to_event', 'Haifa', 'The gate', 3, 'No pets', 'active'], [
            $offer->event_id, $offer->user_id, $offer->role_id, $offer->event_date, $offer->direction, $offer->city, $offer->meeting_point, $offer->total_spots, $offer->note, $offer->status,
        ]);
        $this->assertStringStartsWith('17:30', $offer->departure_time);
        $this->assertSame([], $this->mailed());

        // One a direction, and there and back is both.
        $this->said($this->as($this->driver)->post($this->at('store_offer'), self::RIDE), 'carpool_duplicate_offer');
        $this->said($this->as($this->driver)->post($this->at('store_offer'), ['direction' => 'round_trip'] + self::RIDE), 'carpool_duplicate_offer');
        $this->said($this->as($this->driver)->post($this->at('store_offer'), ['direction' => 'from_event'] + self::RIDE), 'carpool_offer_created', 'success');
        $offer->update(['status' => 'cancelled']);
        $this->said($this->as($this->driver)->post($this->at('store_offer'), self::RIDE), 'carpool_offer_created', 'success');
        $this->said($this->as($this->rider)->post($this->at('store_offer'), ['direction' => 'round_trip'] + self::RIDE), 'carpool_offer_created', 'success');
        $this->said($this->as($this->rider)->post($this->at('store_offer'), self::RIDE), 'carpool_duplicate_offer');
        $this->said($this->as($this->rider)->post($this->at('store_offer'), ['direction' => 'from_event'] + self::RIDE), 'carpool_duplicate_offer');
    }

    public function test_offering_a_ride_to_one_night_of_a_series(): void
    {
        $this->everyDay();
        $day = $this->event->getStartDateTime(null, true, 'America/New_York')->addDay();
        $post = fn (?string $date) => $this->as($this->driver)->post($this->at('store_offer'), ['event_date' => $date] + self::RIDE);

        $this->said($post(null), 'carpool_date_required');
        $this->said($post(now()->subYear()->format('Y-m-d')), 'carpool_invalid_date');
        $this->said($post($day->format('Y-m-d')), 'carpool_offer_created', 'success');
        $this->said($post($day->format('Y-m-d')), 'carpool_duplicate_offer');
        $this->said($post($day->copy()->addDay()->format('Y-m-d')), 'carpool_offer_created', 'success');
        $this->assertSame($day->format('Y-m-d'), CarpoolOffer::orderBy('id')->first()->event_date->format('Y-m-d'));
    }

    public function test_a_ride_there_ends_when_the_event_begins_and_a_ride_home_when_it_ends(): void
    {
        $this->underWay();
        $post = fn (string $direction) => $this->as($this->driver)->post($this->at('store_offer'), ['direction' => $direction] + self::RIDE);

        $this->said($post('to_event'), 'carpool_event_started');
        $this->said($post('round_trip'), 'carpool_event_started');
        $this->said($post('from_event'), 'carpool_offer_created', 'success');

        $this->inThePast();
        $this->said($post('from_event'), 'carpool_event_ended');
        $this->assertSame(1, CarpoolOffer::count());
    }

    public function test_the_driver_cancels_a_ride(): void
    {
        $offer = $this->offer();
        $waiting = $this->ask($offer, $this->rider);
        $third = $this->person('third@gmail.com');
        $approved = $this->ask($offer, $third, 'approved');
        $declined = $this->ask($offer, $this->person('fourth@gmail.com'), 'declined');
        $cancel = fn (?User $user) => $this->as($user)->post($this->at('cancel_offer', ['offer_hash' => $offer]));

        $cancel(null)->assertForbidden();
        $cancel($this->rider)->assertForbidden();
        $cancel($this->owner)->assertForbidden();
        $this->said($cancel($this->driver), 'carpool_offer_cancelled', 'success');

        $this->assertSame('cancelled', $offer->fresh()->status);
        $this->assertSame(['cancelled', 'cancelled', 'declined'], [$waiting->fresh()->status, $approved->fresh()->status, $declined->fresh()->status]);
        $this->assertSame([
            ['carpool_offer_cancelled', 'third@gmail.com', $approved->id, $this->role->id, 'en'],
            ['carpool_offer_cancelled', 'rider@gmail.com', $waiting->id, $this->role->id, 'en'],
        ], $this->mailed());

        $this->said($cancel($this->driver), 'carpool_offer_not_available');
        $this->assertCount(2, $this->mailed());
    }

    public function test_nothing_is_cancelled_or_answered_once_the_event_is_over(): void
    {
        $offer = $this->offer();
        $request = $this->ask($offer, $this->rider);
        $this->inThePast();

        $this->said($this->as($this->driver)->post($this->at('cancel_offer', ['offer_hash' => $offer])), 'carpool_event_ended');
        $this->said($this->as($this->driver)->post($this->at('update_spots', ['offer_hash' => $offer]), ['total_spots' => 4]), 'carpool_event_ended');
        $this->said($this->as($this->rider)->post($this->at('cancel_request', ['request_hash' => $request])), 'carpool_event_ended');
        $this->said($this->as($this->driver)->post($this->at('approve', ['offer_hash' => $offer, 'request_hash' => $request])), 'carpool_event_ended');
        $this->said($this->as($this->driver)->post($this->at('decline', ['offer_hash' => $offer, 'request_hash' => $request])), 'carpool_event_ended');
        $this->assertSame(['active', 2, 'pending'], [$offer->fresh()->status, $offer->fresh()->total_spots, $request->fresh()->status]);
        $this->assertSame([], $this->mailed());
    }

    public function test_another_events_ride_is_not_found_here(): void
    {
        $elsewhere = $this->createEvent($this->role);
        $offer = $this->offer(['event_id' => $elsewhere->id]);
        $request = $this->ask($offer, $this->rider);
        $here = $this->offer();

        foreach ([
            ['cancel_offer', ['offer_hash' => $offer], $this->driver, []],
            ['update_spots', ['offer_hash' => $offer], $this->driver, ['total_spots' => 4]],
            ['request_ride', ['offer_hash' => $offer], $this->owner->fresh(), []],
            ['cancel_request', ['request_hash' => $request], $this->rider, []],
            ['approve', ['offer_hash' => $offer, 'request_hash' => $request], $this->driver, []],
            ['decline', ['offer_hash' => $offer, 'request_hash' => $request], $this->driver, []],
            // The ride is this event's, and the request another ride's.
            ['approve', ['offer_hash' => $here, 'request_hash' => $request], $this->driver, []],
            ['decline', ['offer_hash' => $here, 'request_hash' => $request], $this->driver, []],
            ['store_review', ['offer_hash' => $offer], $this->driver, ['reviewed_user_id' => 'x', 'rating' => 5]],
            ['report', ['offer_hash' => $offer, 'user_hash' => $this->driver], $this->rider, ['reason' => 'x']],
            ['cancel_offer', ['offer_hash' => 'no-such-id'], $this->driver, []],
        ] as [$name, $parameters, $user, $fields]) {
            $user->forceFill(['carpool_agreed_at' => now()])->save();
            $this->as($user)->post($this->at($name, $parameters), $fields)->assertNotFound();
        }

        $this->assertSame(['active', 'pending'], [$offer->fresh()->status, $request->fresh()->status]);
        $this->assertSame(1, CarpoolRequest::count());
    }

    public function test_the_driver_changes_how_many_fit(): void
    {
        $offer = $this->offer();
        $this->ask($offer, $this->rider, 'approved');
        $this->ask($offer, $this->person('third@gmail.com'), 'approved');
        $this->ask($offer, $this->person('fourth@gmail.com'));
        $post = fn (?User $user, $spots) => $this->as($user)->post($this->at('update_spots', ['offer_hash' => $offer]), ['total_spots' => $spots]);

        $post(null, 5)->assertForbidden();
        $post($this->rider, 5)->assertForbidden();
        $post($this->driver, 11)->assertSessionHasErrors('total_spots');
        $post($this->driver, 0)->assertSessionHasErrors('total_spots');
        $this->said($post($this->driver, 1), 'carpool_spots_below_approved');
        $this->said($post($this->driver, 2), 'carpool_spots_updated', 'success');
        $this->said($post($this->driver, 5), 'carpool_spots_updated', 'success');
        $this->assertSame(5, $offer->fresh()->total_spots);

        $offer->update(['status' => 'cancelled']);
        $this->said($post($this->driver, 3), 'carpool_offer_not_available');
        $this->assertSame(5, $offer->fresh()->total_spots);
    }

    public function test_asking_for_a_ride(): void
    {
        $offer = $this->offer(['total_spots' => 1]);
        $post = fn (?User $user, array $fields = []) => $this->as($user)->post($this->at('request_ride', ['offer_hash' => $offer]), $fields);

        // Turned down by another driver, which is that ride's answer and not this one's.
        $other = $this->ask($this->offer(['direction' => 'from_event']), $this->rider, 'declined');
        // And somebody else this driver turned down.
        $theirs = $this->ask($offer, $this->person('sixth@gmail.com'), 'declined');

        $post(null)->assertForbidden();
        $this->said($post($this->person('new@gmail.com', false)), 'carpool_must_agree');
        $this->said($post($this->driver), 'carpool_cannot_request_own');
        $post($this->rider, ['message' => str_repeat('x', 501)])->assertSessionHasErrors('message');
        $this->assertSame(2, CarpoolRequest::count());

        $this->said($post($this->rider, ['message' => 'Two bags']), 'carpool_request_sent', 'success');
        $this->assertTrue(session('has_carpool_activity'));
        $this->assertSame(['declined', 'declined'], [$other->fresh()->status, $theirs->fresh()->status]);
        $other->delete();
        $theirs->delete();
        $request = CarpoolRequest::sole();
        $this->assertSame([$offer->id, $this->rider->id, 'Two bags', 'pending'], [$request->carpool_offer_id, $request->user_id, $request->message, $request->fresh()->status]);
        $this->assertSame([['carpool_ride_requested', 'driver@gmail.com', $request->id, $this->role->id, 'en']], $this->mailed());

        $this->said($post($this->rider), 'carpool_already_requested');

        // Withdrawn, or turned down, and asked again: the same row, waiting again.
        foreach (['cancelled', 'declined'] as $status) {
            $request->update(['status' => $status, 'reminder_sent_at' => now()]);
            $this->said($post($this->rider, ['message' => 'Again '.$status]), 'carpool_request_sent', 'success');
            $this->assertSame(['pending', 'Again '.$status, null], [$request->fresh()->status, $request->fresh()->message, $request->fresh()->reminder_sent_at]);
        }
        $this->assertSame(1, CarpoolRequest::count());
        $this->assertCount(3, $this->mailed());

        $request->update(['status' => 'approved']);
        $this->said($post($this->person('third@gmail.com')), 'carpool_offer_full');
        $offer->update(['status' => 'cancelled']);
        $this->said($post($this->person('fourth@gmail.com')), 'carpool_offer_not_available');
        $this->assertSame(1, CarpoolRequest::count());
    }

    public function test_a_ride_there_cannot_be_asked_for_once_it_began(): void
    {
        $there = $this->offer();
        $both = $this->offer(['direction' => 'round_trip']);
        $home = $this->offer(['direction' => 'from_event']);
        $post = fn (CarpoolOffer $offer) => $this->as($this->rider)->post($this->at('request_ride', ['offer_hash' => $offer]));

        $this->underWay();
        $this->said($post($there), 'carpool_event_started');
        $this->said($post($both), 'carpool_event_started');
        $this->said($post($home), 'carpool_request_sent', 'success');
        $this->inThePast();
        $this->said($post($home), 'carpool_event_ended');
    }

    public function test_a_rider_cancels(): void
    {
        $offer = $this->offer();
        $waiting = $this->ask($offer, $this->rider);
        $third = $this->person('third@gmail.com');
        $approved = $this->ask($offer, $third, 'approved');
        $post = fn (?User $user, CarpoolRequest $request) => $this->as($user)->post($this->at('cancel_request', ['request_hash' => $request]));

        $post(null, $waiting)->assertForbidden();
        $post($this->driver, $waiting)->assertForbidden();

        $this->said($post($this->rider, $waiting), 'carpool_request_cancelled', 'success');
        $this->assertSame('cancelled', $waiting->fresh()->status);
        $this->assertSame([], $this->mailed());

        // The driver had said yes, so the driver is told.
        $this->said($post($third, $approved), 'carpool_request_cancelled', 'success');
        $this->assertSame([['carpool_request_cancelled', 'driver@gmail.com', $approved->id, $this->role->id, 'en']], $this->mailed());

        $this->said($post($third, $approved), 'carpool_request_already_cancelled');
        $waiting->update(['status' => 'declined']);
        $this->said($post($this->rider, $waiting), 'carpool_request_already_cancelled');
        $this->assertSame('declined', $waiting->fresh()->status);
    }

    public function test_the_driver_answers(): void
    {
        $offer = $this->offer(['total_spots' => 1]);
        $first = $this->ask($offer, $this->rider);
        $second = $this->ask($offer, $this->person('third@gmail.com'));
        $third = $this->ask($offer, $this->person('fourth@gmail.com'));
        $post = fn (?User $user, string $how, CarpoolRequest $request) => $this->as($user)->post($this->at($how, ['offer_hash' => $offer, 'request_hash' => $request]));

        foreach (['approve', 'decline'] as $how) {
            $post(null, $how, $first)->assertForbidden();
            $post($this->rider, $how, $first)->assertForbidden();
            $post($this->owner, $how, $first)->assertForbidden();
        }

        $this->said($post($this->driver, 'approve', $first), 'carpool_request_approved', 'success');
        $this->said($post($this->driver, 'approve', $second), 'carpool_offer_full');
        $this->said($post($this->driver, 'decline', $second), 'carpool_request_declined', 'success');
        $this->assertSame(['approved', 'declined', 'pending'], [$first->fresh()->status, $second->fresh()->status, $third->fresh()->status]);
        $this->assertSame([
            ['carpool_request_approved', 'rider@gmail.com', $first->id, $this->role->id, 'en'],
            ['carpool_request_declined', 'third@gmail.com', $second->id, $this->role->id, 'en'],
        ], $this->mailed());

        $this->said($post($this->driver, 'approve', $first), 'carpool_request_not_pending');
        $this->said($post($this->driver, 'decline', $first), 'carpool_request_not_pending');
        $this->said($post($this->driver, 'decline', $second), 'carpool_request_not_pending');

        $offer->update(['status' => 'cancelled', 'total_spots' => 5]);
        $this->said($post($this->driver, 'approve', $third), 'carpool_offer_cancelled');
        $this->assertSame('pending', $third->fresh()->status);
        $this->said($post($this->driver, 'decline', $third), 'carpool_request_declined', 'success');
    }

    public function test_rating_each_other(): void
    {
        $offer = $this->offer();
        $this->ask($offer, $this->rider, 'approved');
        $waiting = $this->person('third@gmail.com');
        $this->ask($offer, $waiting);
        $post = fn (?User $user, $of, int $rating = 5) => $this->as($user)->post($this->at('store_review', ['offer_hash' => $offer]), ['reviewed_user_id' => $of instanceof User ? UrlUtils::encodeId($of->id) : $of, 'rating' => $rating, 'comment' => 'On time']);

        $this->said($post($this->rider, $this->driver), 'carpool_review_not_yet');
        $this->inThePast();

        $post(null, $this->driver)->assertForbidden();
        $post($waiting, $this->driver)->assertForbidden();
        $post($this->rider, 'no-such-id')->assertNotFound();
        $post($this->rider, $this->rider)->assertForbidden();
        $post($this->rider, $waiting)->assertForbidden();
        $post($this->driver, $waiting)->assertForbidden();
        $this->assertSame(0, CarpoolReview::count());

        $this->said($post($this->rider, $this->driver, 4), 'carpool_review_submitted', 'success');
        $this->said($post($this->driver, $this->rider), 'carpool_review_submitted', 'success');
        $this->said($post($this->rider, $this->driver), 'carpool_already_reviewed');
        $review = CarpoolReview::orderBy('id')->first();
        $this->assertSame([$offer->id, $this->rider->id, $this->driver->id, 4, 'On time'], [$review->carpool_offer_id, $review->reviewer_user_id, $review->reviewed_user_id, (int) $review->rating, $review->comment]);
        $this->assertSame(2, CarpoolReview::count());
    }

    public function test_reporting_each_other(): void
    {
        $offer = $this->offer();
        $this->ask($offer, $this->rider, 'approved');
        $waiting = $this->person('third@gmail.com');
        $this->ask($offer, $waiting);
        $post = fn (?User $user, $of) => $this->as($user)->post($this->at('report', ['offer_hash' => $offer, 'user_hash' => $of]), ['reason' => 'Never came']);

        $post(null, $this->driver)->assertForbidden();
        $post($waiting, $this->driver)->assertForbidden();
        $post($this->rider, 'no-such-id')->assertNotFound();
        $post($this->rider, $this->rider)->assertForbidden();
        $post($this->rider, $waiting)->assertForbidden();
        $this->assertSame(0, CarpoolReport::count());

        $this->said($post($this->rider, $this->driver), 'carpool_report_submitted', 'success');
        $this->said($post($this->driver, $this->rider), 'carpool_report_submitted', 'success');
        $this->said($post($this->rider, $this->driver), 'carpool_already_reported');
        $report = CarpoolReport::orderBy('id')->first();
        $this->assertSame([$this->rider->id, $this->driver->id, $offer->id, 'Never came'], [$report->reporter_user_id, $report->reported_user_id, $report->carpool_offer_id, $report->reason]);
    }

    public function test_the_events_own_people_take_a_ride_off_the_board(): void
    {
        $offer = $this->offer();
        $waiting = $this->ask($offer, $this->rider);
        $approved = $this->ask($offer, $this->person('third@gmail.com'), 'approved');
        $declined = $this->ask($offer, $this->person('fourth@gmail.com'), 'declined');
        $remove = fn (User $user) => $this->as($user)->delete(route('carpool.admin_remove_offer', ['subdomain' => $this->role->subdomain, 'offer_hash' => UrlUtils::encodeId($offer->id)]));

        $this->said($remove($this->driver), 'not_authorized');
        $this->assertSame('active', $offer->fresh()->status);

        $remove($this->owner)->assertRedirect(url('/came/from').'#section-carpool')->assertSessionHas('message', __('messages.carpool_offer_removed'));
        $this->assertSame(['cancelled', 'cancelled', 'cancelled', 'declined'], [$offer->fresh()->status, $waiting->fresh()->status, $approved->fresh()->status, $declined->fresh()->status]);
        $this->assertSame([
            ['carpool_offer_cancelled', 'third@gmail.com', $approved->id, $this->role->id, 'en'],
            ['carpool_offer_cancelled', 'rider@gmail.com', $waiting->id, $this->role->id, 'en'],
        ], $this->mailed());

        // Asked for again, it is taken off again, and says so.
        $late = $this->ask($offer, $this->person('fifth@gmail.com'));
        $remove($this->owner)->assertSessionHas('message', __('messages.carpool_offer_removed'));
        $this->assertSame('cancelled', $late->fresh()->status);
        $this->assertCount(3, $this->mailed());
    }

    /** A ride whose schedule is gone is taken off without a word: there is nobody to send as. */
    public function test_a_ride_with_no_schedule_is_taken_off_in_silence(): void
    {
        $offer = $this->offer(['role_id' => null]);
        $this->ask($offer, $this->rider, 'approved');

        $this->as($this->owner)->delete(route('carpool.admin_remove_offer', ['subdomain' => $this->role->subdomain, 'offer_hash' => UrlUtils::encodeId($offer->id)]))->assertSessionHas('message');
        $this->assertSame('cancelled', $offer->fresh()->status);
        $this->assertSame([], $this->mailed());
    }

    public function test_the_events_own_people_dismiss_a_report(): void
    {
        $offer = $this->offer();
        $report = CarpoolReport::create(['reporter_user_id' => $this->rider->id, 'reported_user_id' => $this->driver->id, 'carpool_offer_id' => $offer->id, 'reason' => 'x']);
        $dismiss = fn (User $user) => $this->as($user)->delete(route('carpool.admin_dismiss_report', ['subdomain' => $this->role->subdomain, 'report_hash' => UrlUtils::encodeId($report->id)]));

        $this->said($dismiss($this->rider), 'not_authorized');
        $this->assertSame(1, CarpoolReport::count());
        $dismiss($this->owner)->assertRedirect(url('/came/from').'#section-carpool')->assertSessionHas('message', __('messages.carpool_report_dismissed'));
        $this->assertSame(0, CarpoolReport::count());
    }

    public function test_my_rides(): void
    {
        $old = $this->offer();
        DB::table('carpool_offers')->where('id', $old->id)->update(['created_at' => now()->subHour()]);
        $new = $this->offer(['direction' => 'from_event', 'status' => 'cancelled']);
        $theirs = $this->offer(['user_id' => $this->rider->id]);
        $asked = $this->ask($theirs, $this->driver);
        $before = $this->ask($this->offer(['user_id' => $this->rider->id, 'direction' => 'from_event']), $this->driver);
        DB::table('carpool_requests')->where('id', $before->id)->update(['created_at' => now()->subHour()]);
        $this->ask($old, $this->rider);

        $page = $this->actingAs($this->driver)->get(route('my_carpools'))->assertOk()->original->getData();
        $this->assertSame([$new->id, $old->id], $page['myOffers']->pluck('id')->all());
        $this->assertSame([$asked->id, $before->id], $page['myRequests']->pluck('id')->all());
        $this->assertSame($this->driver->id, $page['user']->id);
    }

    public function test_who_is_never_mailed(): void
    {
        $cancel = function () {
            $offer = $this->offer();
            $this->ask($offer, $this->rider->fresh());
            $this->as($this->driver)->post($this->at('cancel_offer', ['offer_hash' => $offer]))->assertSessionHas('success');
        };

        // An install that only logs its mail.
        config(['mail.default' => 'log']);
        $cancel();
        $this->assertSame([], $this->mailed());

        // On hosted, a schedule that does not send its own.
        config(['app.hosted' => true, 'mail.default' => 'smtp']);
        $cancel();
        $this->assertSame([], $this->mailed());

        config(['app.hosted' => false]);
        $cancel();
        $this->assertCount(1, $this->mailed());

        // In the reader's language.
        $this->rider->update(['language_code' => 'fr']);
        $cancel();
        $this->assertSame('fr', $this->mailed()[1][4]);
    }
}
