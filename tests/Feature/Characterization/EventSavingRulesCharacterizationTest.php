<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * EventObserver::saving()'s rules, pinned where lane 14e's planted breaks found nothing holding
 * them, before saving() is shaped into one named step per rule. EventHooksCharacterizationTest,
 * ModelBootClosureCharacterizationTest and the tests beside them hold the rest.
 *
 * Left unpinned, and why (each planted break gives the same stored rows): the clamp's own dirty
 * guard (each clamped column is exactly as wide as its clamp, so no stored value can exceed it),
 * and eight reorders of rules that do not read what the other writes: the registration link and
 * the publication stamp against the federation check (registration_url and published_at are not
 * FEDERATION_FIELDS, and the stamp writes nothing the check reads), holding hand translations
 * against the federation check (no _en field is a FEDERATION_FIELD), the HTML against the
 * description reset (the reset nulls description_en, and MarkdownUtils::convertToHtml(null) is
 * null), stamping hand translations against the name reset (an override the reset forgets takes
 * the stamp with it), and the category, the one-off's move, the flyer and the short description
 * reset against one another (each writes only its own columns or other tables' rows).
 */
class EventSavingRulesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_new_events_agenda_prompt_is_stored_with_plain_line_breaks(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        $event = $this->createEvent($role, ['agenda_ai_prompt' => "first line\r\nsecond line"]);

        $this->assertSame("first line\nsecond line", $event->agenda_ai_prompt);
    }

    public function test_a_loaded_creator_schedule_is_not_looked_up_again_for_the_category_name(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $categories = array_keys(config('app.event_categories'));
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'category_id' => $categories[0]]);
        $event = Event::with('creatorRole')->find($event->id);

        DB::enableQueryLog();
        $event->category_id = $categories[1];
        $event->save();
        $roleReads = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `roles`'))->count();
        DB::disableQueryLog();

        $this->assertSame(0, $roleReads);
        $this->assertNotNull($event->fresh()->category_name);
    }

    public function test_a_one_off_made_a_series_in_the_same_save_keeps_its_sales_dates(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, [
            'tickets_enabled' => true,
            'starts_at' => '2026-08-16 12:00:00',
            'creator_role_id' => $role->id,
        ]);
        $ticket = $this->createTicket($event);
        $sale = $this->createSale($event, $role, ['event_date' => '2026-08-16'], $ticket);

        $event = $event->fresh();
        $event->starts_at = '2026-08-18 12:00:00';
        $event->days_of_week = '0100000';
        $event->save();

        $this->assertSame('2026-08-16', $sale->fresh()->event_date);
        $this->assertSame(['2026-08-16' => 1], json_decode($ticket->fresh()->getRawOriginal('sold'), true));
    }

    public function test_a_new_event_keeps_the_translation_attempts_it_is_created_with(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        $event = $this->createEvent($role, ['translation_attempts' => 2, 'name_en' => 'Named in English']);

        $this->assertSame(2, (int) $event->translation_attempts);
        $this->assertSame('Named in English', $event->name_en);
    }

    public function test_a_save_that_leaves_the_flyer_alone_keeps_its_image_variants(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['flyer_image_url' => 'demo_flyer_kept.png']);
        Event::whereKey($event->id)->update(['image_variants' => json_encode(['w640' => 'demo_flyer_kept-640.webp'])]);

        $event = $event->fresh();
        $event->name = 'Renamed';
        $event->save();

        $this->assertSame(['w640' => 'demo_flyer_kept-640.webp'], json_decode($event->fresh()->getRawOriginal('image_variants'), true));
    }

    public function test_a_new_event_keeps_the_federation_skip_it_is_created_with(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        $event = $this->createEvent($role, ['federated_skipped_at' => '2026-01-02 03:04:05']);

        $this->assertSame('2026-01-02 03:04:05', $event->getRawOriginal('federated_skipped_at'));
    }
}
