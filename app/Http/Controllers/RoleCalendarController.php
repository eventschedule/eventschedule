<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Role;
use App\Services\GuestPages\ListWording;
use App\Services\Links\YouTubeLinks;
use App\Services\Media\ImageUtils;
use App\Utils\DateUtils;
use App\Utils\UrlUtils;
use App\View\Events\EventCategory;
use App\View\Events\EventImages;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The events a schedule's calendar loads as it draws, on the guest page and in the admin portal,
 * and its past events. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleCalendarController extends Controller
{
    use Traits\CalendarDataTrait;
    use Traits\ReadsUnlockedEvents;
    use Traits\ResolvesGuestLanguage;

    // Max events loaded whenever the month window is dropped, which is now both calendar-events
    // endpoints, guest and admin, in either layout. The nearest 400 upcoming rows keep the query
    // bounded (prevents hydrating the full event table on large schedules). It is a cut, not a
    // superset: each query asks for one row more, and the payload's `truncated` says when that
    // row was there, so the end of the list can say later events exist (capListEvents()).
    private const LIST_EVENT_CAP = 400;

    public function listPastEvents(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->with('groups')->first();

        if (! $role || $role->is_deleted || ! $role->isClaimed()) {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        if ($role->hide_past_events) {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        $displayLang = $this->resolveGuestDisplayLanguage($request, $role);

        // A query string can carry an array (?before[]=x), which Carbon::parse() refuses with a
        // TypeError that the catch below, written for \Exception, does not see.
        $before = $request->input('before');
        if (! is_string($before) || $before === '') {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        try {
            $beforeDate = Carbon::parse($before)->setTimezone('UTC');
        } catch (\Exception $e) {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        $unlockedEventIds = ! $isMemberOrAdmin ? $this->getUnlockedEventIds() : [];

        if ($role->isCurator()) {
            $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->fullyPast($beforeDate)
                ->whereNull('days_of_week')
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderByDesc('starts_at')
                ->limit(51)
                ->get();
        } else {
            $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->fullyPast($beforeDate)
                ->whereNull('days_of_week')
                ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderByDesc('starts_at')
                ->limit(51)
                ->get();
        }

        $hasMore = $pastEvents->count() > 50;
        if ($hasMore) {
            $pastEvents = $pastEvents->take(50);
        }

        $pastEvents->loadMissing('creatorRole');

        $eventsData = $pastEvents->map(function ($event) use ($role, $subdomain, $displayLang) {
            return $this->eventToVueArray($event, $role, $subdomain, $displayLang);
        })->values()->toArray();

        return response()->json([
            'events' => $eventsData,
            'has_more' => $hasMore,
        ]);
    }

    private function eventToVueArray(Event $event, ?Role $role, ?string $subdomain, ?string $displayLang = null): array
    {
        $groupId = $role ? $event->getGroupIdForSubdomain($role->subdomain) : null;

        $displayLang = $displayLang ?: ($role ? $role->displayLanguageCode() : 'en');
        $eventName = $event->nameInLanguage($displayLang, $role);
        $venueName = $event->getVenueDisplayName(true, $displayLang);

        // The language a *direction* falls back to when the string itself has nothing to say.
        // Deliberately separate from $displayLang, which decides WHICH text is shown: on the
        // dashboard $role is null and $displayLang is 'en', so a Hebrew event would otherwise
        // have its direction resolved against English and read backwards. Each string defers to
        // whoever owns it - the event's creator, the venue, the talent - and because the
        // known-RTL branch of resolve_content_dir() tests for actual RTL letters, naming a
        // language the string turns out not to be written in is harmless.
        $dirLang = $event->creatorRole?->language_code ?: $displayLang;

        // EventImages::cardImageFields(), as the month payload uses, so a card loaded by "load more"
        // renders exactly like the same card loaded with the month.
        $imageFields = (new EventImages($event))->cardImageFields();

        $data = [
            'id' => UrlUtils::encodeId($event->id),
            'group_id' => $groupId ? UrlUtils::encodeId($groupId) : null,
            'category_id' => $event->category_id,
            'category_name' => (new EventCategory($event))->resolveCategoryName(),
            'category_color' => (new EventCategory($event))->resolveCategoryColor(),
            'name' => $eventName,
            'dir' => content_dir_for_language($eventName, $dirLang),
            'venue_name' => $venueName,
            'venue_dir' => content_dir_for_language($venueName, $event->venue?->language_code ?: $dirLang),
            // As the month's payload carries it: a row leaves the place out on the venue's own schedule.
            'venue_subdomain' => $event->venue?->subdomain ?: null,
            'starts_at' => $event->starts_at,
            'days_of_week' => $event->days_of_week,
            'local_starts_at' => $event->localStartsAt(),
            'local_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'utc_date' => $event->starts_at ? $event->getStartDateTime(null, false)->format('Y-m-d') : null,
            'guest_url' => $event->getGuestUrl($subdomain ?? '', ''),
            ...$imageFields,
            // The keys a card's ticket line and a row's chips read, with nothing in them: these
            // are past events (the list's "load more"), which say nothing about tickets, and this
            // query does not load the ticket rows that EventPrices::cardTicketFields() would read.
            ...Event::NO_CARD_TICKET_FIELDS,
            'can_edit' => auth()->user() && auth()->user()->canEditEvent($event),
            'edit_url' => auth()->user() && auth()->user()->canEditEvent($event)
                ? ($role ? app_url(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)], false)) : app_url(route('event.edit_admin', ['hash' => UrlUtils::encodeId($event->id)], false)))
                : null,
            'recurring_end_type' => $event->recurring_end_type ?? 'never',
            'recurring_end_value' => $event->recurring_end_value,
            'start_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'is_online' => ! empty($event->event_url),
            'duration' => $event->duration,
            'parts' => $event->parts->map(fn ($part) => [
                'name' => $part->nameInLanguage($displayLang, $event->getTranslationLanguageCode()),
                'start_time' => $part->start_time,
                'end_time' => $part->end_time,
            ])->values()->toArray(),
            'video_count' => $event->approved_videos_count ?? 0,
            'comment_count' => $event->approved_comments_count ?? 0,
            'photo_count' => $event->approved_photos_count ?? 0,
            'talent' => $event->roles->filter(fn ($r) => $r->type === 'talent' && $r->isClaimed())->map(fn ($r) => [
                'name' => $r->name,
                'dir' => content_dir_for_language($r->name, $r->language_code ?: $dirLang),
                'profile_image' => $r->getProfileImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
                'header_image' => $r->headerImageUrl(960),
                'guest_url' => ($role && $r->subdomain === $role->subdomain) ? null : ($r->getGuestUrl() ?: null),
            ])->values()->toArray(),
            'videos' => $event->approvedVideos->take(3)->map(fn ($v) => [
                'youtube_url' => $v->youtube_url,
                'thumbnail_url' => YouTubeLinks::getYouTubeThumbnail($v->youtube_url),
                'embed_url' => YouTubeLinks::getYouTubeEmbed($v->youtube_url) ?: null,
            ])->values()->toArray(),
            'recent_comments' => $event->approvedComments->take(2)->map(fn ($c) => [
                'author' => $c->submitterName(),
                'text' => Str::limit($c->comment, 80),
            ])->values()->toArray(),
            'occurrenceDate' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'uniqueKey' => UrlUtils::encodeId($event->id),
            'is_password_protected' => $event->isPasswordProtected(),
            // As the month payload says it (CalendarDataTrait::calendarEventToVueArray()).
            'wording' => $role ? ListWording::card($event, $role, $displayLang) : null,
        ];

        if ($event->isPasswordProtected()) {
            $data = array_merge($data, array_fill_keys(array_keys($imageFields), null));
            $data['wording'] = null;
            $data['venue_name'] = null;
            $data['venue_dir'] = null;
            $data['talent'] = [];
            $data['videos'] = [];
            $data['recent_comments'] = [];
            $data['parts'] = [];
        }

        return $data;
    }

    public function calendarEvents(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->with('groups')->first();

        if (! $role || $role->is_deleted || ! $role->isClaimed()) {
            return response()->json(['events' => [], 'eventsMap' => (object) [], 'pastEvents' => [], 'hasMorePastEvents' => false, 'filterMeta' => ['uniqueCategoryIds' => [], 'hasOnlineEvents' => false]]);
        }

        $displayLang = $this->resolveGuestDisplayLanguage($request, $role);

        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);

        $user = auth()->user();
        // The schedule's timezone bounds the query because the schedule's timezone renders it.
        $timezone = $role->timezone ?: config('app.timezone');

        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfGrid = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');

        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        $unlockedEventIds = ! $isMemberOrAdmin ? $this->getUnlockedEventIds() : [];

        // No upper date bound, for the same reason adminCalendarEvents has none. The list layout
        // renders every upcoming event in one flat list, and in an embed too narrow for the
        // month grid the calendar layout is a flat agenda spanning six months with no month
        // navigation at all, so stopping at the month boundary left later events permanently
        // unreachable there. (On the page itself a phone has a small month it can page.) Cap the row count instead: bounded memory (this is what prevents the
        // original OOM) and a safe superset of what either layout displays. The desktop month grid
        // is unaffected - buildEventsMap() still places events per day within the viewed month, so
        // the extra rows are loaded but never rendered.

        if ($role->isCurator()) {
            $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->inMonth($startOfGridUtc, null)
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        } else {
            $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->inMonth($startOfGridUtc, null)
                ->where(function ($query) use ($role) {
                    $query->whereHas('roles', function ($query) use ($role) {
                        $query->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    });
                })
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        }

        [$events, $truncated] = $this->capListEvents($events, self::LIST_EVENT_CAP);

        $pastEvents = collect();
        $hasMorePastEvents = false;

        if (! $role->hide_past_events) {
            if ($role->isCurator()) {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                        $q->where('is_draft', false);
                        $q->where('is_cancelled', false);
                        $q->where(function ($q) use ($unlockedEventIds) {
                            $q->where('is_private', false);
                            if ($unlockedEventIds) {
                                $q->orWhereIn('id', $unlockedEventIds);
                            }
                        });
                    })
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            } else {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                    ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                        $q->where('is_draft', false);
                        $q->where('is_cancelled', false);
                        $q->where(function ($q) use ($unlockedEventIds) {
                            $q->where('is_private', false);
                            if ($unlockedEventIds) {
                                $q->orWhereIn('id', $unlockedEventIds);
                            }
                        });
                    })
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            }

            $hasMorePastEvents = $pastEvents->count() > 50;
            if ($hasMorePastEvents) {
                $pastEvents = $pastEvents->take(50);
            }
        }

        return $this->buildCalendarResponse($events, $pastEvents, $hasMorePastEvents, $role, $subdomain, (int) $month, (int) $year, $firstDayOfWeek, true, $displayLang, $truncated);
    }

    public function adminCalendarEvents(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isMember($subdomain)) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);

        // The schedule's timezone bounds the query because the schedule's timezone renders it.
        $timezone = $role->timezone ?: config('app.timezone');

        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfGrid = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');

        // No upper date bound. The desktop grid only renders the viewed month, but the mobile
        // agenda is a flat list spanning six months and has no month navigation at all (the
        // controls are hidden below md), so stopping at the month boundary left later events
        // permanently unreachable there. Cap the row count instead: bounded memory on large
        // schedules, and a safe superset of what either layout displays.
        if ($role->isCurator()) {
            $events = Event::with('roles', 'parts', 'tickets')
                ->inMonth($startOfGridUtc, null)
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        } else {
            $events = Event::with('roles', 'parts', 'tickets')
                ->where(function ($query) use ($role) {
                    $query->whereHas('roles', function ($query) use ($role) {
                        $query->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    });
                })
                ->inMonth($startOfGridUtc, null)
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        }

        [$events, $truncated] = $this->capListEvents($events, self::LIST_EVENT_CAP);

        return $this->buildCalendarResponse($events, collect(), false, $role, $subdomain, (int) $month, (int) $year, $firstDayOfWeek, false, null, $truncated);
    }
}
