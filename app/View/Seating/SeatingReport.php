<?php

namespace App\View\Seating;

use App\Models\EventSeatingMap;
use App\Models\SeatingDecoration;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use Illuminate\Support\Collection;

/**
 * The box office's printed sheet (A6: reads): the counts, a row per seat with who holds it and
 * what they bought, each level's drawn seats and decorations with its frame, the sections, and how
 * full each section is. A page view-model of BoxOfficeController::report() and reportCsv(), moved
 * from the controller's reportData() in named steps (docs/REFACTOR_PLAN.md, lane 14j), held by
 * BoxOfficeReportCharacterizationTest.
 *
 * Positions are worked out here rather than in the view so the Blade stays dumb - including the
 * same fallback the picker and console use for a plan whose seats carry no coordinates, which
 * would otherwise draw the whole house stacked on one point.
 */
final class SeatingReport
{
    private const PAD = 24;

    /** @var array<string, int> */
    private array $counts = ['total' => 0, 'sold' => 0, 'held' => 0, 'blocked' => 0, 'available' => 0];

    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    /**
     * Drawn seats, keyed by level. Levels are separate spaces and every level's first section
     * starts at the same origin, so drawing them on one canvas put the balcony on top of the
     * stalls. Paper has no level switcher, so the report stacks them with a heading each.
     *
     * @var array<int, array<int, array<string, mixed>>>
     */
    private array $drawnByLevel = [];

    /** @var array<int, array<string, mixed>> */
    private array $occupancyPerSection = [];

    private function __construct(private readonly EventSeatingMap $map) {}

    /** available | sold | blocked (staff hold, no expiry) | held (a guest's live cart). */
    public static function seatState(SeatingSeat $seat): string
    {
        if ($seat->isAvailable()) {
            return 'available';
        }

        return $seat->status === 'sold' ? 'sold' : ($seat->isBlocked() ? 'blocked' : 'held');
    }

    /** @return array{counts: array<string, int>, rows: array, levels: array, sections: Collection, occupancy: array} */
    public static function for(EventSeatingMap $map): array
    {
        return (new self($map))->build();
    }

    private function build(): array
    {
        $sections = SeatingSection::where('event_seating_map_id', $this->map->id)
            ->where('is_deleted', false)->orderBy('position')->get();

        // saleTicket.ticket eager-loaded with the rest: the sheet now names what each seat holder
        // bought, and doing that per row is an N+1 over the whole house.
        $seats = SeatingSeat::with(['sale', 'saleTicket.ticket'])
            ->where('event_seating_map_id', $this->map->id)
            ->whereIn('seating_section_id', $sections->pluck('id'))
            ->orderBy('row_position')->orderBy('position')
            ->get();

        $levelNames = $this->map->levels()->pluck('name', 'id');
        $decorationsByLevel = SeatingDecoration::where('event_seating_map_id', $this->map->id)
            ->orderBy('position')->get()->groupBy('seating_level_id');

        foreach ($sections as $section) {
            $this->walkSection($section, $seats->where('seating_section_id', $section->id)->values());
        }

        return [
            'counts' => $this->counts,
            'rows' => $this->rows,
            'levels' => $this->levels($levelNames, $decorationsByLevel),
            'sections' => $sections,
            // How full the house is, and which part of it is soft. OrphanSeatRule::soldPercent()
            // has computed the first number on every guest selection since the feature shipped and
            // rendered it to nobody; the per-section split answers the question a producer actually
            // asks, which is not "how many" but "where are the empty seats".
            'occupancy' => $this->occupancy(),
        ];
    }

    /** One section's seats: counted, listed, drawn, and its own occupancy. */
    private function walkSection(SeatingSection $section, Collection $mine): void
    {
        $levelKey = $section->seating_level_id ?? 0;
        $this->drawnByLevel[$levelKey] ??= [];
        $drawn = &$this->drawnByLevel[$levelKey];

        $degenerate = $mine->count() > 1
            && $mine->pluck('x')->unique()->count() === 1
            && $mine->pluck('y')->unique()->count() === 1;

        $rowOrder = $mine->pluck('row_position')->unique()->sort()->values()->all();
        $rowOrderIndex = array_flip($rowOrder);

        // Position within its own row, precomputed once per section.
        //
        // This used to be re-derived per seat with a where()->values()->search() chain, which
        // is two full passes over the section for every seat in it - 2N^2 closure calls. A
        // single 2,000-seat section took 8 million of them and pushed the report and its CSV
        // to several seconds; at the 6,000-seat cap it was 72 million and timed out. The CSV
        // is a streamDownload, so that timeout arrived after a 200 and produced a truncated
        // file rather than an error.
        $indexInRow = [];
        $seenPerRow = [];
        foreach ($mine as $seat) {
            $indexInRow[$seat->id] = $seenPerRow[$seat->row_position] = ($seenPerRow[$seat->row_position] ?? -1) + 1;
        }

        $sectionSold = 0;
        $sectionTotal = 0;

        foreach ($mine as $seat) {
            $state = self::seatState($seat);
            $this->counts['total']++;
            $this->counts[$state]++;

            // Tallied HERE, in the pass that was walking every seat anyway. occupancy() used to
            // redo it with a where() and a filter() per section, which is the same two-passes-
            // per-section shape the comment above says it cost us once already.
            $sectionTotal++;
            $sectionSold += $state === 'sold' ? 1 : 0;

            $this->rows[] = $this->row($section, $seat, $state);

            $index = $indexInRow[$seat->id];

            // Rotation included: this sheet resolves absolute positions rather than drawing a
            // transformed group, so it is the one renderer that has to apply it by hand. The
            // seat LABELS stay upright, which is what you want on paper.
            [$cx, $cy] = $section->canvasPoint(
                $degenerate ? $index * 26 : $seat->x,
                $degenerate ? ($rowOrderIndex[$seat->row_position] ?? 0) * 30 : $seat->y,
            );

            $drawn[] = [
                'x' => $cx,
                'y' => $cy,
                'state' => $state,
                'kind' => $seat->kind,
                'label' => $seat->seat_label,
            ];
        }

        if ($sectionTotal > 0) {
            $this->occupancyPerSection[] = [
                'name' => $section->name,
                'sold' => $sectionSold,
                'total' => $sectionTotal,
                'percent' => (int) round($sectionSold / $sectionTotal * 100),
            ];
        }

        unset($drawn);
    }

    /** @return array<string, mixed> */
    private function row(SeatingSection $section, SeatingSeat $seat, string $state): array
    {
        return [
            'section' => $section->name,
            'row' => $seat->row_label,
            'seat' => $seat->seat_label,
            'status' => $this->stateLabel($state),
            'name' => $state === 'sold' ? ($seat->sale->name ?? '') : '',
            'email' => $state === 'sold' ? ($seat->sale->email ?? '') : '',
            'note' => $seat->hold_note ?? '',
            'kind' => $seat->kind,
            // The raw state, so the sheet can narrow to what is actually taken. `status` is
            // a translated label and is no use as a filter key.
            'state' => $state,
            // What they bought, which the sheet never carried - at the door "Stalls" and
            // "Circle" is the difference between letting someone through and not.
            'ticket' => $state === 'sold' ? ($seat->saleTicket?->ticket?->type ?? '') : '',
            // A tick when they are already inside, and an empty BOX when they are not, so
            // the printed sheet can be marked by hand. It had no column for this at all.
            // Gated on sold like name and email above: a row released after its holder
            // scanned in would otherwise print somebody else's tick.
            'arrived' => $state === 'sold' && $seat->checked_in_at !== null,
        ];
    }

    /** Each level that has seats, framed with its decorations, in level order. */
    private function levels(Collection $levelNames, Collection $decorationsByLevel): array
    {
        $pad = self::PAD;
        $levels = [];

        // In LEVEL order, which is what $levelNames carries - EventSeatingMap::levels() orders by
        // position. Walking $drawnByLevel instead would print the levels in the order each one's
        // first section happens to sit, so a balcony whose section came first printed above the
        // stalls. Anything with no level at all goes last rather than being dropped.
        $levelKeys = $levelNames->keys()->all();
        foreach (array_keys($this->drawnByLevel) as $key) {
            if (! in_array($key, $levelKeys, true)) {
                $levelKeys[] = $key;
            }
        }

        foreach ($levelKeys as $levelKey) {
            $drawn = $this->drawnByLevel[$levelKey] ?? [];

            // A level holding only a stage still has nothing to sell, so it stays off the sheet.
            if (! $drawn) {
                continue;
            }

            $xs = array_column($drawn, 'x');
            $ys = array_column($drawn, 'y');

            // The stage frames with the seats, or a sheet fitted to the seats alone crops it off
            // the top of the page - which is where a stage always is.
            $decorations = ($decorationsByLevel[$levelKey] ?? collect())->map(function ($d) use (&$xs, &$ys) {
                [$x1, $y1, $x2, $y2] = $d->bounds();
                $xs[] = $x1;
                $xs[] = $x2;
                $ys[] = $y1;
                $ys[] = $y2;

                return [
                    'kind' => $d->kind, 'label' => $d->label,
                    'x' => $d->x, 'y' => $d->y,
                    'width' => $d->width, 'height' => $d->height, 'rotation' => $d->rotation,
                ];
            })->values()->all();

            $levels[] = [
                'name' => $levelNames[$levelKey] ?? null,
                'drawn' => $drawn,
                'decorations' => $decorations,
                'viewBox' => sprintf('%d %d %d %d', min($xs) - $pad, min($ys) - $pad,
                    max(60, max($xs) - min($xs) + $pad * 2), max(60, max($ys) - min($ys) + $pad * 2)),
            ];
        }

        return $levels;
    }

    /** Human label for a seat state, for the printed sheet and the CSV. */
    private function stateLabel(string $state): string
    {
        return match ($state) {
            'sold' => __('messages.seating_count_sold'),
            'blocked' => __('messages.seating_count_blocked'),
            'held' => __('messages.seating_count_held'),
            default => __('messages.seating_legend_available'),
        };
    }

    /**
     * How full the house is, section by section.
     *
     * Not OrphanSeatRule::soldPercent(): that counts "not available", which folds a box office hold
     * in with a sale. A producer reading this needs SOLD - seats that brought money in - separately
     * from seats staff are sitting on. The per-section figures are accumulated by walkSection()'s
     * own pass over the seats. Deriving them here meant a where() and a filter() over the WHOLE
     * house per section - 200 sections against 6,000 seats is over a million comparisons for a
     * figure the CSV does not even print.
     */
    private function occupancy(): array
    {
        $total = max(1, (int) $this->counts['total']);

        return [
            'percent' => (int) round($this->counts['sold'] / $total * 100),
            'sold' => (int) $this->counts['sold'],
            'total' => (int) $this->counts['total'],
            'sections' => $this->occupancyPerSection,
        ];
    }
}
