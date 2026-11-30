<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Repos\EventRepo;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The event's own columns as EventRepo::saveEvent() settles them after fill() (REFACTOR_PLAN.md
 * S2.7): the Pro extras scrubbed and clamped (installments, donations, individual tickets), the
 * visibility rules, the zone a start is anchored to, the slug, the recurrence's cleanups, the
 * feedback and fan switches, and the event's own sponsors.
 *
 * Driven by direct saveEvent() calls, the handed request bound as the global one too (the
 * recurrence section read request() until 2026-11-30, landmine L1).
 */
class EventSaveAttributesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null, array $files = []): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Attributes',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields), [], [], [], $files);
        $request->setUserResolver(fn () => $owner);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'))->event;
    }

    private function raw(Event $event, string $column): mixed
    {
        return DB::table('events')->where('id', $event->id)->value($column);
    }

    public function test_installments_and_donations_are_clamped_and_cut_on_a_plan_with_them(): void
    {
        $owner = $this->createOwner();
        $pro = $this->createRole($owner, 'talent');

        $event = $this->save($owner, $pro, [
            'installments_enabled' => '1',
            'installment_count' => '',
            'installment_final_days_before' => '500',
            'installment_min_order_amount' => '-5',
            'donations_enabled' => '1',
            'donation_custom' => '',
            'donation_amounts' => ['5', '10', '0', '-1', '200000000', '10', '25', '50'],
            'donation_line' => '<b>Give</b> '.str_repeat('x', 200),
        ]);

        $event = $event->fresh();
        $this->assertTrue((bool) $event->installments_enabled);
        $this->assertSame(4, (int) $event->installment_count);
        $this->assertSame(365, (int) $event->installment_final_days_before);
        $this->assertEquals(0, $event->installment_min_order_amount);
        $this->assertTrue((bool) $event->donations_enabled);
        $this->assertSame(0, (int) $this->raw($event, 'donation_custom'));
        $this->assertEquals([5, 10, 25], $event->donation_amounts);
        $this->assertSame('Give '.str_repeat('x', 115), $event->donation_line);

        $event = $this->save($owner, $pro, ['installment_min_order_amount' => '99999999', 'installment_final_days_before' => '1'], $event);
        $this->assertEquals(9999999, $event->fresh()->installment_min_order_amount);
        $this->assertSame(7, (int) $event->fresh()->installment_final_days_before);
    }

    public function test_a_plan_without_extras_cannot_turn_them_on_but_keeps_what_was_on(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'talent');

        $event = $this->save($owner, $free, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'General', 'price' => '10', 'quantity' => '5']],
            'installments_enabled' => '1',
            'donations_enabled' => '1',
            'individual_tickets' => '1',
        ]);
        $this->assertSame(0, (int) $this->raw($event, 'installments_enabled'));
        $this->assertSame(0, (int) $this->raw($event, 'donations_enabled'));
        $this->assertSame(0, (int) $this->raw($event, 'individual_tickets'));

        DB::table('events')->where('id', $event->id)->update(['installments_enabled' => 1, 'donations_enabled' => 1, 'individual_tickets' => 1]);
        $event = $this->save($owner, $free, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'General', 'price' => '10', 'quantity' => '5']],
            'installments_enabled' => '1',
            'donations_enabled' => '1',
            'individual_tickets' => '1',
        ], $event->fresh());
        $this->assertSame(1, (int) $this->raw($event, 'installments_enabled'));
        $this->assertSame(1, (int) $this->raw($event, 'donations_enabled'));
        $this->assertSame(1, (int) $this->raw($event, 'individual_tickets'));
    }

    public function test_internal_is_a_hidden_draft_and_a_password_needs_unlisted(): void
    {
        $owner = $this->createOwner();
        $enterprise = $this->createRole($owner, 'talent');

        $internal = $this->save($owner, $enterprise, ['is_internal' => '1', 'is_private' => '1', 'event_password' => 'secret']);
        $this->assertSame(1, (int) $this->raw($internal, 'is_draft'));
        $this->assertSame(0, (int) $this->raw($internal, 'is_private'));
        $this->assertNull($this->raw($internal, 'event_password'));

        $public = $this->save($owner, $enterprise, ['name' => 'Public', 'event_password' => 'secret']);
        $this->assertNull($this->raw($public, 'event_password'));

        $unlisted = $this->save($owner, $enterprise, ['name' => 'Unlisted', 'is_private' => '1', 'event_password' => 'secret']);
        $this->assertSame(1, (int) $this->raw($unlisted, 'is_private'));
        $this->assertNotNull($this->raw($unlisted, 'event_password'));
    }

    public function test_an_appointment_booking_stays_unlisted_without_enterprise(): void
    {
        $owner = $this->createOwner();
        config(['app.hosted' => true]);
        $pro = $this->createRole($owner, 'talent', ['plan_type' => 'pro']);
        $this->assertFalse($pro->fresh()->isEnterprise());
        $type = $this->createAppointmentType($pro);
        $booking = $this->createEvent($pro, ['is_private' => true, 'appointment_type_id' => $type->id, 'creator_role_id' => $pro->id]);

        // Event's saving hook makes a booking unlisted on its own; the password is what only
        // the save's appointment exemption keeps.
        $this->save($owner, $pro, ['is_private' => '1', 'event_password' => 'booking-pw'], $booking);

        $this->assertSame(1, (int) $this->raw($booking, 'is_private'));
        $this->assertSame(0, (int) $this->raw($booking, 'is_draft'));
        $this->assertNotNull($this->raw($booking, 'event_password'));
    }

    public function test_the_schedule_zone_wins_over_the_venues_and_no_start_stores_no_zone(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
        $venue = $this->createRole($owner, 'venue', ['timezone' => 'Europe/Berlin']);

        $event = $this->save($owner, $schedule, ['venue_id' => UrlUtils::encodeId($venue->id)]);
        $this->assertSame('America/New_York', $this->raw($event, 'timezone'));
        $this->assertSame('2026-08-16 00:00:00', $this->raw($event, 'starts_at'));

        $undated = $this->save($owner, $schedule, ['name' => 'Undated', 'starts_at' => null, 'timezone' => 'Asia/Tokyo']);
        $this->assertNull($this->raw($undated, 'timezone'));
    }

    public function test_a_typed_slug_is_romanized_kept_clear_of_routes_and_a_blank_or_unusable_one_keeps_the_old(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['slug' => 'original-slug']);

        $this->save($owner, $schedule, ['slug' => 'Mi Fiesta Grande'], $event);
        $this->assertSame('mi-fiesta-grande', $this->raw($event, 'slug'));

        $this->save($owner, $schedule, ['slug' => 'guest-add'], $event->fresh());
        $this->assertSame('guest-add-event', $this->raw($event, 'slug'));

        $this->save($owner, $schedule, ['slug' => '!!!'], $event->fresh());
        $this->assertSame('guest-add-event', $this->raw($event, 'slug'));

        $this->save($owner, $schedule, ['slug' => ''], $event->fresh());
        $this->assertSame('guest-add-event', $this->raw($event, 'slug'));
    }

    public function test_a_slug_pattern_renames_an_event_whose_name_changed_and_a_new_event_is_slugged_from_its_short_name(): void
    {
        $owner = $this->createOwner();
        $patterned = $this->createRole($owner, 'talent', ['slug_pattern' => '{event_name}']);
        $event = $this->createEvent($patterned, ['name' => 'Old Title', 'slug' => 'old-title']);

        $this->save($owner, $patterned, ['name' => 'Brand New Title'], $event);
        $this->assertSame('brand-new-title', $this->raw($event, 'slug'));

        $plain = $this->createRole($owner, 'talent');
        $made = $this->save($owner, $plain, ['name' => 'A Very Long Event Name', 'short_name' => 'Short One']);
        $this->assertStringStartsWith('short-one', $this->raw($made, 'slug'));
    }

    public function test_the_recurrence_drops_what_its_frequency_and_end_do_not_use(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $weekly = $this->save($owner, $schedule, [
            'schedule_type' => 'recurring', 'recurring_frequency' => 'weekly', 'recurring_interval' => '3', 'days_of_week_1' => '1',
            'recurring_end_type' => 'after_events', 'recurring_end_value' => '0.5',
        ]);
        $this->assertNull($this->raw($weekly, 'recurring_interval'));
        $this->assertNull($this->raw($weekly, 'recurring_end_value'));

        $never = $this->save($owner, $schedule, [
            'name' => 'Never', 'schedule_type' => 'recurring', 'recurring_frequency' => 'weekly', 'days_of_week_1' => '1',
            'recurring_end_type' => 'never', 'recurring_end_value' => '5',
        ]);
        $this->assertNull($this->raw($never, 'recurring_end_value'));
    }

    public function test_feedback_and_fan_switches_take_blank_as_the_schedule_default(): void
    {
        $owner = $this->createOwner();
        $pro = $this->createRole($owner, 'talent');
        $event = $this->createEvent($pro, ['feedback_enabled' => true, 'fan_comments_enabled' => true]);

        $this->save($owner, $pro, ['feedback_enabled' => '', 'fan_comments_enabled' => ''], $event);
        $this->assertNull($this->raw($event, 'feedback_enabled'));
        $this->assertNull($this->raw($event, 'fan_comments_enabled'));

        $free = $this->createFreeRole($owner, 'talent');
        $freeEvent = $this->createEvent($free, ['creator_role_id' => $free->id]);
        $this->save($owner, $free, ['feedback_enabled' => '0', 'fan_comments_enabled' => '0'], $freeEvent);
        $this->assertSame('0', (string) $this->raw($freeEvent, 'feedback_enabled'));
        $this->assertSame(0, (int) $this->raw($freeEvent, 'fan_comments_enabled'));
    }

    public function test_the_events_own_sponsors_keep_only_its_logos_check_uploads_and_clean_up_files(): void
    {
        Storage::fake();
        config(['app.max_sponsors' => 3]);

        $owner = $this->createOwner();
        $pro = $this->createRole($owner, 'talent');
        $event = $this->createEvent($pro, [
            'sponsor_mode' => 'custom',
            'sponsor_logos' => json_encode([
                ['name' => 'Kept', 'logo' => 'sponsor_kept.png', 'url' => null, 'tier' => ''],
                ['name' => 'Dropped', 'logo' => 'sponsor_dropped.png', 'url' => null, 'tier' => ''],
                ['name' => 'Demo', 'logo' => 'demo_sponsor.png', 'url' => null, 'tier' => ''],
            ]),
        ]);
        foreach (['sponsor_kept.png', 'sponsor_dropped.png', 'demo_sponsor.png'] as $file) {
            Storage::put('public/'.$file, 'x');
        }

        $this->save($owner, $pro, [
            'sponsor_mode' => 'custom',
            'existing_event_sponsors' => json_encode([
                ['name' => 'Kept', 'logo' => 'sponsor_kept.png', 'url' => null, 'tier' => ''],
                ['name' => 'Smuggled', 'logo' => 'someone_elses.png', 'url' => null, 'tier' => ''],
            ]),
            'event_sponsor_names' => ['Text file', 'New one', 'Over the cap', 'Way over'],
            'event_sponsor_urls' => [null, 'https://new.example', null, null],
            'event_sponsor_tiers' => ['', 'gold', '', ''],
        ], $event, [
            'event_sponsor_logos' => [
                UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
                UploadedFile::fake()->image('new.png'),
                UploadedFile::fake()->image('over.png'),
                UploadedFile::fake()->image('way-over.png'),
            ],
        ]);

        $sponsors = json_decode($this->raw($event, 'sponsor_logos'), true);
        $this->assertSame(['Kept', 'Smuggled', 'New one'], array_column($sponsors, 'name'));
        $this->assertNull($sponsors[1]['logo'] ?? null);
        $this->assertSame('https://new.example', $sponsors[2]['url']);
        $this->assertSame('gold', $sponsors[2]['tier']);
        Storage::assertExists('public/sponsor_kept.png');
        Storage::assertMissing('public/sponsor_dropped.png');
        Storage::assertExists('public/demo_sponsor.png');
        // Uploads past the cap are never stored: the kept logo, the demo one and the one new logo.
        $this->assertCount(3, Storage::files('public'));

        $this->save($owner, $pro, ['sponsor_mode' => 'bogus'], $event->fresh());
        $this->assertSame('default', $this->raw($event, 'sponsor_mode'));

        $free = $this->createFreeRole($owner, 'talent');
        $freeEvent = $this->createEvent($free, ['creator_role_id' => $free->id, 'sponsor_mode' => 'custom', 'sponsor_logos' => json_encode([['name' => 'Stored', 'logo' => null]])]);
        $this->save($owner, $free, [], $freeEvent);
        $this->assertNull($this->raw($freeEvent, 'sponsor_mode'));
        $this->assertNull($this->raw($freeEvent, 'sponsor_logos'));
    }
}
