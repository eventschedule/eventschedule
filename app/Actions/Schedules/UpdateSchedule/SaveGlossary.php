<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Jobs\RetranslateGlossaryTerms;
use App\Models\Role;
use App\Services\Translation\TranslationGlossary;

/** A step of UpdateSchedule: the schedule's translation glossary, right after its own save. */
final class SaveGlossary
{
    /** False when the glossary could not be saved: the rest of the save goes on, and the member is told. */
    public function handle(UpdateScheduleInput $input, Role $role): bool
    {
        // Details > Translation glossary, a table of its own (roles is at its row limit). Only on a
        // save whose form drew the list: absent is not empty. After the schedule's own save, so a
        // save refused above (a taken subdomain) changes no glossary either, and ahead of the
        // sub-schedule names translated below, which then use it. What a change touches is handed
        // back to the translator (TranslationGlossary::requeue()), on the queue.
        // Only the rows the page showed are its to remove (glossary_seen[]), as with ticket presets:
        // a term added from another tab since stays. A failure here must not stop the rest of
        // this save, which has already begun (the schedule is saved above).
        if (! $input->demoMode && $input->glossary !== null) {
            try {
                $glossaryChanges = TranslationGlossary::save(
                    $role,
                    $input->glossary,
                    $input->glossarySeen
                );
                if ($glossaryChanges) {
                    RetranslateGlossaryTerms::dispatch($role, $glossaryChanges);
                }
            } catch (\Throwable $e) {
                report($e);

                return false;
            }
        }

        return true;
    }
}
