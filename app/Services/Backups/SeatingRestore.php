<?php

namespace App\Services\Backups;

use App\Models\Event;
use App\Models\EventSeatingMap;
use App\Models\Role;
use App\Models\SeatingDecoration;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\SeatingTable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * A backup's seating restored: the schedule's reusable plans, and each event's per-date snapshot
 * with who is sitting where, every seat bound to the restored sale and ticket line or put back on
 * sale. Row by row: a measure the archive leaves out is the column's default, and a row the
 * database refuses is left out (with what stands on it) instead of taking the plan with it.
 */
final class SeatingRestore
{
    /**
     * Restore one reusable seating plan.
     *
     * A template carries no ticket_id and no bookings, so nothing here needs the sale maps - the
     * per-occurrence snapshot is where those live.
     */
    public static function importSeatingPlan(array $data, Role $role, array &$idMap): SeatingPlan
    {
        $plan = SeatingPlan::create([
            'role_id' => $role->id,
            'name' => $data['name'] ?? __('messages.seating_plan'),
            'description' => $data['description'] ?? null,
            'is_deleted' => (bool) ($data['is_deleted'] ?? false),
            // Defaults match the migration, so a backup taken before these columns existed restores
            // to the same behaviour it had when it was written.
            'orphan_rule_enabled' => (bool) ($data['orphan_rule_enabled'] ?? true),
            'orphan_rule_min_gap' => (int) ($data['orphan_rule_min_gap'] ?? 1),
            'orphan_rule_lift_pct' => (int) ($data['orphan_rule_lift_pct'] ?? 90),
        ]);

        self::importSeatingStructure($data, ['seating_plan_id' => $plan->id], $idMap);

        return $plan;
    }

    /**
     * Restore one per-occurrence snapshot, including who is sitting where.
     *
     * Must run AFTER the event's tickets, sales and sale tickets: every one of those is a _ref this
     * remaps, and a seat whose sale cannot be resolved is restored as available rather than bound
     * to whatever id happens to occupy that row now.
     */
    public static function importSeatingMap(array $data, Event $event, array &$idMap): void
    {
        $planRef = $data['_seating_plan_ref_id'] ?? null;

        $map = EventSeatingMap::create([
            'event_id' => $event->id,
            'event_date' => $data['event_date'] ?? null,
            'seating_plan_id' => $planRef ? ($idMap['seating_plans'][$planRef] ?? null) : null,
            'orphan_rule_enabled' => (bool) ($data['orphan_rule_enabled'] ?? true),
            'orphan_rule_min_gap' => (int) ($data['orphan_rule_min_gap'] ?? 1),
            'orphan_rule_lift_pct' => (int) ($data['orphan_rule_lift_pct'] ?? 90),
            'materialized_at' => $data['materialized_at'] ?? null,
        ]);

        self::importSeatingStructure($data, ['event_seating_map_id' => $map->id], $idMap, true);
    }

    /**
     * Levels, sections, tables and seats for one restored owner.
     *
     * Levels, sections and tables go through create() so the models' casts apply - there are tens of
     * them, not thousands. Seats do not: a 6,000-seat venue with a dozen snapshotted dates is 70,000+
     * rows, and one INSERT each would hold the restore transaction open for minutes while a selfhost
     * install runs it inline in the web request. They are chunked in blocks of 500 the same way
     * SeatingMapService::copyStructure() writes them.
     */
    private static function importSeatingStructure(array $data, array $ownerAttrs, array &$idMap, bool $isMap = false): void
    {
        $levelIds = self::importLevels($data, $ownerAttrs);

        self::importDecorations($data, $ownerAttrs, $levelIds);

        $sectionIds = self::importSections($data, $ownerAttrs, $idMap, $isMap, $levelIds);

        $tableIds = self::importTables($data, $sectionIds);

        [$rows, $refIds] = self::seatRows($data, $ownerAttrs, $idMap, $isMap, $sectionIds, $tableIds);

        self::insertSeats($rows, $refIds, $ownerAttrs, $idMap, $isMap);
    }

    /**
     * One row of the archive; null, reported, for one that cannot be written.
     *
     * @template T of Model
     *
     * @param  callable(): T  $create
     * @return T|null
     */
    private static function row(callable $create): ?Model
    {
        try {
            return $create();
        } catch (\Exception $e) {
            report($e);

            return null;
        }
    }

    private static function importLevels(array $data, array $ownerAttrs): array
    {
        $levelIds = [];
        foreach ($data['levels'] ?? [] as $row) {
            $level = self::row(fn () => SeatingLevel::create($ownerAttrs + [
                'name' => $row['name'] ?? '',
                'position' => $row['position'] ?? 0,
                'width' => $row['width'] ?? 1200,
                'height' => $row['height'] ?? 800,
            ]));
            if ($level && isset($row['_ref_id'])) {
                $levelIds[$row['_ref_id']] = $level->id;
            }
        }

        return $levelIds;
    }

    private static function importDecorations(array $data, array $ownerAttrs, array $levelIds): void
    {
        // No _ref_id of their own: nothing else in the archive points at a decoration, so there is
        // no id to resolve later. The level reference is the only link it needs.
        foreach ($data['decorations'] ?? [] as $row) {
            $levelRef = $row['_level_ref_id'] ?? null;
            $levelId = $levelRef ? ($levelIds[$levelRef] ?? null) : null;

            if (! $levelId) {
                continue;
            }

            self::row(fn () => SeatingDecoration::create($ownerAttrs + [
                'seating_level_id' => $levelId,
                'kind' => ($row['kind'] ?? 'stage') === 'text' ? 'text' : 'stage',
                'label' => $row['label'] ?? null,
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'width' => $row['width'] ?? 320, 'height' => $row['height'] ?? 40,
                'rotation' => $row['rotation'] ?? 0,
                'position' => $row['position'] ?? 0,
            ]));
        }
    }

    private static function importSections(array $data, array $ownerAttrs, array $idMap, bool $isMap, array $levelIds): array
    {
        $sectionIds = [];
        foreach ($data['sections'] ?? [] as $row) {
            $levelRef = $row['_level_ref_id'] ?? null;
            $ticketRef = $row['_ticket_ref_id'] ?? null;
            $tableTicketRef = $row['_table_ticket_ref_id'] ?? null;

            $section = self::row(fn () => SeatingSection::create($ownerAttrs + [
                'seating_level_id' => $levelRef ? ($levelIds[$levelRef] ?? null) : null,
                // Only a snapshot prices its sections; a template has no event to price against.
                'ticket_id' => ($isMap && $ticketRef) ? ($idMap['tickets'][$ticketRef] ?? null) : null,
                'table_ticket_id' => ($isMap && $tableTicketRef) ? ($idMap['tickets'][$tableTicketRef] ?? null) : null,
                'name' => $row['name'] ?? '',
                'color' => $row['color'] ?? '#4E81FA',
                'kind' => $row['kind'] ?? 'seated',
                'capacity' => $row['capacity'] ?? null,
                'band' => $row['band'] ?? null,
                'accessibility_only' => (bool) ($row['accessibility_only'] ?? false),
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'rotation' => $row['rotation'] ?? 0,
                'position' => $row['position'] ?? 0,
                'shape' => $row['shape'] ?? null,
                'is_deleted' => (bool) ($row['is_deleted'] ?? false),
            ]));
            if ($section && isset($row['_ref_id'])) {
                $sectionIds[$row['_ref_id']] = $section->id;
            }
        }

        return $sectionIds;
    }

    private static function importTables(array $data, array $sectionIds): array
    {
        $tableIds = [];
        foreach ($data['tables'] ?? [] as $row) {
            $sectionRef = $row['_section_ref_id'] ?? null;
            $sectionId = $sectionRef ? ($sectionIds[$sectionRef] ?? null) : null;

            if (! $sectionId) {
                continue;
            }

            $table = self::row(fn () => SeatingTable::create([
                'seating_section_id' => $sectionId,
                'label' => $row['label'] ?? '',
                'shape' => $row['shape'] ?? 'round',
                'seat_count' => $row['seat_count'] ?? 0,
                'booking_mode' => $row['booking_mode'] ?? 'seat',
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'rotation' => $row['rotation'] ?? 0,
                'width' => $row['width'] ?? 120, 'height' => $row['height'] ?? 120,
            ]));
            if ($table && isset($row['_ref_id'])) {
                $tableIds[$row['_ref_id']] = $table->id;
            }
        }

        return $tableIds;
    }

    private static function seatRows(array $data, array $ownerAttrs, array $idMap, bool $isMap, array $sectionIds, array $tableIds): array
    {
        $now = now();
        $rows = [];
        $refIds = [];

        foreach ($data['seats'] ?? [] as $row) {
            $sectionRef = $row['_section_ref_id'] ?? null;
            $sectionId = $sectionRef ? ($sectionIds[$sectionRef] ?? null) : null;

            if (! $sectionId) {
                continue;
            }

            $tableRef = $row['_table_ref_id'] ?? null;
            $saleRef = $row['_sale_ref_id'] ?? null;
            $saleTicketRef = $row['_sale_ticket_ref_id'] ?? null;
            $sourceRef = $row['_source_seat_ref_id'] ?? null;

            $saleId = ($isMap && $saleRef) ? ($idMap['sales'][$saleRef] ?? null) : null;
            $saleTicketId = ($isMap && $saleTicketRef) ? ($idMap['sale_tickets'][$saleTicketRef] ?? null) : null;

            [$status, $holdKind, $holdNote, $holdExpires] = self::restoredSeatState($row, $saleId);

            $rows[] = $ownerAttrs + [
                'seating_section_id' => $sectionId,
                'seating_table_id' => $tableRef ? ($tableIds[$tableRef] ?? null) : null,
                // Points back at the template seat this was copied from. Null unless that plan came
                // in the same backup, or it would bind to a stranger's row.
                'source_seat_id' => $sourceRef ? ($idMap['seating_seats'][$sourceRef] ?? null) : null,
                'row_label' => $row['row_label'] ?? null,
                'row_position' => $row['row_position'] ?? 0,
                'seat_label' => $row['seat_label'] ?? null,
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'kind' => $row['kind'] ?? 'standard',
                'aisle_after' => (bool) ($row['aisle_after'] ?? false),
                'position' => $row['position'] ?? 0,
                'status' => $status,
                'hold_kind' => $holdKind,
                'hold_note' => $holdNote,
                'hold_expires_at' => $holdExpires,
                'hold_token' => null,
                'sale_id' => $saleId,
                'sale_ticket_id' => $saleTicketId,
                // Only meaningful for a seat that came back sold; $saleId is already null when the
                // sale did not survive the restore, and an arrival without a buyer is noise.
                'checked_in_at' => $saleId ? self::restoredSeatTime($row['checked_in_at'] ?? null) : null,
                'state_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Only a template's seats are ever a source_seat_id target, so only a template pays for
            // reading the ids back.
            $refIds[] = $isMap ? null : ($row['_ref_id'] ?? null);
        }

        return [$rows, $refIds];
    }

    private static function insertSeats(array $rows, array $refIds, array $ownerAttrs, array &$idMap, bool $isMap): void
    {
        $firstRefused = null;

        foreach (array_chunk($rows, 500, true) as $chunk) {
            try {
                SeatingSeat::insert(array_values($chunk));
            } catch (QueryException $e) {
                // One seat the database refuses refuses the block: that block again, seat by seat,
                // so the rest come back and $refIds still lines up with what was written.
                foreach ($chunk as $i => $row) {
                    try {
                        SeatingSeat::insert($row);
                    } catch (QueryException $refused) {
                        $firstRefused ??= $refused;
                        unset($refIds[$i]);
                    }
                }
            }
        }
        $refIds = array_values($refIds);

        // Reported once for the plan: one bad value on every seat is one problem, not thousands.
        if ($firstRefused) {
            report($firstRefused);
        }

        if (! $isMap && array_filter($refIds, fn ($ref) => $ref !== null)) {
            // insert() returns no ids. The plan was created moments ago and nothing else writes to
            // it mid-restore, so its seats in id order are exactly the rows we just wrote, in order.
            $ids = SeatingSeat::where($ownerAttrs)->orderBy('id')->pluck('id')->all();

            foreach ($refIds as $i => $ref) {
                if ($ref !== null && isset($ids[$i])) {
                    $idMap['seating_seats'][$ref] = $ids[$i];
                }
            }
        }
    }

    /**
     * What a seat's status means once it has been restored.
     *
     * A cart hold is a live shopper's session - the token and the browser are both gone by the time
     * anyone restores, so keeping it would take seats off sale until a sweeper that may never run
     * clears them. Staff holds (no expiry) are a deliberate decision and survive. A sold seat whose
     * sale did not come through goes back on sale rather than pointing at nothing.
     *
     * @return array{0: string, 1: ?string, 2: ?string, 3: mixed}
     */
    private static function restoredSeatState(array $row, ?int $saleId): array
    {
        $status = $row['status'] ?? 'available';
        $expires = $row['hold_expires_at'] ?? null;

        if ($status === 'sold' && ! $saleId) {
            return ['available', null, null, null];
        }

        if ($status === 'held' && $expires) {
            return ['available', null, null, null];
        }

        if ($status === 'held') {
            return ['held', $row['hold_kind'] ?? 'box_office', $row['hold_note'] ?? null, null];
        }

        return [$status, null, null, null];
    }

    /**
     * A seat's time as the seats' insert() can write it. insert() applies no cast, and a backup file
     * carries the time as JSON writes a date ('2031-04-01T18:00:00.000000Z'), which MySQL refuses
     * for a datetime column: the whole date's seats were lost with it. Back in the app's zone,
     * where the export read it.
     */
    private static function restoredSeatTime(mixed $value): ?Carbon
    {
        return empty($value) ? null : Carbon::parse($value)->setTimezone(config('app.timezone'));
    }
}
