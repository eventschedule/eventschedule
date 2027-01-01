<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A schedule has rights over somebody else's event only where somebody ran the schedule when the
 * event was put on it, or where the event's own people agreed to it later (App\Services\Events\LinkRights).
 *
 * A name typed into the event form makes a schedule nobody runs, and the event is on it at once,
 * because there is nobody to ask. Whoever comes to run that schedule later, by whatever door, has
 * the event on their page and nothing else: not its buyers, not its orders, not its form, not its door.
 */
class LinkRightsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private User $organizer;

    private Role $act;

    private Event $event;

    private Role $hall;

    private Sale $unpaid;

    private Sale $paid;

    /** An organizer's ticketed event at a venue that is only a name they typed. */
    private function eventAtATypedVenue(): void
    {
        $this->organizer = $this->createOwner();
        $this->act = $this->createRole($this->organizer, 'talent', ['name' => 'The Act', 'country_code' => 'us']);

        $this->postCreateEvent($this->organizer, $this->act, [
            'name' => 'The Organizers Show',
            'starts_at' => now()->addDays(7)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'venue_name' => 'Harbour Hall',
            'venue_city' => 'Springfield',
            'venue_country_code' => 'us',
        ])->assertSessionHasNoErrors();

        $this->event = $this->latestEvent();
        Event::whereKey($this->event->id)->update(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash']);
        $this->event = $this->event->fresh();

        $this->hall = $this->event->venue;
        $this->assertSame('Harbour Hall', $this->hall->name);
        $this->assertFalse($this->hall->hasRealOwner(), 'sanity check: nobody runs the typed venue');
        $this->assertSame(1, (int) $this->hall->pivot->is_accepted, 'sanity check: there was nobody to ask');

        $ticket = $this->createTicket($this->event, ['type' => 'GA', 'price' => 20]);
        $this->unpaid = $this->createSale($this->event, $this->act, ['name' => 'Unpaid Buyer', 'email' => 'unpaid.buyer@gmail.com', 'status' => 'unpaid', 'payment_method' => 'cash', 'payment_amount' => 20], $ticket);
        $this->paid = $this->createSale($this->event, $this->act, ['name' => 'Paid Buyer', 'email' => 'paid.buyer@gmail.com', 'status' => 'paid', 'payment_method' => 'cash', 'payment_amount' => 20], $ticket);
    }

    /** Somebody comes to run the venue. Returns them and the schedule they now run it as. */
    private function comesToRun(string $door): array
    {
        $person = $this->createOwner();

        if ($door === 'tidying') {
            $curator = $this->createCurator($person, ['country_code' => 'us']);
            $own = $this->createRole($person, 'venue', ['name' => 'Harbour Hall', 'country_code' => 'us']);
            $ownEvent = $this->createEvent($own, ['creator_role_id' => $own->id]);

            foreach ([$this->event, $ownEvent] as $listed) {
                $this->actingAs($person)->post(route('event.curate', ['subdomain' => $curator->subdomain, 'hash' => UrlUtils::encodeId($listed->id)]));
            }

            $this->actingAs($person)->post(route('role.merge_venues_group', ['subdomain' => $curator->subdomain]), [
                'target_id' => UrlUtils::encodeId($own->id),
                'source_ids' => [UrlUtils::encodeId($this->hall->id)],
            ]);
            $this->assertTrue((bool) $this->hall->fresh()->is_deleted, 'sanity check: the two venues are one');
            $schedule = $own;
        } elseif ($door === 'import') {
            $curator = $this->createCurator($person);
            $this->actingAs($person)->postJson(route('event.import', ['subdomain' => $curator->subdomain]), $this->eventPayload([
                'name' => 'Imported Event',
                'venue_name' => 'Harbour Hall',
                'venue_city' => 'Springfield',
                'venue_country_code' => 'us',
                'claim_venue_ownership' => true,
            ]))->assertOk();
            $schedule = $this->hall;
        } elseif ($door === 'email') {
            Role::whereKey($this->hall->id)->update(['email' => $person->email]);
            $this->assertTrue((new AccountClaims($person))->claimRolesByEmail());
            $schedule = $this->hall;
        } else {
            Role::whereKey($this->hall->id)->update(['phone' => '+12025550123']);
            $this->assertTrue((new AccountClaims($person))->claimRolesByPhone('+12025550123'));
            $schedule = $this->hall;
        }

        $person = $person->fresh();
        $schedule = $schedule->fresh();
        $this->assertTrue($person->isEditor($schedule->subdomain), 'sanity check: they run the venue now');
        $this->assertSame(1, (int) DB::table('event_role')->where('role_id', $schedule->id)->where('event_id', $this->event->id)->value('is_accepted'), 'the event stays listed on the venue');

        return [$person, $schedule];
    }

    public static function doors(): array
    {
        return [
            'two venues of one name made one' => ['tidying'],
            'I manage this venue' => ['import'],
            'the address on the venue' => ['email'],
            'the number on the venue' => ['phone'],
        ];
    }

    private function keyFor(User $user): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $user->api_key = substr(hash('sha256', $raw), 0, 8);
        $user->api_key_hash = Hash::make($raw);
        $user->save();

        return ['X-API-Key' => $raw];
    }

    #[DataProvider('doors')]
    public function test_the_orders_stay_the_organizers(string $door): void
    {
        $this->eventAtATypedVenue();
        [$person] = $this->comesToRun($door);

        $this->actingAs($person)->get(route('sales'))->assertOk()
            ->assertDontSee('paid.buyer@gmail.com')->assertDontSee('Unpaid Buyer');
        $export = $this->actingAs($person)->get(route('sales.export'));
        $this->assertStringNotContainsString('paid.buyer@gmail.com', $export->baseResponse instanceof StreamedResponse ? $export->streamedContent() : (string) $export->getContent());
        $this->actingAs($person)->getJson(route('checkin.stats', ['event_id' => UrlUtils::encodeId($this->event->id)]))->assertForbidden();

        $key = $this->keyFor($person);
        $this->getJson('/api/sales', $key)->assertOk()->assertJsonMissing(['email' => 'paid.buyer@gmail.com']);
        $this->getJson('/api/sales/'.UrlUtils::encodeId($this->paid->id), $key)->assertForbidden();
    }

    #[DataProvider('doors')]
    public function test_an_order_is_not_theirs_to_mark_paid_or_refund(string $door): void
    {
        $this->eventAtATypedVenue();
        [$person] = $this->comesToRun($door);

        $this->actingAs($person)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($this->unpaid->id)]), ['action' => 'mark_paid'])->assertForbidden();
        $this->actingAs($person)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($this->paid->id)]), ['action' => 'refund'])->assertForbidden();

        $key = $this->keyFor($person);
        $this->putJson('/api/sales/'.UrlUtils::encodeId($this->unpaid->id), ['action' => 'mark_paid'], $key)->assertForbidden();
        $this->putJson('/api/sales/'.UrlUtils::encodeId($this->paid->id), ['action' => 'refund'], $key)->assertForbidden();

        $this->assertSame('unpaid', $this->unpaid->fresh()->status);
        $this->assertSame('paid', $this->paid->fresh()->status);
    }

    #[DataProvider('doors')]
    public function test_the_event_is_not_theirs_to_open_or_change(string $door): void
    {
        $this->eventAtATypedVenue();
        [$person, $schedule] = $this->comesToRun($door);

        $this->actingAs($person)->get(route('event.edit', ['subdomain' => $schedule->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]))->assertRedirect();
        $this->putUpdateEvent($person, $schedule, $this->event, ['name' => 'Rewritten']);

        $key = $this->keyFor($person);
        $this->getJson('/api/events/'.UrlUtils::encodeId($this->event->id), $key)->assertForbidden();
        $this->putJson('/api/events/'.UrlUtils::encodeId($this->event->id), ['name' => 'Rewritten'], $key)->assertForbidden();
        $this->getJson('/api/events', $key)->assertOk()->assertJsonMissing(['name' => 'The Organizers Show']);

        $this->assertSame('The Organizers Show', $this->event->fresh()->name);
    }

    #[DataProvider('doors')]
    public function test_the_tickets_are_not_theirs_to_scan(string $door): void
    {
        $this->eventAtATypedVenue();
        [$person, $schedule] = $this->comesToRun($door);
        $viewer = $this->createOwner();
        $this->followRole($viewer, $schedule, 'viewer');

        foreach ([$person, $viewer->fresh()] as $somebody) {
            $answer = $this->actingAs($somebody)->postJson(route('ticket.scanned', [
                'event_id' => UrlUtils::encodeId($this->event->id),
                'secret' => $this->paid->secret,
            ]))->assertOk()->json();

            $this->assertSame('unauthorized', $answer['reason'] ?? null);
            $this->assertNotContains('The Organizers Show', collect($this->get(route('ticket.scan'))->assertOk()->viewData('events'))->pluck('name')->all());
        }
    }
}
