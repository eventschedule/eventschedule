<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TranslationGlossaryEntry;
use App\Models\User;
use App\Services\Translation\TranslationTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form draws for the translation switch and the glossary (Details): the switch and
 * the language as stored, the language "Translate into" suggests and shows, the glossary's terms, the
 * terms the page shows (so a save removes only those) and the name of the language over the second
 * column; and each of them as the page posted it, after a save the server refused for another field.
 * The page's script is driven in a browser by tests/Browser/ScheduleTranslationJourneyTest.
 */
class ScheduleTranslationFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private function venue(array $attrs = []): Role
    {
        $this->owner = $this->createOwner();
        $role = $this->createRole($this->owner, 'venue');
        $role->forceFill(array_merge(['language_code' => 'en', 'translation_language_code' => 'es', 'country_code' => 'us'], $attrs))->saveQuietly();

        return $role->fresh();
    }

    private function page(Role $role, array $old = []): string
    {
        return $this->actingAs($this->owner)->withSession($old ? ['_old_input' => $old] : [])
            ->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    private function terms(Role $role, array $terms): void
    {
        foreach ($terms as $i => [$term, $translation]) {
            TranslationGlossaryEntry::create(['role_id' => $role->id, 'term' => $term, 'translation' => $translation, 'position' => $i]);
        }
    }

    /** The switch, the language box, the picker's choice and suggestion, and the glossary as drawn. */
    private function drawn(string $html): array
    {
        preg_match('/<input type="checkbox" id="translation_enabled"[^>]*>/', $html, $switch);
        preg_match('/<div id="translation-language-wrapper" class="([^"]*)"/', $html, $wrapper);
        preg_match('/<select name="translation_language_code"[^>]*data-suggested="([^"]*)"/s', $html, $suggested);
        preg_match('/<select name="translation_language_code".*?<\/select>/s', $html, $picker);
        preg_match_all('/<option value="([^"]*)"[^>]*\bselected\b/', $picker[0], $selected);
        preg_match('/<button type="button" class="event-subrow details-tab"( hidden="hidden")?\s+data-row-group="details" data-tab="glossary"/', $html, $row);
        preg_match_all('/name="glossary_seen\[\]" value="([^"]*)"/', $html, $seen);
        preg_match_all('/name="glossary\[(\d+)\]\[term\]" value="([^"]*)"/', $html, $terms);
        preg_match_all('/name="glossary\[(\d+)\]\[translation\]" value="([^"]*)"/', $html, $translations);
        preg_match('/<span data-glossary-language>([^<]*)<\/span>/', $html, $head);
        preg_match('/data-glossary-next="(\d+)"/', $html, $next);

        return [
            'on' => str_contains($switch[0], ' checked'),
            'language' => ! str_contains($wrapper[1], 'hidden'),
            'suggested' => $suggested[1],
            'chosen' => $selected[1],
            'row' => ($row[1] ?? '') === '',
            'seen' => array_map('html_entity_decode', $seen[1]),
            'terms' => array_map(fn ($i, $t) => $i.'='.html_entity_decode($t), $terms[1], $terms[2]),
            'translations' => array_map('html_entity_decode', $translations[2]),
            'head' => trim(html_entity_decode($head[1])),
            'next' => (int) $next[1],
        ];
    }

    public function test_the_switch_and_the_glossary_are_drawn_as_stored(): void
    {
        $role = $this->venue();
        $this->terms($role, [['Main Hall', 'Sala Principal'], ['Brand & Co', null]]);
        $names = TranslationTargets::options();

        $this->assertSame([
            'on' => true, 'language' => true, 'suggested' => 'es', 'chosen' => ['es'], 'row' => true,
            'seen' => ['Main Hall', 'Brand & Co'], 'terms' => ['0=Main Hall', '1=Brand & Co'], 'translations' => ['Sala Principal', ''],
            'head' => $names['es'], 'next' => 2,
        ], $this->drawn($this->page($role)));
    }

    public function test_off_with_no_terms_it_is_drawn_off_on_one_empty_row(): void
    {
        // Written in English in Mexico, translation off: Spanish is suggested and chosen beforehand.
        $role = $this->venue(['translation_language_code' => 'en', 'country_code' => 'mx']);

        $this->assertSame([
            'on' => false, 'language' => false, 'suggested' => 'es', 'chosen' => ['es'], 'row' => false,
            'seen' => [], 'terms' => ['0='], 'translations' => [''],
            'head' => TranslationTargets::options()['es'], 'next' => 1,
        ], $this->drawn($this->page($role)));

        // Nothing to suggest (written in English, in the United States): "Choose a language", named
        // over the column by the picker's own label.
        $role = $this->venue(['translation_language_code' => 'en']);
        $drawn = $this->drawn($this->page($role));
        $this->assertSame('', $drawn['suggested']);
        $this->assertSame([''], $drawn['chosen']);
        $this->assertSame(__('messages.translate_into'), $drawn['head']);
    }

    public function test_a_refused_save_draws_them_as_posted(): void
    {
        $role = $this->venue();
        $this->terms($role, [['Main Hall', 'Sala Principal'], ['Brand', null]]);
        $names = TranslationTargets::options();

        // Turned off: off, the language and the row put away; the stored terms still drawn.
        $drawn = $this->drawn($this->page($role, ['translation_enabled' => '0']));
        $this->assertFalse($drawn['on'] || $drawn['language'] || $drawn['row']);
        $this->assertSame(['0=Main Hall', '1=Brand'], $drawn['terms']);

        // Another language and other terms: as posted, the stored list's terms still the ones seen.
        $drawn = $this->drawn($this->page($role, [
            'translation_enabled' => '1', 'translation_language_code' => 'fr',
            'glossary_submitted' => '1', 'glossary' => [3 => ['term' => 'Stage', 'translation' => 'Scène'], 7 => ['term' => 'Lobby', 'translation' => '']],
        ]));
        $this->assertSame(['on' => true, 'language' => true, 'suggested' => 'es', 'chosen' => ['fr'], 'row' => true,
            'seen' => ['Main Hall', 'Brand'], 'terms' => ['0=Stage', '1=Lobby'], 'translations' => ['Scène', ''],
            'head' => $names['fr'], 'next' => 2], $drawn);

        // Every term removed: one empty row; the terms seen as the page posted them.
        $drawn = $this->drawn($this->page($role, ['glossary_submitted' => '1', 'glossary_seen_submitted' => '1', 'glossary_seen' => ['Brand']]));
        $this->assertSame(['0='], $drawn['terms']);
        $this->assertSame(['Brand'], $drawn['seen']);
        $this->assertSame(1, $drawn['next']);

        // Turned on from off: on, its language shown, the row too.
        $off = $this->venue(['translation_language_code' => 'en', 'country_code' => 'mx']);
        $drawn = $this->drawn($this->page($off, ['translation_enabled' => '1']));
        $this->assertTrue($drawn['on'] && $drawn['language'] && $drawn['row']);
    }
}
