<?php

namespace App\Repos;

use App\Actions\Events\Save\ApplyRecurrence;
use App\Actions\Events\Save\ResolveParticipants;
use App\Actions\Events\Save\ResolveVenue;
use App\Actions\Events\Save\SyncListings;
use App\Actions\Events\Save\SyncTicketSetup;
use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\Ticket;
use App\Queries\Events\GuestEventLookup;
use App\Queries\Events\UpcomingEvents;
use App\Services\EventTranslationEdits;
use App\Services\WebhookService;
use App\Utils\AiImageIssuance;
use App\Utils\ColorUtils;
use App\Utils\ImageUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventRepo
{
    /** Number of attendees notified by the most recent saveEvent() call (drives the AP toast); null if none. */
    public ?int $lastNotifiedCount = null;

    /** How many of lastNotifiedCount are interest-list rows rather than ticket holders. */
    public ?int $lastNotifiedInterestCount = null;

    /**
     * Whether the most recent saveEvent() call ignored a posted ai_flyer_image, which was not a
     * name issued to the schedule it saved under (AiImageIssuance). Drives the AP toast.
     */
    public bool $aiImageRejected = false;

    /** Moved to SaveEvent (S2.7(b)); kept for the code that reads it here. */
    public const SERVER_OWNED_FIELDS = SaveEvent::SERVER_OWNED_FIELDS;

    /** Moved to SaveEvent (S2.7(b)); kept for the code that reads it here. */
    public const TICKET_PANEL_FIELDS = SaveEvent::TICKET_PANEL_FIELDS;

    /**
     * Resolve the default category id to apply to a new event on this schedule.
     * Returns the role's default_category_id only if it's still in the schedule's
     * effective enabled list; otherwise null. Use this everywhere we auto-tag
     * imports/new-events with the schedule default.
     */
    public static function resolveDefaultCategoryId(?Role $role): ?int
    {
        if (! $role || ! $role->default_category_id) {
            return null;
        }
        $enabledIds = collect($role->getEventCategories())->pluck('id')->all();

        return in_array((int) $role->default_category_id, $enabledIds, true)
            ? (int) $role->default_category_id
            : null;
    }

    /**
     * Serialize an event into the `cloned_event` session payload shape consumed by
     * EventController::create(). Shared by the Clone action and Event Templates so
     * the two can't drift. The caller decides where the payload goes (session for a
     * one-off clone, a persisted EventTemplate row for a template).
     */
    public static function buildClonePayload(Event $event): array
    {
        $event->loadMissing(['tickets', 'addons', 'roles', 'curators', 'parts']);

        // Copy fillable fields (skip id/slug)
        $clonedEventData = [];
        foreach ($event->getFillable() as $field) {
            if (! in_array($field, ['id', 'slug'])) {
                $clonedEventData[$field] = $event->$field;
            }
        }

        // Recurrence columns are NOT in $fillable, so the getFillable() loop above
        // skips them - without this the day-of-week pattern and date exceptions would
        // be silently dropped (the form keys recurrence off $event->days_of_week).
        $clonedEventData['days_of_week'] = $event->days_of_week;
        // Not fillable either. Carried so the clone's form prefills custom_field_values only when
        // they are keyed by the cloning schedule's fields (Event::customFieldValuesBelongTo()):
        // create() stamps the clone's creator as the cloning schedule, which would otherwise make
        // another schedule's answers look like its own. Older templates without it fall back to
        // that creator, as before.
        $clonedEventData['custom_field_values_role_id'] = $event->custom_field_values_role_id ?? $event->creator_role_id;
        $clonedEventData['recurring_include_dates'] = $event->recurring_include_dates;
        $clonedEventData['recurring_exclude_dates'] = $event->recurring_exclude_dates;
        // Not fillable. Carried so a copy made by a team member the preset switch binds keeps the
        // preset (EventController::create() keeps it only if it is the copying schedule's own).
        $clonedEventData['ticket_preset_id'] = $event->ticket_preset_id;
        // Not fillable. A copy keeps the translations a person corrected by hand (the name_en and
        // friends ride in the fillable loop above): the create form posts them back as corrections,
        // dated against the source's original (EventTranslationEdits, translation_basis).
        $clonedEventData['translation_overrides'] = $event->translationOverrides() ?: null;

        // Reset fields that shouldn't be carried to a new event
        $clonedEventData['flyer_image_url'] = null;
        $clonedEventData['sponsor_logos'] = null;
        // "This event's own" without the logos is a copy that shows no sponsors at all.
        if (($clonedEventData['sponsor_mode'] ?? null) === 'custom') {
            $clonedEventData['sponsor_mode'] = 'default';
        }
        $clonedEventData['rsvp_sold'] = 0;
        // The photo gallery (GalleryImage) is deliberately not carried either: its photos are of
        // the event being copied, and a clone's form starts with an empty gallery to fill.

        // Capture the source flyer's raw filename (not the accessor URL) so it can be
        // copied to a new physical file when the new event is saved. Demo flyers live
        // in public/images/demo/ (not in Storage), so they're skipped.
        $rawFlyer = $event->getAttributes()['flyer_image_url'] ?? null;
        $clonedFlyer = ($rawFlyer && ! str_starts_with($rawFlyer, 'demo_')) ? $rawFlyer : null;

        // Clone tickets (reset sold quantities; field list lives in Ticket::toClonePayload)
        $clonedTickets = [];
        foreach ($event->tickets as $ticket) {
            $clonedTickets[] = $ticket->toClonePayload();
        }
        if (empty($clonedTickets)) {
            // Represent "no tickets" as a single empty-fields array (rehydrated into a
            // blank Ticket by create()) - never a model instance, so it round-trips as JSON.
            $clonedTickets = [[]];
        }

        // Clone add-ons (reset sold quantities)
        $clonedAddons = [];
        foreach ($event->addons as $addon) {
            $clonedAddons[] = [
                'type' => $addon->type,
                'quantity' => $addon->quantity,
                'price' => $addon->price,
                'description' => $addon->description,
            ];
        }

        // Prepare venue and members
        $venue = $event->venue;
        $selectedMembers = [];
        foreach ($event->roles as $each) {
            if ($each->isTalent()) {
                $selectedMembers[] = $each->toData();
            }
        }

        // Prepare curator data
        $curatorIds = [];
        $curatorGroups = [];
        foreach ($event->curators as $curator) {
            $curatorId = UrlUtils::encodeId($curator->id);
            $curatorIds[] = $curatorId;
            $groupId = $event->getGroupIdForSubdomain($curator->subdomain);
            if ($groupId) {
                $curatorGroups[$curatorId] = UrlUtils::encodeId($groupId);
            }
        }

        // Clone event parts
        $clonedParts = [];
        foreach ($event->parts as $part) {
            $clonedParts[] = [
                'name' => $part->name,
                'description' => $part->description,
                'start_time' => $part->start_time,
                'end_time' => $part->end_time,
            ];
        }

        return [
            'event' => $clonedEventData,
            'tickets' => $clonedTickets,
            'addons' => $clonedAddons,
            'venue_id' => $venue ? UrlUtils::encodeId($venue->id) : null,
            'selected_members' => $selectedMembers,
            'curators' => $curatorIds,
            'curator_groups' => $curatorGroups,
            'parts' => $clonedParts,
            'flyer_image_filename' => $clonedFlyer,
        ];
    }

    /**
     * Tell the outside that a PUBLISHED event was saved: the calendars its schedule is connected
     * to, and whoever listens for event webhooks.
     *
     * The end of every save, and of a feed's update of an event it made (FeedEventWriter), which
     * writes the model directly because a save reads everything a request does not carry as
     * emptied.
     *
     * @param  bool  $isNewOrJustPublished  The outside has not seen this event before.
     */
    public function announceSave(Event $event, ?Role $currentRole, bool $isNewOrJustPublished): void
    {
        // A cancelled event has been taken off connected calendars (EventLifecycleService::
        // cancel()), and the calendar jobs create the entry when they find no mapping for it:
        // saving a cancelled event used to put it straight back. It returns when it is restored.
        if (! $event->is_cancelled) {
            // Sync to Google Calendar for the current role
            if ($currentRole && $currentRole->syncsToGoogle()) {
                if ($isNewOrJustPublished) {
                    $event->syncToGoogleCalendar('create');
                } else {
                    $event->syncToGoogleCalendar('update');
                }
            } elseif ($currentRole) {
                // Sync for members even when owner sync is not enabled
                $memberAction = $isNewOrJustPublished ? 'create' : 'update';
                foreach ($currentRole->getMembersWithCalendarSync() as $member) {
                    if ($member->google_token) {
                        SyncEventToGoogleCalendar::dispatchSync(
                            $event, $currentRole, $memberAction, $member, $member->pivot->google_calendar_id
                        );
                    }
                }
            }

            // Sync to Outlook / Microsoft calendar for the current role
            if ($currentRole && $currentRole->syncsToMicrosoft()) {
                if ($isNewOrJustPublished) {
                    $event->syncToMicrosoftCalendar('create');
                } else {
                    $event->syncToMicrosoftCalendar('update');
                }
            }

            // Sync to CalDAV for the current role
            if ($currentRole && $currentRole->syncsToCalDAV()) {
                if ($isNewOrJustPublished) {
                    $event->syncToCalDAV('create');
                } else {
                    $event->syncToCalDAV('update');
                }
            }
        }

        // Dispatch webhook
        WebhookService::dispatch(
            $isNewOrJustPublished ? 'event.created' : 'event.updated',
            $event
        );
    }

    /**
     * Which schedule each row of the last saveEvent()'s `members` became, keyed as posted (copied
     * back from SaveEvent). Read by EventController to link a booking picked in the participant
     * picker (ParticipantBookings).
     *
     * @var array<string, int>
     */
    private array $memberKeyMap = [];

    private ?SaveEvent $saver = null;

    /** @return array<string, int> */
    public function memberKeyMap(): array
    {
        return $this->memberKeyMap;
    }

    /**
     * A venue schedule for a place no schedule stands for yet: unclaimed, with the look every
     * new venue gets, in the country and language of the schedule it is made for.
     *
     * Only the row. Who follows it, and whether somebody claims it, is the caller's: saveEvent()
     * decides that from the request, and a feed (FeedVenueResolver) has its own answer.
     *
     * @param  array{name?: ?string, name_en?: ?string, email?: ?string, phone?: ?string, address1?: ?string, address2?: ?string, city?: ?string, state?: ?string, postal_code?: ?string, country_code?: ?string, language_code?: ?string, website?: ?string}  $details
     */
    public function makeVenue(array $details, ?Role $for, ?string $timezone): Role
    {
        $countryCode = ($details['country_code'] ?? null) ?: $for?->country_code;

        $venue = new Role;
        $venue->name = $details['name'] ?? null;
        $venue->name_en = $details['name_en'] ?? null;
        $venue->email = $details['email'] ?? null;
        $venue->phone = ($details['phone'] ?? null) ?: null;
        $venue->type = 'venue';
        $venue->address1 = $details['address1'] ?? null;
        $venue->address2 = $details['address2'] ?? null;
        $venue->city = $details['city'] ?? null;
        $venue->state = $details['state'] ?? null;
        $venue->postal_code = $details['postal_code'] ?? null;
        // A place given by its address alone is named after it, and its address is made from that
        // name rather than from eight random letters, unless there was nothing to name it after.
        $named = trim((string) $venue->name) !== '' || trim((string) $venue->name_en) !== '' || $venue->nameFromAddress() !== null;
        $venue->fillNameFromAddress();
        $venue->subdomain = Role::generateSubdomain($named ? $venue->name : null, $venue->name_en, shortest: false);
        $venue->country_code = $countryCode ? strtolower($countryCode) : null;
        $venue->language_code = ($details['language_code'] ?? null) ?: $for?->language_code;
        $venue->timezone = $timezone;
        $venue->website = $details['website'] ?? null;
        $venue->background_colors = ColorUtils::randomGradient();
        $venue->background_rotation = rand(0, 359);
        $venue->font_color = '#ffffff';
        $venue->save();
        $venue->refresh();

        return $venue;
    }

    /**
     * Make $file the event's flyer: checked, the flyer it replaces deleted, resized, stored, saved.
     *
     * One implementation for the three ways a flyer arrives as a file: the event form's upload,
     * the API's upload endpoint, and a picture the API fetched from an address. The API's
     * endpoint used to keep a copy of this that deleted the old flyer before it had checked the
     * new one and never resized, so a 6000px poster sent that way was stored whole.
     *
     * The type is read from the name's extension AND from the bytes: either alone is whatever
     * the sender says.
     *
     * @throws ValidationException
     */
    public function storeFlyer(Event $event, UploadedFile $file): void
    {
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
            throw ValidationException::withMessages([
                'flyer_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp',
            ]);
        }

        $this->deleteFlyerFile($event);

        // Resize oversized flyers before storage. Graphic generation
        // decodes these via GD, which OOMs on multi-megapixel images on
        // small PHP-FPM workers (e.g. DigitalOcean App Platform's 128MB
        // cap). We resize the temp file in place so storeAs() uploads
        // the smaller version, which works for both local and S3 disks.
        // An animated flyer is stored whole, since a re-encode keeps one
        // frame; graphic generation budgets that decode itself
        // (AbstractEventDesign::safeImageCreateFromString()).
        ImageUtils::resizeImageToMax($file->getRealPath(), 2000);

        $filename = strtolower('flyer_'.Str::random(32).'.'.$extension);
        $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

        $event->flyer_image_url = $filename;
        $event->save();
    }

    /** Take the flyer off an event. The model's saving hook removes its resized copies. */
    public function removeFlyer(Event $event): void
    {
        if (! ($event->getAttributes()['flyer_image_url'] ?? null)) {
            return;
        }

        $this->deleteFlyerFile($event);

        $event->flyer_image_url = null;
        $event->save();
    }

    private function deleteFlyerFile(Event $event): void
    {
        $path = $event->getAttributes()['flyer_image_url'] ?? null;

        if (! $path) {
            return;
        }

        if (config('filesystems.default') == 'local') {
            $path = 'public/'.$path;
        }

        Storage::delete($path);
    }

    /**
     * Moved to App\Actions\Events\SaveEvent (S2.7(b)). The doors call this until each builds a
     * SaveEventInput; one Action per repository, so what a save reports persists between calls as
     * it did, and is copied back here for the doors that read it.
     */
    public function saveEvent($currentRole, $request, $event = null, $followNewRoles = true, ?string $timezoneOverride = null, bool $allowExistingVenueClaim = false, ?string $importSource = null, ?string $importBatch = null, ?string $externalId = null, ?UploadedFile $flyer = null)
    {
        $this->saver ??= new SaveEvent($this, new ResolveVenue($this), new ResolveParticipants, new SyncTicketSetup, new SyncListings, new ApplyRecurrence);

        try {
            return $this->saver->handle(SaveEventInput::fromRequest($currentRole, $request, $event, $followNewRoles, $timezoneOverride, $allowExistingVenueClaim, $importSource, $importBatch, $externalId, $flyer))->event;
        } finally {
            $this->lastNotifiedCount = $this->saver->lastNotifiedCount;
            $this->lastNotifiedInterestCount = $this->saver->lastNotifiedInterestCount;
            $this->aiImageRejected = $this->saver->aiImageRejected;
            $this->memberKeyMap = $this->saver->memberKeyMap();
        }
    }

    /**
     * Compute which attendee-relevant details changed between the pre-save snapshot and the saved event.
     * Pure helper (no side effects) so it is unit-testable. Date/time fires only for non-recurring events
     * (mirrors the boot-hook cascade boundary, Event.php). Venue + online link collapse into a single
     * "location" change with a variant so an in-person<->online move reads as one coherent message.
     */
    public static function detectMaterialChanges(array $old, array $new): array
    {
        $changes = [];

        if (! $new['days_of_week']) {
            if ((string) $old['starts_at'] !== (string) $new['starts_at']
                || (float) $old['duration'] !== (float) $new['duration']) {
                $changes['date'] = [
                    'old_starts_at' => $old['starts_at'],
                    'old_duration' => $old['duration'],
                    'old_timezone' => $old['timezone'],
                ];
            }
        }

        $oldVenueId = $old['venue_id'] ?? null;
        $newVenueId = $new['venue_id'] ?? null;
        $oldUrl = self::normalizeUrl($old['event_url'] ?? null);
        $newUrl = self::normalizeUrl($new['event_url'] ?? null);

        $wasInPerson = (bool) $oldVenueId;
        $isInPerson = (bool) $newVenueId;
        $wasOnline = $oldUrl !== '';
        $isOnline = $newUrl !== '';

        $variant = null;
        if ($wasInPerson && $isOnline && ! $isInPerson) {
            $variant = 'moved_online';
        } elseif ($wasOnline && $isInPerson && ! $isOnline) {
            $variant = 'moved_in_person';
        } elseif ($isInPerson && $oldVenueId !== $newVenueId) {
            $variant = 'venue';
        } elseif ($isOnline && $oldUrl !== $newUrl) {
            $variant = 'online_updated';
        }

        if ($variant) {
            $changes['location'] = [
                'variant' => $variant,
                'old_venue' => $old['venue_name'] ?? null,
                'new_venue' => $new['venue_name'] ?? null,
            ];
        }

        return $changes;
    }

    private static function normalizeUrl(?string $url): string
    {
        return rtrim(strtolower(trim((string) $url)), '/');
    }

    /** Moved to App\Queries\Events\UpcomingEvents (S3.1); kept for RoleController's callers until they call it. */
    public function upcomingForGuest(Role $role, ?Group $group = null, int $limit = 50, int $seriesHorizonDays = 60, ?\Closure $narrow = null, ?Carbon $oneOffFrom = null, ?\Closure $narrowOneOff = null): Collection
    {
        return app(UpcomingEvents::class)->upcomingForGuest($role, $group, $limit, $seriesHorizonDays, $narrow, $oneOffFrom, $narrowOneOff);
    }

    /** Moved to App\Queries\Events\GuestEventLookup (S3.1); kept for RoleController's callers until they call it. */
    public function getEvent($subdomain, $slug, $date = null, $eventId = null, ?Role $role = null)
    {
        return app(GuestEventLookup::class)->getEvent($subdomain, $slug, $date, $eventId, $role);
    }
}
