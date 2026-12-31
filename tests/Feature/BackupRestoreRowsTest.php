<?php

namespace Tests\Feature;

use App\Mail\BackupImportComplete;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventSeatingMap;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\SeatingTable;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Rows a restore used to lose or refuse (the owner's decisions of 2026-12-03).
 */
class BackupRestoreRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** The restore's report, as it came back. */
    private array $report = [];

    private function roundTrip(Role $role, ?callable $mutate = null): Role
    {
        $exportJob = BackupJob::create(['user_id' => $role->user_id, 'type' => 'export', 'status' => 'processing']);
        $data = app(BackupExporter::class)->exportSchedules([$role->fresh()], false, $exportJob)['json'];
        // What the file carries, not what the exporter holds.
        $data = json_decode(json_encode($data), true);

        if ($mutate) {
            $data = $mutate($data);
        }

        $importJob = BackupJob::create(['user_id' => $role->user_id, 'type' => 'import', 'status' => 'processing']);
        $this->report = app(BackupImporter::class)->importSchedules($data, [0], $role->user_id, $importJob);

        return Role::where('user_id', $role->user_id)->where('id', '!=', $role->id)->latest('id')->firstOrFail();
    }

    /** A backup names no voter, so every vote comes back without one; all of them used to be lost. */
    public function test_a_polls_votes_come_back_without_their_voters(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $poll = EventPoll::create(['event_id' => $event->id, 'question' => 'Which song?', 'options' => ['Blue', 'Green']]);
        foreach ([0, 1, 1] as $option) {
            $poll->votes()->create(['user_id' => $this->createOwner()->id, 'option_index' => $option, 'event_date' => '2031-04-01']);
        }

        $restored = $this->roundTrip($role);

        $copy = EventPoll::whereRelation('event', 'creator_role_id', $restored->id)->sole();
        $this->assertSame([0 => 1, 1 => 2], $copy->getResults('2031-04-01'));
        $this->assertSame([null, null, null], DB::table('event_poll_votes')->where('event_poll_id', $copy->id)->pluck('user_id')->all());

        // One vote a person still holds for the people who vote on it here.
        $voter = $this->createOwner();
        $copy->votes()->create(['user_id' => $voter->id, 'option_index' => 0, 'event_date' => '2031-04-01']);
        $this->expectException(UniqueConstraintViolationException::class);
        $copy->votes()->create(['user_id' => $voter->id, 'option_index' => 1, 'event_date' => '2031-04-01']);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}> what the file says, what comes back */
    public static function seriesOfAFile(): array
    {
        return [
            'as it was exported' => [
                ['days_of_week' => '0100100', 'recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 3, 'recurring_end_type' => 'after_events', 'recurring_end_value' => '8', 'recurring_include_dates' => ['2031-05-04'], 'recurring_exclude_dates' => ['2031-05-05']],
                ['days_of_week' => '0100100', 'recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 3, 'recurring_end_type' => 'after_events', 'recurring_end_value' => '8', 'recurring_include_dates' => ['2031-05-04'], 'recurring_exclude_dates' => ['2031-05-05']],
            ],
            'from before a series had a frequency' => [
                ['days_of_week' => '0100000', 'recurring_frequency' => null, 'recurring_end_type' => 'never'],
                ['days_of_week' => '0100000', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'never'],
            ],
            'every no weeks' => [
                ['days_of_week' => '0100000', 'recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 0],
                ['days_of_week' => '0100000', 'recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 2],
            ],
            'an end and dates that are none' => [
                ['days_of_week' => '0100000', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'on_date', 'recurring_end_value' => 'when it rains', 'recurring_include_dates' => ['soon', ['2031-05-04'], '2031-05-04'], 'recurring_exclude_dates' => 'never'],
                ['days_of_week' => '0100000', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'on_date', 'recurring_end_value' => null, 'recurring_include_dates' => ['2031-05-04'], 'recurring_exclude_dates' => null],
            ],
            'a week of one day' => [
                ['days_of_week' => '1', 'recurring_frequency' => 'weekly'],
                ['days_of_week' => '1000000', 'recurring_frequency' => 'weekly'],
            ],
            'one night' => [
                ['days_of_week' => null, 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'on_date', 'recurring_end_value' => '2031-06-01'],
                ['days_of_week' => null, 'recurring_frequency' => null, 'recurring_end_type' => 'never', 'recurring_end_value' => null],
            ],
        ];
    }

    /** Every list of events asks a series for its next night, and one that cannot say stops the list. */
    #[DataProvider('seriesOfAFile')]
    public function test_a_series_comes_back_with_rules_that_can_be_read(array $file, array $kept): void
    {
        $role = $this->createRole($this->createOwner());
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => '2031-04-01 18:00:00']);

        $restored = $this->roundTrip($role, function (array $data) use ($file) {
            $data['schedules'][0]['events'][0] = $file + $data['schedules'][0]['events'][0];

            return $data;
        });

        $event = Event::where('creator_role_id', $restored->id)->sole();
        $this->assertSame($kept, array_intersect_key($event->only(array_keys($kept)), $kept));
        $this->assertIsBool($event->matchesDate('2031-05-04'));
    }

    private function giftCard(Role $role, string $code): GiftCard
    {
        return GiftCard::create([
            'role_id' => $role->id, 'code' => $code, 'secret' => str_repeat('s', 32), 'amount' => 50, 'remaining_amount' => 30,
            'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash', 'purchaser_name' => 'Pat',
            'purchaser_email' => 'pat@example.com', 'recipient_name' => 'Rae', 'recipient_email' => 'rae@example.com',
        ]);
    }

    /**
     * A code is unique on the whole install, and a restore usually lands beside the schedule it was
     * taken from, whose cards still hold theirs: each card was then refused, and its money lost.
     */
    public function test_a_gift_card_whose_code_is_taken_is_given_a_new_one(): void
    {
        $role = $this->createRole($this->createOwner());
        $this->giftCard($role, 'AAAABBBBCCCC');
        $free = $this->giftCard($role, 'DDDDEEEEFFFF');

        $restored = $this->roundTrip($role, function (array $data) use ($free) {
            $free->delete();

            return $data;
        });

        $cards = GiftCard::where('role_id', $restored->id)->orderBy('id')->get();
        $this->assertCount(2, $cards);
        $this->assertSame(['30.000', 'DDDDEEEEFFFF'], [$cards[0]->remaining_amount, $cards[1]->code]);
        $this->assertNotSame('AAAABBBBCCCC', $cards[0]->code);
        $this->assertMatchesRegularExpression('/^['.GiftCard::CODE_ALPHABET.']{12}$/', $cards[0]->code);
        $this->assertSame('AAAABBBBCCCC', GiftCard::where('role_id', $role->id)->sole()->code, 'the original keeps its own');

        // The summary says which, on the page and in the mail.
        $warning = __('messages.backup_gift_card_codes_changed', ['codes' => 'AAAA-BBBB-CCCC → '.$cards[0]->formattedCode()]);
        $this->assertSame([$warning], $this->report[0]['warnings']);
        $mail = new BackupImportComplete($this->report);
        $mail->assertSeeInHtml($warning);
        $mail->assertSeeInText($warning);
    }

    public function test_gift_cards_whose_codes_are_free_keep_them_without_a_word(): void
    {
        $role = $this->createRole($this->createOwner());
        $card = $this->giftCard($role, 'AAAABBBBCCCC');

        $restored = $this->roundTrip($role, function (array $data) use ($card) {
            $card->delete();

            return $data;
        });

        $this->assertSame('AAAABBBBCCCC', GiftCard::where('role_id', $restored->id)->sole()->code);
        $this->assertSame([], $this->report[0]['warnings']);
    }

    /** The column has no default, so an event written without a slug was refused whole. */
    public function test_an_event_with_no_slug_is_given_one(): void
    {
        $role = $this->createRole($this->createOwner());
        foreach (['Jazz Night', 'Jazz Night', 'הופעה', '!!!'] as $n => $name) {
            $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => $name, 'starts_at' => '2031-04-0'.($n + 1).' 20:00:00']);
        }

        $restored = $this->roundTrip($role, function (array $data) {
            foreach ($data['schedules'][0]['events'] as $n => &$event) {
                $n === 0 ? $event['slug'] = '' : Arr::forget($event, 'slug');
            }

            return $data;
        });

        $slugs = Event::where('creator_role_id', $restored->id)->orderBy('starts_at')->pluck('slug')->all();
        $this->assertSame([4, 0], [$this->report[0]['events']['success'], $this->report[0]['events']['failed']]);
        $this->assertSame(['jazz-night', 'jazz-night-2'], array_slice($slugs, 0, 2));
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slugs[2]);
        $this->assertSame('event', $slugs[3]);
    }

    /** One row of a seating plan that the database refuses used to take the whole plan with it. */
    public function test_a_seating_plan_comes_back_without_the_rows_that_cannot(): void
    {
        $role = $this->createRole($this->createOwner());

        $restored = $this->roundTrip($role, function (array $data) {
            $data['schedules'][0]['seating_plans'] = [[
                '_ref_id' => 1, 'name' => 'Club',
                'levels' => [['_ref_id' => 1, 'name' => 'Floor'], ['_ref_id' => 2, 'name' => str_repeat('l', 200)]],
                'sections' => [
                    ['_ref_id' => 1, '_level_ref_id' => 1, 'name' => 'Tables', 'kind' => 'table'],
                    ['_ref_id' => 2, '_level_ref_id' => 2, 'name' => 'On the level that did not come back'],
                ],
                'tables' => [
                    ['_ref_id' => 1, '_section_ref_id' => 1, 'label' => 'T1', 'seat_count' => 2],
                    ['_ref_id' => 2, '_section_ref_id' => 1, 'label' => str_repeat('t', 60)],
                    ['_ref_id' => 3, '_section_ref_id' => 1, 'label' => 'T3', 'booking_mode' => 'whole', 'width' => 80, 'height' => 90],
                ],
                'seats' => [
                    ['_ref_id' => 1, '_section_ref_id' => 1, '_table_ref_id' => 1, 'seat_label' => '1', 'position' => 1],
                    ['_ref_id' => 2, '_section_ref_id' => 1, '_table_ref_id' => 1, 'seat_label' => 'longer than its column'],
                    ['_ref_id' => 3, '_section_ref_id' => 1, '_table_ref_id' => 3, 'seat_label' => '3', 'position' => 3],
                ],
            ]];
            // A date's own copy of the plan, whose seats point back at the template's.
            $data['schedules'][0]['events'] = [[
                '_ref_id' => 1, 'name' => 'Club night', 'slug' => 'club-night', 'starts_at' => '2031-04-01 20:00:00', '_seating_plan_ref_id' => 1,
                'seating_maps' => [[
                    'event_date' => '2031-04-01', '_seating_plan_ref_id' => 1,
                    'levels' => [['_ref_id' => 8, 'name' => 'Floor']],
                    'sections' => [['_ref_id' => 8, '_level_ref_id' => 8, 'name' => 'Tables']],
                    'seats' => [['_section_ref_id' => 8, 'seat_label' => '3', '_source_seat_ref_id' => 3]],
                ]],
            ]];

            return $data;
        });

        $plan = SeatingPlan::where('role_id', $restored->id)->sole();
        $level = SeatingLevel::where('seating_plan_id', $plan->id)->sole();
        $this->assertSame(['Floor', 1200, 800], [$level->name, (int) $level->width, (int) $level->height]);
        $section = SeatingSection::where('seating_plan_id', $plan->id)->sole();
        $this->assertSame(['Tables', '#4E81FA'], [$section->name, $section->color]);
        $this->assertSame([
            ['T1', 'seat', 120, 120],
            ['T3', 'whole', 80, 90],
        ], SeatingTable::where('seating_section_id', $section->id)->orderBy('id')->get()
            ->map(fn ($table) => [$table->label, $table->booking_mode, (int) $table->width, (int) $table->height])->all());

        $seats = SeatingSeat::where('seating_plan_id', $plan->id)->orderBy('id')->get();
        $this->assertSame(['1', '3'], $seats->pluck('seat_label')->all());

        $map = EventSeatingMap::whereRelation('event', 'creator_role_id', $restored->id)->sole();
        $this->assertSame([1, 90], [(int) $map->orphan_rule_min_gap, (int) $map->orphan_rule_lift_pct]);
        $this->assertSame($seats[1]->id, (int) SeatingSeat::where('event_seating_map_id', $map->id)->sole()->source_seat_id);
    }

    /** One bad value on every seat is one report, not one per seat. */
    public function test_seats_the_database_refuses_are_reported_once(): void
    {
        $role = $this->createRole($this->createOwner());

        Exceptions::fake();

        $restored = $this->roundTrip($role, function (array $data) {
            $data['schedules'][0]['seating_plans'] = [[
                '_ref_id' => 1, 'name' => 'Hall',
                'levels' => [['_ref_id' => 1, 'name' => 'Floor']],
                'sections' => [['_ref_id' => 1, '_level_ref_id' => 1, 'name' => 'Stalls']],
                'seats' => array_map(fn ($i) => ['_ref_id' => $i, '_section_ref_id' => 1, 'seat_label' => 'longer than its column '.$i], range(1, 5)),
            ]];

            return $data;
        });

        $plan = SeatingPlan::where('role_id', $restored->id)->sole();
        $this->assertSame(0, SeatingSeat::where('seating_plan_id', $plan->id)->count());
        Exceptions::assertReportedCount(1);
    }

    /** A flyer that is a picture on another site is an address, and needs no file in the archive. */
    public function test_an_external_flyer_comes_back(): void
    {
        $role = $this->createRole($this->createOwner());
        $flyers = ['https://img.example.org/night.jpg', 'flyer_stored.jpg', null];
        foreach ($flyers as $n => $flyer) {
            $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => '2031-04-0'.($n + 1).' 20:00:00']);
            DB::table('events')->where('id', $event->id)->update(['flyer_image_url' => $flyer]);
        }

        $raw = fn (Role $role) => DB::table('events')->where('creator_role_id', $role->id)->orderBy('starts_at')->pluck('flyer_image_url')->all();
        $this->assertSame(['https://img.example.org/night.jpg', null, null], $raw($this->roundTrip($role)));

        // An archive is a file anybody can edit: a name is not an address, and nor is one too long to keep.
        $edited = $this->roundTrip($role, function (array $data) {
            foreach (['somebody_elses_flyer.jpg', 'https://img.example.org/../../x.jpg', 'https://img.example.org/'.str_repeat('x', 300)] as $n => $flyer) {
                $data['schedules'][0]['events'][$n]['flyer_image_url'] = $flyer;
            }

            return $data;
        });
        $this->assertSame([null, null, null], $raw($edited));
    }

    /**
     * What a restored ticket counts as sold is what its sales hold: a pass in its one place whatever
     * date it was bought for, and nothing for a deleted sale, whose tickets went back on sale while
     * its payment, which did not match, was left to be refunded.
     */
    public function test_a_restored_ticket_counts_what_its_sales_hold(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $ticket = $this->createTicket($event, ['quantity' => 10, 'type' => 'Seat']);
        $pass = $this->createTicket($event, ['quantity' => 10, 'type' => 'Pass', 'is_pass' => true]);
        $this->createSale($event, $role, ['status' => 'paid', 'event_date' => '2031-04-01'], $ticket, 3);
        $this->createSale($event, $role, ['status' => 'amount_mismatch', 'event_date' => '2031-04-01'], $ticket, 1);
        $this->createSale($event, $role, ['status' => 'amount_mismatch', 'event_date' => '2031-04-01', 'is_deleted' => true], $ticket, 2);
        $this->createSale($event, $role, ['status' => 'cancelled', 'event_date' => '2031-04-01'], $ticket, 1);
        $this->createSale($event, $role, ['status' => 'amount_mismatch', 'event_date' => '2031-04-01', 'is_deleted' => true], $this->createTicket($event, ['quantity' => 10, 'type' => 'Balcony']), 2);
        $this->createSale($event, $role, ['status' => 'paid', 'event_date' => '2031-04-01'], $pass);
        $this->createSale($event, $role, ['status' => 'paid', 'event_date' => '2031-04-08'], $pass);

        $restored = $this->roundTrip($role);

        $sold = Event::where('creator_role_id', $restored->id)->sole()->tickets()->pluck('sold', 'type');
        $this->assertSame(['2031-04-01' => 4], json_decode($sold['Seat'], true));
        $this->assertSame(['pass' => 2], json_decode($sold['Pass'], true));
        $this->assertNull($sold['Balcony']);
    }

    /** And a full registration event is still full. */
    public function test_a_restored_event_counts_its_registrations(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'rsvp_enabled' => true, 'rsvp_limit' => 2]);
        foreach (['paid', 'paid', 'cancelled'] as $status) {
            $this->createSale($event, $role, ['status' => $status, 'payment_method' => 'rsvp', 'event_date' => '2031-04-01']);
        }

        $restored = $this->roundTrip($role);

        $copy = Event::where('creator_role_id', $restored->id)->sole();
        $this->assertSame(['2031-04-01' => 2], json_decode((string) $copy->rsvp_sold, true));
        $this->assertSame([true, 2], [(bool) $copy->rsvp_enabled, $copy->rsvp_limit]);
    }
}
