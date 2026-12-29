<?php

namespace App\Actions\VendorMaps;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Events\SlugPatternUtils;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The market's weekly (or one-off) event, from "When is the market?". Made directly, the way an
 * import makes one, owned by this schedule and on it as accepted.
 */
final class CreateMarketEvent
{
    public function handle(Role $role, User $user, MarketTimes $times): Event
    {
        [$startAt, $endAt] = $this->firstDay($role, $times);

        return DB::transaction(function () use ($role, $user, $times, $startAt, $endAt) {
            $event = new Event;
            $event->user_id = $user->id;
            $event->creator_role_id = $role->id;
            $event->name = mb_substr(trim((string) $times->name) ?: $role->translatedName(), 0, 200);
            $event->starts_at = $startAt->copy()->utc()->format('Y-m-d H:i:s');
            $event->duration = round($startAt->diffInMinutes($endAt) / 60, 2);
            $event->slug = SlugPatternUtils::generateSlug(null, $event->name, null, null, $role);

            if ($times->days !== []) {
                $this->repeatWeekly($event, $times);
            } elseif (! empty($times->lastDate)) {
                // A one-off event over several days (an expo): its length covers them all.
                $last = Carbon::parse($times->lastDate.' '.$endAt->format('H:i'), $startAt->getTimezone());
                $event->duration = max($event->duration, round($startAt->diffInMinutes($last) / 60, 2));
            }

            $event->save();
            $event->roles()->attach($role->id, ['is_accepted' => true]);

            // Counted toward the daily cap SetUpVendorMap asked, as SaveEvent counts its own.
            UsageTrackingService::track(UsageTrackingService::EVENT_CREATE, $role->id);

            return $event;
        });
    }

    /** @return array{0: Carbon, 1: Carbon} when the first market opens and closes, where it is held */
    private function firstDay(Role $role, MarketTimes $times): array
    {
        $tz = $role->timezone ?: config('app.timezone');
        $first = $times->firstDate !== null ? Carbon::parse($times->firstDate, $tz) : Carbon::now($tz)->startOfDay();

        if ($times->days !== []) {
            // The first of the chosen weekdays from that day on.
            while (! in_array($first->dayOfWeek, $times->days, true)) {
                $first->addDay();
            }
        }

        $startAt = Carbon::parse($first->format('Y-m-d').' '.($times->starts ?? '08:00'), $tz);
        $endAt = Carbon::parse($first->format('Y-m-d').' '.($times->ends ?? '14:00'), $tz);
        if ($endAt->lte($startAt)) {
            $endAt->addDay();
        }

        return [$startAt, $endAt];
    }

    private function repeatWeekly(Event $event, MarketTimes $times): void
    {
        $mask = '0000000';
        foreach ($times->days as $day) {
            $mask[$day] = '1';
        }

        $event->days_of_week = $mask;
        $event->recurring_frequency = 'weekly';

        if (! empty($times->lastDate)) {
            $event->recurring_end_type = 'on_date';
            $event->recurring_end_value = $times->lastDate;
        }
    }
}
