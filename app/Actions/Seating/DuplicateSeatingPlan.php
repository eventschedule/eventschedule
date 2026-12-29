<?php

namespace App\Actions\Seating;

use App\Models\SeatingPlan;
use App\Services\Seating\SeatingStructureService;
use Illuminate\Support\Facades\DB;

/** A copy of a plan on the same schedule: its drawing, its description and its single-seat rule. */
final class DuplicateSeatingPlan
{
    public function __construct(private readonly SeatingStructureService $structure) {}

    public function handle(SeatingPlan $plan, string $name): SeatingPlan
    {
        return DB::transaction(function () use ($plan, $name) {
            $copy = SeatingPlan::create([
                'role_id' => $plan->role_id,
                'name' => $name,
                'description' => $plan->description,
            ] + $plan->orphanRuleDefaults());

            $this->structure->save($copy, $this->structure->toArray($plan));

            return $copy;
        });
    }
}
