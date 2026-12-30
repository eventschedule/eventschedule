<?php

namespace App\Services\Calendars;

use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Admin\UsageTrackingService;
use App\Services\Events\DefaultCategory;
use App\Services\Events\EventCalendarSync;
use App\Services\Events\EventProvenance;
use App\Services\Events\SlugPatternUtils;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Outbound\SafeFetch;
use App\Services\Schedules\ScheduleCalendars;
use App\Utils\MarkdownUtils;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;

class CalDAVService
{
    use ConvertsLocationToVenue;

    /** Whether the inbound read under way is this calendar's very first (CalendarArrival). */
    protected bool $inboundFirstPull = false;

    /** What creating one entry held back, by reason, for the read's counts. */
    protected array $inboundCounts = [];

    /** The last REPORT got no answer it could read (getEventsFromCalDAV() then returns none). */
    protected bool $reportFailed = false;

    /**
     * Set by the sync command for the schedules it may give their one full read this run
     * (CalendarArrival::needsReread()): every entry is reconciled, unchanged etag or not.
     */
    public bool $rereadAllowed = false;

    /**
     * Test connection to CalDAV server
     */
    public function testConnection(array $settings): array
    {
        try {
            $this->validateSettings($settings);

            $response = $this->makeRequest(
                'PROPFIND',
                $settings['server_url'],
                $settings,
                '<?xml version="1.0" encoding="utf-8"?>
                <d:propfind xmlns:d="DAV:">
                    <d:prop>
                        <d:current-user-principal/>
                    </d:prop>
                </d:propfind>',
                ['Depth' => '0']
            );

            if ($response->successful() || $response->status() === 207) {
                return [
                    'success' => true,
                    'message' => 'Connection successful',
                ];
            }

            return [
                'success' => false,
                'message' => 'Failed to connect: '.$response->status(),
            ];
        } catch (\Exception $e) {
            Log::error('CalDAV connection test failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Discover calendars available on the server
     */
    public function discoverCalendars(array $settings): array
    {
        try {
            $this->validateSettings($settings);

            // First, find the principal URL
            $principalUrl = $this->findPrincipalUrl($settings);
            if (! $principalUrl) {
                // Try the server URL directly as calendar home
                $principalUrl = $settings['server_url'];
            }

            // Find the calendar home set
            $calendarHomeUrl = $this->findCalendarHomeSet($settings, $principalUrl);
            if (! $calendarHomeUrl) {
                $calendarHomeUrl = $principalUrl;
            }

            // List calendars in the calendar home
            $calendars = $this->listCalendars($settings, $calendarHomeUrl);

            return [
                'success' => true,
                'calendars' => $calendars,
            ];
        } catch (\Exception $e) {
            Log::error('CalDAV calendar discovery failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'calendars' => [],
            ];
        }
    }

    /**
     * Create an event on CalDAV server
     */
    public function createEvent(Event $event, Role $role): ?string
    {
        try {
            $settings = $role->getCalDAVSettings();
            if (empty($settings['calendar_url'])) {
                throw new \Exception('No calendar URL configured');
            }

            $uid = $this->generateUid();
            $vcalendar = $this->buildVEvent($event, $role, $uid);

            if (! $vcalendar) {
                Log::warning('CalDAV createEvent skipped: event cannot be converted to VEvent', [
                    'event_id' => $event->id,
                    'role_id' => $role->id,
                ]);

                return null;
            }

            $icsContent = $vcalendar->serialize();

            $eventUrl = rtrim($settings['calendar_url'], '/').'/'.$uid.'.ics';

            $response = $this->makeRequest(
                'PUT',
                $eventUrl,
                $settings,
                $icsContent,
                ['Content-Type' => 'text/calendar; charset=utf-8']
            );

            if ($response->successful() || $response->status() === 201) {
                UsageTrackingService::track(UsageTrackingService::CALDAV_SYNC, $role->id);

                return $uid;
            }

            Log::error('Failed to create CalDAV event', [
                'event_id' => $event->id,
                'status' => $response->status(),
                'body' => $this->sanitizeResponseBody($response->body()),
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error('CalDAV createEvent failed', [
                'event_id' => $event->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Update an event on CalDAV server
     */
    public function updateEvent(Event $event, string $uid, Role $role): bool
    {
        try {
            $settings = $role->getCalDAVSettings();
            if (empty($settings['calendar_url'])) {
                throw new \Exception('No calendar URL configured');
            }

            $vcalendar = $this->buildVEvent($event, $role, $uid);

            if (! $vcalendar) {
                Log::warning('CalDAV updateEvent skipped: event cannot be converted to VEvent', [
                    'event_id' => $event->id,
                    'uid' => $uid,
                    'role_id' => $role->id,
                ]);

                return false;
            }

            $icsContent = $vcalendar->serialize();

            $eventUrl = rtrim($settings['calendar_url'], '/').'/'.$uid.'.ics';

            $response = $this->makeRequest(
                'PUT',
                $eventUrl,
                $settings,
                $icsContent,
                ['Content-Type' => 'text/calendar; charset=utf-8']
            );

            if ($response->successful() || $response->status() === 204) {
                UsageTrackingService::track(UsageTrackingService::CALDAV_SYNC, $role->id);

                return true;
            }

            Log::error('Failed to update CalDAV event', [
                'event_id' => $event->id,
                'uid' => $uid,
                'status' => $response->status(),
            ]);

            return false;
        } catch (\Exception $e) {
            Log::error('CalDAV updateEvent failed', [
                'event_id' => $event->id,
                'uid' => $uid,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Delete an event from CalDAV server
     */
    public function deleteEvent(string $uid, Role $role): bool
    {
        try {
            $settings = $role->getCalDAVSettings();
            if (empty($settings['calendar_url'])) {
                throw new \Exception('No calendar URL configured');
            }

            $eventUrl = rtrim($settings['calendar_url'], '/').'/'.$uid.'.ics';

            $response = $this->makeRequest(
                'DELETE',
                $eventUrl,
                $settings
            );

            if ($response->successful() || $response->status() === 204 || $response->status() === 404) {
                return true;
            }

            Log::error('Failed to delete CalDAV event', [
                'uid' => $uid,
                'status' => $response->status(),
            ]);

            return false;
        } catch (\Exception $e) {
            Log::error('CalDAV deleteEvent failed', [
                'uid' => $uid,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Sync all events for a role to CalDAV
     */
    public function syncToCalDAV(Role $role): array
    {
        $results = [
            'created' => 0,
            'updated' => 0,
            'errors' => 0,
        ];

        if (! (new ScheduleCalendars($role))->syncsToCalDAV()) {
            return $results;
        }

        // Use chunking to avoid memory issues with large event sets
        Event::whereHas('roles', function ($query) use ($role) {
            $query->where('roles.id', $role->id);
        })->where('is_draft', false)->with(['roles' => function ($query) use ($role) {
            $query->where('roles.id', $role->id);
        }])->chunk(100, function ($events) use ($role, &$results) {
            foreach ($events as $event) {
                try {
                    $uid = (new EventCalendarSync($event))->getCalDAVEventUidForRole($role->id);

                    if ($uid) {
                        // Event already exists in CalDAV, skip (updates are handled separately)
                        continue;
                    }

                    // Create new event
                    $newUid = $this->createEvent($event, $role);
                    if ($newUid) {
                        (new EventCalendarSync($event))->setCalDAVEventUidForRole($role->id, $newUid);
                        $results['created']++;
                    } else {
                        $results['errors']++;
                    }
                } catch (\Exception $e) {
                    Log::error('Failed to sync event to CalDAV', [
                        'event_id' => $event->id,
                        'error' => $e->getMessage(),
                    ]);
                    $results['errors']++;
                }
            }
        });

        return $results;
    }

    /**
     * Sync events from CalDAV to local database
     */
    public function syncFromCalDAV(Role $role): array
    {
        $results = [
            'created' => 0,
            'updated' => 0,
            'errors' => 0,
        ];

        if (! (new ScheduleCalendars($role))->syncsFromCalDAV()) {
            return $results;
        }

        try {
            $settings = $role->getCalDAVSettings();
            if (empty($settings['calendar_url'])) {
                return $results;
            }

            // The very first read of this calendar, which the owner is told about.
            $this->inboundFirstPull = ! $role->caldav_last_sync_at && empty(CalendarArrival::settings($role)->caldav_first_pull);
            // Owed only by a sync that has read before: a first read reads everything anyway. It
            // only judges: a changed entry (its etag) is still applied, as on any read, but an
            // entry with no event here is left for the next ordinary read, which the server's
            // change marker (hasChanges()) still sends, so one the owner deleted is not made again.
            $rereading = $this->rereadAllowed && $role->caldav_last_sync_at && CalendarArrival::needsReread($role, CalendarArrival::CALDAV);
            CalendarArrival::bindCarriedOver($role, CalendarArrival::CALDAV);

            // Get events from CalDAV
            $this->reportFailed = false;
            $events = $this->getEventsFromCalDAV($settings);

            // A server that did not answer is not an empty calendar: nothing is recorded, and the
            // full read is not marked done.
            if ($this->reportFailed) { // @phpstan-ignore if.alwaysFalse (getEventsFromCalDAV() sets it when the server does not answer)
                // hasChanges() stored the server's change marker before asking; forgotten, the
                // next run reads again instead of finding "no changes".
                $role->writeOperationalColumns(['caldav_sync_token' => null]);
                $results['errors']++;

                return $results;
            }

            $existingEtags = $this->storedEtags($role, $events);

            // UIDs already handled in this batch. A recurring resource yields one VEVENT per
            // instance sharing a single UID, but we store one event per UID, so once a UID is
            // created or updated the remaining same-UID instances must be skipped - otherwise
            // each one re-updates the same event (with an override occurrence's date/name) and
            // inflates the updated count and usage tracking.
            $processedUids = [];

            foreach ($events as $eventData) {
                try {
                    $this->pullEntry($eventData, $role, $settings, $rereading, $results, $existingEtags, $processedUids);
                } catch (\Exception $e) {
                    Log::error('Failed to sync individual CalDAV event', [
                        'uid' => $eventData['uid'] ?? 'unknown',
                        'role_id' => $role->id,
                        'error' => $e->getMessage(),
                    ]);
                    $results['errors']++;
                }
            }

            // Update last sync timestamp. A targeted write, not save(): see
            // Role::writeOperationalColumns().
            $role->writeOperationalColumns(['caldav_last_sync_at' => now()]);
            CalendarArrival::recordPull($role, CalendarArrival::CALDAV, $results, $this->inboundFirstPull);

            if ($rereading || $this->inboundFirstPull) {
                CalendarArrival::finishReread($role, CalendarArrival::CALDAV);
            }
        } catch (\Exception $e) {
            Log::error('CalDAV sync from calendar failed', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
            $results['errors']++;
        }

        return $results;
    }

    /**
     * The etag stored for each entry of this read that the schedule already has, by UID.
     */
    private function storedEtags(Role $role, array $events): array
    {
        // Batch fetch existing UIDs to avoid N+1 queries
        $eventUids = collect($events)
            ->pluck('uid')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        // Map of caldav_event_uid => caldav_event_etag for O(1) lookup and
        // change detection. A stored etag may legitimately be null.
        $existingEtags = [];
        if (! empty($eventUids)) {
            $existingEtags = DB::table('event_role')
                ->where('role_id', $role->id)
                ->whereIn('caldav_event_uid', $eventUids)
                ->pluck('caldav_event_etag', 'caldav_event_uid')
                ->all();
        }

        return $existingEtags;
    }

    /**
     * One entry of the calendar: skipped, applied to the event it already is, or read in as a new
     * one. Counts what it did in $results, and marks its UID handled for the entries after it.
     */
    private function pullEntry($eventData, Role $role, $settings, bool $rereading, array &$results, array &$existingEtags, array &$processedUids): void
    {
        // Skip events without UID - they cannot be reliably tracked for updates/deduplication
        if (empty($eventData['uid'])) {
            Log::warning('Skipping CalDAV event without UID', [
                'summary' => $eventData['summary'] ?? 'unknown',
                'role_id' => $role->id,
            ]);

            return;
        }

        if (isset($processedUids[$eventData['uid']])) {
            return;
        }

        // One occurrence moved or cancelled (RECURRENCE-ID) is the first of its UID
        // when the resource holds only overrides, and stands for the whole entry. Its
        // CLASS is the entry's; its STATUS and the owner's answer are about that one
        // date, so they do not keep the other dates out.
        $sourceReason = CalendarArrival::calDavReason(
            empty($eventData['recurrence_id']) ? $eventData : ['status' => null, 'attendees' => []] + $eventData,
            $settings['username'] ?? null
        );

        // Check if event already exists by UID using the pre-fetched etag map.
        // Use array_key_exists (not isset) because a stored etag can be null.
        if (array_key_exists($eventData['uid'], $existingEtags)) {
            $this->updateKnownEntry($eventData, $role, $sourceReason, $rereading, $results, $existingEtags, $processedUids);

            return;
        }

        // Secondary check: prevent importing if an event with same name and time already exists
        // This catches edge cases like manually created duplicates
        if (isset($eventData['start'])) {
            // Normalize to UTC for consistent comparison regardless of source timezone
            $eventStartUtc = $eventData['start']->copy()->setTimezone('UTC')->format('Y-m-d H:i:s');

            $existingByNameTime = Event::where('name', $eventData['summary'] ?: __('messages.untitled_event'))
                ->where('starts_at', $eventStartUtc)
                ->whereHas('roles', function ($query) use ($role) {
                    $query->where('role_id', $role->id);
                })
                ->first();

            if ($existingByNameTime) {
                return;
            }
        }

        if ($rereading) {
            return;
        }

        // Marked private, declined or cancelled: not read in.
        if ($sourceReason !== null) {
            CalendarArrival::count($results, $sourceReason);
            $processedUids[$eventData['uid']] = true;

            return;
        }

        // Create new event
        $this->inboundCounts = [];
        $created = $this->createEventFromCalDAV($eventData, $role);
        CalendarExposureWatch::record($created);
        $results['created']++;
        foreach ($this->inboundCounts as $key => $n) { // @phpstan-ignore foreach.emptyArray (filled by the arrivals counted while the pull ran)
            $results[$key] = ($results[$key] ?? 0) + $n;
        }
        UsageTrackingService::track(UsageTrackingService::CALDAV_SYNC, $role->id);

        // Track within the same sync batch to prevent duplicate handling
        $existingEtags[$eventData['uid']] = $eventData['etag'] ?? null;
        $processedUids[$eventData['uid']] = true;
    }

    /**
     * An entry the schedule already has: unchanged (its etag), cancelled on the server, or
     * reconciled field by field.
     */
    private function updateKnownEntry($eventData, Role $role, $sourceReason, bool $rereading, array &$results, array &$existingEtags, array &$processedUids): void
    {
        $storedEtag = $existingEtags[$eventData['uid']];
        $incomingEtag = $eventData['etag'] ?? null;

        // Fast path: etag present and unchanged means nothing changed, skip.
        // Not on the one full read, which is for entries read in before the filters.
        if (! $rereading && $incomingEtag !== null && $incomingEtag === $storedEtag) {
            return;
        }

        $existing = $this->eventForUid($role, $eventData['uid']);

        // Cancelled on the server: what the schedule does with a deleted entry,
        // and under "keep it" still not on the page (reconsider() below).
        if ($existing && ! $existing->is_cancelled && $sourceReason === CalendarArrival::SOURCE_CANCELLED && (new ScheduleCalendars($role))->calendarDeleteAction() !== 'ignore') {
            $eventId = $existing->id;
            $eventName = $existing->name;
            $outcome = (new EventCalendarSync($existing))->applyInboundDeletion((new ScheduleCalendars($role))->calendarDeleteAction(), $role);
            if ($outcome === 'deleted') {
                AuditService::log(AuditService::EVENT_DELETE, $role->user_id, 'Event', $eventId, null, null, $eventName);
            } elseif (in_array($outcome, ['cancelled', 'guarded_cancelled', 'detached'], true)) {
                AuditService::log(AuditService::EVENT_CANCEL, $role->user_id, 'Event', $eventId, null, null, $eventName);
            }
            CalendarArrival::count($results, CalendarArrival::SOURCE_CANCELLED);
            $processedUids[$eventData['uid']] = true;

            return;
        }

        // Etag changed, or the server provides no etag, so reconcile the
        // fields. updateEventFromCalDAV guards its write with isDirty(), so
        // etag-less servers don't churn when nothing actually changed.
        // The one full read reaches entries whose etag did not change: it re-judges
        // them and does not rewrite them, which would undo the owner's edits here.
        $unchanged = $incomingEtag !== null && $incomingEtag === $storedEtag;
        $changed = $rereading && $unchanged ? false : $this->updateEventFromCalDAV($eventData, $role);

        // The calendar may now say it is private, or its text now carry a passcode.
        if ($existing && CalendarArrival::reconsider($existing->fresh() ?? $existing, $role, CalendarArrival::CALDAV, $sourceReason, true)) {
            $changed = true;
        }
        if ($existing) {
            CalendarExposureWatch::record($existing->fresh() ?? $existing);
        }

        if ($changed) {
            $results['updated']++;
            UsageTrackingService::track(UsageTrackingService::CALDAV_SYNC, $role->id);
        }

        // Advance the in-memory etag and mark handled so later same-UID
        // instances in this batch don't reconcile the same event again.
        $existingEtags[$eventData['uid']] = $eventData['etag'] ?? null;
        $processedUids[$eventData['uid']] = true;
    }

    /**
     * Check if calendar has changes (using ctag/sync-token)
     */
    public function hasChanges(Role $role): bool
    {
        try {
            $settings = $role->getCalDAVSettings();
            if (empty($settings['calendar_url'])) {
                return false;
            }

            $response = $this->makeRequest(
                'PROPFIND',
                $settings['calendar_url'],
                $settings,
                '<?xml version="1.0" encoding="utf-8"?>
                <d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/">
                    <d:prop>
                        <cs:getctag/>
                        <d:sync-token/>
                    </d:prop>
                </d:propfind>',
                ['Depth' => '0']
            );

            if (! $response->successful() && $response->status() !== 207) {
                return true; // Assume changes if we can't check
            }

            $body = $response->body();
            $currentToken = null;

            // Try to extract ctag (use lazy match to handle encoded entities)
            if (preg_match('/<cs:getctag[^>]*>(.*?)<\/cs:getctag>/is', $body, $matches)) {
                $currentToken = html_entity_decode(trim($matches[1]));
            }
            // Or sync-token
            if (! $currentToken && preg_match('/<d:sync-token[^>]*>(.*?)<\/d:sync-token>/is', $body, $matches)) {
                $currentToken = html_entity_decode(trim($matches[1]));
            }

            if (! $currentToken) {
                return true; // Can't determine, assume changes
            }

            if ($role->caldav_sync_token !== $currentToken) {
                $role->writeOperationalColumns(['caldav_sync_token' => $currentToken]);

                return true;
            }

            return false;
        } catch (\Exception $e) {
            Log::error('CalDAV hasChanges check failed', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);

            return true; // Assume changes on error
        }
    }

    /**
     * Build a VCalendar object from an Event
     *
     * @return VCalendar|null Returns null if the event cannot be converted (e.g., missing starts_at)
     */
    public function buildVEvent(Event $event, Role $role, string $uid): ?VCalendar
    {
        // Skip events without a start date - they cannot be synced to CalDAV
        if (! $event->starts_at) {
            Log::warning('Cannot build VEvent: event has no start date', [
                'event_id' => $event->id,
                'role_id' => $role->id,
            ]);

            return null;
        }

        if ($role->calendar_description_template) {
            $event->loadMissing(['venue', 'tickets']);
            $calDescription = EventTextGenerator::parseTemplate($role->calendar_description_template, $event, $role, false, ['url_include_https' => true]);
        } else {
            $calDescription = $event->description ?: '';
        }

        $vcalendar = new VCalendar([
            'VEVENT' => [
                'UID' => $uid,
                'SUMMARY' => $event->name,
                'DESCRIPTION' => $calDescription,
                'DTSTART' => $event->getStartDateTime(),
                'DTEND' => $event->getStartDateTime()->copy()->addMinutes(Event::durationHoursToMinutes($event->duration ?: 2)),
                'DTSTAMP' => new \DateTime,
                'CREATED' => $event->created_at ? new \DateTime($event->created_at->toDateTimeString()) : new \DateTime,
                'LAST-MODIFIED' => $event->updated_at ? new \DateTime($event->updated_at->toDateTimeString()) : new \DateTime,
            ],
        ]);

        // Mark private events
        if ($event->is_private) {
            $vcalendar->VEVENT->add('CLASS', 'PRIVATE'); // @phpstan-ignore property.notFound (a VObject component answers its children through __get())
        }

        // Add location if venue exists
        if ($event->venue && $event->venue->bestAddress()) {
            $vcalendar->VEVENT->add('LOCATION', $event->venue->bestAddress()); // @phpstan-ignore property.notFound (a VObject component answers its children through __get())
        }

        // Add URL if available
        $guestUrl = $event->getGuestUrl();
        if ($guestUrl) {
            $vcalendar->VEVENT->add('URL', $guestUrl); // @phpstan-ignore property.notFound (a VObject component answers its children through __get())
        }

        return $vcalendar;
    }

    /**
     * Parse a VEvent into an array of event data
     */
    public function parseVEvent($vevent): array
    {
        $data = [
            'uid' => isset($vevent->UID) ? (string) $vevent->UID : null,
            'summary' => isset($vevent->SUMMARY) ? (string) $vevent->SUMMARY : null,
            'description' => isset($vevent->DESCRIPTION) ? (string) $vevent->DESCRIPTION : null,
            'location' => isset($vevent->LOCATION) ? (string) $vevent->LOCATION : null,
            'url' => isset($vevent->URL) ? (string) $vevent->URL : null,
            'start' => null,
            'end' => null,
            'duration' => 2, // Default
            'etag' => null, // Will be populated from CalDAV response
            // What the calendar says about publishing it (CalendarArrival::calDavReason()).
            'class' => isset($vevent->CLASS) ? (string) $vevent->CLASS : null,
            'status' => isset($vevent->STATUS) ? (string) $vevent->STATUS : null,
            'attendees' => [],
            // An override of one occurrence of a series: its STATUS and the owner's answer are about
            // that date, never the series; its CLASS is the entry's (syncFromCalDAV()).
            'recurrence_id' => isset($vevent->{'RECURRENCE-ID'}),
        ];

        foreach ($vevent->ATTENDEE ?? [] as $attendee) {
            $email = preg_replace('~^mailto:~i', '', trim((string) $attendee));
            if ($email !== '' && isset($attendee['PARTSTAT'])) {
                $data['attendees'][$email] = (string) $attendee['PARTSTAT'];
            }
        }

        // Parse start time
        if (isset($vevent->DTSTART)) {
            $data['start'] = Carbon::instance($vevent->DTSTART->getDateTime())->utc();
        }

        // Parse end time and calculate duration
        if (isset($vevent->DTEND)) {
            $data['end'] = Carbon::instance($vevent->DTEND->getDateTime())->utc();
            if ($data['start']) {
                // Use diffInMinutes/60 for decimal hours (diffInHours returns integers)
                $data['duration'] = $data['start']->diffInMinutes($data['end']) / 60;
            }
        } elseif (isset($vevent->DURATION)) {
            $duration = $vevent->DURATION->getDateInterval();
            // Include all time components for precise duration calculation
            $data['duration'] = ($duration->h + ($duration->d * 24) + ($duration->i / 60) + ($duration->s / 3600));
            if ($data['start']) {
                $data['end'] = $data['start']->copy()->add($duration);
            }
        }

        return $data;
    }

    /**
     * Get events from CalDAV server
     */
    protected function getEventsFromCalDAV(array $settings): array
    {
        $events = [];

        // Use REPORT with calendar-query to get events
        $timeMin = now()->subDays(30)->format('Ymd\THis\Z');
        $timeMax = now()->addDays(365)->format('Ymd\THis\Z');

        $response = $this->makeRequest(
            'REPORT',
            $settings['calendar_url'],
            $settings,
            '<?xml version="1.0" encoding="utf-8"?>
            <c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
                <d:prop>
                    <d:getetag/>
                    <c:calendar-data/>
                </d:prop>
                <c:filter>
                    <c:comp-filter name="VCALENDAR">
                        <c:comp-filter name="VEVENT">
                            <c:time-range start="'.$timeMin.'" end="'.$timeMax.'"/>
                        </c:comp-filter>
                    </c:comp-filter>
                </c:filter>
            </c:calendar-query>',
            ['Depth' => '1', 'Content-Type' => 'application/xml']
        );

        if (! $response->successful() && $response->status() !== 207) {
            $this->reportFailed = true;
            Log::error('CalDAV REPORT request failed', [
                'status' => $response->status(),
                'body' => $this->sanitizeResponseBody($response->body()),
            ]);

            return $events;
        }

        // Parse the response
        $body = $response->body();

        // Extract individual response elements (each contains getetag and calendar-data)
        preg_match_all('/<d:response>(.*?)<\/d:response>/s', $body, $responseMatches);

        foreach ($responseMatches[1] as $responseXml) {
            try {
                // Extract etag from this response element (handle quoted and encoded values)
                $etag = null;
                if (preg_match('/<d:getetag[^>]*>(.*?)<\/d:getetag>/s', $responseXml, $etagMatch)) {
                    $etag = html_entity_decode(trim($etagMatch[1]));
                    $etag = trim($etag, '"'); // Remove surrounding quotes if present
                }

                // Extract calendar-data from this response element
                if (! preg_match('/<c:calendar-data[^>]*>(.*?)<\/c:calendar-data>/s', $responseXml, $calMatch)) {
                    continue;
                }

                $icsData = html_entity_decode($calMatch[1]);
                $vcalendar = Reader::read($icsData);

                if (isset($vcalendar->VEVENT)) {
                    foreach ($vcalendar->VEVENT as $vevent) {
                        $eventData = $this->parseVEvent($vevent);
                        $eventData['etag'] = $etag;
                        $events[] = $eventData;
                    }
                }
            } catch (\Exception $e) {
                Log::warning('Failed to parse CalDAV event', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $events;
    }

    /**
     * Create a local event from CalDAV data
     */
    protected function createEventFromCalDAV(array $eventData, Role $role): Event
    {
        return DB::transaction(function () use ($eventData, $role) {
            $event = new Event;
            $event->user_id = $role->user_id;
            $event->creator_role_id = $role->id;
            if (Event::importColumnsReady()) {
                $event->import_source = Event::IMPORT_CALDAV;
            }
            $event->name = $eventData['summary'] ?: __('messages.untitled_event');

            // CalDAV descriptions may contain HTML; convert to Markdown (the storage
            // format). XSS is sanitized when the Event saving hook renders to HTML.
            $event->description = MarkdownUtils::convertHtmlToMarkdown($eventData['description'] ?? '');

            // Set start time
            if ($eventData['start']) {
                $event->starts_at = $eventData['start']->format('Y-m-d H:i:s');
            }

            // Set duration
            $event->duration = $eventData['duration'] ?: 2;

            // Generate slug AFTER starts_at is set (for date variables)
            $event->slug = SlugPatternUtils::generateSlug(
                $role->slug_pattern,
                $event->name,
                null,
                $event,
                $role
            );

            if ($defaultCategoryId = DefaultCategory::idFor($role)) {
                $event->category_id = $defaultCategoryId;
            }

            $arrival = CalendarArrival::arrival($role, CalendarArrival::CALDAV, CalendarPrivacy::findings($event->name, $event->description, $eventData['location'] ?? null));
            $event->setVisibilityState($arrival['state']);

            $event->save();

            // Attach to role with CalDAV UID and etag for conflict detection
            $event->roles()->attach($role->id, [
                'is_accepted' => true,
                'caldav_event_uid' => $eventData['uid'],
                'caldav_event_etag' => $eventData['etag'] ?? null,
            ]);

            CalendarArrival::holdOnArrival($event, $role, $arrival, $this->inboundFirstPull);
            CalendarArrival::count($this->inboundCounts, $arrival['hold'] === CalendarArrival::HOLD_REVIEW ? null : $arrival['hold']);

            // Handle location if present
            $this->attachLocationVenue($event, $role, $eventData['location']);

            return $event;
        });
    }

    /** The event this schedule holds for a calendar entry's UID, if any. */
    protected function eventForUid(Role $role, string $uid): ?Event
    {
        $eventId = DB::table('event_role')
            ->where('role_id', $role->id)
            ->where('caldav_event_uid', $uid)
            ->value('event_id');

        return $eventId ? Event::find($eventId) : null;
    }

    /**
     * Update an existing EventSchedule event from a CalDAV event.
     * Returns true if the event's own fields changed and were saved.
     */
    protected function updateEventFromCalDAV(array $eventData, Role $role): bool
    {
        return DB::transaction(function () use ($eventData, $role) {
            $eventId = DB::table('event_role')
                ->where('role_id', $role->id)
                ->where('caldav_event_uid', $eventData['uid'])
                ->value('event_id');

            $event = $eventId ? Event::find($eventId) : null;

            if (! $event) {
                return false;
            }

            // Appointment bookings are owned by this app, never by the calendar. Our own outbound
            // dispatchCalendarSync('update') can come straight back in here, and this method would
            // then rewrite name, description, starts_at and duration from the remote copy -
            // overwriting the guest's notes with a rendered description template, and turning a
            // 30-minute booking into a 2-hour block when the remote has no DTEND.
            if ($event->appointment_type_id) {
                return false;
            }

            // An event a feed made is owned by its feed. This method would rewrite its name,
            // description, whole-hour duration and venue from the calendar's copy of what we pushed,
            // and the feed tells a field the owner edited from one it still writes by comparing with
            // what it last wrote: after one echo every field would read as edited, and the event
            // would stop following its source for good. EventProvenance::isFromFeed().
            if ((new EventProvenance($event))->isFromFeed()) {
                return false;
            }

            // Somebody else's event, which this schedule only lists or turned down: its calendar's
            // copy says nothing about the event itself (EventCalendarSync::takesChangesFrom()). The
            // etag is kept, so the same change is not read again on every run.
            if (! (new EventCalendarSync($event))->takesChangesFrom($role)) {
                if (($eventData['etag'] ?? null) !== null) {
                    $event->roles()->updateExistingPivot($role->id, ['caldav_event_etag' => $eventData['etag']]);
                }

                return false;
            }

            $event->name = $eventData['summary'] ?: __('messages.untitled_event');

            // Only overwrite the description when the remote provides one, so an
            // emptied CalDAV description does not blank a locally-enriched one.
            // CalDAV descriptions may contain HTML; convert to Markdown (the storage
            // format). XSS is sanitized when the Event saving hook renders to HTML.
            if (! empty($eventData['description'])) {
                $event->description = MarkdownUtils::convertHtmlToMarkdown($eventData['description']);
            }

            // Update start time
            if ($eventData['start']) {
                $event->starts_at = $eventData['start']->format('Y-m-d H:i:s');
            }

            // Only overwrite the duration when the remote actually specified an end
            // (DTEND/DURATION). parseVEvent() collapses "no end" to the default 2, so an
            // unconditional assignment would silently reset a locally edited duration on
            // every sync. Mirrors updateEventFromGoogle(), which leaves it alone too.
            if (! empty($eventData['end'])) {
                $event->duration = $eventData['duration'] ?: 2;
            }

            // Handle location if present (adds a venue but never duplicates one)
            $venueAttached = $this->attachLocationVenue($event, $role, $eventData['location']);

            // Attaching a venue is a real change but does not dirty the Event row, so count
            // it explicitly; otherwise a location-only update is neither saved-as-changed nor
            // usage-tracked by the caller.
            $changed = $event->isDirty() || $venueAttached;

            if ($event->isDirty()) {
                $event->save();
            }

            // Advance the stored etag so an unchanged future sync takes the fast path.
            // Only meaningful when the server actually provides an etag.
            if (($eventData['etag'] ?? null) !== null) {
                $event->roles()->updateExistingPivot($role->id, [
                    'caldav_event_etag' => $eventData['etag'],
                ]);
            }

            return $changed;
        });
    }

    /**
     * Find the principal URL for the user
     */
    protected function findPrincipalUrl(array $settings): ?string
    {
        $response = $this->makeRequest(
            'PROPFIND',
            $settings['server_url'],
            $settings,
            '<?xml version="1.0" encoding="utf-8"?>
            <d:propfind xmlns:d="DAV:">
                <d:prop>
                    <d:current-user-principal/>
                </d:prop>
            </d:propfind>',
            ['Depth' => '0']
        );

        if (! $response->successful() && $response->status() !== 207) {
            return null;
        }

        $body = $response->body();

        if (preg_match('/<d:current-user-principal[^>]*>.*?<d:href[^>]*>(.*?)<\/d:href>/s', $body, $matches)) {
            return $this->resolveUrl($settings['server_url'], html_entity_decode(trim($matches[1])));
        }

        return null;
    }

    /**
     * Find the calendar home set URL
     */
    protected function findCalendarHomeSet(array $settings, string $principalUrl): ?string
    {
        $response = $this->makeRequest(
            'PROPFIND',
            $principalUrl,
            $settings,
            '<?xml version="1.0" encoding="utf-8"?>
            <d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
                <d:prop>
                    <c:calendar-home-set/>
                </d:prop>
            </d:propfind>',
            ['Depth' => '0']
        );

        if (! $response->successful() && $response->status() !== 207) {
            return null;
        }

        $body = $response->body();

        if (preg_match('/<c:calendar-home-set[^>]*>.*?<d:href[^>]*>(.*?)<\/d:href>/s', $body, $matches)) {
            return $this->resolveUrl($settings['server_url'], html_entity_decode(trim($matches[1])));
        }

        return null;
    }

    /**
     * List calendars in the calendar home
     */
    protected function listCalendars(array $settings, string $calendarHomeUrl): array
    {
        $calendars = [];

        $response = $this->makeRequest(
            'PROPFIND',
            $calendarHomeUrl,
            $settings,
            '<?xml version="1.0" encoding="utf-8"?>
            <d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:cs="http://calendarserver.org/ns/">
                <d:prop>
                    <d:displayname/>
                    <d:resourcetype/>
                    <cs:getctag/>
                </d:prop>
            </d:propfind>',
            ['Depth' => '1']
        );

        if (! $response->successful() && $response->status() !== 207) {
            return $calendars;
        }

        $body = $response->body();

        // Parse multi-status response
        preg_match_all('/<d:response>(.*?)<\/d:response>/s', $body, $responses);

        foreach ($responses[1] as $responseXml) {
            // Check if it's a calendar
            if (strpos($responseXml, '<c:calendar') === false && strpos($responseXml, 'calendar') === false) {
                continue;
            }

            // Skip the calendar home itself
            if (strpos($responseXml, '<d:resourcetype/>') !== false || strpos($responseXml, '<d:resourcetype></d:resourcetype>') !== false) {
                continue;
            }

            // Check for calendar resourcetype
            if (strpos($responseXml, '<c:calendar/>') === false && strpos($responseXml, '<c:calendar />') === false) {
                // May still be a calendar, check for displayname
                if (strpos($responseXml, '<d:displayname>') === false) {
                    continue;
                }
            }

            $href = '';
            $displayName = '';

            if (preg_match('/<d:href[^>]*>(.*?)<\/d:href>/s', $responseXml, $matches)) {
                $href = $this->resolveUrl($settings['server_url'], html_entity_decode(trim($matches[1])));
            }

            if (preg_match('/<d:displayname[^>]*>(.*?)<\/d:displayname>/s', $responseXml, $matches)) {
                $displayName = html_entity_decode(trim($matches[1]));
            }

            if ($href) {
                $calendars[] = [
                    'url' => $href,
                    'name' => $displayName ?: basename($href),
                ];
            }
        }

        return $calendars;
    }

    /**
     * Make a CalDAV HTTP request
     */
    protected function makeRequest(string $method, string $url, array $settings, ?string $body = null, array $headers = [])
    {
        $defaultHeaders = [
            'Content-Type' => 'application/xml; charset=utf-8',
        ];

        $allHeaders = array_merge($defaultHeaders, $headers);

        // Use longer timeout for REPORT requests as they may fetch large date ranges
        $timeout = strtoupper($method) === 'REPORT' ? 90 : 30;

        // SSRF guard: validate the target (user-configured server/calendar URL or a
        // server-discovered href) and pin the connection to the vetted IP so a
        // private/reserved/metadata address cannot be reached, and redirects are not
        // followed (a 30x could rebind to an internal host). Discovery here is done
        // via PROPFIND, not HTTP redirects, so disabling them does not break sync.
        // Every hop funnels through makeRequest() because callers resolve each href
        // before calling it.
        $curl = SafeFetch::safePinnedCurlOptions($url);
        if ($curl === null) {
            throw new \RuntimeException('CalDAV target is not an allowed address');
        }

        $request = Http::withBasicAuth($settings['username'], $settings['password'])
            ->withHeaders($allHeaders)
            ->timeout($timeout)
            ->withOptions([
                'allow_redirects' => false,
                'curl' => $curl,
            ]);

        switch (strtoupper($method)) {
            case 'PROPFIND':
            case 'REPORT':
                return $request->send($method, $url, ['body' => $body]);
            case 'PUT':
                return $request->withBody($body, $allHeaders['Content-Type'])->put($url);
            case 'DELETE':
                return $request->delete($url);
            default:
                return $request->get($url);
        }
    }

    /**
     * Validate CalDAV settings
     */
    protected function validateSettings(array $settings): void
    {
        if (empty($settings['server_url'])) {
            throw new \InvalidArgumentException('Server URL is required');
        }

        if (empty($settings['username'])) {
            throw new \InvalidArgumentException('Username is required');
        }

        if (empty($settings['password'])) {
            throw new \InvalidArgumentException('Password is required');
        }

        // Enforce HTTPS
        if (! str_starts_with(strtolower($settings['server_url']), 'https://')) {
            throw new \InvalidArgumentException('CalDAV server must use HTTPS');
        }
    }

    /**
     * Resolve a potentially relative URL against a base URL
     */
    protected function resolveUrl(string $baseUrl, string $relativeUrl): string
    {
        if (str_starts_with($relativeUrl, 'http://') || str_starts_with($relativeUrl, 'https://')) {
            return $relativeUrl;
        }

        $parsed = parse_url($baseUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';

        if (str_starts_with($relativeUrl, '/')) {
            return $scheme.'://'.$host.$port.$relativeUrl;
        }

        $basePath = $parsed['path'] ?? '/';
        $basePath = rtrim(dirname($basePath), '/');

        return $scheme.'://'.$host.$port.$basePath.'/'.$relativeUrl;
    }

    /**
     * Generate a unique UID for CalDAV events
     */
    protected function generateUid(): string
    {
        return Str::uuid()->toString().'@eventschedule';
    }

    /**
     * Sanitize response body for logging to prevent credential leakage
     */
    protected function sanitizeResponseBody(string $body): string
    {
        // Truncate long responses
        $sanitized = Str::limit($body, 500);

        // Remove any potential credential patterns (Base64 auth, password fields, etc.)
        $sanitized = preg_replace('/Basic\s+[A-Za-z0-9+\/=]+/i', 'Basic [REDACTED]', $sanitized);
        $sanitized = preg_replace('/password["\s:=>]+[^"<>\s,}]+/i', 'password: [REDACTED]', $sanitized);
        $sanitized = preg_replace('/Authorization["\s:=>]+[^"<>\s,}]+/i', 'Authorization: [REDACTED]', $sanitized);

        return $sanitized;
    }
}
