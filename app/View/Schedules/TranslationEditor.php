<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Translation\TranslationGlossary;
use App\Services\Translation\TranslationTargets;

/**
 * What the schedule form's translation switch and its glossary start from (Details in role/edit.blade.php,
 * resources/js/pages/role-edit/translation.js): whether translation is on, the language "Translate into"
 * suggests and the one it shows, the glossary's terms and the name of the language its second box is in,
 * each as the page posted it after a save the server refused; and the words the page's script says.
 */
final class TranslationEditor
{
    /** @var array<int, array{term: string, translation: ?string}>|null */
    private ?array $stored = null;

    public function __construct(private Role $role) {}

    /** Whether the schedule offers a second language: the switch, as posted after a refused save. */
    public function on(): bool
    {
        $posted = old('translation_enabled');
        if ($posted !== null) {
            return (bool) $posted;
        }

        return $this->role->translation_language_code && $this->role->translation_language_code !== $this->role->language_code;
    }

    /** The language "Translate into" goes back to when its choice is no longer offered. */
    public function suggested(): ?string
    {
        return TranslationTargets::suggest($this->role);
    }

    /** The language "Translate into" shows, and the glossary's second box is in. */
    public function chosen(): ?string
    {
        return old('translation_language_code', $this->suggested());
    }

    /** The name of that language over the glossary's second column. */
    public function targetName(): string
    {
        return TranslationTargets::options()[$this->chosen()] ?? __('messages.translate_into');
    }

    /**
     * The glossary's rows: the stored terms, or the list as posted after a refused save. An empty list starts
     * with one empty row, so the first term is typed straight away; posted empty, it is dropped
     * (TranslationGlossary::save()).
     *
     * @return array<int, mixed>
     */
    public function glossaryRows(): array
    {
        $rows = old('glossary_submitted') ? array_values((array) old('glossary', [])) : $this->stored();

        return $rows ?: [['term' => '', 'translation' => null]];
    }

    /**
     * The terms this page shows, so a save removes only those: one added from another tab meanwhile stays.
     * Carried through a refused save.
     *
     * @return array<int, mixed>
     */
    public function glossarySeen(): array
    {
        return old('glossary_seen_submitted') ? array_values((array) old('glossary_seen', [])) : array_column($this->stored(), 'term');
    }

    /** @return array<int, array{term: string, translation: ?string}> */
    private function stored(): array
    {
        return $this->stored ??= TranslationGlossary::entries($this->role);
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        return [
            't' => [
                'translation_disable_warning_u' => __('messages.translation_disable_warning'),
                'glossary_says_retranslate_u' => __('messages.glossary_says_retranslate'),
            ],
        ];
    }
}
