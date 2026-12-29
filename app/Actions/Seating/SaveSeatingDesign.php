<?php

namespace App\Actions\Seating;

use App\Exceptions\BusinessException;
use App\Models\EventSeatingMap;
use App\Models\SeatingPlan;
use App\Services\Seating\SeatingStructureService;
use Illuminate\Support\Facades\DB;

/** The seating designer's Save, of a plan or of one date's own copy of it: the drawing, the rules, the name. */
final class SaveSeatingDesign
{
    public function __construct(private readonly SeatingStructureService $structure) {}

    /**
     * @throws BusinessException the drawing is too large, or takes away a seat that is sold or held
     */
    public function handle(SeatingPlan|EventSeatingMap $owner, SeatingDesignInput $input): ?SeatingDesignRefused
    {
        if ($input->levels === null) {
            return SeatingDesignRefused::NoDrawing;
        }

        // The designer posts the WHOLE structure and what is not in it is deleted, so two editors with
        // the same plan open would silently erase each other's work. A payload with no revision at all
        // is allowed through - it is an older client or a caller that never read one.
        if ($input->revision !== null && $input->revision !== $owner->structureRevision()) {
            return SeatingDesignRefused::Stale;
        }

        DB::beginTransaction();

        try {
            $this->structure->save($owner, ['levels' => $input->levels]);

            // Asked again once the seats are locked (save() takes them first, as every seat claim
            // does before it touches the map): of two saves at once, the second waited here.
            if ($input->revision !== null && $input->revision !== $this->storedRevision($owner)) {
                DB::rollBack();

                return SeatingDesignRefused::Stale;
            }

            if ($input->name !== null && $owner instanceof SeatingPlan) {
                $owner->name = $input->name;
            }
            $owner->forceFill($input->rules)->save();

            // Always, even when nothing on the row changed: without it a second editor's stale payload
            // still looks current and overwrites this one. On a date's copy it is the poll cursor too:
            // a picker or box office console left open learns that the layout under it has changed.
            $owner->bumpStructureRevision();

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return null;
    }

    private function storedRevision(SeatingPlan|EventSeatingMap $owner): int
    {
        return (int) $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->first()?->structureRevision();
    }
}
