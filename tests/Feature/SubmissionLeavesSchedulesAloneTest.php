<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as MailEvents;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event sent in from a schedule's "Submit your event" page names a performer or a venue that is
 * already here: they are put on the event as they are stored, and nothing typed is written to them.
 * What the submission itself makes is written in full, and somebody who runs the schedule the event is sent to
 * writes as from the event form.
 */
class SubmissionLeavesSchedulesAloneTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SENDERS = ['signed out', 'signed in, no account asked for', 'signed in, an account asked for'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'services.google.backend' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 40.1, 'lng' => -73.9]], 'formatted_address' => 'x', 'place_id' => 'p']]])]);
    }

    /** A performer or a venue an organizer typed, which nobody runs, that the organizer follows. */
    private function placeholder(string $type): Role
    {
        $role = $this->createRole($this->createOwner(), $type, [
            'name' => 'Stored', 'email' => 'stored@gmail.com', 'phone' => '+12125550111', 'website' => 'https://stored.example',
            'address1' => '1 Stored Street', 'city' => 'Storedtown', 'state' => 'NY', 'postal_code' => '10001', 'country_code' => 'us',
        ]);
        DB::table('role_user')->where('role_id', $role->id)->update(['level' => 'follower']);
        DB::table('roles')->where('id', $role->id)->update(['user_id' => null, 'email_verified_at' => null, 'phone_verified_at' => null]);

        return $role->fresh();
    }

    private function host(string $sender = 'signed out'): Role
    {
        return $this->createCurator($this->createOwner(), ['name' => 'Town events', 'country_code' => 'us', 'accept_requests' => true, 'require_approval' => true, 'require_account' => str_contains($sender, 'an account')]);
    }

    /** What the submission says of the schedule it names. */
    private function typed(Role $role, string $as): array
    {
        $id = UrlUtils::encodeId($role->id);

        return $as === 'a performer'
            ? ['members' => [$id => ['name' => 'Typed', 'email' => 'typed@gmail.com', 'phone' => '+12125550199', 'youtube_url' => 'https://93.184.216.34/typed']]]
            : ['venue_id' => $id, 'venue_details_editable' => 1, 'claim_venue_ownership' => 1, 'send_email_to_venue' => 1, 'venue_name' => 'Typed', 'venue_email' => 'typed@gmail.com', 'venue_phone' => '+12125550199',
                'venue_website' => 'https://typed.example', 'venue_address1' => '9 Typed Street', 'venue_city' => 'Typedtown', 'venue_state' => '', 'venue_postal_code' => '99999', 'venue_country_code' => 'ca'];
    }

    private function send(Role $host, array $body, ?User $sender = null): Event
    {
        $sender && $this->actingAs($sender);
        $this->postJson(route('event.guest_import.store', ['subdomain' => $host->subdomain]), $body + [
            'name' => 'Night', 'starts_at' => now()->addDays(9)->format('Y-m-d H:i:s'), 'duration' => 2,
        ])->assertOk()->assertJson(['success' => true]);

        return Event::where('name', 'Night')->latest('id')->firstOrFail();
    }

    private function stored(Role $role): array
    {
        return [(array) DB::table('roles')->find($role->id), DB::table('role_user')->where('role_id', $role->id)->get()->map(fn ($row) => (array) $row)->all()];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function submissions(): array
    {
        $cases = [];
        foreach (self::SENDERS as $sender) {
            foreach (['talent' => 'a performer', 'venue' => 'a venue'] as $type => $as) {
                $cases["{$as}, {$sender}"] = [$type, $as, $sender];
            }
        }

        return $cases;
    }

    /** The id is any schedule's: a venue named as a performer, or the other way round, is neither. */
    #[DataProvider('misnamed')]
    public function test_a_schedule_named_as_what_it_is_not_is_left_off_the_event(string $type, string $as): void
    {
        $role = $this->placeholder($type);
        $before = $this->stored($role);

        $event = $this->send($this->host(), $this->typed($role, $as));

        $this->assertSame($before, $this->stored($role));
        $this->assertFalse($event->roles->contains('id', $role->id));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function misnamed(): array
    {
        return ['a venue named as a performer' => ['venue', 'a performer'], 'a performer named as a venue' => ['talent', 'a venue']];
    }

    #[DataProvider('submissions')]
    public function test_a_submission_puts_a_stored_schedule_on_the_event_as_it_is(string $type, string $as, string $sender): void
    {
        Notification::fake();
        $mailed = [];
        MailEvents::listen(MessageSending::class, function (MessageSending $sending) use (&$mailed) {
            array_push($mailed, ...array_map(fn ($to) => $to->getAddress(), $sending->message->getTo()));
        });
        $role = $this->placeholder($type);
        $host = $this->host($sender);
        $before = $this->stored($role);
        $asked = Http::recorded()->count();

        $event = $this->send($host, $this->typed($role, $as), $sender === 'signed out' ? null : $this->createOwner());

        $this->assertSame($before, $this->stored($role));
        $this->assertTrue($event->roles->contains('id', $role->id));
        Notification::assertNothingSentTo($role);
        $this->assertNotContains('typed@gmail.com', $mailed);
        // Nothing typed is kept anywhere else either, and nobody was asked where it is.
        $this->assertStringNotContainsStringIgnoringCase('typed', json_encode([$event->fresh()->getAttributes(), DB::table('roles')->get()]));
        Http::assertSentCount($asked);
    }

    #[DataProvider('kinds')]
    public function test_an_address_typed_in_a_submission_is_no_claim_to_the_page(string $type, string $as): void
    {
        $role = $this->placeholder($type);
        $typed = json_decode(str_replace('"Typed"', '"Stored"', json_encode($this->typed($role, $as))), true);
        $this->send($this->host(), $typed);
        $sender = $this->createOwner();
        $sender->forceFill(['email' => 'typed@gmail.com', 'email_verified_at' => now()])->saveQuietly();

        $this->actingAs($sender)->post(route('role.claim.confirm', ['subdomain' => $role->subdomain]))->assertRedirect()->assertSessionHas('error');

        $this->assertNull($role->fresh()->user_id);
        $this->assertFalse($sender->fresh()->isEditor($role->subdomain));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function kinds(): array
    {
        return ['a performer' => ['talent', 'a performer'], 'a venue' => ['venue', 'a venue']];
    }

    public function test_what_the_submission_makes_is_written_in_full(): void
    {
        $event = $this->send($this->host(), [
            'members' => ['new_1' => ['name' => 'New act', 'email' => 'act@gmail.com', 'phone' => '']],
            'venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'venue_city' => 'Newtown', 'venue_country_code' => 'us',
        ]);

        $this->assertSame('act@gmail.com', $event->roles->firstWhere('name', 'New act')->email);
        $this->assertSame(['New hall', '9 New Street', 'Newtown'], [$event->venue->name, $event->venue->address1, $event->venue->city]);
        $this->assertNotNull($event->venue->geo_lat);
    }

    /** The address is typed by whoever sends the event: the act waits for its person to ask for it. */
    #[DataProvider('senders')]
    public function test_a_performer_a_submission_makes_is_put_in_nobodys_account(string $sender): void
    {
        $person = User::factory()->create(['email' => 'act@gmail.com', 'email_verified_at' => now(), 'default_role_id' => null]);

        $event = $this->send($this->host($sender), ['members' => ['new_1' => ['name' => 'New act', 'email' => 'act@gmail.com']]], $sender === 'signed out' ? null : $this->createOwner());

        $act = $event->roles->firstWhere('name', 'New act');
        $this->assertSame(['act@gmail.com', null, null, false], [$act->email, $act->user_id, $act->email_verified_at, $act->isClaimed()]);
        $this->assertSame([0, null], [$person->roles()->count(), $person->fresh()->default_role_id]);
    }

    /** @return array<string, array{0: string}> */
    public static function senders(): array
    {
        return array_combine(self::SENDERS, array_map(fn ($sender) => [$sender], self::SENDERS));
    }

    /** @return array<string, array{0: string}> */
    public static function runners(): array
    {
        return ['its owner' => ['owner'], 'an admin of its team' => ['admin']];
    }

    #[DataProvider('runners')]
    public function test_somebody_who_runs_the_schedule_writes_as_from_the_event_form(string $level): void
    {
        Http::fake(['noembed.com/*' => Http::response(['title' => 'Live'])]);
        foreach ([false, true] as $asksForAccount) {
            $host = $this->host($asksForAccount ? 'an account' : '');
            $sender = $level === 'owner' ? $host->user : $this->createOwner();
            $level === 'owner' || $host->users()->attach($sender->id, ['level' => $level]);
            $act = $this->placeholder('talent');
            $hall = $this->placeholder('venue');

            $this->send($host, ['members' => [UrlUtils::encodeId($act->id) => ['name' => 'Typed', 'email' => 'typed@gmail.com']]] + $this->typed($hall, 'a venue'), $sender);

            $this->assertSame(['Typed', 'typed@gmail.com'], [$act->fresh()->name, $act->fresh()->email]);
            $this->assertSame(['Typed', '9 Typed Street', 'Typedtown', 'ca'], [$hall->fresh()->name, $hall->fresh()->address1, $hall->fresh()->city, $hall->fresh()->country_code]);
        }
    }

    public function test_a_viewer_of_the_schedule_is_a_visitor_here(): void
    {
        $host = $this->host();
        $host->users()->attach(($viewer = $this->createOwner())->id, ['level' => 'viewer']);
        $hall = $this->placeholder('venue');
        $before = $this->stored($hall);

        $this->send($host, $this->typed($hall, 'a venue'), $viewer);

        $this->assertSame($before, $this->stored($hall));
    }
}
