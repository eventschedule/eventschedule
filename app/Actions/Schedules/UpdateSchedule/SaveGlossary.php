<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Translation\TranslationGlossary;
use App\Support\LostTransaction;

/** A step of UpdateSchedule: the schedule's translation glossary, right after its own save. */
final class SaveGlossary
{
    /**
     * What changed, which is handed back to the translator once the save is committed
     * (RetranslateGlossaryTerms, on the queue).
     *
     * @return array<int, array{term: string, before: array{translation: ?string}|null, after: array{translation: ?string}|null}>
     *
     * @throws GlossaryNotSaved
     */
    public function handle(UpdateScheduleInput $input, Role $role): array
    {
        if (! self::applies($input)) {
            return [];
        }

        // Only the rows the page showed are its to remove (glossary_seen[]), as with ticket presets:
        // a term added from another tab since stays.
        return $this->orNotSaved(fn () => TranslationGlossary::save($role, $input->glossary, $input->glossarySeen));
    }

    /**
     * The schedule with the glossary this save leaves it with, which is what its new sub-schedules'
     * names are translated by.
     *
     * @throws GlossaryNotSaved
     */
    public function preview(UpdateScheduleInput $input, Role $role): Role
    {
        return self::applies($input)
            ? $this->orNotSaved(fn () => TranslationGlossary::preview($role, $input->glossary, $input->glossarySeen))
            : $role;
    }

    private function orNotSaved(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (\Throwable $e) {
            // A deadlock is the whole save's, which is tried again.
            LostTransaction::rethrow($e);

            throw new GlossaryNotSaved('The translation glossary could not be saved.', previous: $e);
        }
    }

    /**
     * Details > Translation glossary, a table of its own (roles is at its row limit). Only on a
     * save whose form drew the list: absent is not empty.
     */
    private static function applies(UpdateScheduleInput $input): bool
    {
        return ! $input->demoMode && $input->glossary !== null;
    }
}
