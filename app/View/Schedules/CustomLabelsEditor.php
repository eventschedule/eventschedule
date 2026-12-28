<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Schedules\ScheduleTypeLabel;
use App\View\RefusedPost;
use Illuminate\Support\Collection;

/**
 * What the schedule form's Custom labels row starts from (resources/js/pages/role-edit/custom-labels.js):
 * the words a schedule may rename, each by the name the row shows it under, the ones it has renamed
 * in that order, the ones left to pick, and what a row added on the page is drawn with.
 */
final class CustomLabelsEditor
{
    public function __construct(private Role $role, private string $secondNameLabel, private RefusedPost $refused) {}

    /**
     * A word's name as the row and the list show it: "lineup" is ScheduleTypeLabel's, so an
     * operator's own word for the performers is kept here too.
     */
    public function name(string $key): string
    {
        return self::labelName($key);
    }

    /** The same name where there is no form to draw: a save's refusal names the word by it. */
    public static function labelName(string $key): string
    {
        return $key === 'lineup' ? ScheduleTypeLabel::lineup() : __('messages.'.$key);
    }

    /** Whether a row asks for the word in the schedule's second language too. */
    public function secondField(): bool
    {
        return $this->role->language_code !== 'en';
    }

    /**
     * The words not renamed yet, by name in the alphabet: the list a word is picked from.
     *
     * @return Collection<string, string>
     */
    public function available(): Collection
    {
        $existingLabelKeys = array_keys($this->labels());

        return collect(ScheduleLook::getCustomizableLabels())
            ->filter(fn ($v, $k) => ! in_array($k, $existingLabelKeys))
            ->mapWithKeys(fn ($v, $k) => [$k => $this->name($k)])
            ->sort(SORT_LOCALE_STRING);
    }

    /**
     * The words renamed, by name in the alphabet.
     *
     * @return Collection<string, mixed>
     */
    public function stored(): Collection
    {
        return collect($this->labels())->sortBy(fn ($v, $k) => $this->name($k), SORT_LOCALE_STRING);
    }

    /**
     * The words renamed: as posted, after a save the server refused (the row drew the stored ones,
     * so a word added was gone, one changed was back, and the next save stored that), otherwise as
     * stored. A posted key that names no word that can be renamed is left out.
     *
     * @return array<string, mixed>
     */
    private function labels(): array
    {
        if (! $this->refused->has('custom_labels_submitted')) {
            return $this->role->custom_labels ?? [];
        }

        $words = ScheduleLook::getCustomizableLabels();

        return collect((array) $this->refused->input('custom_labels', []))
            // A word whose text is not text (a hand-made post, which the save refused) is left out.
            ->filter(fn ($label, $key) => is_string($key) && isset($words[$key]) && is_array($label) && is_scalar($label['value'] ?? '') && is_scalar($label['value_en'] ?? ''))
            ->map(fn ($label) => ['value' => (string) ($label['value'] ?? ''), 'value_en' => (string) ($label['value_en'] ?? '')])
            ->all();
    }

    /**
     * The island's `customLabelsSetup`: every word's name (a row added or removed on the page is
     * named and sorted by it), whether a row has the second field, and the words a new row is drawn
     * with, as the page wrote them into its markup.
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        return [
            'customLabelDefaults' => collect(ScheduleLook::getCustomizableLabels())->mapWithKeys(fn ($v, $k) => [$k => $this->name($k)]),
            'showEnField' => $this->secondField(),
            'secondNameLabelHtml' => e($this->secondNameLabel),
            'autoTranslatedPlaceholderRaw' => __('messages.auto_translated_placeholder'),
            'removeRaw' => __('messages.remove'),
        ];
    }
}
