<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\SeatingPlan;
use App\Services\Schedules\ScheduleSelling;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;

/**
 * What the Seating row of the event form's Tickets tab starts from
 * (resources/js/pages/event-edit/EventSeating.vue): the venue's seating plans, each with its bands,
 * the seats each band holds and a picture of the room, the row's words and the box office's two
 * links. The plan the event uses is the form's (the data island's event, laid over by a refused
 * save in event/edit), because the row's summary, the ticket types' band selects and the presets
 * read it too; the plans are the form's seatingPlanOptions for the same reason. A venue with no
 * plan yet is offered the row that leads to where one is built (offersNewPlan).
 */
final class TicketSeatingEditor
{
    /** @var Collection<int, array{id: mixed, name: mixed, bands: mixed, bandCounts: mixed, seats: int, thumb: mixed}> */
    public readonly Collection $seatingPlanOptions;

    public readonly bool $offersNewPlan;

    /**
     * @param  bool  $tabDrawn  whether the Tickets tab draws its own rows (someone shown the ticket
     *                          setup, and not a team member the preset switch binds): the plans are
     *                          read only then
     */
    public function __construct(private Event $event, private Role $role, private string $subdomain, bool $tabDrawn)
    {
        $role = $this->role;

        if (! $tabDrawn) {
            $this->seatingPlanOptions = collect();
            $this->offersNewPlan = false;

            return;
        }

        // Deliberately distinctive names: these blocks share the VIEW
        // scope, so a plain $plans here would be visible to every
        // block below it.
        // isVenue() as well as the plan gate: only a venue owns a
        // plan, so on any other schedule type this is a query that
        // can only ever come back empty.
        $seatingPlanList = $role->isVenue() && (new ScheduleSelling($role))->seatingEnabled()
            ? SeatingPlan::with('sections')
                ->where('role_id', $role->id)->where('is_deleted', false)
                ->orderBy('name')->get()
            : collect();
        // bandCounts: how many seats each band actually holds. The band
        // select was names alone, so the organizer priced blind - and a
        // band no ticket claims is invisible until the box office
        // refuses a sale from it. thumb: which room this is, since four
        // plans in a dropdown are four indistinguishable strings.
        // One grouped count per plan rather than a query PAIR per band.
        // sections is already eager-loaded and the relation excludes
        // deleted ones, so the section ids and the standing capacities
        // both come from memory.
        $seatingPlanOptions = $seatingPlanList->map(function ($p) {
            $byBand = $p->sections->filter(fn ($s) => filled($s->band))->groupBy('band');

            $seatsPerSection = $p->seats()
                ->whereIn('seating_section_id', $p->sections->pluck('id'))
                ->toBase()
                ->selectRaw('seating_section_id, count(*) as aggregate')
                ->groupBy('seating_section_id')
                ->pluck('aggregate', 'seating_section_id');

            $countFor = function ($sections) use ($seatsPerSection) {
                $seats = $sections->sum(fn ($s) => (int) ($seatsPerSection[$s->id] ?? 0));

                // Standing sections hold a capacity, not seats, and the
                // band select shows whichever the room actually uses.
                return $seats ?: (int) $sections->where('kind', 'standing')->sum('capacity');
            };

            return [
                'id' => $p->id,
                'name' => $p->name,
                'bands' => $byBand->keys()->values()->all(),
                'bandCounts' => $byBand->map($countFor)->all(),
                'seats' => (int) $seatsPerSection->sum(),
                'thumb' => $p->thumbnail(200),
            ];
        })->values();

        $this->seatingPlanOptions = $seatingPlanOptions;
        // A schedule with no seating plan yet: the first row says what one is for and leads to where
        // it is built (the Seating tab, a venue's alone).
        $this->offersNewPlan = $role->isVenue() && (new ScheduleSelling($role))->seatingEnabled() && $seatingPlanOptions->isEmpty();
    }

    /** The component's values, under one key of the island (its lines are a budget). */
    public function setup(): array
    {
        // The box office and this date's own map, once the event is saved on a plan.
        $links = $this->event->exists && $this->event->hasAllocatedSeating() ? [
            'boxOffice' => route('box_office.show', ['subdomain' => $this->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]),
            'design' => route('seating.occurrence_design', ['subdomain' => $this->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]),
        ] : null;

        return [
            'plans' => $this->seatingPlanOptions,
            'links' => $links,
            'words' => $this->words(['seating_plan', 'seating_no_plan', 'seating_plan_help', 'seating_seats', 'seating_bands_unmapped'])
                + ($links ? $this->words(['seating_box_office', 'seating_modify_this_date']) : []),
        ];
    }

    /** @param  list<string>  $keys */
    private function words(array $keys): array
    {
        return array_combine($keys, array_map(fn (string $key) => __('messages.'.$key), $keys));
    }
}
