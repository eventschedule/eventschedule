<?php

namespace App\View\Events;

use App\Mail\EventChanged;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\EventChangeNotifier;
use App\Services\Events\EventUrls;
use App\Services\Events\Occurrences;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * The mail that tells people an event changed, as it would go out if the form were saved as it
 * stands: nothing here is.
 */
final class ChangeNoticePreview
{
    /** @param  array<string, mixed>  $form  the form's fields, by name; one it does not have is as stored */
    public static function of(Event $event, User $user, array $form): EventChanged
    {
        $role = $event->getRoleWithEmailSettings();
        $note = $form['notify_message'] ?? null;
        $tz = $role && $role->timezone ? $role->timezone : (new Occurrences($event))->getEffectiveTimezone();

        // Build an unsaved "new" event from the submitted form values for a representative preview.
        $new = clone $event;
        if (filled($form['name'] ?? null)) {
            $new->name = $form['name'];
        }
        if (filled($form['event_date'] ?? null) && filled($form['start_time'] ?? null)) {
            try {
                $new->starts_at = Carbon::parse($form['event_date'].' '.$form['start_time'], $tz)
                    ->utc()->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                // Leave the original start time if the submitted values can't be parsed.
            }
        }
        if (filled($form['duration'] ?? null)) {
            $new->duration = (float) $form['duration'];
        }
        if (array_key_exists('event_url', $form)) {
            $new->event_url = $form['event_url'];
        }

        $oldVenueName = optional($event->venue)->getDisplayName();

        // The preview form submits the encoded venue id (like the main form) so a venue change or an
        // in-person <-> online switch is reflected in the preview. A submitted venue_name with no id
        // means a brand-new, unsaved venue, so use a non-numeric 'new:' proxy that still differs from
        // the old id (detectMaterialChanges treats venue_id as a truthy boolean and a !== operand).
        $newInPerson = filled($form['venue_name'] ?? null);
        $newVenueName = $newInPerson ? $form['venue_name'] : null;
        $newVenueId = $newInPerson
            ? (filled($form['venue_id'] ?? null) ? UrlUtils::decodeId($form['venue_id']) : 'new:'.$newVenueName)
            : null;

        $changes = EventChangeNotifier::detectMaterialChanges([
            'starts_at' => $event->starts_at,
            'duration' => $event->duration,
            'timezone' => $event->timezone,
            'days_of_week' => $event->days_of_week,
            'event_url' => $event->event_url,
            'venue_id' => optional($event->venue)->id,
            'venue_name' => $oldVenueName,
        ], [
            'starts_at' => $new->starts_at,
            'duration' => $new->duration,
            'days_of_week' => $new->days_of_week,
            'event_url' => $new->event_url,
            'venue_id' => $newVenueId,
            'venue_name' => $newVenueName,
        ]);

        $eventUrl = $event->getGuestUrl(false, null, true);
        $icalUrl = (new EventUrls($event))->getAppleCalendarUrl();

        return new EventChanged($new, $role, $changes, $eventUrl, $note, $icalUrl, $user->name);
    }
}
