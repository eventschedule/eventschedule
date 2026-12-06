<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendWebhook;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\Ticket;
use App\Models\Webhook;
use App\Services\Ticketing\PassRedemptionService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * App\Services\Ticketing\PassRedemptionService::redeem(), what a pass scanned at the door answers and what it
 * writes, pinned before the method is shaped into named steps (docs/REFACTOR_PLAN.md, lane 14).
 *
 * Every answer is compared whole (each property the scanner receives, in order) with the visits
 * stored on the pass and the ticket.scanned webhook, at a venue in New York whose evening event
 * starts on the next UTC day, so a date read in the wrong zone shows.
 *
 * 82 breaks were planted in the method; 71 were caught by this file and the pass tests beside it
 * (PassBookingTest, PassRedemptionStatusTest, SeatingReviewFindingsTest), four more by the last four
 * cases here. Not held, because no request can tell the planted code from the real one:
 * - `loadMissing(['saleTickets.ticket', 'event.creatorRole'])` without the event: the one sale's
 *   event is then loaded lazily, with the same answer;
 * - the venue's zone handed to matchesDate(), nextOccurrenceDate() and checkInWindow(): each falls
 *   back to the scanning event's own schedule zone, which is the zone handed in;
 * - `too_early` and its door time: the check-in window opens 24 hours before the start, and the
 *   date asked is the start's own local date, so on that date the window is always open.
 */
class PassRedemptionCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        // 22:00 in New York on 2026-07-15 is 02:00 UTC on the 16th.
        Carbon::setTestNow(Carbon::parse('2026-07-16 02:30:00', 'UTC'));
        Bus::fake([SendWebhook::class]);

        $owner = $this->createOwner();
        $this->role = $this->createRole($owner, 'venue', ['timezone' => 'America/New_York']);
        $this->event = $this->createEvent($this->role, [
            'creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'name' => 'Late Show',
            'starts_at' => '2026-07-16 02:00:00', 'duration' => 1,
        ]);
        Webhook::create([
            'user_id' => $owner->id, 'url' => 'https://example.test/hook', 'secret' => 'shh',
            'event_types' => ['ticket.scanned'], 'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function pass(array $attrs = [], ?Event $event = null): Ticket
    {
        return $this->createTicket($event ?? $this->event, array_merge([
            'type' => 'Ten Visits', 'quantity' => 100, 'price' => 50,
            'is_pass' => true, 'pass_usage_type' => 'total', 'pass_max_uses' => 3,
            'pass_valid_days' => 30, 'pass_scope' => 'this_event',
        ], $attrs));
    }

    private function holder(Ticket $pass, array $usages = [], ?Event $event = null, array $sale = []): Sale
    {
        $holder = $this->createSale($event ?? $this->event, $this->role, array_merge(['name' => 'Pat Holder', 'email' => 'pat@guests.org'], $sale), $pass);
        if ($usages !== []) {
            $line = $holder->saleTickets()->first();
            $line->pass_usages = $usages;
            $line->save();
        }

        return $holder->fresh();
    }

    /** The answer as the scanner receives it, every property in order. */
    private function scan(Sale $holder, ?Event $at = null): array
    {
        return (array) app(PassRedemptionService::class)->redeem($holder->fresh(), ($at ?? $this->event)->fresh(), Carbon::now());
    }

    private function usages(Sale $holder): array
    {
        $usages = SaleTicket::where('sale_id', $holder->id)->get()->first(fn ($line) => $line->ticket?->is_pass)?->pass_usages ?? [];

        // Ids differ from run to run; the event scanned here is named.
        return array_map(fn ($u) => (($u['event_id'] ?? null) === $this->event->id ? ['event_id' => 'this event'] : []) + $u, $usages);
    }

    private function webhooks(): array
    {
        $sent = [];
        Bus::assertDispatched(SendWebhook::class, function ($job) use (&$sent) {
            $ref = new \ReflectionProperty($job, 'payload');
            $data = (array) $ref->getValue($job)['data'];
            $id = $data['scanned_event_id'] ?? null;
            $sent[] = [$ref->getValue($job)['event'], $id === UrlUtils::encodeId($this->event->id) ? 'this event' : $id, $data['scanned_event_date'] ?? null];

            return true;
        });

        return $sent;
    }

    private function noWebhook(): void
    {
        Bus::assertNotDispatched(SendWebhook::class);
    }

    private function now(): int
    {
        return Carbon::now()->timestamp;
    }

    private const PINNED = [
        'walk up' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 2,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
            'webhooks' => [
                ['ticket.scanned', 'this event', '2026-07-15'],
            ],
        ],
        'repeat' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'already_today',
                'admits_used' => 1,
                'seats_full' => false,
                'checked_in_at' => '10:20 PM',
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784168400,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'legacy' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'already_today',
                'admits_used' => 1,
                'seats_full' => false,
                'checked_in_at' => '10:29 PM',
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784168940,
                    'date' => '2026-07-15',
                ],
            ],
        ],
        'two admits' => [
            'answers' => [
                [
                    'is_pass' => true,
                    'attendee' => 'Pat Holder',
                    'event' => 'Late Show',
                    'pass_name' => 'Ten Visits',
                    'pass_usage_type' => 'total',
                    'pass_max_uses' => 3,
                    'pass_usage_count' => 1,
                    'admits_per_event' => 2,
                    'valid_until' => 'Aug 14, 2026',
                    'date' => 'Wed, Jul 15th • 10:00 PM',
                    'pass_status' => 'valid',
                    'admits_used' => 1,
                    'pass_remaining' => 2,
                ],
                [
                    'is_pass' => true,
                    'attendee' => 'Pat Holder',
                    'event' => 'Late Show',
                    'pass_name' => 'Ten Visits',
                    'pass_usage_type' => 'total',
                    'pass_max_uses' => 3,
                    'pass_usage_count' => 1,
                    'admits_per_event' => 2,
                    'valid_until' => 'Aug 14, 2026',
                    'date' => 'Wed, Jul 15th • 10:00 PM',
                    'pass_status' => 'valid',
                    'admits_used' => 2,
                    'pass_remaining' => 2,
                ],
                [
                    'is_pass' => true,
                    'attendee' => 'Pat Holder',
                    'event' => 'Late Show',
                    'pass_name' => 'Ten Visits',
                    'pass_usage_type' => 'total',
                    'pass_max_uses' => 3,
                    'pass_usage_count' => 1,
                    'admits_per_event' => 2,
                    'valid_until' => 'Aug 14, 2026',
                    'date' => 'Wed, Jul 15th • 10:00 PM',
                    'pass_status' => 'already_today',
                    'admits_used' => 2,
                    'seats_full' => false,
                    'checked_in_at' => '10:30 PM',
                ],
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 2,
                ],
            ],
            'webhooks' => [
                ['ticket.scanned', 'this event', '2026-07-15'],
                ['ticket.scanned', 'this event', '2026-07-15'],
            ],
        ],
        'no limit' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 2,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 2,
                'pass_remaining' => 2,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784168940,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 2,
                ],
            ],
        ],
        'full house' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 2,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'already_today',
                'admits_used' => 1,
                'seats_full' => true,
                'checked_in_at' => '10:29 PM',
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784168940,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'booking' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 2,
                'admits_per_event' => 3,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 1,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784079000,
                    'date' => '2026-07-14',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 2,
                ],
            ],
            'webhooks' => [
                ['ticket.scanned', 'this event', '2026-07-15'],
            ],
        ],
        'forfeited' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 2,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 1,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784082600,
                    'date' => '2026-07-15',
                    'kind' => 'forfeited',
                    'admits' => 1,
                ],
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'limit total' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 2,
                'pass_usage_count' => 2,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'limit_reached',
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1783391400,
                    'date' => '2026-07-01',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
                [
                    'at' => 1783477800,
                    'date' => '2026-07-02',
                    'kind' => 'redemption',
                    'admits' => 1,
                    'event_id' => 999999,
                ],
            ],
        ],
        'per event' => [
            'used' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'per_event',
                'pass_max_uses' => null,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'limit_reached',
            ],
            'used usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1783391400,
                    'date' => '2026-07-01',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
            'other' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'per_event',
                'pass_max_uses' => null,
                'pass_usage_count' => 2,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
            ],
            'other usages' => [
                [
                    'at' => 1783391400,
                    'date' => '2026-07-01',
                    'kind' => 'redemption',
                    'admits' => 1,
                    'event_id' => 999999,
                ],
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'unlimited' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'unlimited',
                'pass_max_uses' => null,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'not covered' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 0,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'pass_status' => 'not_covered',
            ],
            'usages' => [],
        ],
        'expired' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 0,
                'admits_per_event' => 1,
                'valid_until' => 'Jul 15, 2026',
                'pass_status' => 'expired',
            ],
            'usages' => [],
        ],
        'not tonight' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Test Event',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 0,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'pass_status' => 'no_event_today',
                'date' => 'Sat, Jul 18th • 7:00 PM',
                'next_event' => 'Sat, Jul 18th • 7:00 PM',
            ],
            'usages' => [],
        ],
        'over' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 0,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'event_over',
            ],
            'usages' => [],
        ],
        'no pass' => [
            'plain' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'error' => 'This ticket is not valid',
            ],
            'unpaid' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'error' => 'This ticket is not paid',
            ],
            'usages' => [],
        ],
        'home schedule' => [
            'owned' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 2,
            ],
            'legacy' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 2,
            ],
        ],
        'other event tonight' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 2,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 1,
            ],
            'usages' => [
                [
                    'at' => 1784165400,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                    'event_id' => 999999,
                ],
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'repeat full house' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'already_today',
                'admits_used' => 1,
                'seats_full' => false,
                'checked_in_at' => '10:29 PM',
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784168940,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'zero limit' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => null,
                'pass_usage_count' => 1,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
            ],
        ],
        'read under lock' => [
            'answer' => [
                'is_pass' => true,
                'attendee' => 'Pat Holder',
                'event' => 'Late Show',
                'pass_name' => 'Ten Visits',
                'pass_usage_type' => 'total',
                'pass_max_uses' => 3,
                'pass_usage_count' => 2,
                'admits_per_event' => 1,
                'valid_until' => 'Aug 14, 2026',
                'date' => 'Wed, Jul 15th • 10:00 PM',
                'pass_status' => 'valid',
                'admits_used' => 1,
                'pass_remaining' => 1,
            ],
            'usages' => [
                [
                    'event_id' => 'this event',
                    'at' => 1783391400,
                    'date' => '2026-07-01',
                    'kind' => 'redemption',
                    'admits' => 1,
                ],
                [
                    'event_id' => 'this event',
                    'at' => 1784169000,
                    'date' => '2026-07-15',
                    'kind' => 'redemption',
                    'admits' => 2,
                ],
            ],
        ],
    ];

    /** Each case's answers, visits and webhooks, as recorded from the code before it was shaped. */
    private function pin(string $case, array $got): void
    {
        $this->assertSame(self::PINNED[$case], json_decode(json_encode($got), true), $case);
    }

    /** A walk-up visit late in the evening: the venue's date, the use counted, the webhook sent. */
    public function test_a_walk_up_visit_is_recorded_on_the_venues_date(): void
    {
        $holder = $this->holder($this->pass());

        $this->pin('walk up', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder), 'webhooks' => $this->webhooks()]);
    }

    /** The same pass again that night: a repeat, nothing written, no webhook. */
    public function test_a_second_scan_the_same_day_is_a_repeat(): void
    {
        $holder = $this->holder($this->pass(), [['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 600, 'kind' => 'redemption', 'admits' => 1]]);

        $this->pin('repeat', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
        $this->noWebhook();
    }

    /** A visit with no kind (before bookings) counts as a redemption. */
    public function test_a_visit_recorded_before_bookings_is_a_redemption(): void
    {
        $holder = $this->holder($this->pass(), [['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 60]]);

        $this->pin('legacy', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A pass for two: the second scan admits the guest on the same visit, the third is a repeat. */
    public function test_a_pass_for_two_admits_the_guest_and_then_nobody(): void
    {
        $this->createTicket($this->event, ['type' => 'GA', 'quantity' => 10, 'price' => 10]);
        $holder = $this->holder($this->pass(['pass_admits_per_event' => 2]));

        $answers = [$this->scan($holder), $this->scan($holder), $this->scan($holder)];

        $this->pin('two admits', ['answers' => $answers, 'usages' => $this->usages($holder), 'webhooks' => $this->webhooks()]);
    }

    /** With no limit on the house, the guest is let in. */
    public function test_a_house_with_no_limit_lets_the_guest_in(): void
    {
        $holder = $this->holder($this->pass(['pass_admits_per_event' => 2]), [['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 60, 'kind' => 'redemption', 'admits' => 1]]);

        $this->pin('no limit', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A full house keeps the guest out and says why. */
    public function test_a_full_house_keeps_the_guest_out(): void
    {
        $ga = $this->createTicket($this->event, ['type' => 'GA', 'quantity' => 1, 'price' => 10]);
        $this->createSale($this->event, $this->role, ['email' => 'ga@guests.org', 'event_date' => '2026-07-15'], $ga, 1);
        $holder = $this->holder($this->pass(['pass_admits_per_event' => 2]), [['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 60, 'kind' => 'redemption', 'admits' => 1]]);

        $this->pin('full house', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A seat booked for tonight becomes the visit: no new use, the booking's admits kept. */
    public function test_a_booking_for_tonight_becomes_the_visit(): void
    {
        $holder = $this->holder($this->pass(['pass_admits_per_event' => 3]), [
            ['event_id' => $this->event->id, 'date' => '2026-07-14', 'at' => $this->now() - 90000, 'kind' => 'redemption', 'admits' => 1],
            ['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 86400, 'kind' => 'booking', 'admits' => 2],
        ]);

        $this->pin('booking', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder), 'webhooks' => $this->webhooks()]);
    }

    /** A forfeited booking for tonight never revives: showing up is a new visit. */
    public function test_a_forfeited_booking_is_a_new_visit(): void
    {
        $holder = $this->holder($this->pass(), [['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 86400, 'kind' => 'forfeited', 'admits' => 1]]);

        $this->pin('forfeited', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** Every use spent: refused, nothing written. */
    public function test_a_pass_with_every_use_spent_is_refused(): void
    {
        $holder = $this->holder($this->pass(['pass_max_uses' => 2]), [
            ['event_id' => $this->event->id, 'date' => '2026-07-01', 'at' => $this->now() - 9 * 86400, 'kind' => 'redemption', 'admits' => 1],
            ['event_id' => 999999, 'date' => '2026-07-02', 'at' => $this->now() - 8 * 86400, 'kind' => 'redemption', 'admits' => 1],
        ]);

        $this->pin('limit total', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
        $this->noWebhook();
    }

    /** One visit per event: a visit to this event on another day refuses it, one to another event does not. */
    public function test_one_visit_per_event(): void
    {
        $pass = $this->pass(['pass_usage_type' => 'per_event', 'pass_max_uses' => null]);
        $used = $this->holder($pass, [['event_id' => $this->event->id, 'date' => '2026-07-01', 'at' => $this->now() - 9 * 86400, 'kind' => 'redemption', 'admits' => 1]], null, ['email' => 'used@guests.org']);
        $other = $this->holder($pass, [['event_id' => 999999, 'date' => '2026-07-01', 'at' => $this->now() - 9 * 86400, 'kind' => 'redemption', 'admits' => 1]], null, ['email' => 'other@guests.org']);

        $this->pin('per event', [
            'used' => $this->scan($used), 'used usages' => $this->usages($used),
            'other' => $this->scan($other), 'other usages' => $this->usages($other),
        ]);
    }

    /** An unlimited pass has no uses left to report. */
    public function test_an_unlimited_pass_reports_no_remaining_uses(): void
    {
        $holder = $this->holder($this->pass(['pass_usage_type' => 'unlimited', 'pass_max_uses' => null, 'pass_valid_days' => null]));

        $this->pin('unlimited', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A pass for another event is not covered here; its own header is still filled in. */
    public function test_a_pass_for_another_event_is_not_covered(): void
    {
        $elsewhere = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'starts_at' => '2026-08-01 23:00:00']);
        $holder = $this->holder($this->pass([], $elsewhere), [], $elsewhere);

        $this->pin('not covered', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
        $this->noWebhook();
    }

    /** A pass past its valid-until moment. */
    public function test_a_pass_past_its_date_is_expired(): void
    {
        $holder = $this->holder($this->pass());
        $line = $holder->saleTickets()->first();
        $line->pass_expires_at = Carbon::parse('2026-07-16 01:00:00', 'UTC');
        $line->save();

        $this->pin('expired', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A weekly event that is not on tonight: when it is next. */
    public function test_an_event_not_on_tonight_says_when_it_is_next(): void
    {
        $weekly = $this->createEvent($this->role, [
            'creator_role_id' => $this->role->id, 'tickets_enabled' => true,
            'starts_at' => '2026-07-01 23:00:00', 'days_of_week' => '0000001',
        ]);
        $holder = $this->holder($this->pass([], $weekly), [], $weekly);

        $this->pin('not tonight', ['answer' => $this->scan($holder, $weekly), 'usages' => $this->usages($holder)]);
    }

    /** Later the same evening, after the event has ended. */
    public function test_after_the_end(): void
    {
        $holder = $this->holder($this->pass());

        Carbon::setTestNow(Carbon::parse('2026-07-16 03:30:00', 'UTC'));

        $this->pin('over', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
        $this->noWebhook();
    }

    /** A sale that holds no pass is not a valid ticket here; one not paid is refused by its status. */
    public function test_a_sale_with_no_pass_and_one_not_paid(): void
    {
        $plain = $this->holder($this->createTicket($this->event, ['type' => 'GA', 'quantity' => 10, 'price' => 10]), [], null, ['email' => 'ga@guests.org']);
        $unpaid = $this->holder($this->pass(), [], null, ['email' => 'unpaid@guests.org', 'status' => 'unpaid']);

        $this->pin('no pass', ['plain' => $this->scan($plain), 'unpaid' => $this->scan($unpaid), 'usages' => $this->usages($unpaid)]);
    }

    /**
     * The schedule a pass covers events in is its home event's owner, or, for an event from before
     * owners were recorded, the first schedule the event is on.
     */
    public function test_the_home_schedule_is_the_owner_or_else_the_first_listing(): void
    {
        $other = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'America/New_York']);
        $pass = ['pass_scope' => 'all_events'];

        // Owned by this venue, listed on the other: covers this venue's events.
        $owned = $this->createEvent($other, ['creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'starts_at' => '2026-08-01 23:00:00']);
        $ownedHolder = $this->holder($this->pass($pass, $owned), [], $owned, ['email' => 'owned@guests.org']);

        // No owner, listed on this venue: the listing stands in.
        $legacy = $this->createEvent($this->role, ['tickets_enabled' => true, 'starts_at' => '2026-08-02 23:00:00']);
        $legacyHolder = $this->holder($this->pass($pass, $legacy), [], $legacy, ['email' => 'legacy@guests.org']);

        $this->pin('home schedule', [
            'owned' => $this->scan($ownedHolder), 'legacy' => $this->scan($legacyHolder),
        ]);
    }

    /** A visit to another event tonight is that event's: here it is a new walk-up. */
    public function test_a_visit_to_another_event_tonight_is_not_this_ones(): void
    {
        $holder = $this->holder($this->pass(['pass_scope' => 'all_events']), [['event_id' => 999999, 'date' => '2026-07-15', 'at' => $this->now() - 3600, 'kind' => 'redemption', 'admits' => 1]]);

        $this->pin('other event tonight', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A pass for one already in, at a full house: a plain repeat, not "the room is full". */
    public function test_a_repeat_at_a_full_house_is_not_called_full(): void
    {
        $ga = $this->createTicket($this->event, ['type' => 'GA', 'quantity' => 1, 'price' => 10]);
        $this->createSale($this->event, $this->role, ['email' => 'ga@guests.org', 'event_date' => '2026-07-15'], $ga, 1);
        $holder = $this->holder($this->pass(), [['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 60, 'kind' => 'redemption', 'admits' => 1]]);

        $this->pin('repeat full house', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /** A limit of zero uses is shown as no limit. */
    public function test_a_limit_of_zero_is_shown_as_none(): void
    {
        $holder = $this->holder($this->pass(['pass_max_uses' => 0]));

        $this->pin('zero limit', ['answer' => $this->scan($holder), 'usages' => $this->usages($holder)]);
    }

    /**
     * The visits are read again under the row lock: a booking written after the scanner loaded the
     * pass (another request, between the two) is upgraded, not counted as a second visit.
     */
    public function test_the_visits_are_read_again_under_the_lock(): void
    {
        $holder = $this->holder($this->pass());
        $stale = $holder->fresh();
        $stale->loadMissing(['saleTickets.ticket', 'event.creatorRole']);

        $line = SaleTicket::where('sale_id', $holder->id)->first();
        $line->pass_usages = [
            ['event_id' => $this->event->id, 'date' => '2026-07-01', 'at' => $this->now() - 9 * 86400, 'kind' => 'redemption', 'admits' => 1],
            ['event_id' => $this->event->id, 'date' => '2026-07-15', 'at' => $this->now() - 3600, 'kind' => 'booking', 'admits' => 2],
        ];
        $line->save();

        $answer = (array) app(PassRedemptionService::class)->redeem($stale, $this->event->fresh(), Carbon::now());

        $this->pin('read under lock', ['answer' => $answer, 'usages' => $this->usages($holder)]);
    }
}
