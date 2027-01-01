<?php

namespace App\Http\Controllers\Traits;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\GuestCalendarEvents;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\LinkRights;
use App\Services\GuestPages\ListWording;
use App\Services\Links\YouTubeLinks;
use App\Services\Media\ImageUtils;
use App\Services\Ticketing\EventSelling;
use App\Utils\DateUtils;
use App\Utils\UrlUtils;
use App\View\Events\EventCategory;
use App\View\Events\EventImages;
use App\View\Events\EventPrices;
use App\View\Events\RemoveFromSchedule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

trait CalendarDataTrait
{
    protected function calendarEventToVueArray(Event $event, ?Role $role, ?string $subdomain, ?array $userAdminRoleIds = null, bool $guestView = false, ?string $displayLang = null): array
    {
        $groupId = $role ? $event->getGroupIdForSubdomain($role->subdomain) : null;

        // The language the visitor is reading, resolved once. Event text is then selected BY
        // language rather than by a "show the translation" boolean, which inverts for aggregated
        // events whose own language pair differs from this schedule's - see Event::textInLanguage().
        //
        // Outside a guest page (the admin portal, the dashboard) the event is shown as written: the
        // schedule's own language, or the event's where there is no schedule. displayLanguageCode()
        // follows the session's translate flag, which is the person's and not the schedule's, and
        // the dashboard's 'en' showed a Hebrew event under its English copy (2026-11-18).
        $displayLang = $guestView
            ? ($displayLang ?: ($role ? $role->displayLanguageCode() : 'en'))
            : ($role?->language_code ?: $event->getLanguageCode());
        $eventName = $event->nameInLanguage($displayLang, $role);
        $shortDescription = $event->shortDescriptionInLanguage($displayLang, $role);
        $venueName = $event->getVenueDisplayName(true, $displayLang);

        // The language a *direction* falls back to when the string itself has nothing to say.
        // Deliberately separate from $displayLang, which decides WHICH text is shown: on the
        // dashboard $role is null and $displayLang is 'en', so a Hebrew event would otherwise
        // have its direction resolved against English and read backwards. Each string defers to
        // whoever owns it - the event's creator, the venue, the talent - and because the
        // known-RTL branch of resolve_content_dir() tests for actual RTL letters, naming a
        // language the string turns out not to be written in is harmless.
        $dirLang = $event->creatorRole?->language_code ?: $displayLang;

        $user = auth()->user();
        $canEdit = $this->cardCanEdit($event, $role, $user, $userAdminRoleIds);

        // One definition of every image field (EventImages::cardImageFields()), so the nulling below for
        // a password-protected event covers each of them by construction.
        $imageFields = (new EventImages($event))->cardImageFields();

        $data = [
            'id' => UrlUtils::encodeId($event->id),
            'group_id' => $groupId ? UrlUtils::encodeId($groupId) : null,
            'category_id' => $event->category_id,
            // Explicit locale, not just app()->getLocale(): ScheduleCategories::getEventCategories() surfaces a
            // CUSTOM category's translated name only when the locale equals that creator's target,
            // which setLocale() alone cannot express for a foreign creator.
            'category_name' => (new EventCategory($event))->resolveCategoryName($displayLang),
            'category_color' => (new EventCategory($event))->resolveCategoryColor(),
            'name' => $eventName,
            'dir' => content_dir_for_language($eventName, $dirLang),
            'short_description' => $shortDescription,
            'description_dir' => content_dir_for_language($shortDescription, $dirLang),
            'venue_name' => $venueName,
            'venue_dir' => content_dir_for_language($venueName, $event->venue?->language_code ?: $dirLang),
            'venue_subdomain' => $event->venue?->subdomain ?: null,
            // The City filter's (role/partials/filter-city): the city as read here, the one it is
            // compared by, and its country, which tells two Parises apart.
            ...GuestCalendarEvents::venueCityFields($event, $displayLang),
            'is_free' => (new EventSelling($event))->isFree(),
            'starts_at' => $event->starts_at,
            'days_of_week' => $event->days_of_week,
            'local_starts_at' => $event->localStartsAt(),
            'local_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'utc_date' => $event->starts_at ? $event->getStartDateTime(null, false)->format('Y-m-d') : null,
            'guest_url' => $event->getGuestUrl($subdomain ?? '', ''),
            ...$imageFields,
            // What a card or a row may say about tickets (EventPrices::cardTicketFields()): empty for a locked event.
            ...(new EventPrices($event))->cardTicketFields(),
            // The event's own clock, always. cardTicketFields() names it only where tickets are
            // on sale, and "Now", "over today" and the zone a card prints are asked of every
            // event: without it they fell back to the page's clock, which is the viewer's on the
            // dashboard and the curator's on a curator's page.
            'zone' => $event->scheduleTimezone(),
            ...$this->cardActions($event, $role, $canEdit, $guestView ? [] : (array) $userAdminRoleIds),
            'recurring_end_type' => $event->recurring_end_type ?? 'never',
            'recurring_end_value' => $event->recurring_end_value,
            'recurring_frequency' => $event->recurring_frequency,
            'recurring_interval' => $event->recurring_interval,
            'recurring_include_dates' => $event->recurring_include_dates ?? [],
            'recurring_exclude_dates' => $event->recurring_exclude_dates ?? [],
            'start_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'is_online' => ! empty($event->event_url),
            'registration_url' => $event->registrationHref(),
            'rsvp_enabled' => (bool) $event->rsvp_enabled,
            ...(new EventPrices($event))->elsewhereCardFields(), // ticket_price, and a range's words
            'ticket_currency_code' => $event->ticket_currency_code,
            'coupon_code' => $event->coupon_code,
            'coupon_discount_label' => (new EventPrices($event))->couponDiscountLabel(),
            'duration' => $event->duration,
            'is_multi_day' => $event->duration >= 24,
            'local_end_date' => $event->duration >= 24
                ? $event->getEndDateTime(null, true)->format('Y-m-d')
                : null,
            'parts' => $event->parts->map(fn ($part) => [
                'id' => UrlUtils::encodeId($part->id),
                'name' => $part->nameInLanguage($displayLang, $event->getTranslationLanguageCode()),
                'start_time' => $part->start_time,
                'end_time' => $part->end_time,
            ])->values()->toArray(),
            'video_count' => $event->approved_videos_count ?? 0,
            'comment_count' => $event->approved_comments_count ?? 0,
            'photo_count' => $event->approved_photos_count ?? 0,
            'venue_guest_url' => ($event->venue && isset($role) && $event->venue->subdomain === $role->subdomain) ? null : ($event->venue?->getGuestUrl(true) ?: null),
            'talent' => $event->roles->filter(fn ($r) => $r->type === 'talent' && (! $guestView || $r->isClaimed()))->map(fn ($r) => [
                'name' => $r->name,
                'dir' => content_dir_for_language($r->name, $r->language_code ?: $dirLang),
                // A 32px avatar and a card-width banner: the card sizes, never the originals.
                'profile_image' => $r->getProfileImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
                'header_image' => $r->headerImageUrl(960),
                'guest_url' => (isset($role) && $r->subdomain === $role->subdomain) ? null : ($r->getGuestUrl(true) ?: null),
            ])->values()->toArray(),
            'videos' => $event->relationLoaded('approvedVideos') ? $event->approvedVideos->take(3)->map(fn ($v) => [
                'youtube_url' => $v->youtube_url,
                'thumbnail_url' => YouTubeLinks::getYouTubeThumbnail($v->youtube_url),
                'embed_url' => YouTubeLinks::getYouTubeEmbed($v->youtube_url) ?: null,
            ])->values()->toArray() : [],
            'recent_comments' => $event->relationLoaded('approvedComments') ? $event->approvedComments->take(2)->map(fn ($c) => [
                'author' => $c->submitterName(),
                'text' => Str::limit($c->comment, 80),
            ])->values()->toArray() : [],
            'photos' => $event->relationLoaded('approvedPhotos') ? $event->approvedPhotos->take(4)->map(fn ($p) => [
                'url' => $p->photo_url,
            ])->values()->toArray() : [],
            'occurrenceDate' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'uniqueKey' => UrlUtils::encodeId($event->id),
            'submit_video_url' => isset($role) ? route('event.submit_video', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)]) : null,
            'submit_comment_url' => isset($role) ? route('event.submit_comment', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)]) : null,
            'submit_photo_url' => isset($role) ? route('event.submit_photo', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)]) : null,
            'polls' => (isset($role) && $role->isPro() && $event->relationLoaded('polls')) ? $this->cardPolls($event, $user) : [],
            'poll_count' => (isset($role) && $role->isPro()) ? ($event->polls_count ?? 0) : 0,
            'vote_poll_url' => (isset($role) && $role->isPro()) ? route('event.vote_poll', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id), 'poll_hash' => 'POLL_HASH']) : null,
            // Read only against the schedule being viewed - see publicCustomFieldValuesFor().
            'custom_field_values' => CustomFieldDisplay::publicCustomFieldValuesFor($event, $role),
            // The card in the owner's own words, where the schedule has chosen that (Settings,
            // Advanced, "Event list wording"; ListWording); null is the standard card.
            'wording' => $guestView && $role ? ListWording::card($event, $role, $displayLang) : null,
            'fan_comments_enabled' => $event->isFanCommentsEnabled(),
            'fan_photos_enabled' => $event->isFanPhotosEnabled(),
            'fan_videos_enabled' => $event->isFanVideosEnabled(),
            'is_password_protected' => $event->isPasswordProtected(),
            'is_draft' => (bool) $event->is_draft,
            'is_internal' => (bool) $event->is_internal,
            'is_cancelled' => (bool) $event->is_cancelled,
        ];

        if ($event->isPasswordProtected()) {
            $data = self::withoutLockedContent($data, $imageFields);
        }

        return $data;
    }

    /**
     * Whether the person may edit the event from its card: User::canEditEvent() worked out in
     * memory from the schedules they run, or asked of the user where those are not known.
     */
    private function cardCanEdit(Event $event, ?Role $role, $user, ?array $userAdminRoleIds): bool
    {
        $canEdit = false;
        if ($user && $userAdminRoleIds !== null && $event->creator_role_id) {
            // User::canEditEvent() worked out in memory, because the edit page asks that and
            // nothing looser: a curator that only LISTS somebody else's event, a schedule that
            // declined it, and a team on a plan without team access were offered Edit Event, and
            // the page sent them back to the calendar with nothing said.
            $owning = (int) $event->creator_role_id;
            $runsOwning = in_array($owning, $userAdminRoleIds);
            $madeIt = $user->id == $event->user_id && $runsOwning;
            $onOwnSchedule = $event->roles->contains(function ($r) use ($userAdminRoleIds, $owning, $event) {
                if (! in_array($r->id, $userAdminRoleIds)) {
                    return false;
                }
                if ((int) $r->id === $owning) {
                    return true;
                }
                $answer = $r->pivot->is_accepted ?? null;

                return ! $r->isCurator() && ($answer === null || $answer) && LinkRights::given($r, $event);
            });
            // With no schedule in hand (the dashboard) the link is event.edit_admin, which looks
            // for a schedule the event is on that this person edits: "I made it" alone opens
            // nothing there. An event sent to somebody else's schedule was offered Edit Event,
            // on the card's main button, and the page answered 403.
            $canEdit = $role ? ($madeIt || $onOwnSchedule) : $onOwnSchedule;
        } elseif ($user) {
            $canEdit = $user->canEditEvent($event);
        }

        return $canEdit;
    }

    /** The card's polls, each with its results and the person's own vote. */
    private function cardPolls(Event $event, $user): array
    {
        return $event->polls->map(fn ($poll) => [
            'id' => UrlUtils::encodeId($poll->id),
            'question' => $poll->question,
            'options' => $poll->options,
            'total_votes' => $poll->votes_count ?? $poll->votes()->count(),
            'results' => $poll->getResults(),
            'user_vote' => $user ? $poll->getUserVote($user->id) : null,
            'is_active' => $poll->is_active,
        ])->values()->toArray();
    }

    /**
     * A password-protected event's card: its pictures, words, prices, people and fan content
     * left out, so a list reveals no more than the event page does before the password.
     */
    private static function withoutLockedContent(array $data, array $imageFields): array
    {
        $data = array_merge($data, array_fill_keys(array_keys($imageFields), null));
        $data['short_description'] = null;
        $data['venue_name'] = null;
        $data['venue_dir'] = null;
        $data['venue_guest_url'] = null;
        $data['venue_city'] = $data['venue_city_key'] = $data['venue_country'] = null;
        $data['ticket_price'] = $data['ticket_price_label'] = null;
        $data['sold_out_elsewhere'] = false;
        $data['registration_url'] = null;
        $data['coupon_code'] = null;
        $data['coupon_discount_label'] = null;
        $data['talent'] = [];
        $data['videos'] = [];
        $data['recent_comments'] = [];
        $data['photos'] = [];
        $data['polls'] = [];
        $data['parts'] = [];
        $data['custom_field_values'] = [];
        $data['wording'] = null;

        return $data;
    }

    /**
     * What the person may do with the event from its card. Taking it off the list is for a curator's own
     * calendar (the Schedule tab): a page a visitor reads hands over no schedules, so it is never offered.
     */
    private function cardActions(Event $event, ?Role $role, bool $canEdit, array $manages): array
    {
        $hash = UrlUtils::encodeId($event->id);
        $edit = $role
            ? app_url(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => $hash], false))
            : app_url(route('event.edit_admin', ['hash' => $hash], false));

        return [
            'can_edit' => $canEdit,
            'edit_url' => $canEdit ? $edit : null,
            'remove_url' => RemoveFromSchedule::url($event, $role, $manages, $canEdit),
        ];
    }

    /**
     * The relations a list of events needs before EventPrices::cardTicketFields() is asked of each:
     * the creator schedule, and on a hosted install its subscription and owner, which the plan
     * check behind a paid ticket reads (a selfhost install has no plans and reads neither).
     *
     * @return string[]
     */
    public static function creatorPlanRelations(): array
    {
        return config('app.hosted') ? ['creatorRole.subscriptions', 'creatorRole.user'] : ['creatorRole'];
    }

    protected function buildEventsMap($events, Carbon $startOfMonth, Carbon $endOfMonth): array
    {
        $eventsMap = [];
        foreach ($events as $event) {
            $checkDate = $startOfMonth->copy();
            while ($checkDate->lte($endOfMonth)) {
                if ($event->matchesDate($checkDate)) {
                    $dateStr = $checkDate->format('Y-m-d');
                    if (! isset($eventsMap[$dateStr])) {
                        $eventsMap[$dateStr] = [];
                    }
                    $eventsMap[$dateStr][] = UrlUtils::encodeId($event->id);
                }
                $checkDate->addDay();
            }
        }

        return $eventsMap;
    }

    protected function buildFilterMeta($events): array
    {
        $uniqueCategoryIds = [];
        $hasOnlineEvents = false;

        foreach ($events as $event) {
            if (isset($event->category_id) && $event->category_id) {
                $uniqueCategoryIds[$event->category_id] = true;
            }
            if (! empty($event->event_url)) {
                $hasOnlineEvents = true;
            }
        }

        return [
            'uniqueCategoryIds' => array_keys($uniqueCategoryIds),
            'hasOnlineEvents' => $hasOnlineEvents,
        ];
    }

    /**
     * Cut a list that was fetched with one row to spare back to its cap, and say whether it was
     * cut. The row cap used to be silent: the list simply ended, as though the schedule did.
     *
     * @return array{0: Collection, 1: bool}
     */
    protected function capListEvents($events, int $cap): array
    {
        return [$events->take($cap)->values(), $events->count() > $cap];
    }

    protected function buildCalendarResponse($events, $pastEvents, bool $hasMorePastEvents, ?Role $role, ?string $subdomain, int $month, int $year, int $firstDayOfWeek = 0, bool $guestView = false, ?string $displayLang = null, bool $truncated = false, array $extra = []): JsonResponse
    {
        $month = DateUtils::normalizeMonth($month);
        $year = DateUtils::normalizeYear($year);

        $lastDay = ($firstDayOfWeek + 6) % 7;
        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth()->startOfWeek($firstDayOfWeek);
        $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->endOfWeek($lastDay);

        $user = auth()->user();
        // The schedules this person may edit on, plan included (planAllowsTeamAccess()), as
        // User::canEditEvent() counts them.
        $userAdminRoleIds = $user
            ? $user->manageableRoles()->pluck('id')->all()
            : [];

        // Bulk-load creator roles so `EventCategory::resolveCategoryName()` doesn't trigger an N+1
        // lazy-load per event on curator schedules that surface events from many creators.
        //
        // And, where there are plans to ask about, what a card's ticket line asks each of them
        // (EventPrices::cardTicketFields() reaches canSellPaidTickets(): the creator's subscription,
        // and its owner for the demo check). Read lazily that was up to two queries for EVERY
        // schedule a curator lists, on each load of its list.
        $creators = self::creatorPlanRelations();
        if ($events instanceof \Illuminate\Database\Eloquent\Collection) {
            $events->loadMissing($creators);
        }
        if ($pastEvents instanceof \Illuminate\Database\Eloquent\Collection) {
            $pastEvents->loadMissing($creators);
        }

        // Which of their schedules have a say over the events they are on (cardCanEdit()), in one
        // read for the whole page.
        if ($userAdminRoleIds) {
            LinkRights::load(collect($events)->concat($pastEvents), $userAdminRoleIds);
        }

        $displayLang = $displayLang ?: ($role ? $role->displayLanguageCode() : 'en');

        $eventsForVue = [];
        foreach ($events as $event) {
            $eventsForVue[] = $this->calendarEventToVueArray($event, $role, $subdomain, $userAdminRoleIds, $guestView, $displayLang);
        }

        $pastEventsForVue = [];
        foreach ($pastEvents as $event) {
            $pastEventsForVue[] = $this->calendarEventToVueArray($event, $role, $subdomain, $userAdminRoleIds, $guestView, $displayLang);
        }

        $eventsMap = $this->buildEventsMap($events, $startOfMonth, $endOfMonth);
        $filterMeta = $this->buildFilterMeta($events);

        return response()->json([
            'events' => $eventsForVue,
            'eventsMap' => (object) $eventsMap,
            'pastEvents' => $pastEventsForVue,
            'hasMorePastEvents' => $hasMorePastEvents,
            'filterMeta' => $filterMeta,
            // True when the row cap cut the list: later events exist that this payload lacks.
            'truncated' => $truncated,
            // Where the list is too long to load whole: every city its events are in, and the one
            // this payload was narrowed to (RoleCalendarController::calendarEvents()).
            ...$extra,
        ]);
    }
}
