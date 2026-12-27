<?php

namespace Tests\Feature;

use App\Actions\Audience\ConfirmSubscription;
use App\Actions\Schedules\FollowSchedule;
use App\Jobs\SendWebhook;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\User;
use App\Services\Outbound\ScheduleWebhooks;
use App\Services\Ticketing\AudienceOptIn;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The webhooks about a schedule: event.requested, follower.created and subscriber.confirmed. Each
 * is sent once, to the account that owns the schedule, and carries what that owner can read in the
 * admin portal and nothing else.
 */
class ScheduleWebhooksTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
        Bus::fake([SendWebhook::class]);

        $this->owner = $this->createOwner();
        $this->listen($this->owner);
    }

    private function listen(User $user, ?array $types = null): void
    {
        $user->webhooks()->create(['url' => 'https://example.test/hook/'.$user->id, 'secret' => 'shh', 'event_types' => $types]);
    }

    private function schedule(array $attrs = [], string $type = 'curator', ?User $owner = null): Role
    {
        return $this->createRole($owner ?? $this->owner, $type, $attrs + [
            'name' => 'Town Calendar',
            'accept_requests' => true,
            'require_account' => false,
            'require_approval' => true,
            'event_request_form' => 'booking',
        ]);
    }

    /** @return list<array{0: string, 1: array}> address and payload of each delivery of $type */
    private function sent(string $type): array
    {
        return Bus::dispatchedAfterResponse(SendWebhook::class)->map(function ($job) {
            $read = fn (string $name) => (new \ReflectionProperty($job, $name))->getValue($job);

            return [$read('webhook')->url, json_decode(json_encode($read('payload')), true)];
        })->filter(fn ($row) => $row[1]['event'] === $type)->values()->all();
    }

    private function onlyOne(string $type, ?User $to = null): array
    {
        $sent = $this->sent($type);
        $this->assertCount(1, $sent, $type);
        $this->assertSame('https://example.test/hook/'.($to ?? $this->owner)->id, $sent[0][0]);

        return $sent[0][1]['data'];
    }

    private function bookingForm(Role $role, array $over = [])
    {
        return $this->postJson(route('event.booking_request.store', ['subdomain' => $role->subdomain]), $over + [
            'event_name' => 'Wedding Reception',
            'date' => now()->addDays(20)->format('Y-m-d'),
            'start_time' => '19:15',
            'description' => 'Two sets.',
            'venue_name' => 'The Blue Room',
            'venue_city' => 'Springfield',
            'venue_country_code' => 'us',
            'contact_name' => 'Sam Rivera',
            'contact_email' => 'sam.rivera@gmail.com',
            'website' => '',
        ]);
    }

    public function test_a_follow_is_told_once_to_the_owner(): void
    {
        $role = $this->schedule();
        $visitor = $this->createOwner();

        foreach ([1, 2] as $time) {
            $this->actingAs($visitor)->post(route('role.follow', ['subdomain' => $role->subdomain]));
        }

        $data = $this->onlyOne('follower.created');
        $this->assertSame($visitor->email, $data['email']);
        $this->assertSame($visitor->name, $data['name']);
        $this->assertSame($role->subdomain, $data['schedule']['subdomain']);
        $this->assertSame(UrlUtils::encodeId($role->id), $data['schedule']['id']);
    }

    public function test_following_and_unfollowing_by_turns_is_told_once_a_day(): void
    {
        $role = $this->schedule();
        $visitor = $this->createOwner();
        $follow = fn (User $user) => (new FollowSchedule)->handle($user->fresh(), $role->fresh(), false);

        foreach (range(1, 4) as $time) {
            $follow($visitor);
            $visitor->roles()->detach($role->id);
        }
        $this->onlyOne('follower.created');

        $follow($this->createOwner());
        $this->assertCount(2, $this->sent('follower.created'), 'somebody else is told of');

        $this->travel(25)->hours();
        $follow($visitor);
        $this->assertCount(3, $this->sent('follower.created'));
    }

    /** A venue a calendar import made carries its importer's id, and they only follow it. */
    public function test_a_page_its_account_does_not_run_tells_it_nothing(): void
    {
        config(['app.hosted' => false]);
        $role = $this->schedule([], 'venue');
        $visitor = $this->createOwner();
        DB::table('role_user')->where('role_id', $role->id)->update(['level' => 'follower']);

        ScheduleWebhooks::followed($role->fresh(), $visitor);
        $this->assertSame([], $this->sent('follower.created'));

        DB::table('role_user')->where('role_id', $role->id)->update(['level' => 'owner']);
        ScheduleWebhooks::followed($role->fresh(), $visitor);
        $this->onlyOne('follower.created');
    }

    public function test_a_subscriber_is_told_when_confirmed_and_not_before(): void
    {
        $role = $this->schedule();
        $subscriber = RoleSubscriber::create(['role_id' => $role->id, 'email' => 'jo@gmail.com', 'name' => 'Jo', 'locale' => 'en',
            'source' => 'guest_panel', 'token' => RoleSubscriber::newToken(), 'confirm_token' => 'x']);

        $this->assertSame([], $this->sent('subscriber.confirmed'));

        (new ConfirmSubscription)->handle($role, $subscriber);

        $data = $this->onlyOne('subscriber.confirmed');
        $this->assertSame(['Jo', 'jo@gmail.com', 'guest_panel'], [$data['name'], $data['email'], $data['source']]);
        $this->assertNotNull($data['confirmed_at']);
        $this->assertStringNotContainsString($subscriber->token, json_encode($data));
        // Confirming also makes them a follower: one person, one delivery.
        $this->assertSame([], $this->sent('follower.created'));
    }

    public function test_an_opt_in_at_a_checkout_is_told_once(): void
    {
        $role = $this->schedule([], 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        foreach ([1, 2] as $purchase) {
            AudienceOptIn::captureAudienceOptIn(true, $event, 'jo@gmail.com', 'Jo');
        }

        $this->assertSame('checkout', $this->onlyOne('subscriber.confirmed')['source']);
    }

    public function test_the_booking_form_tells_the_schedule_who_asks_and_for_what(): void
    {
        $role = $this->schedule([], 'talent');

        $this->bookingForm($role)->assertOk();

        $data = $this->onlyOne('event.requested');
        $event = Event::latest('id')->first();
        $this->assertSame(UrlUtils::encodeId($event->id), $data['event_id']);
        $this->assertSame('Wedding Reception', $data['name']);
        $this->assertSame('Sam Rivera', $data['requested_by']['name']);
        $this->assertSame('sam.rivera@gmail.com', $data['requested_by']['email']);
        $this->assertSame('Two sets.', $data['message']);
        $this->assertStringContainsString($role->subdomain.'/requests', $data['review_url']);
    }

    public function test_an_event_accepted_at_once_is_no_request(): void
    {
        $this->bookingForm($this->schedule(['require_approval' => false], 'venue'))->assertOk();

        $this->assertSame([], $this->sent('event.requested'));
    }

    /** Through the API: another account's act puts its event on this venue, which has to answer. */
    public function test_a_schedule_that_adds_its_event_to_another_asks_it_once(): void
    {
        $venue = $this->schedule(['name' => 'The Hall'], 'venue');
        $act = $this->createOwner();
        $this->listen($act);
        $band = $this->schedule(['name' => 'The Nightjars'], 'talent', $act);

        $raw = 'testapikey_'.Str::random(24);
        $act->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();

        $body = ['name' => 'Autumn Tour', 'starts_at' => now()->addDays(9)->format('Y-m-d 20:00:00'), 'venue_id' => UrlUtils::encodeId($venue->id)];
        $id = $this->postJson('/api/events/'.$band->subdomain, $body, ['X-API-Key' => $raw])->assertSuccessful()->json('data.id');
        $this->putJson('/api/events/'.$id, ['name' => 'Autumn Tour, night one'], ['X-API-Key' => $raw])->assertOk();

        $data = $this->onlyOne('event.requested');
        $this->assertSame('Autumn Tour', $data['name']);
        $this->assertSame('The Hall', $data['schedule']['name']);
        // From the act's schedule, never with the address of the person who runs it.
        $this->assertSame(['name' => 'The Nightjars', 'email' => null, 'phone' => null], $data['requested_by']);
        $this->assertStringNotContainsString($act->email, json_encode($data));
    }

    public function test_a_free_schedule_a_deleted_one_and_a_webhook_for_other_events_send_nothing(): void
    {
        $visitor = $this->createOwner();
        $free = $this->createFreeRole($this->owner, 'curator');
        $this->actingAs($visitor)->post(route('role.follow', ['subdomain' => $free->subdomain]));

        $other = $this->createOwner();
        $this->listen($other, ['sale.paid']);
        $role = $this->schedule([], 'curator', $other);
        $this->actingAs($visitor)->post(route('role.follow', ['subdomain' => $role->subdomain]));

        $this->assertTrue($visitor->fresh()->isConnected($free->subdomain));
        $this->assertTrue($visitor->fresh()->isConnected($role->subdomain));
        $this->assertSame([], $this->sent('follower.created'));
    }
}
