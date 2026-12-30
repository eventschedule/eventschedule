<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\Save\VenueChoice;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\FlyerHandoff;
use App\Support\AfterCommit;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * The event of a flyer dropped on the homepage (FlyerPage), published on the schedule its owner has
 * just made from the same flyer: the name, day, time, place, price and ticket link they checked
 * (FlyerPage::facts() is what the button stands under), and the flyer itself as the event's picture.
 * The day and the place are read as on the event form (FlyerHandoff::fillNewEvent()), and the save is
 * SaveEvent's, as from every other door. Nobody looks at a form in between, so nothing here is a
 * guess: the price goes up as it is written, never as an amount and a currency made of it, and the
 * place is always a venue of its own, never one of the same name in somebody else's town.
 */
final class PublishFlyer
{
    public function __construct(private SaveEvent $saveEvent) {}

    /**
     * @param  array<string, mixed>  $flyer  the waiting hand-off (FlyerHandoff::find())
     *
     * @throws \Throwable when there is no event, and only then
     */
    public function handle(Role $role, User $user, array $flyer): Event
    {
        $event = new Event;
        $filled = FlyerHandoff::fillNewEvent($event, $flyer, $role, $user);
        $roleId = UrlUtils::encodeId($role->id);

        $fields = new EventFields(array_filter([
            'name' => $event->name,
            'short_description' => $event->short_description,
            'description' => ($flyer['price'] ?? '') !== '' ? __('messages.price').': '.$flyer['price'] : null,
            // The save reads a wall-clock time in the zone it is handed.
            'starts_at' => $event->starts_at ? Carbon::parse($event->starts_at, 'UTC')->setTimezone($role->captureTimezone())->format('Y-m-d H:i:s') : null,
            'duration' => $event->duration,
            'event_url' => $event->event_url,
            'registration_url' => $event->registration_url,
            'venue_name' => $filled['venue']['name'] ?? null,
            'venue_address1' => $filled['venue']['address1'] ?? null,
        ], fn ($value) => $value !== null && $value !== '') + [
            'schedule_type' => 'one_time',
            'tickets_enabled' => false,
            'is_draft' => false,
            'is_private' => false,
            'is_internal' => false,
            'members' => $role->isTalent() ? [$roleId => ['name' => $role->name]] : [],
            'curators' => $role->isCurator() ? [$roleId] : [],
        ]);

        $picture = FlyerHandoff::localCopy($flyer);
        $saved = $this->saveEvent->handle(new SaveEventInput(
            $role, $fields, $user,
            timezoneOverride: $role->captureTimezone(),
            flyer: $picture,
            venue: VenueChoice::fromFields($fields, matchesExisting: false),
        ))->event;
        // Spent, whether or not its picture could still be read.
        AfterCommit::attempt(fn () => FlyerHandoff::used($flyer['token']));

        return $saved;
    }
}
