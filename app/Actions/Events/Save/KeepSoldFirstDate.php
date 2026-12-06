<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\EventSeatingMap;
use App\Models\Sale;
use App\Services\Events\Occurrences;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Refuses to make a series a one-time event on another date, in one save, while somebody holds a
 * ticket or a seat on the series' first date (a step of App\Actions\Events\SaveEvent, before
 * anything is written). A series' sales keep the dates they were bought for
 * (EventObserver::rekeyMovedOneOff()), but the first date's seat map follows the event, so a buyer's
 * ticket would name one night and their seat another. With nobody on that date the event moves.
 */
final class KeepSoldFirstDate
{
    /** The sales that hold a place on their date; the others gave it back. */
    private const HOLDING = ['unpaid', 'paid', 'amount_mismatch'];

    /**
     * @param  mixed  $startsAt  the start as it was sent, a wall clock in $timezone
     */
    public function handle(RecurrenceChoice $choice, ?Event $event, mixed $startsAt, ?string $timezone): void
    {
        if (! $event?->days_of_week || ! $event->starts_at || $choice->schedule_type == 'recurring' || ! is_string($startsAt) || $startsAt === '') {
            return;
        }

        $occurrences = new Occurrences($event);
        $firstDate = $occurrences->saleEventDateFor($event->starts_at);
        $newDate = $occurrences->saleEventDateFor(
            Carbon::parse($startsAt, $timezone ?? $event->scheduleTimezone())->utc()->format('Y-m-d H:i:s')
        );

        if ($newDate !== $firstDate && $this->isHeld($event, $firstDate)) {
            throw ValidationException::withMessages([
                'starts_at' => __('messages.series_first_date_sold', ['date' => Carbon::parse($firstDate)->localDate(withWeekday: false)]),
            ]);
        }
    }

    private function isHeld(Event $event, string $date): bool
    {
        return Sale::where('event_id', $event->id)->where('event_date', $date)
            ->where('is_deleted', false)->whereIn('status', self::HOLDING)->exists()
            || EventSeatingMap::where('event_id', $event->id)->where('event_date', $date)
                ->whereHas('seats', fn ($seats) => $seats->where('status', 'sold')
                    ->orWhere(fn ($held) => $held->where('status', 'held')
                        ->where(fn ($q) => $q->whereNull('hold_expires_at')->orWhere('hold_expires_at', '>', now()))))
                ->exists();
    }
}
