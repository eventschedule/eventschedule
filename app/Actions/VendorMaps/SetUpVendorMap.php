<?php

namespace App\Actions\VendorMaps;

use App\Exceptions\EventCreationLimitException;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Services\Schedules\ScheduleLimits;
use Illuminate\Support\Facades\DB;

/** A schedule's vendor map is made, for an event it has, for the market's own new one, or for none yet. */
final class SetUpVendorMap
{
    public function __construct(private readonly CreateMarketEvent $createMarketEvent) {}

    /**
     * @param  ?Event  $event  one the schedule runs, chosen instead of "When is the market?"
     *
     * @throws EventCreationLimitException the market's event would pass the day's cap
     */
    public function handle(Role $role, User $user, string $kind, ?Event $event, MarketTimes $times): void
    {
        $makesEvent = ! $event && $times->areGiven();

        // The market's event is made here and not through SaveEvent, so the daily cap that one asks
        // is asked here too: before the map's row exists, so a refusal leaves nothing behind.
        if ($makesEvent && ! (new ScheduleLimits($role))->canCreateEvent($user)) {
            throw new EventCreationLimitException;
        }

        // createOrFirst underneath: two setups at once (a double tap) meet on one row instead of
        // the second ending on the unique role_id.
        $map = VendorMap::firstOrCreate(['role_id' => $role->id], ['kind' => $kind]);

        DB::transaction(function () use ($map, $role, $user, $kind, $event, $times, $makesEvent) {
            $map = VendorMap::whereKey($map->id)->lockForUpdate()->first();

            // A map that already serves an event keeps it: the setup card is shown only while
            // there is no map, so this is the second of two taps, or a tab opened before the first.
            if ($makesEvent && ! $map->event_id) {
                $event = $this->createMarketEvent->handle($role, $user, $times);
            }

            $map->fill(['kind' => $kind, 'enabled' => true]);
            if ($event) {
                $map->event_id = $event->id;
            }
            $map->save();
        });
    }
}
