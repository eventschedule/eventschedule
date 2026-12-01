<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Services\Events\EventTranslations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's languages and the translations a person corrected by hand, called directly, where
 * the planted breaks of the nets for moving them out of the model found nothing holding them
 * (REFACTOR_PLAN.md P-B). The translation and correction tests hold the rest.
 */
class EventTranslationsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function schedule(int $id, string $type, ?string $language, ?string $target): Role
    {
        $role = new Role;
        $role->id = $id;
        $role->type = $type;
        $role->language_code = $language;
        $role->translation_language_code = $target;

        return $role;
    }

    /** @param  Role[]  $roles */
    private function event(array $roles, ?int $creatorId = null): Event
    {
        $event = new Event;
        $event->forceFill(['name' => 'Show', 'creator_role_id' => $creatorId]);
        $event->setRelation('roles', collect($roles));

        return $event;
    }

    /** @return array{0: string, 1: string} */
    private function languages(Event $event): array
    {
        return [$event->getLanguageCode(), $event->getTranslationLanguageCode()];
    }

    public function test_the_languages_are_the_venues_then_a_performers_then_the_creators(): void
    {
        $venue = $this->schedule(1, 'venue', 'de', 'en');
        $act = $this->schedule(2, 'talent', 'fr', 'es');
        $curator = $this->schedule(3, 'curator', 'it', 'pt');

        $this->assertSame(['de', 'en'], $this->languages($this->event([$act, $venue])));
        $this->assertSame(['fr', 'es'], $this->languages($this->event([$this->schedule(1, 'venue', null, null), $act])));
        $this->assertSame(['fr', 'es'], $this->languages($this->event([$curator, $act])), 'a curator is not a performer');
        $this->assertSame(['it', 'pt'], $this->languages($this->event([$curator], 3)), 'the creator, last');
        $this->assertSame(['en', 'en'], $this->languages($this->event([$curator])));
        $this->assertSame(['en', 'en'], $this->languages($this->event([])));

        $event = $this->event([$venue]);
        $this->assertSame(['de', 'en'], $this->languages($event));
        $event->setRelation('roles', collect([$act]));
        $this->assertSame(['de', 'en'], $this->languages($event), 'remembered');
    }

    public function test_a_translation_is_soon_with_a_key_and_a_real_queue(): void
    {
        config(['services.google.gemini_key' => 'g', 'services.openai.api_key' => null, 'queue.default' => 'database']);
        $this->assertTrue(EventTranslations::translatesSoon());
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => 'o']);
        $this->assertTrue(EventTranslations::translatesSoon());
        config(['services.openai.api_key' => null]);
        $this->assertFalse(EventTranslations::translatesSoon());
        config(['services.openai.api_key' => 'o', 'queue.default' => 'sync']);
        $this->assertFalse(EventTranslations::translatesSoon());
    }

    public function test_a_correction_is_recorded_dated_and_forgotten(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $hash = EventTranslations::translationSourceHash('Show');
        $this->assertSame(sha1("a\nb\nc"), EventTranslations::translationSourceHash(" a\r\nb\rc \n"));

        $event = $this->event([]);
        $event->forceFill(['translation_overrides' => null, 'description' => 'Words']);
        $this->assertFalse((new EventTranslations($event))->translationIsManual('name'));

        (new EventTranslations($event))->markTranslationManual('name', $hash, 'de');
        $this->assertSame(['name' => ['source' => $hash, 'at' => now()->toIso8601String(), 'lang' => 'de']], $event->translationOverrides());
        $this->assertTrue((new EventTranslations($event))->translationIsManual('name'));
        $this->assertFalse((new EventTranslations($event))->translationIsStale('name'));
        $event->name = 'Show, renamed';
        $this->assertTrue((new EventTranslations($event))->translationIsStale('name'));

        (new EventTranslations($event))->markTranslationManual('description', 'not-a-hash');
        $this->assertSame(['source' => null, 'at' => now()->toIso8601String(), 'lang' => null], $event->translationOverrides()['description']);
        $this->assertFalse((new EventTranslations($event))->translationIsStale('description'), 'not dated yet');
        $this->assertNull(json_decode($event->getAttributes()['translation_overrides'], true)['description']['source'], 'not stored either');

        (new EventTranslations($event))->keepTranslationOverride('name');
        $this->assertNull($event->translationOverrides()['name']['source']);
        (new EventTranslations($event))->keepTranslationOverride('short_description');
        $this->assertSame(['name', 'description'], array_keys($event->translationOverrides()));

        $event->forceFill(['name_en' => 'Mine', 'description_en' => 'Meine', 'description_html_en' => '<p>Meine</p>', 'translation_attempts' => 3]);
        (new EventTranslations($event))->useAutomaticTranslation('name');
        $this->assertNull($event->name_en);
        $this->assertSame('<p>Meine</p>', $event->description_html_en);
        $this->assertSame(0, (int) $event->translation_attempts);
        $this->assertSame(['description'], array_keys($event->translationOverrides()));

        $event->translation_attempts = 3;
        (new EventTranslations($event))->useAutomaticTranslation('description');
        $this->assertNull($event->description_en);
        $this->assertNull($event->description_html_en);
        $this->assertSame(0, (int) $event->translation_attempts);
        $this->assertNull($event->getAttributes()['translation_overrides'], 'none left: null, not an empty list');
    }

    public function test_a_changed_original_keeps_a_correction_unless_it_was_emptied(): void
    {
        $event = $this->event([]);
        $event->forceFill(['translation_overrides' => null, 'name' => 'Show']);
        $this->assertFalse((new EventTranslations($event))->keepsHandTranslation('name'), 'nothing corrected');

        (new EventTranslations($event))->markTranslationManual('name');
        $this->assertTrue((new EventTranslations($event))->keepsHandTranslation('name'));
        $event->name = '   ';
        $this->assertFalse((new EventTranslations($event))->keepsHandTranslation('name'));
        $this->assertFalse((new EventTranslations($event))->translationIsManual('name'), 'and the correction goes');
    }

    public function test_a_correction_is_not_overwritten_by_anything_but_a_correction(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($venue, ['name_en' => 'Machine']);
        (new EventTranslations($event))->markTranslationManual('name', EventTranslations::translationSourceHash($event->name), 'en');
        $event->name_en = 'Mine';
        $event->save();
        $event = $event->fresh();
        $this->assertSame('Mine', $event->name_en);

        $event->name_en = 'Feed';
        $event->save();
        $this->assertSame('Mine', $event->fresh()->name_en, 'an import writing name_en');

        $this->travel(5)->minutes();
        $event = $event->fresh();
        (new EventTranslations($event))->markTranslationManual('name', $event->translationOverrides()['name']['source'], 'en');
        $event->name_en = 'Mine, again';
        $event->save();
        $this->assertSame('Mine, again', $event->fresh()->name_en, 'a new correction against the same original');
    }

    public function test_a_save_that_writes_no_translation_reads_no_corrections(): void
    {
        $event = $this->createEvent($this->createRole($this->createOwner(), 'venue'));
        $narrow = Event::query()->select(['id', 'name'])->find($event->id);
        $narrow->name = 'Renamed';

        DB::flushQueryLog();
        DB::enableQueryLog();
        (new EventTranslations($narrow))->holdHandTranslations();
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_corrections_in_a_language_the_event_no_longer_translates_into_are_dropped(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['translation_language_code' => 'de']);
        $event = $this->createEvent($venue, ['name_en' => 'Le nom', 'description_en' => 'Text', 'description_html_en' => '<p>Text</p>', 'short_description_en' => 'Kurz']);
        DB::table('events')->where('id', $event->id)->update([
            'translation_attempts' => 4,
            'translation_overrides' => json_encode([
                'name' => ['source' => null, 'at' => null, 'lang' => 'fr'],
                'description' => ['source' => null, 'at' => null, 'lang' => 'fr'],
                'short_description' => ['source' => null, 'at' => null],
            ]),
        ]);
        $event = $event->fresh();

        (new EventTranslations($event))->dropCorrectionsInAnotherLanguage();

        $row = DB::table('events')->where('id', $event->id)->first();
        $this->assertNull($row->name_en);
        $this->assertNull($row->description_en);
        $this->assertNull($row->description_html_en);
        $this->assertSame('Kurz', $row->short_description_en);
        $this->assertSame(0, (int) $row->translation_attempts);
        $this->assertSame(['short_description' => ['source' => null, 'at' => null, 'lang' => 'de']], json_decode($row->translation_overrides, true));
        $this->assertNull($event->name_en);
        $this->assertSame(['short_description'], array_keys($event->translationOverrides()));
        $this->assertFalse($event->isDirty(), 'the model is as the row is');

        // Nothing corrected: nothing read again.
        $plain = $this->createEvent($venue)->fresh()->load('roles');
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new EventTranslations($plain))->dropCorrectionsInAnotherLanguage();
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        // Only stamping: the attempts stay.
        $other = $this->createEvent($venue);
        DB::table('events')->where('id', $other->id)->update(['translation_attempts' => 4, 'translation_overrides' => json_encode(['name' => ['source' => null, 'at' => null]])]);
        $other = $other->fresh();
        (new EventTranslations($other))->dropCorrectionsInAnotherLanguage();
        $this->assertSame(4, (int) DB::table('events')->where('id', $other->id)->value('translation_attempts'));
        $this->assertSame('de', $other->translationOverrides()['name']['lang']);

        // The last one dropped: null.
        $last = $this->createEvent($venue);
        DB::table('events')->where('id', $last->id)->update(['translation_overrides' => json_encode(['name' => ['source' => null, 'at' => null, 'lang' => 'fr']])]);
        (new EventTranslations($last->fresh()))->dropCorrectionsInAnotherLanguage();
        $this->assertNull(DB::table('events')->where('id', $last->id)->value('translation_overrides'));

        // A venue chosen since: the event's schedules are read again.
        $moved = $this->createEvent($venue);
        DB::table('events')->where('id', $moved->id)->update(['translation_overrides' => json_encode(['name' => ['source' => null, 'at' => null, 'lang' => 'de']])]);
        $moved = $moved->fresh();
        $this->assertSame('de', $moved->getTranslationLanguageCode());
        $moved->roles()->detach($venue->id);
        $moved->roles()->attach($this->createRole($owner, 'venue', ['translation_language_code' => 'it'])->id, ['is_accepted' => true]);
        (new EventTranslations($moved))->dropCorrectionsInAnotherLanguage();
        $this->assertSame([], $moved->translationOverrides());
    }
}
