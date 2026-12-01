<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\MarketingController;
use App\Jobs\GenerateEventImageVariants;
use App\Jobs\TranslateEventSoon;
use App\Models\Event;
use App\Models\EventRole;
use App\Services\Events\EventTranslations;
use App\Services\Schedules\ScheduleCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Event's model hooks, pinned where the planted breaks of the P16 nets found nothing holding them
 * (REFACTOR_PLAN.md rule 5(f)): the move of Event::boot()'s closures into EventObserver keeps
 * each body verbatim, and these must stay green across it. ModelBootClosureCharacterizationTest
 * holds the rest.
 */
class EventHooksCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_draft_is_not_stamped_as_published_until_it_leaves_draft(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['is_draft' => true, 'creator_role_id' => $role->id]);

        $this->assertNull($event->published_at, 'a new draft has not been published');

        $event->name = 'Still a draft';
        $event->save();
        $this->assertNull($event->fresh()->published_at, 'an edit to a draft does not publish it');

        $event->is_draft = false;
        $event->save();
        $this->assertNotNull($event->fresh()->published_at, 'leaving draft is the publication');
    }

    public function test_a_change_to_a_listed_field_clears_the_federation_stamps(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $event->forceFill(['federated_at' => now()->subDay(), 'federated_skipped_at' => now()->subDay()])->save();

        $event = $event->fresh();
        $event->name = 'Renamed for the network';
        $event->save();

        $fresh = $event->fresh();
        $this->assertNull($fresh->federated_at);
        $this->assertNull($fresh->federated_skipped_at);
    }

    public function test_a_save_that_writes_federated_at_itself_keeps_it(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        // The federation sync stamps federated_at in the same save that may carry a listed field.
        $stamp = now()->subHour()->startOfSecond();
        $event = $event->fresh();
        $event->name = 'Renamed and stamped';
        $event->federated_at = $stamp;
        $event->save();

        $this->assertSame($stamp->format('Y-m-d H:i:s'), (string) $event->fresh()->getRawOriginal('federated_at'));
    }

    public function test_an_unrelated_save_leaves_the_federation_stamp(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $event->forceFill(['federated_at' => now()->subDay()])->save();

        $event = $event->fresh();
        $event->rsvp_sold = 3;
        $event->save();

        $this->assertNotNull($event->fresh()->getRawOriginal('federated_at'));
    }

    public function test_the_category_name_is_cached_from_the_creator_schedule_when_the_category_changes(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $first = array_key_first(config('app.event_categories'));
        $second = array_keys(config('app.event_categories'))[1];

        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'category_id' => $first]);
        $this->assertSame((new ScheduleCategories($role))->getCategoryName((int) $first), $event->category_name);

        $event->category_id = $second;
        $event->save();
        $this->assertSame((new ScheduleCategories($role))->getCategoryName((int) $second), $event->fresh()->category_name);

        $event->category_id = null;
        $event->save();
        $this->assertNull($event->fresh()->category_name, 'no category, no cached name');
    }

    public function test_the_category_name_is_left_alone_when_the_category_does_not_change(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $first = array_key_first(config('app.event_categories'));
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'category_id' => $first]);

        Event::whereKey($event->id)->update(['category_name' => 'Kept as stored']);
        $event = $event->fresh();
        $event->name = 'Renamed';
        $event->save();

        $this->assertSame('Kept as stored', $event->fresh()->category_name);
    }

    public function test_moving_a_one_off_rekeys_its_add_ons_sold_counts_too(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, [
            'tickets_enabled' => true,
            'starts_at' => '2026-08-16 00:00:00',
            'timezone' => 'America/New_York',
            'creator_role_id' => $role->id,
        ]);
        $addon = $this->createTicket($event, ['is_addon' => true, 'sold' => json_encode(['2026-08-15' => 2])]);

        $event = $event->fresh();
        $event->starts_at = '2026-08-21 00:00:00';
        $event->save();

        $this->assertSame(['2026-08-20' => 2], json_decode($addon->fresh()->getRawOriginal('sold'), true));
    }

    /**
     * A changed original drops its machine translation, on the event and on every schedule's
     * pivot copy of it, and sends the event back to the translation queue.
     */
    #[DataProvider('originals')]
    public function test_a_changed_original_drops_its_translations_on_the_event_and_every_pivot(string $field, array $eventCleared, array $pivotCleared): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'description' => 'First words', 'short_description' => 'First']);
        $event->forceFill([
            'name_en' => 'Name EN',
            'description_en' => 'Words EN',
            'short_description_en' => 'Short EN',
            'translation_attempts' => 3,
        ])->save();
        EventRole::where('event_id', $event->id)->update([
            'name_translated' => 'Name T',
            'description_translated' => 'Words T',
            'description_html_translated' => '<p>Words T</p>',
            'short_description_translated' => 'Short T',
            'translation_attempts' => 2,
        ]);

        $event = $event->fresh();
        $event->{$field} = 'Changed '.$field;
        $event->save();

        $fresh = $event->fresh();
        foreach ($eventCleared as $column) {
            $this->assertNull($fresh->getRawOriginal($column), "event {$column}");
        }
        $this->assertSame(0, (int) $fresh->translation_attempts);

        $pivot = EventRole::where('event_id', $event->id)->first();
        foreach ($pivotCleared as $column) {
            $this->assertNull($pivot->getRawOriginal($column), "pivot {$column}");
        }
        $this->assertSame(0, (int) $pivot->translation_attempts);
        $kept = array_diff(['name_translated', 'description_translated', 'short_description_translated'], $pivotCleared);
        foreach ($kept as $column) {
            $this->assertNotNull($pivot->getRawOriginal($column), "pivot {$column} is another field's and stays");
        }
    }

    public static function originals(): array
    {
        return [
            'name' => ['name', ['name_en'], ['name_translated']],
            'description' => ['description', ['description_en', 'description_html_en'], ['description_translated', 'description_html_translated']],
            'short description' => ['short_description', ['short_description_en'], ['short_description_translated']],
        ];
    }

    public function test_a_translation_corrected_by_hand_survives_a_change_of_its_original(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'description' => 'First words']);
        $event->forceFill(['description_en' => 'Words corrected'])->save();
        $event = $event->fresh();
        (new EventTranslations($event))->markTranslationManual('description');
        $event->save();

        $event = $event->fresh();
        $event->description = 'Second words';
        $event->save();

        $this->assertSame('Words corrected', $event->fresh()->description_en);
    }

    public function test_a_new_event_with_a_flyer_queues_its_image_variants(): void
    {
        Queue::fake();
        $role = $this->createRole($this->createOwner(), 'venue');

        $this->createEvent($role, ['flyer_image_url' => 'flyer_created.png']);

        Queue::assertPushed(GenerateEventImageVariants::class);
    }

    public function test_the_homepage_wall_is_dropped_for_a_new_event_and_a_deleted_one_but_not_for_any_save(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $key = MarketingController::wallCacheKey();

        Cache::put($key, 'cached wall', 600);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $this->assertFalse(Cache::has($key), 'a new event belongs on the wall');

        Cache::put($key, 'cached wall', 600);
        $event = $event->fresh();
        $event->description = 'Nothing the wall prints';
        $event->save();
        $this->assertTrue(Cache::has($key), 'a description edit leaves the wall alone');

        Cache::put($key, 'cached wall', 600);
        $event->fresh()->delete();
        $this->assertFalse(Cache::has($key), 'a deleted event leaves the wall');
    }

    public function test_an_import_writing_over_a_hand_correction_keeps_the_correction_in_its_html_too(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'description' => 'First words']);
        $event = $event->fresh();
        $event->description_en = 'Words *corrected*';
        (new EventTranslations($event))->markTranslationManual('description');
        $event->save();

        // An import or a feed fills the translation of an event it updates.
        $event = $event->fresh();
        $event->description_en = 'Words *from the machine*';
        $event->save();

        $fresh = $event->fresh();
        $this->assertSame('Words *corrected*', $fresh->description_en);
        $this->assertStringContainsString('<em>corrected</em>', $fresh->description_html_en);
    }

    public function test_a_booking_saved_as_a_draft_is_unlisted_and_stamped_published(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $type = $this->createAppointmentType($role);

        $event = $this->createEvent($role, [
            'creator_role_id' => $role->id,
            'appointment_type_id' => $type->id,
            'is_draft' => true,
            'is_private' => false,
        ]);

        $this->assertSame('unlisted', $event->visibilityState());
        $this->assertNotNull($event->published_at, 'unlisted is published, so the stamp follows the state the hook wrote');
    }

    public function test_a_translation_is_queued_soon_for_new_or_changed_originals_only(): void
    {
        config(['services.google.gemini_key' => 'test-key', 'queue.default' => 'database']);
        $role = $this->createRole($this->createOwner(), 'venue');

        Queue::fake();
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        Queue::assertPushed(TranslateEventSoon::class, fn ($job) => $job->eventId === $event->id);

        // The job is unique per event while it waits, and the fake never runs it: drop the lock.
        Cache::flush();
        Queue::fake();
        $event = $event->fresh();
        $event->rsvp_sold = 2;
        $event->save();
        Queue::assertNotPushed(TranslateEventSoon::class);

        Cache::flush();
        Queue::fake();
        $event = $event->fresh();
        $event->name = 'A changed name';
        $event->save();
        Queue::assertPushed(TranslateEventSoon::class, fn ($job) => $job->eventId === $event->id);

        // Changed, but every original already has its translation.
        Cache::flush();
        Queue::fake();
        $event = $event->fresh();
        $event->forceFill([
            'name' => 'Changed again', 'name_en' => 'Changed again EN',
            'description' => null, 'short_description' => null,
        ])->save();
        Queue::assertNotPushed(TranslateEventSoon::class);
    }

    public function test_no_translation_is_queued_on_the_sync_queue(): void
    {
        Queue::fake();
        config(['services.google.gemini_key' => 'test-key', 'queue.default' => 'sync']);
        $role = $this->createRole($this->createOwner(), 'venue');

        $this->createEvent($role, ['creator_role_id' => $role->id]);

        Queue::assertNotPushed(TranslateEventSoon::class);
    }

    public function test_deleting_an_event_removes_its_sponsor_logo_files_but_never_a_demo_one(): void
    {
        Storage::fake(config('filesystems.default'));
        $prefix = config('filesystems.default') == 'local' ? 'public/' : '';
        Storage::put($prefix.'sponsor_logo_a.png', 'png');
        Storage::put($prefix.'demo_sponsor.png', 'png');

        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['sponsor_logos' => json_encode([
            ['name' => 'A', 'logo' => 'sponsor_logo_a.png'],
            ['name' => 'Demo', 'logo' => 'demo_sponsor.png'],
        ])]);

        $event->delete();

        Storage::assertMissing($prefix.'sponsor_logo_a.png');
        Storage::assertExists($prefix.'demo_sponsor.png');
    }

    public function test_deleting_an_event_forgets_its_registration_link_as_parsed(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['registration_url' => 'https://tickets.example.com/show']);
        DB::table('parsed_event_urls')->insert(['role_id' => $role->id, 'url' => 'https://tickets.example.com/show']);
        DB::table('parsed_event_urls')->insert(['role_id' => $role->id, 'url' => 'https://tickets.example.com/other']);

        $event->delete();

        $this->assertSame(['https://tickets.example.com/other'], DB::table('parsed_event_urls')->pluck('url')->all());
    }

    public function test_without_a_creator_schedule_no_category_name_is_cached(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $first = array_key_first(config('app.event_categories'));
        $event = $this->createEvent($role, ['category_id' => $first]);

        $this->assertNull($event->category_name);
    }
}
