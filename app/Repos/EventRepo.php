<?php

namespace App\Repos;

use App\Exceptions\EventCreationLimitException;
use App\Jobs\NotifyEventChange;
use App\Jobs\SendQueuedEmail;
use App\Jobs\SendQueuedSms;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Mail\ClaimRole;
use App\Mail\ClaimVenue;
use App\Models\CalendarExposure;
use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Group;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\SeatingPlan;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CalendarArrival;
use App\Services\CalendarExposureWatch;
use App\Services\CuratorSourceService;
use App\Services\EventChangeNotifier;
use App\Services\EventTranslationEdits;
use App\Services\InstallmentService;
use App\Services\SeatingMapService;
use App\Services\SmsService;
use App\Services\TicketPresets;
use App\Services\TicketVolumeDiscount;
use App\Services\TranslationGlossary;
use App\Services\UsageTrackingService;
use App\Services\WebhookService;
use App\Utils\AiImageIssuance;
use App\Utils\ColorUtils;
use App\Utils\GeminiUtils;
use App\Utils\ImageUtils;
use App\Utils\MoneyUtils;
use App\Utils\SlugPatternUtils;
use App\Utils\SlugUtils;
use App\Utils\SponsorUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /**
     * Columns only the server writes: which schedule an event belongs to, its sold counter and its
     * bookkeeping. They are fillable for the code that sets them by hand, and saveEvent() fills
     * the event from the whole request, so without this list whoever could save an event could
     * post them. A curator that merely listed an event posted its own id as creator_role_id and
     * became the event's owner - the schedule that sells its tickets and sees its sales
     * (Event::ticketingRole()). EventOwnershipTest holds the list to the fillable columns.
     */
    public const SERVER_OWNED_FIELDS = [
        'creator_role_id',
        'rsvp_sold',
        'translation_attempts',
        'last_translated_at',
        'last_notified_fan_content_count',
    ];

    /**
     * Every field the event form's Tickets panel posts, by top-level name.
     *
     * The panel is shown only to someone who may see the event's ticket setup
     * (User::canViewEventData()), so a save by anyone else carries none of these and must not be
     * allowed to supply them either. saveEvent() drops them from such a request, and
     * EventTicketSetupProtectionTest fails the build if the panel gains a field this list lacks.
     */
    public const TICKET_PANEL_FIELDS = [
        'tickets_enabled', 'rsvp_enabled', 'rsvp_limit',
        'registration_url', 'ticket_currency_code', 'ticket_price',
        'coupon_code', 'coupon_discount_type', 'coupon_discount',
        'payment_method', 'payment_instructions',
        'installments_enabled', 'installment_count', 'installment_final_days_before', 'installment_min_order_amount',
        'donations_enabled', 'donation_amounts', 'donation_custom', 'donation_line',
        'ask_phone', 'require_phone', 'country_code_phone',
        'individual_tickets', 'individual_ticket_fields',
        'sell_after_start', 'show_unavailable_tickets',
        'expire_unpaid_tickets', 'expire_unpaid_tickets_checkbox',
        'custom_fields', 'seating_plan_id', 'total_tickets_mode',
        'ticket_notes', 'terms_url',
        'tickets', 'promo_codes', 'addons', 'addon_image_data',
        // Ticket presets (App\Services\TicketPresets): which preset, whether it was pressed, the
        // "Save these tickets as a preset" switch with its name and default, and which Tickets tab
        // was on the page (the full one, or a bound team member's presets).
        'ticket_preset_id', 'ticket_preset_apply', 'ticket_panel',
        'save_ticket_preset', 'ticket_preset_name', 'ticket_preset_default',
    ];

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
     * Get UTC date range for a date in a given timezone
     */
    private function getUtcDateRange(Carbon $date): array
    {
        return [
            $date->copy()->startOfDay()->utc(),
            $date->copy()->endOfDay()->utc(),
        ];
    }

    /**
     * Find event attached to both roles on a specific date
     */
    private function findEventForBothRoles(Role $subdomainRole, Role $slugRole, Carbon $eventDate): ?Event
    {
        [$startOfDay, $endOfDay] = $this->getUtcDateRange($eventDate);

        return Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
            ->whereHas('roles', fn ($q) => $q->where('role_id', $slugRole->id)->where('is_accepted', true))
            ->where('is_draft', false)
            ->where(function ($query) use ($startOfDay, $endOfDay, $eventDate) {
                $query->whereBetween('starts_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($query) use ($eventDate, $endOfDay) {
                        $query->whereNotNull('days_of_week')
                            ->whereRaw("SUBSTRING(days_of_week, ?, 1) = '1'", [$eventDate->dayOfWeek + 1])
                            ->where('starts_at', '<=', $endOfDay);
                    })
                    ->orWhere(function ($query) use ($startOfDay, $endOfDay) {
                        $query->where('duration', '>=', 24)
                            ->where('starts_at', '<', $endOfDay)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [$startOfDay]);
                    });
            })
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * Find event by slug on a specific date
     */
    private function findEventBySlug(string $subdomain, string $slug, Carbon $eventDate): ?Event
    {
        [$startOfDay, $endOfDay] = $this->getUtcDateRange($eventDate);

        return Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->where('slug', $slug)
            ->where('is_draft', false)
            ->where(function ($query) use ($startOfDay, $endOfDay, $eventDate) {
                $query->whereBetween('starts_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($query) use ($eventDate) {
                        $query->whereNotNull('days_of_week')
                            ->whereRaw("SUBSTRING(days_of_week, ?, 1) = '1'", [$eventDate->dayOfWeek + 1]);
                    })
                    ->orWhere(function ($query) use ($startOfDay, $endOfDay) {
                        $query->where('duration', '>=', 24)
                            ->where('starts_at', '<', $endOfDay)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [$startOfDay]);
                    });
            })
            ->where(function ($query) use ($subdomain) {
                $query->whereHas('roles', function ($q) use ($subdomain) {
                    $q->where('subdomain', $subdomain)->where('is_accepted', true);
                });
            })
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * Find event by subdomain on a specific date (final fallback)
     */
    private function findEventBySubdomain(string $subdomain, Carbon $eventDate): ?Event
    {
        [$startOfDay, $endOfDay] = $this->getUtcDateRange($eventDate);

        return Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->where('is_draft', false)
            ->where(function ($query) use ($startOfDay, $endOfDay) {
                $query->whereBetween('starts_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($query) use ($startOfDay, $endOfDay) {
                        $query->where('duration', '>=', 24)
                            ->where('starts_at', '<', $endOfDay)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [$startOfDay]);
                    });
            })
            ->where(function ($query) use ($subdomain) {
                $query->whereHas('roles', function ($q) use ($subdomain) {
                    $q->where('subdomain', $subdomain)->where('is_accepted', true);
                });
            })
            ->first();
    }

    /**
     * Decide what a save does with ticket presets (App\Services\TicketPresets), before any write.
     *
     * Someone the owner's switch binds (TicketPresets::lockedFor()) never saves prices of their
     * own: on a new event, or when they pressed a preset (`ticket_preset_apply`), the Tickets tab's
     * fields are replaced by the preset's; otherwise the stored tickets are kept, as for a curator.
     * A preset cannot replace the tickets of an event somebody holds a ticket to, or one a seating
     * plan maps (TicketPresets::frozen()). Anyone else applies a preset only by asking for it
     * (the API's `ticket_preset_id`); the event form fills the tab itself and only names the
     * preset. Every refusal is keyed `ticket_preset_id`, which the team's Tickets tab shows.
     *
     * Returns: whether the person is bound, the preset applied, the owning schedule, and whether
     * the stored tickets are kept as they are.
     *
     * @return array{0: bool, 1: ?TicketPreset, 2: ?Role, 3: bool}
     */
    private function settleTicketPreset($currentRole, $request, ?Event $event, bool $mayEditTickets): array
    {
        $owning = ($event?->exists ? $event->ticketingRole() : null) ?? $currentRole;
        $postedId = $request->input('ticket_preset_id');
        $wantsApply = $request->boolean('ticket_preset_apply');
        $panel = $request->input('ticket_panel');
        $request->request->remove('ticket_preset_apply');

        if (! $owning || ($event && $event->isAppointment())) {
            return [false, null, $owning, false];
        }

        $locked = TicketPresets::lockedFor($request->user(), $owning);

        if ($locked && $panel === 'full') {
            // The full Tickets tab was posted by someone the switch now binds: it was turned on
            // while their page was open. Their typed prices would be dropped without a word.
            throw ValidationException::withMessages([
                'ticket_preset_id' => __('messages.ticket_preset_switched_on', ['owner' => TicketPresets::ownerName($owning)]),
            ]);
        }

        // The other way round: the presets-only tab, from a page opened while the switch was on,
        // posted by someone it no longer binds (the switch went off, the presets went, the schedule
        // changed hands). That tab carries no ticket fields, and read as the full one, its silence
        // would retire every ticket type, add-on and promo code. It is read as what it is.
        $presetsTab = $mayEditTickets && $panel === 'presets';

        $apply = ($locked || $presetsTab) ? (! $event || $wantsApply) : ($wantsApply && $mayEditTickets);

        if (! $apply) {
            if ($locked || $presetsTab) {
                $this->dropTicketPanelInput($request);
            }

            return [$locked, null, $owning, $locked || $presetsTab];
        }

        // Pressed (or named) on an event a preset can no longer change, because a ticket sold or
        // a seating plan was attached while the page was open: said, never dropped without a word.
        if (TicketPresets::frozen($event)) {
            throw ValidationException::withMessages([
                'ticket_preset_id' => __('messages.ticket_preset_frozen_api'),
            ]);
        }

        $preset = TicketPresets::find($owning, $postedId);
        if ($postedId && ! $preset) {
            throw ValidationException::withMessages([
                'ticket_preset_id' => __('messages.ticket_preset_not_found'),
            ]);
        }
        if (! $preset && ! $event) {
            $preset = TicketPresets::defaultFor($owning);
        }
        if (! $preset) {
            if ($presetsTab && ! $locked) {
                // Nothing left to apply (the presets were removed): keep what is stored.
                $this->dropTicketPanelInput($request);

                return [false, null, $owning, true];
            }

            throw ValidationException::withMessages([
                'ticket_preset_id' => __('messages.ticket_preset_choose'),
            ]);
        }

        // Whose account is paid: a bound member's new event is the owner's (saveEvent() stamps it),
        // an existing one keeps the account it has. One currency for the check and the fields.
        $payee = $event?->exists ? $event->user : ($locked ? $owning->user : $request->user());
        $fallbackCurrency = $event?->ticket_currency_code ?: MoneyUtils::getCurrencyForCountry($owning->country_code);
        TicketPresets::assertPayable($preset, $payee, $fallbackCurrency);

        $this->dropTicketPanelInput($request);
        TicketPresets::applyTo($request, $preset, $fallbackCurrency);

        return [$locked, $preset, $owning, false];
    }

    /**
     * Remove everything the Tickets panel posts from a request, wherever the client put it.
     *
     * input() reads the body (form or JSON) merged with the query string, and all() adds uploads,
     * so each of those bags is cleared: a field left in any one of them would still reach fill().
     */
    private function dropTicketPanelInput($request): void
    {
        foreach (self::TICKET_PANEL_FIELDS as $field) {
            $request->request->remove($field);
            $request->query->remove($field);
            $request->files->remove($field);

            if ($request->isJson()) {
                $request->json()->remove($field);
            }
        }
    }

    /**
     * Reject pass tickets that are configured but missing required fields, before
     * any DB writes - otherwise a misconfigured pass saves silently (e.g. a "visit
     * pass" with no limit behaves as unlimited; a sub-schedule / specific-events
     * pass with nothing selected covers no events and never redeems).
     */
    private function validatePassConfiguration($request): void
    {
        $usageTypes = ['per_occurrence', 'total', 'per_event', 'unlimited'];
        $scopes = ['this_event', 'all_events', 'sub_schedule', 'specific_events'];

        foreach ((array) $request->input('tickets', []) as $index => $data) {
            if (empty($data['is_pass'])) {
                continue;
            }

            $usageType = $data['pass_usage_type'] ?? 'per_occurrence';
            $scope = $data['pass_scope'] ?? 'this_event';

            if (! in_array($usageType, $usageTypes, true) || ! in_array($scope, $scopes, true)) {
                throw ValidationException::withMessages(["tickets.{$index}.pass" => __('messages.error')]);
            }

            // A season pass is always scoped to its own event (mirrors the
            // normalization below), so the coverage selectors don't apply.
            if ($usageType === 'per_occurrence') {
                $scope = 'this_event';
            }

            if ($usageType === 'total' && empty($data['pass_max_uses'])) {
                throw ValidationException::withMessages(["tickets.{$index}.pass_max_uses" => __('messages.pass_max_uses_required')]);
            }

            // '' = no deadline; 0 is a valid cutoff (credited until the event starts).
            if (isset($data['pass_cancel_cutoff_hours']) && $data['pass_cancel_cutoff_hours'] !== ''
                && (! is_numeric($data['pass_cancel_cutoff_hours']) || (int) $data['pass_cancel_cutoff_hours'] < 0)) {
                throw ValidationException::withMessages(["tickets.{$index}.pass_cancel_cutoff_hours" => __('messages.error')]);
            }

            if (isset($data['pass_late_cancel_policy'])
                && ! in_array($data['pass_late_cancel_policy'], ['forfeit', 'block'], true)) {
                throw ValidationException::withMessages(["tickets.{$index}.pass_late_cancel_policy" => __('messages.error')]);
            }

            if ($scope === 'sub_schedule' && empty($data['pass_scope_group_id'])) {
                throw ValidationException::withMessages(["tickets.{$index}.pass_scope_group_id" => __('messages.select_sub_schedule')]);
            }

            if ($scope === 'specific_events') {
                $raw = $data['pass_event_ids'] ?? null;
                $ids = is_string($raw) ? json_decode($raw, true) : $raw;
                $ids = is_array($ids) ? array_filter($ids, fn ($id) => $id !== null && $id !== '') : [];
                if (empty($ids)) {
                    throw ValidationException::withMessages(["tickets.{$index}.pass_event_ids" => __('messages.pass_no_events_warning')]);
                }
            }
        }
    }

    /**
     * Honour the "I manage this venue" checkbox: make $authUser the owner of $venue.
     *
     * Returns the claiming user when the claim actually happened (null otherwise), so callers
     * can reuse it as the $matchingUser signal that suppresses the redundant follower attach.
     *
     * Only ever claims a venue nobody owns. A venue with a user_id belongs to someone and a
     * ticked checkbox must never take it from them, however the venue was resolved - created
     * here, matched by the normalized dedup, or picked from the dropdown.
     */
    private function claimVenueOwnership(Role $venue, ?User $authUser): ?User
    {
        // Gated on the authenticated user, not saveEvent()'s schedule-owner fallback, so a
        // crafted guest request cannot grant ownership.
        if (! $authUser || $venue->user_id) {
            return null;
        }

        // Overwrite the AI-parsed venue contact with the auth user's own verified contact so
        // isClaimed() returns true and the editability gate locks out unrelated followers.
        $venue->user_id = $authUser->id;

        if ($authUser->email) {
            $venue->email = $authUser->email;
            $venue->email_verified_at = $authUser->email_verified_at;
        }

        if ($authUser->phone) {
            $venue->phone = $authUser->phone;
            $venue->phone_verified_at = $authUser->phone_verified_at;
        }

        // Save quietly: the auth user's contact was copied verbatim (already lowercased /
        // normalized on the User), so bypass the Role::updating hook that would otherwise null
        // the just-copied email_verified_at / phone_verified_at and send a redundant
        // verification email because the email/phone became dirty - defeating the claim.
        $venue->saveQuietly();

        // syncWithoutDetaching, not attach: two of the three call sites can reach a venue this
        // user already follows, and role_user carries unique(user_id, role_id) - a bare
        // attach() would throw there. The upsert is also what promotes follower -> owner.
        $authUser->roles()->syncWithoutDetaching([
            $venue->id => ['level' => 'owner', 'created_at' => now()],
        ]);

        if (! $authUser->default_role_id) {
            $authUser->default_role_id = $venue->id;
            $authUser->save();
        }

        return $authUser;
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
     * The same-name schedules existingParticipantNamed() found marked "Not duplicates", for the
     * row it was last asked about, or null.
     *
     * @var array<int, int>|null
     */
    private ?array $keptApartIds = null;

    /**
     * Which schedule each row of the last saveEvent()'s `members` became, keyed as posted. Read
     * by EventController to link a booking picked in the participant picker (ParticipantBookings).
     *
     * @var array<string, int>
     */
    private array $memberKeyMap = [];

    /** @return array<string, int> */
    public function memberKeyMap(): array
    {
        return $this->memberKeyMap;
    }

    /**
     * A schedule made for a name its owner marked "Not duplicates" joins that dismissal.
     *
     * A dismissal is a hash of the exact set of schedules, and the new one is connected to the
     * person like the rest, so without this the set is one larger, nobody dismissed it, the merge
     * page offers it again and the next save lands on whichever of them has the most events: a
     * schedule its owner said was somebody else.
     */
    private function keepApart(Role $role, User $user): void
    {
        if ($this->keptApartIds === null
            || ! DB::table('role_user')->where('user_id', $user->id)->where('role_id', $role->id)->exists()) {
            return;
        }

        DismissedVenueMergeSuggestion::firstOrCreate([
            'user_id' => $user->id,
            'role_id' => null,
            'venue_ids_hash' => DismissedVenueMergeSuggestion::hashForVenueIds(array_merge($this->keptApartIds, [$role->id])),
        ]);
    }

    /**
     * The participant schedule a "Someone new" row names, when the person saving already has one
     * by that name: any of their schedules (owner, admin or follower) of the same type, name and
     * country that they may edit, so their own placeholders and schedules they run, never
     * somebody else's real page they merely follow.
     *
     * Without it a curator posting a team's season through "Someone new" made a new placeholder
     * per game, each with its own address (childress-lady-cats2, 3, ...), and the Following list
     * and the event form's picker filled with copies. The venue side has had this safety net
     * since name_normalized was added; this is the same lookup on the same column.
     *
     * A row that carries an email, a phone or a video is left to make its own schedule, because
     * those are details of a particular person the existing one may not share, and an email sends
     * an invitation. The account-wide merge page (RoleController::sameNameGroups()) groups on the
     * same key, and a group the person marked "Not duplicates" there is two different people, so
     * nothing is reused for that name: the save makes a schedule of its own, as it always did.
     *
     * $user is the person who is SAVING, never the owner standing in for an anonymous guest:
     * a stranger's typed name must not land on the owner's own schedules (saveEvent() passes null
     * for a guest submission).
     *
     * @param  array<string, mixed>  $member
     */
    private function existingParticipantNamed(array $member, string $type, ?string $countryCode, ?User $user): ?Role
    {
        $this->keptApartIds = null;

        if (! $user || ! empty($member['email']) || ! empty($member['phone']) || ! empty($member['youtube_url'])) {
            return null;
        }

        $name = GeminiUtils::normalizeForMatch($member['name'] ?? null);

        if ($name === '') {
            return null;
        }

        $countryCode = $countryCode ? strtolower($countryCode) : null;

        // Deleted rows too, because the merge page's group (and so the hash a dismissal was
        // stored under) includes them. An empty country is the merge page's key for null as well.
        $sameName = Role::where('type', $type)
            ->where('name_normalized', $name)
            ->when(
                $countryCode,
                fn ($q) => $q->where('country_code', $countryCode),
                fn ($q) => $q->where(fn ($q) => $q->whereNull('country_code')->orWhere('country_code', ''))
            )
            ->whereIn('id', DB::table('role_user')->where('user_id', $user->id)->select('role_id'))
            ->withCount(['events' => fn ($q) => $q->select(DB::raw('count(distinct events.id)'))])
            ->orderBy('events_count', 'desc')
            ->orderBy('id')
            ->get();

        if ($sameName->count() > 1 && DismissedVenueMergeSuggestion::where('user_id', $user->id)
            ->whereNull('role_id')
            ->where('venue_ids_hash', DismissedVenueMergeSuggestion::hashForVenueIds($sameName->pluck('id')->all()))
            ->exists()) {
            // saveEvent() adds the schedule it makes to this dismissal (keepApart()).
            $this->keptApartIds = $sameName->pluck('id')->all();

            return null;
        }

        return $sameName
            ->where('is_deleted', false)
            ->first(fn (Role $role) => $role->isEditableBy($user));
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
     * $allowExistingVenueClaim lets this caller honour "I manage this venue" for a venue that
     * ALREADY EXISTS (ownerless ones only - see claimVenueOwnership()). It is a capability the
     * caller grants explicitly, and it defaults to false, because there is nothing about the
     * request itself that can tell the two cases apart safely - see the gate below.
     */
    public function saveEvent($currentRole, $request, $event = null, $followNewRoles = true, ?string $timezoneOverride = null, bool $allowExistingVenueClaim = false, ?string $importSource = null, ?string $importBatch = null, ?string $externalId = null, ?UploadedFile $flyer = null)
    {
        $this->aiImageRejected = false;

        // Someone who may not see an event's ticket setup is not shown the Tickets panel, so their
        // save carries none of its fields. Reading that absence as "remove every ticket" is how a
        // curator editing an event it merely lists wiped the creator's ticket types and promo
        // codes. Their save leaves the whole ticket setup exactly as stored: the three blocks
        // below are skipped, and the panel's fields are dropped first so nothing hand-posted
        // reaches fill() either. Same predicate as the panel itself (event/edit.blade.php).
        //
        // A new event, and a caller with no signed-in user (imports, calendar sync, the console),
        // are not affected: there is nothing stored to protect, or nobody to refuse.
        $mayEditTickets = ! $event || ! $request->user() || $request->user()->canViewEventData($event);
        if (! $mayEditTickets) {
            $this->dropTicketPanelInput($request);
        }

        // Ticket presets (issue #130). Read before anything can drop the two fields, and settled
        // before any write: a refusal here must leave nothing behind.
        [$presetLocked, $appliedPreset, $presetOwningRole, $presetKeepsTickets] = $this->settleTicketPreset($currentRole, $request, $event, $mayEditTickets);
        if ($presetKeepsTickets) {
            $mayEditTickets = false;
        }

        $this->validatePassConfiguration($request);

        $user = $request->user();
        $venue = null;

        // Anti-abuse: reject a brand-new event when the target schedule or the acting user has hit
        // its daily creation cap. Hosted-only (canCreateEvent() returns true on selfhost). Checked
        // up front, before any side effects (venue creation, etc.), so a blocked request writes
        // nothing. Legitimate bulk flows (calendar sync, backup restore, demo) bypass saveEvent().
        // Ticketing basics (types, checkout, sales) are available on every plan, but the extras are
        // Pro: passes and subscriptions, individual tickets, add-ons and promo codes. Until the free
        // plan could sell, none of these needed a gate here - a free schedule could persist them and
        // they simply never became reachable. Now they would work, so the scrub has to be explicit.
        // Matches the request-scrub idiom RoleController uses for gift cards and custom CSS.
        // Fails CLOSED: a caller that omits the schedule gets the free-tier ruleset rather than
        // silently unlocking every Pro extra.
        $ticketExtrasAllowed = $currentRole && $currentRole->isPro();

        // Allocated seating is Enterprise. Same fail-closed shape: no schedule in hand means
        // the free ruleset, never a silently unlocked seat map.
        $seatingAllowed = $currentRole && $currentRole->seatingEnabled();

        if ($event === null && $currentRole && ! $currentRole->canCreateEvent($user)) {
            throw new EventCreationLimitException;
        }

        // The timezone the entered wall-clock is anchored to, and the timezone any schedule created
        // along the way inherits. Normally the schedule being saved onto, but guest submissions save
        // onto the submitter's own talent schedule while the time they typed is the curator's local
        // time, so that caller overrides this with the curator's timezone.
        $captureTimezone = $timezoneOverride ?? $currentRole?->timezone;

        // Set creator_role_id to the current role
        $creatorRoleId = $currentRole ? $currentRole->id : null;

        // Set when the posted venue went away between the form rendering and this save. The
        // posted venue_* fields may still resolve onto a live venue (that is what happens after a
        // merge), but they must never be allowed to RE-CREATE the venue that was just deleted.
        $postedVenueIsGone = false;

        if ($request->venue_id) {
            // An id that matches no schedule at all is a malformed request and still 404s.
            $venue = Role::findOrFail(UrlUtils::decodeId($request->venue_id));

            // But a venue that merely went away since the form rendered is not: Event::roles()
            // has no is_deleted filter, so an edit form opened before the venue was merged or
            // deleted still posts its id, and 404-ing there would cost the user the whole save.
            // Drop it and let the posted venue_* fields resolve instead - after a merge the
            // normalized lookup below lands the event on the venue that survived.
            if ($venue->is_deleted) {
                $venue = null;
                $postedVenueIsGone = true;
            }
        }

        // events.user_id is NOT NULL, so an anonymous save has to borrow somebody. The schedule's
        // owner is the least-wrong choice, but they are a stand-in and never a submitter - flag it
        // so EventController::decline() does not mail them about a request they never made.
        $isGuestSubmission = false;
        if (! $user) {
            $user = $currentRole->user;
            $isGuestSubmission = true;
        }

        // The "I manage this venue" checkbox. A brand-new venue is the submitter's own creation,
        // so any signed-in user may claim it (unchanged). Claiming a venue that ALREADY EXISTS
        // is a capability the CALLER grants, never something inferred from $currentRole: the
        // public submission paths save onto the submitter's OWN talent schedule, which
        // createTalentSchedule() hands them owner on, so "is an editor of $currentRole" is
        // unconditionally true there and would gate nothing. Only EventController::import()
        // passes the flag, and it is already isEditor()-gated on the schedule in the URL.
        //
        // Demo mode is excluded outright: DemoAutoLogin signs any anonymous visitor into the
        // shared demo account, and a claim writes a globally shared roles row that
        // DemoService::resetDemoData() would never undo.
        $wantsClaim = $request->boolean('claim_venue_ownership') && $request->user() && ! is_demo_mode();
        $mayClaimExisting = $wantsClaim && $allowExistingVenueClaim;

        $venue = $this->resolveVenue($request, $currentRole, $venue, $user, $followNewRoles, $captureTimezone, $postedVenueIsGone, $wantsClaim, $mayClaimExisting);

        [$roles, $roleIds, $reusedMemberIds] = $this->resolveMembers($request, $currentRole, $user, $isGuestSubmission, $followNewRoles, $captureTimezone);

        // Ensure current role is included if it's not already in the list
        if ($currentRole && ! in_array($currentRole->id, $roleIds)) {
            $roles[] = $currentRole;
            $roleIds[] = $currentRole->id;
        }

        $venueId = $venue ? $venue->id : null;

        $isNewEvent = ! $event;
        if ($isNewEvent) {
            $event = new Event;
            $event->user_id = $user->id;
            // A team member the owner's preset switch binds adds events on the owner's account:
            // payment gateways pay events.user_id (Stripe Connect, Invoice Ninja, a payment link),
            // and the prices are the owner's. TicketPresets::lockedFor().
            if ($presetLocked && $presetOwningRole?->user_id) {
                $event->user_id = $presetOwningRole->user_id;
            }
            $event->is_guest_submission = $isGuestSubmission;
            $event->creator_role_id = $creatorRoleId;
            // Which import made this event, and in which sitting. Stamped here, once, from what
            // the calling controller passed - neither column is fillable, so the fill() below
            // cannot write them from the request. Only when there is an import to name: an
            // event made by hand does not mention the columns at all.
            if (in_array($importSource, Event::IMPORT_SOURCES, true)) {
                $event->import_source = $importSource;
                $event->import_batch = $importBatch;
            }
            // The id the caller's own system knows this event by. Here rather than after the
            // save, so that the event.created webhook built further down already carries it.
            // Like the two above it is only mentioned when there is one: a new row that names
            // the column would fail on an install that has not run the migration yet.
            if ($externalId !== null && $externalId !== '') {
                $event->external_id = $externalId;
            }
        }

        $this->applyOrderCustomFields($request, $currentRole, $event);

        $keepOtherScheduleCustomFieldValues = $this->applyCustomFieldValues($request, $currentRole, $event);

        // Not the columns only the server writes: see SERVER_OWNED_FIELDS.
        $event->fill($request->except(self::SERVER_OWNED_FIELDS));

        // A person's corrections to the automatic translation (the Translation row under About).
        // Only a signed-in person's: the guest forms and the imports correct nothing. Absent says
        // nothing, so an API update or a form without the row keeps every correction.
        if (auth()->check()) {
            EventTranslationEdits::apply($event, $request);
        }

        // Which preset the event's tickets came from. Not fillable: a preset applied above names
        // itself; otherwise the event form names the preset its tab still matches (or none, after a
        // hand edit) and the API's carry-over never mentions it, so absent keeps what is stored.
        if ($appliedPreset) {
            $event->ticket_preset_id = $appliedPreset->id;
        } elseif (! $presetLocked && $mayEditTickets && $request->has('ticket_preset_id')) {
            $presetNamed = TicketPresets::find($presetOwningRole, $request->input('ticket_preset_id'));
            // The link the event already has is kept as it is, even when the preset changed since:
            // that is what tells the team "older prices". Only a NEW link is checked against what
            // was saved.
            $presetToConfirm = $presetNamed && (int) $presetNamed->id !== (int) $event->getOriginal('ticket_preset_id') ? $presetNamed : null;
            $event->ticket_preset_id = $presetNamed?->id;
        }

        // Record whose field definitions key those values: this form showed $currentRole's fields,
        // and it need not be the creator (a venue editing a talent's event). Not fillable, so set
        // here rather than merged. See Event::customFieldValuesBelongTo().
        if ($keepOtherScheduleCustomFieldValues) {
            $event->custom_field_values = $event->getOriginal('custom_field_values');
        } elseif ($request->has('custom_field_values')) {
            $event->custom_field_values_role_id = $event->custom_field_values ? $currentRole->id : null;
        }

        $this->coerceBooleanFlags($request, $event);

        $this->guardSeatingPlan($event, $currentRole, $seatingAllowed);

        $this->scrubTicketExtras($request, $event, $ticketExtrasAllowed);

        if ($isNewEvent && ! $event->category_id && $currentRole) {
            $defaultId = self::resolveDefaultCategoryId($currentRole);
            if ($defaultId) {
                $event->category_id = $defaultId;
            }
        }

        $this->applyVisibility($event, $currentRole);

        $this->anchorStartsAt($event, $captureTimezone, $venue, $user);

        $this->applySlug($request, $event, $isNewEvent, $currentRole, $venue);

        $this->applyRecurrence($request, $event);

        /*
        if (auth()->user()->isMember($venue->subdomain) || !$venue->user_id) {
            $event->is_accepted = true;
            $message = __('messages.event_created');
        } else {
            //$subdomain = $role->subdomain;
            $message = __('messages.event_requested');

            $emails = $venue->members()->pluck('email');
            //Notification::route('mail', $emails)->notify(new EventRequestNotification($venue, $role));
        }
        */

        $this->applyFanSettings($request, $event, $currentRole);

        $this->applySponsors($request, $event, $currentRole);

        // Capture draft transition before save() resets dirty tracking
        $wasDraftBeforeSave = $event->isDirty('is_draft') && $event->getOriginal('is_draft');
        $wasJustUnpublished = $event->isDirty('is_draft') && $event->getOriginal('is_draft') === false && $event->is_draft;

        // Snapshot OLD values for attendee change notifications + the iCal sequence bump (issue #94).
        // Captured for any existing, non-cancelled event update so a material change still advances the
        // iCal SEQUENCE even when the organizer chooses not to notify; the notification itself is
        // dispatched below only when notify_attendees was set. The venue is read here, before
        // roles()->sync() runs below, so $event->venue is still the OLD venue.
        $notifyRequested = $request->boolean('notify_attendees');
        $notifyOld = null;
        if (! $isNewEvent && ! $event->is_cancelled) {
            $oldVenue = $event->venue;
            $notifyOld = [
                'starts_at' => $event->getOriginal('starts_at'),
                'duration' => $event->getOriginal('duration'),
                'timezone' => $event->getOriginal('timezone'),
                'days_of_week' => $event->getOriginal('days_of_week'),
                'event_url' => $event->getOriginal('event_url'),
                'venue_id' => $oldVenue?->id,
                'venue_name' => $oldVenue?->getDisplayName(),
            ];
        }

        // A one-time event that moves takes its seat map with it. Recurring events are excluded:
        // their occurrences are generated from the pattern and each date already has its own map,
        // so shifting starts_at is not a rename of a single occurrence.
        $seatingOldDate = ($event->seating_plan_id && empty($event->days_of_week) && $event->isDirty('starts_at'))
            ? $event->saleEventDateFor($event->getOriginal('starts_at'))
            : null;

        $event->save();

        if ($seatingOldDate) {
            app(SeatingMapService::class)
                ->rekeyOccurrence($event, $seatingOldDate, $event->saleEventDateFromStartsAt());
        }

        // Anti-abuse: count this newly-created event toward the schedule's / user's daily cap.
        // Hosted-only and silent-fail inside track(); mirrors the enforcement guard above.
        if ($isNewEvent && $currentRole) {
            UsageTrackingService::track(UsageTrackingService::EVENT_CREATE, $currentRole->id);
        }

        $roles = $this->syncSchedules($request, $event, $currentRole, $user, $venue, $roles, $roleIds, $reusedMemberIds);

        $this->saveFlyerImage($request, $event, $currentRole, $flyer);

        $this->inviteUnclaimedSchedules($request, $event, $roles);

        $this->syncTickets($request, $event, $currentRole, $mayEditTickets, $ticketExtrasAllowed, $seatingAllowed);

        $this->syncAddons($request, $event, $mayEditTickets, $ticketExtrasAllowed);

        $this->syncPromoCodes($request, $event, $mayEditTickets, $ticketExtrasAllowed);

        // The preset the form named is kept only if the tickets just saved still are that preset: a
        // chip left lit over a payment method this person's account could not take, or a change
        // the page did not see, would otherwise link the event to prices it does not have.
        if (! empty($presetToConfirm)) {
            $stillMatches = $presetToConfirm->matches($event->fresh(['tickets']));
            if (! $stillMatches) {
                DB::table('events')->where('id', $event->id)->update(['ticket_preset_id' => null]);
                $event->ticket_preset_id = null;
                $event->syncOriginalAttribute('ticket_preset_id');
            }
        }

        $this->syncParts($request, $event);

        $this->afterSave($request, $event, $currentRole, $user, $wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested);

        return $event;
    }

    private function resolveVenue($request, $currentRole, ?Role $venue, $user, $followNewRoles, $captureTimezone, bool $postedVenueIsGone, bool $wantsClaim, bool $mayClaimExisting): ?Role
    {
        if ($request->venue_name || $request->venue_address1 || $request->venue_address2 || $request->venue_city || $request->venue_state || $request->venue_postal_code || $request->venue_email || $request->venue_phone || $request->venue_website) {
            // Safety-net dedup: if no venue was selected, try a normalized lookup
            // before creating a new record. Catches dups regardless of how the
            // request arrived (AI import, manual create, guest import).
            $matchedExisting = false;
            if (! $venue && $request->venue_name) {
                $normName = GeminiUtils::normalizeForMatch($request->venue_name);
                $normCity = GeminiUtils::normalizeForMatch($request->venue_city);
                $countryCode = $request->venue_country_code
                    ? strtolower($request->venue_country_code)
                    : ($currentRole && $currentRole->country_code ? strtolower($currentRole->country_code) : null);

                if ($normName !== '') {
                    $venue = Role::where('type', 'venue')
                        ->where('is_deleted', false)
                        ->where('name_normalized', $normName)
                        ->when($normCity !== '', function ($q) use ($normCity) {
                            $q->where('city_normalized', $normCity);
                        })
                        ->when($countryCode, function ($q) use ($countryCode) {
                            $q->where('country_code', $countryCode);
                        })
                        ->withCount('events')
                        ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                        ->orderBy('events_count', 'desc')
                        ->orderBy('id', 'asc')
                        ->first();

                    if ($venue) {
                        $matchedExisting = true;
                    }
                }
            }

            if (! $venue && $postedVenueIsGone) {
                // The form posted a venue that has since been deleted, and nothing live matches
                // its details. Save the event without a venue rather than resurrecting the row
                // the user just got rid of - the venue_* fields here are a stale echo of it.
            } elseif (! $venue) {
                $venue = $this->makeVenue([
                    'name' => $request->venue_name,
                    'name_en' => $request->venue_name_en,
                    'email' => $request->venue_email,
                    'phone' => $request->venue_phone,
                    'address1' => $request->venue_address1,
                    'address2' => $request->venue_address2,
                    'city' => $request->venue_city,
                    'state' => $request->venue_state,
                    'postal_code' => $request->venue_postal_code,
                    'country_code' => $request->venue_country_code,
                    'language_code' => $request->venue_language_code,
                    'website' => $request->venue_website,
                ], $currentRole, $captureTimezone);

                // Authenticated user explicitly claimed ownership via the AI import checkbox.
                // Wins over the email/phone auto-match below.
                $matchingUser = $wantsClaim
                    ? $this->claimVenueOwnership($venue, $request->user())
                    : null;

                if (! $matchingUser) {
                    if ($venue->email && $matchingUser = User::whereEmail($venue->email)->first()) {
                        $venue->user_id = $matchingUser->id;
                        $venue->email_verified_at = $matchingUser->email_verified_at;
                        if ($venue->phone && $matchingUser->phone === $venue->phone) {
                            $venue->phone_verified_at = $matchingUser->phone_verified_at;
                        }
                        $venue->save();

                        $matchingUser->roles()->attach($venue->id, ['level' => 'owner', 'created_at' => now()]);

                        if (! $matchingUser->default_role_id) {
                            $matchingUser->default_role_id = $venue->id;
                            $matchingUser->save();
                        }
                    } elseif ($venue->phone && $matchingUser = User::where('phone', $venue->phone)->whereNotNull('phone_verified_at')->first()) {
                        $venue->user_id = $matchingUser->id;
                        $venue->phone_verified_at = $matchingUser->phone_verified_at;
                        $venue->save();

                        $matchingUser->roles()->attach($venue->id, ['level' => 'owner', 'created_at' => now()]);

                        if (! $matchingUser->default_role_id) {
                            $matchingUser->default_role_id = $venue->id;
                            $matchingUser->save();
                        }
                    }
                }

                if ($followNewRoles && (! $matchingUser || $matchingUser->id != $user->id)) {
                    $user->roles()->attach($venue->id, ['level' => 'follower', 'created_at' => now()]);
                }
            } elseif ($matchedExisting) {
                // The claim checkbox has to be honoured here too: the user ticked "I manage
                // this venue" and the dedup happened to land them on an existing UNCLAIMED
                // row, which is exactly the venue they meant. Without this the tick was
                // silently dropped and they were left a mere follower, so every event they
                // imported sat pending on a venue they thought was theirs.
                $claimer = $mayClaimExisting
                    ? $this->claimVenueOwnership($venue, $request->user())
                    : null;

                // Venue was found via the normalized safety-net lookup (not via
                // a user-picked venue_id). Attach as follower so it appears in
                // the user's dropdown for future imports - skipped when they just
                // became its owner.
                if ($followNewRoles && (! $claimer || $claimer->id != $user->id)) {
                    $alreadyFollows = $user->roles()->where('roles.id', $venue->id)->exists();
                    if (! $alreadyFollows) {
                        $user->roles()->attach($venue->id, ['level' => 'follower', 'created_at' => now()]);
                    }
                }
            } elseif (! $venue->user_id) {
                // Venue was explicitly selected via venue_id and has no owner: persist the edits the
                // event edit form allows for unclaimed venues. The interactive form pre-loads each
                // field from the selected venue, so when it sets venue_details_editable (only while
                // the address fields are shown) a blank is an intentional clear -> has(). Programmatic
                // callers (API, the import preview, WhatsApp/curator AI imports) never set the flag and
                // may send partial/blank fields parsed from a source that merely matched this venue via
                // venue_id, so they keep filled() and a blank never wipes shared venue data. venue_name
                // (shared identity) and venue_country_code (the country selector cannot be cleared via
                // the UI) always stay on filled(). Unchanged values stay non-dirty (a true no-op, no
                // verification email) via Eloquent dirty checking.
                $clearBlanks = $request->boolean('venue_details_editable');
                $shouldSet = fn ($field) => $clearBlanks ? $request->has($field) : $request->filled($field);

                if ($request->filled('venue_name')) {
                    $venue->name = $request->venue_name;
                }
                if ($shouldSet('venue_email')) {
                    $venue->email = $request->venue_email;
                }
                if ($shouldSet('venue_phone')) {
                    $venue->phone = $request->venue_phone;
                }
                if ($shouldSet('venue_website')) {
                    $venue->website = $request->venue_website;
                }
                if ($shouldSet('venue_address1')) {
                    $venue->address1 = $request->venue_address1;
                }
                if ($shouldSet('venue_city')) {
                    $venue->city = $request->venue_city;
                }
                if ($shouldSet('venue_state')) {
                    $venue->state = $request->venue_state;
                }
                if ($shouldSet('venue_postal_code')) {
                    $venue->postal_code = $request->venue_postal_code;
                }
                if ($request->filled('venue_country_code')) {
                    $venue->country_code = strtolower($request->venue_country_code);
                }
                $venue->save();

                // Honour the claim checkbox here too - this branch is already gated on an
                // unclaimed venue. It must run AFTER the field edits above: the claim
                // overwrites the contact with the claimer's own verified values and saves
                // quietly, so a later write of the parsed venue_email would re-dirty email and
                // trip the Role::updating hook that nulls email_verified_at, undoing it.
                //
                // Reachable only because the import client resends venue_name/address/city for
                // a selected venue, which is what satisfies the outer gate above. A caller that
                // sent venue_id alone would never get here.
                if ($mayClaimExisting) {
                    $this->claimVenueOwnership($venue, $request->user());
                }
            }
        }

        return $venue;
    }

    private function resolveMembers($request, $currentRole, $user, bool $isGuestSubmission, $followNewRoles, $captureTimezone): array
    {
        $roles = [];
        $roleIds = [];
        $reusedMemberIds = [];
        $this->memberKeyMap = [];

        if ($request->members) {
            foreach ($request->members as $memberId => $member) {
                $isNewMember = ! $memberId || strpos($memberId, 'new_') === 0;
                $existingParticipant = $isNewMember
                    ? $this->existingParticipantNamed($member, $request->role_type ?: 'talent', $request->country_code ?: $currentRole?->country_code, $isGuestSubmission ? null : $user)
                    : null;

                if ($existingParticipant) {
                    $role = $existingParticipant;
                    // Counted as submitted by the later passes that keep what the form posted,
                    // which read only real ids off the request: an attached schedule typed in
                    // again as "Someone new" on an edit would otherwise be taken off the event.
                    $reusedMemberIds[] = $role->id;
                } elseif ($isNewMember) {
                    $role = new Role;
                    $role->name = $member['name'];
                    $role->email = isset($member['email']) && $member['email'] !== '' ? $member['email'] : null;
                    $role->phone = isset($member['phone']) && $member['phone'] !== '' ? $member['phone'] : null;
                    $role->subdomain = Role::generateSubdomain($member['name'], shortest: false);
                    $role->type = $request->role_type ? $request->role_type : 'talent';
                    $role->timezone = $captureTimezone;
                    $role->language_code = $request->language_code ? $request->language_code : $currentRole->language_code;
                    $countryCode = $request->country_code ? $request->country_code : $currentRole->country_code;
                    $role->country_code = $countryCode ? strtolower($countryCode) : null;
                    $role->background_colors = ColorUtils::randomGradient();
                    $role->background_rotation = rand(0, 359);
                    $role->font_color = '#ffffff';

                    $links = [];
                    if (! empty($member['youtube_url'])) {
                        $urlInfo = UrlUtils::getUrlInfo($member['youtube_url']);
                        if ($urlInfo !== null) {
                            $links[] = $urlInfo;
                        }
                    }
                    if (count($links)) {
                        $role->youtube_links = json_encode($links);
                    }

                    $role->save();
                    $role->refresh();

                    $matchingUser = null;
                    if ($role->email) {
                        $matchingUser = User::whereEmail($role->email)->first();
                    }
                    if (! $matchingUser && $role->phone) {
                        $matchingUser = User::where('phone', $role->phone)->whereNotNull('phone_verified_at')->first();
                    }

                    if ($matchingUser) {
                        $role->user_id = $matchingUser->id;
                        if ($role->email && $matchingUser->email === $role->email) {
                            $role->email_verified_at = $matchingUser->email_verified_at;
                        }
                        if ($role->phone && $matchingUser->phone === $role->phone) {
                            $role->phone_verified_at = $matchingUser->phone_verified_at;
                        }
                        $role->save();
                        $matchingUser->roles()->attach($role->id, ['level' => 'owner', 'created_at' => now()]);

                        if (! $matchingUser->default_role_id) {
                            $matchingUser->default_role_id = $role->id;
                            $matchingUser->save();
                        }
                    }

                    if ($followNewRoles && (! $matchingUser || $matchingUser->id != $user->id)) {
                        $user->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);
                    }

                    if (! $isGuestSubmission) {
                        $this->keepApart($role, $user);
                    }
                } else {
                    $roleId = UrlUtils::decodeId($memberId);
                    $role = Role::findOrFail($roleId);

                    // KNOWN WEAK, deliberately. $memberId is an arbitrary encoded role id off the
                    // request and nothing here ties the sender to the row, so anyone who can edit
                    // any schedule can rewrite an unclaimed act's name, contact and video. Since
                    // /{subdomain}/claim hands a placeholder to whoever holds the address on it,
                    // that is two requests from taking somebody else's page.
                    //
                    // An isEditableBy() guard was tried and reverted, because the legitimate action
                    // and the attack are the same request. That pivot is attached to one user, once,
                    // at creation, while EventController::update() admits any editor of the EVENT's
                    // schedule - so the guard silently no-opped for teammates and for the
                    // /search-roles autocomplete, and worse, silently stopped the invitation: the
                    // dispatch below keys on the STORED roles.email, which the skipped write left
                    // null. Guarding here also closes nothing on the venue side, where
                    // claimVenueOwnership() already grants ownership with no proof at all.
                    //
                    // The real fix separates "a field organizers fill in" from "the credential that
                    // grants ownership", which needs the contact's provenance recorded. Until that
                    // decision is taken, unclaimed rows are weakly protected by design, for talent
                    // and venues alike. EventSaveMembersCharacterizationTest pins both halves.
                    if (! $role->isClaimed()) {
                        if (! empty($member['name'])) {
                            $role->name = $member['name'];
                        }

                        if (! empty($member['email'])) {
                            $role->email = $member['email'];
                        }

                        if (! empty($member['phone'])) {
                            $role->phone = $member['phone'];
                        }

                        $links = $role->youtube_links ? json_decode($role->youtube_links, true) : [];

                        if (! empty($member['youtube_url'])) {
                            $urlInfo = UrlUtils::getUrlInfo($member['youtube_url']);
                            if ($urlInfo !== null) {
                                $links = [$urlInfo];
                            }

                            $role->youtube_links = json_encode($links);
                        }

                        $role->save();
                    }
                }

                // Which schedule each posted row became, before the merge below folds two rows of
                // one name together: a booking picked in the participant picker (a `new_b...` key)
                // is linked to whatever its row became, a reused same-name schedule included.
                $this->memberKeyMap[(string) $memberId] = $role->id;

                // Two rows typed with one name in one save land on one schedule.
                if (in_array($role->id, $roleIds)) {
                    continue;
                }

                $roles[] = $role;
                $roleIds[] = $role->id;
            }
        }

        return [$roles, $roleIds, $reusedMemberIds];
    }

    private function applyOrderCustomFields($request, $currentRole, Event $event): void
    {
        // Per-order questions (the event's own custom_fields) are Pro. The form shows their editor
        // only on Pro and does not post them below it, but this method stored whatever was posted,
        // so the API or a hand-made post set them on a Free schedule. The plan that counts is the
        // current schedule's OR the event's own (as for sponsors below), and a request that does not
        // carry the field changes nothing: a Free save leaves stored questions as they are.
        if ($request->has('custom_fields')) {
            $orderFieldsOwnRole = $event?->exists ? $event->ticketingRole() : null;
            $orderFieldsOnPlan = ($currentRole && $currentRole->isPro())
                || ($orderFieldsOwnRole && $orderFieldsOwnRole->isPro());

            if (! $orderFieldsOnPlan) {
                $request->request->remove('custom_fields');
                $request->query->remove('custom_fields');
                if ($request->isJson()) {
                    $request->json()->remove('custom_fields');
                }
            }
        }

        // Decode event-level custom_fields from JSON string
        if ($request->has('custom_fields')) {
            $customFields = json_decode($request->input('custom_fields'), true);

            if (! empty($customFields)) {
                foreach ($customFields as $fieldKey => $fieldData) {
                    if (isset($fieldData['options'])) {
                        $customFields[$fieldKey]['options'] = implode(',', array_map('trim', explode(',', $fieldData['options'])));
                    }
                }
            }

            // Handle name_en for event-level custom fields
            if (! empty($customFields) && $currentRole && $currentRole->offersTranslation()) {
                $existingCustomFields = $event && $event->custom_fields ? $event->custom_fields : [];
                $fieldsNeedingTranslation = [];

                foreach ($customFields as $fieldKey => $fieldData) {
                    if (empty($fieldData['name'])) {
                        continue;
                    }

                    if (! empty($fieldData['name_en'])) {
                        // User provided a manual English name - already set
                    } else {
                        // Check if name changed or name_en is missing
                        $existingField = $existingCustomFields[$fieldKey] ?? null;
                        $existingName = $existingField['name'] ?? null;
                        $existingNameEn = $existingField['name_en'] ?? null;

                        if ($existingNameEn && $existingName === $fieldData['name']) {
                            // Name unchanged, keep existing translation
                            $customFields[$fieldKey]['name_en'] = $existingNameEn;
                        } else {
                            // Name changed or no translation exists - mark for translation
                            $fieldsNeedingTranslation[$fieldKey] = $fieldData['name'];
                        }
                    }
                }

                // Batch translate field names that need translation
                if (! empty($fieldsNeedingTranslation)) {
                    try {
                        $translations = GeminiUtils::translateCustomFieldNames(
                            array_values($fieldsNeedingTranslation),
                            $currentRole->language_code,
                            $currentRole->translation_language_code,
                            TranslationGlossary::relevant(TranslationGlossary::forRole($currentRole), array_values($fieldsNeedingTranslation))
                        );

                        foreach ($fieldsNeedingTranslation as $fieldKey => $fieldName) {
                            if (isset($translations[$fieldName])) {
                                $customFields[$fieldKey]['name_en'] = $translations[$fieldName];
                            }
                        }
                    } catch (\Exception $e) {
                        \Log::error('Failed to translate event custom field names: '.$e->getMessage());
                    }
                }
            }

            // De-duplicate indices as a safety net
            if (! empty($customFields)) {
                $usedIndices = [];
                foreach ($customFields as $fieldKey => $fieldData) {
                    $index = $fieldData['index'] ?? null;
                    if ($index && ! in_array($index, $usedIndices)) {
                        $usedIndices[] = $index;
                    } elseif ($index) {
                        // Duplicate index - reassign
                        for ($i = 1; $i <= 10; $i++) {
                            if (! in_array($i, $usedIndices)) {
                                $customFields[$fieldKey]['index'] = $i;
                                $usedIndices[] = $i;
                                break;
                            }
                        }
                    }
                }
            }

            $request->merge([
                'custom_fields' => $customFields,
            ]);
        }
    }

    private function applyCustomFieldValues($request, $currentRole, Event $event): bool
    {
        // Handle custom_field_values (event metadata fields defined at schedule level).
        // Note input() returns null - not the default - when the key is present but null, which
        // guest JSON payloads do send; Role::sanitizeCustomFieldValues() casts before filtering.
        //
        // A form that had nothing to say about ANOTHER schedule's answers leaves them alone: the
        // venue editing a talent's event is shown blank inputs for its own fields (see
        // customFieldValuesBelongTo()), and saving those blanks must not wipe the talent's values.
        $keepOtherScheduleCustomFieldValues = false;
        if ($request->has('custom_field_values')) {
            $customFieldValues = $currentRole->sanitizeCustomFieldValues($request->input('custom_field_values', []));

            $keepOtherScheduleCustomFieldValues = empty($customFieldValues)
                && $event->exists
                && ! empty($event->custom_field_values)
                && ! $event->customFieldValuesBelongTo($currentRole, unknownCounts: true);

            $request->merge([
                'custom_field_values' => ! empty($customFieldValues) ? $customFieldValues : null,
            ]);
        }

        return $keepOtherScheduleCustomFieldValues;
    }

    private function coerceBooleanFlags($request, Event $event): void
    {
        // NOT NULL boolean flags are submitted as Vue-bound hidden inputs (`:value="..."`),
        // so a client that doesn't run the Vue bundle (old browser, JS disabled, bot) submits
        // them empty; ConvertEmptyStringsToNull turns "" into null, which violates the columns'
        // NOT NULL constraint on insert. Re-coerce any that were actually submitted back to a
        // concrete boolean. Guarding on has() leaves an omitted flag at its model/DB default
        // (false), so a partial update is never silently reset.
        foreach ([
            'tickets_enabled', 'rsvp_enabled',
            'ask_phone', 'require_phone', 'country_code_phone',
            'individual_tickets', 'individual_ticket_fields',
            'sell_after_start', 'show_unavailable_tickets',
            'is_draft', 'is_private', 'is_internal',
            'installments_enabled',
            'donations_enabled', 'donation_custom',
        ] as $boolField) {
            if ($request->has($boolField)) {
                $event->$boolField = $request->boolean($boolField);
            }
        }
    }

    private function guardSeatingPlan(Event $event, $currentRole, bool $seatingAllowed): void
    {
        // events.seating_plan_id is fillable (so buildClonePayload() carries it on clone), which
        // means the fill() above takes whatever integer a client posts - and nothing validates it.
        // Unguarded, an organizer could attach ANOTHER schedule's seat map to their own event, and
        // a non-Enterprise schedule could switch seating on.
        //
        // Only a CHANGE is policed, and a rejected change reverts to the stored value rather than
        // nulling. That matters twice: a curator saving a venue's cross-listed event must not wipe
        // the venue's plan just because the plan is not the curator's, and a lapsed Enterprise
        // schedule keeps the seating it already configured. Same shape as the scrubs below.
        // Detaching a plan is always allowed.
        // An empty <select> option posts '', which reaches an integer column as '' and 1366s under
        // MySQL strict mode. ConvertEmptyStringsToNull covers the web form, but not the API, the
        // console or a direct repo call - and the boolean loop above exists for exactly this class
        // of bug, so normalise rather than rely on middleware.
        $event->seating_plan_id = $event->seating_plan_id ?: null;

        if ($event->seating_plan_id != $event->getOriginal('seating_plan_id')) {
            $plan = $event->seating_plan_id
                ? SeatingPlan::where('is_deleted', false)->find($event->seating_plan_id)
                : null;

            $ownsPlan = $plan && $currentRole && (int) $plan->role_id === (int) $currentRole->id;

            if ($event->seating_plan_id && (! $ownsPlan || ! $seatingAllowed)) {
                $event->seating_plan_id = $event->getOriginal('seating_plan_id');
            }
        }
    }

    private function scrubTicketExtras($request, Event $event, bool $ticketExtrasAllowed): void
    {
        // Installments are Pro, and scrubbed on the same terms as individual tickets and passes:
        // clear it only when the flag is being turned ON by a non-Pro schedule. A lapsed Pro
        // schedule keeps collecting on plans its buyers already agreed to - the mandate was given
        // to the organizer, and stopping mid-plan would punish the buyer for the organizer's
        // billing.
        if (! $ticketExtrasAllowed && $event->installments_enabled && ! $event->getOriginal('installments_enabled')) {
            $event->installments_enabled = false;
        }

        // Donations take money, so they are Pro on the same terms: only turning them ON is scrubbed,
        // and checkout asks the plan again on every order (Event::offersDonations()).
        if (! $ticketExtrasAllowed && $event->donations_enabled && ! $event->getOriginal('donations_enabled')) {
            $event->donations_enabled = false;
        }

        // Up to three suggested amounts, positive, in what the currency can charge; anything else
        // dropped rather than refusing the save. None at all reads as the currency's defaults.
        if ($request->has('donation_amounts')) {
            $decimals = MoneyUtils::decimalsFor($event->ticket_currency_code ?: 'USD');
            $amounts = array_values(array_unique(array_filter(array_map(
                fn ($amount) => Event::parseMoneyText(is_scalar($amount) ? $amount : '', $decimals) ?? 0,
                (array) $request->input('donation_amounts', [])
            ), fn ($amount) => $amount > 0 && $amount <= 100000000), SORT_REGULAR));
            $event->donation_amounts = $amounts ? array_slice($amounts, 0, 3) : null;
        }

        if ($request->has('donation_line')) {
            $line = trim(strip_tags((string) $request->input('donation_line')));
            $event->donation_line = $line !== '' ? mb_substr($line, 0, 120) : null;
        }

        // Clamp the collection runway. A zero here would let the final payment fall due the day
        // before the doors open with no time to chase a decline, which is precisely how a buyer
        // ends up refused at the door over a card problem nobody could act on.
        // Clamped whether or not the toggle is on. Gating the whole block on installments_enabled
        // meant posting `installments_enabled=0` alongside an out-of-range value bypassed it
        // entirely - and MySQL runs in strict mode, so an unsignedSmallInteger overflow is a 500
        // on save rather than a silent clamp.

        $count = (int) $event->installment_count;
        $event->installment_count = max(
            InstallmentService::MIN_COUNT,
            min(InstallmentService::MAX_COUNT, $count ?: 4)
        );
        $event->installment_final_days_before = min(365, max(
            InstallmentService::MIN_FINAL_DAYS_BEFORE,
            (int) $event->installment_final_days_before
        ));

        if ($event->installment_min_order_amount !== null) {
            $event->installment_min_order_amount = min(9999999, max(0, (float) $event->installment_min_order_amount));
        }

        // Individual tickets is Pro with tickets. Scrubbed rather than validated so a hand-posted flag
        // on a free schedule is ignored instead of failing the whole save. On free registration
        // (rsvp_enabled, no money taken) it is free on every plan (docs/FEATURES.md), so only an
        // event that takes tickets is scrubbed, and the event form unlocks the switch there too.
        //
        // Gate on the STORED value, the same way the pass scrub below does. Clearing whenever the
        // flag is simply true also wiped it for a lapsed Pro schedule on its very next save of any
        // event - and it did so however the form was rendered, because the boolean loop above leaves
        // an unposted flag at its stored value rather than at false. An event that already sold
        // per-guest tickets would silently change how its checkout behaves. Clamped, never deleted.
        // "Already had" means had WITH tickets: a flag stored under free registration does not carry
        // over when the event switches to selling tickets, or free registration was a way round it.
        if (! $ticketExtrasAllowed && $event->tickets_enabled && $event->individual_tickets
            && ! ($event->getOriginal('individual_tickets') && $event->getOriginal('tickets_enabled'))) {
            $event->individual_tickets = false;
        }
    }

    private function applyVisibility(Event $event, $currentRole): void
    {
        // Internal reuses the draft gate to hide from every public surface, and is mutually
        // exclusive with the unlisted/private state. Run this BEFORE the Enterprise gate below so a
        // non-Enterprise request for internal is first normalized to a hidden Draft (is_draft=true);
        // the gate then strips the Enterprise-only is_internal, leaving the event safely hidden
        // rather than flipping it public.
        if ($event->is_internal) {
            $event->is_draft = true;
            $event->is_private = false;
            $event->event_password = null;
        }

        // Appointment bookings are always is_private (Pro-gated, not Enterprise). Skip the
        // Enterprise strip so editing/saving one never demotes it to a Draft (which would stop
        // calendar sync and break the accept flow).
        //
        // The event's own schedule counts too. Gated on $currentRole alone, an Enterprise schedule's
        // Unlisted event saved from a schedule without Enterprise (the same owner's other schedule,
        // or a curator that lists it) became a Draft and lost its password - from a form that has
        // no Unlisted choice to show, so nothing warned. EventVisibilityAcrossSchedulesTest.
        $visibilityOwnRole = $event->exists ? $event->ticketingRole() : null;
        $enterpriseVisibility = ($currentRole && $currentRole->isEnterprise()) || ($visibilityOwnRole && $visibilityOwnRole->isEnterprise());

        if ($currentRole && ! $enterpriseVisibility && ! $event->appointment_type_id) {
            // Losing Enterprise strips the Enterprise-only is_private/is_internal states. An event that
            // was Unlisted must NOT silently become fully Public on the next edit - keep it hidden as a
            // Draft instead (mirrors how Internal degrades to Draft in the block above).
            if ($event->is_private) {
                $event->is_draft = true;
            }
            $event->is_private = false;
            $event->is_internal = false;
            $event->event_password = null;
        }

        // A password only applies to an Unlisted (is_private) event. Never leave a stale password on
        // a public/draft/internal event - isPasswordProtected() gates the guest page independently of
        // is_private, so a leftover password would keep a "published" event password-locked.
        if (! $event->is_private) {
            $event->event_password = null;
        }
    }

    private function anchorStartsAt(Event $event, $captureTimezone, ?Role $venue, $user): void
    {
        // Convert starts_at from the schedule's local time to UTC before slug generation.
        // Anchor to the schedule's timezone (not the editing user's personal account timezone):
        // an event belongs to a schedule, so an organizer whose account timezone differs from the
        // schedule's must not silently shift the saved time. Record the timezone used so the stored
        // UTC instant is self-describing and off-timezone events are detectable later.
        if ($event->starts_at) {
            $timezone = $captureTimezone ?? $venue?->timezone ?? $user?->timezone ?? config('app.timezone');
            $event->starts_at = Carbon::createFromFormat('Y-m-d H:i:s', $event->starts_at, $timezone)
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s');
            $event->timezone = $timezone;
        } else {
            // No time means no meaningful capture timezone; never persist a client-supplied value
            // ('timezone' is fillable for backup round-tripping).
            $event->timezone = null;
        }
    }

    private function applySlug($request, Event $event, bool $isNewEvent, $currentRole, ?Role $venue): void
    {
        // Handle slug update for existing events
        if (! $isNewEvent) {
            if ($request->filled('slug')) {
                // Romanize before falling back, otherwise typing a Hebrew custom slug reports
                // success and silently changes nothing. A new slug a schedule route owns is stored
                // with "-event" after it (Event::storableSlug()); the slug the event already has is
                // left as it is, since the form posts it back whenever the field is open.
                $typed = SlugUtils::slugOrRomanize($request->slug);
                $event->slug = match (true) {
                    $typed === '' => $event->getOriginal('slug'),
                    $typed === $event->getOriginal('slug') => $typed,
                    default => Event::storableSlug($typed),
                };
            } elseif ($currentRole?->slug_pattern
                && self::slugPatternFieldsChanged($currentRole->slug_pattern, $event)) {
                $event->slug = $this->uniqueSlugFor($event, SlugPatternUtils::generateSlug(
                    $currentRole->slug_pattern,
                    $request->short_name ?: $request->name,
                    $request->short_name_en ?: $request->name_en,
                    $event,
                    $currentRole,
                    $venue
                ), $currentRole, $venue);
            } else {
                $event->slug = $event->getOriginal('slug');
            }
        }

        // Generate slug after event data is populated (needs starts_at for date variables)
        if ($isNewEvent) {
            $event->slug = $this->uniqueSlugFor($event, SlugPatternUtils::generateSlug(
                $currentRole?->slug_pattern,
                $request->short_name ?: $request->name,
                $request->short_name_en ?: $request->name_en,
                $event,
                $currentRole,
                $venue  // Pass venue directly since relationship isn't loaded yet
            ), $currentRole, $venue);
        }
    }

    private function applyRecurrence($request, Event $event): void
    {
        // Handle recurring frequency and days_of_week
        if (request()->schedule_type == 'recurring') {
            $frequency = $request->input('recurring_frequency', 'weekly');
            $event->recurring_frequency = $frequency;

            if ($frequency === 'every_n_weeks') {
                $event->recurring_interval = max(2, (int) $request->input('recurring_interval', 2));
            } else {
                $event->recurring_interval = null;
            }

            if (in_array($frequency, ['weekly', 'every_n_weeks'])) {
                // Build days_of_week from checkboxes
                $days_of_week = '';
                $days = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
                foreach ($days as $index => $day) {
                    $days_of_week .= request()->has('days_of_week_'.$index) ? '1' : '0';
                }
                $event->days_of_week = $days_of_week;
            } else {
                // daily, monthly_date, monthly_weekday, yearly - set all days for query compatibility
                $event->days_of_week = '1111111';
            }
        } else {
            $event->days_of_week = null;
            $event->recurring_frequency = null;
            $event->recurring_interval = null;
        }

        // Handle recurring end configuration (only for recurring events)
        if (request()->schedule_type == 'recurring') {
            $event->recurring_end_type = $request->input('recurring_end_type', 'never');
            $event->recurring_end_value = $request->input('recurring_end_value');

            // Validate and clean up recurring_end_value based on type
            if ($event->recurring_end_type === 'never') {
                $event->recurring_end_value = null;
            } elseif ($event->recurring_end_type === 'on_date') {
                // Ensure it's a valid date format (YYYY-MM-DD)
                if ($event->recurring_end_value && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $event->recurring_end_value)) {
                    $event->recurring_end_value = null;
                }
            } elseif ($event->recurring_end_type === 'after_events') {
                // Ensure it's a positive integer
                $event->recurring_end_value = $event->recurring_end_value && is_numeric($event->recurring_end_value) && (int) $event->recurring_end_value > 0
                    ? (string) (int) $event->recurring_end_value
                    : null;
            }
        } else {
            // Clear recurring end fields for non-recurring events
            $event->recurring_end_type = 'never';
            $event->recurring_end_value = null;
        }

        // Handle recurring include/exclude dates
        if (request()->schedule_type == 'recurring') {
            $includeDates = array_filter(
                array_unique($request->input('recurring_include_dates', [])),
                fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)
            );
            sort($includeDates);
            $event->recurring_include_dates = ! empty($includeDates) ? array_values($includeDates) : null;

            $excludeDates = array_filter(
                array_unique($request->input('recurring_exclude_dates', [])),
                fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)
            );
            sort($excludeDates);
            $event->recurring_exclude_dates = ! empty($excludeDates) ? array_values($excludeDates) : null;
        } else {
            $event->recurring_include_dates = null;
            $event->recurring_exclude_dates = null;
        }
    }

    private function applyFanSettings($request, Event $event, $currentRole): void
    {
        // Handle nullable feedback_enabled (empty string = null = use schedule default)
        if ($currentRole && $currentRole->isPro() && $request->has('feedback_enabled')) {
            $val = $request->input('feedback_enabled');
            $event->feedback_enabled = $val === '' || $val === null ? null : (bool) $val;
        }

        // Handle nullable fan content fields (empty string = null = use schedule default)
        foreach (['fan_comments_enabled', 'fan_photos_enabled', 'fan_videos_enabled'] as $fanField) {
            if ($request->has($fanField)) {
                $val = $request->input($fanField);
                $event->$fanField = $val === '' || $val === null ? null : (bool) $val;
            }
        }
    }

    private function applySponsors($request, Event $event, $currentRole): void
    {
        // An event's own sponsors (a Pro feature), changed by the Sponsors tab and by nothing else.
        //
        // The plan that counts is the event's OWN schedule's as well as the one the form was opened
        // from: gated on $currentRole alone, the same owner saving from their Free venue schedule,
        // and a Free curator that listed the event, each wiped its sponsors. And only a request
        // that carries sponsor_mode had the tab on the page: read with a default, every update
        // through the API (which never sends it) switched the event back to the schedule's
        // sponsors and deleted its logo files. EventSponsorProtectionTest holds each of these.
        $ownRole = $event->exists ? $event->ticketingRole() : null;
        $sponsorsOnPlan = ($currentRole && $currentRole->isPro()) || ($ownRole && $ownRole->isPro());

        if (is_demo_mode() || ($sponsorsOnPlan && ! $request->has('sponsor_mode'))) {
            // Nothing here was asked to change. Put back what is stored: both columns are fillable,
            // so the fill() above has already taken whatever the request posted for them.
            $event->sponsor_mode = $event->getOriginal('sponsor_mode');
            $event->sponsor_logos = $event->getOriginal('sponsor_logos');
        } elseif ($sponsorsOnPlan) {
            $sponsorMode = $request->input('sponsor_mode', 'default');
            $event->sponsor_mode = in_array($sponsorMode, ['default', 'none', 'custom']) ? $sponsorMode : 'default';

            if ($sponsorMode === 'custom') {
                $oldSponsors = json_decode($event->getOriginal('sponsor_logos') ?? '[]', true) ?: [];
                $oldLogoFiles = array_filter(array_column($oldSponsors, 'logo'));

                // Process existing sponsors (reordered via drag-and-drop). The browser builds this
                // list, so a logo in it is kept only when this event already holds it.
                $existingSponsorsJson = $request->input('existing_event_sponsors', '[]');
                $sponsors = SponsorUtils::keepStoredLogos(json_decode($existingSponsorsJson, true), $oldLogoFiles);

                // Process new sponsor uploads
                $newFiles = $request->file('event_sponsor_logos', []);
                $newNames = $request->input('event_sponsor_names', []);
                $newUrls = $request->input('event_sponsor_urls', []);
                $newTiers = $request->input('event_sponsor_tiers', []);

                $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                $maxSponsors = config('app.max_sponsors');

                foreach ($newFiles as $index => $file) {
                    if (count($sponsors) >= $maxSponsors) {
                        break;
                    }

                    $extension = strtolower($file->getClientOriginalExtension());
                    if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                        continue;
                    }

                    $filename = strtolower('sponsor_'.Str::random(32).'.'.$extension);
                    $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

                    $sponsors[] = [
                        'name' => $newNames[$index] ?? '',
                        'logo' => $filename,
                        'url' => ! empty($newUrls[$index]) ? $newUrls[$index] : null,
                        'tier' => $newTiers[$index] ?? '',
                    ];
                }

                $sponsors = array_slice($sponsors, 0, $maxSponsors);

                // Delete orphaned logo files
                $currentLogoFiles = array_filter(array_column($sponsors, 'logo'));
                $orphanedFiles = array_diff($oldLogoFiles, $currentLogoFiles);
                foreach ($orphanedFiles as $orphanedFile) {
                    if (str_starts_with($orphanedFile, 'demo_')) {
                        continue;
                    }
                    $path = $orphanedFile;
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }

                $event->sponsor_logos = ! empty($sponsors) ? json_encode(array_values($sponsors)) : null;
            } else {
                // Switching away from custom: clean up old logo files
                $oldSponsors = json_decode($event->getOriginal('sponsor_logos') ?? '[]', true) ?: [];
                foreach ($oldSponsors as $sponsor) {
                    if (! empty($sponsor['logo']) && ! str_starts_with($sponsor['logo'], 'demo_')) {
                        $path = $sponsor['logo'];
                        if (config('filesystems.default') == 'local') {
                            $path = 'public/'.$path;
                        }
                        Storage::delete($path);
                    }
                }
                $event->sponsor_logos = null;
            }
        } else {
            // Neither schedule is on a plan with sponsors: cleared, as it always was.
            $event->sponsor_mode = null;
            $event->sponsor_logos = null;
        }
    }

    private function syncSchedules($request, Event $event, $currentRole, $user, ?Role $venue, array $roles, array $roleIds, array $reusedMemberIds): array
    {
        if ($venue) {
            $roles[] = $venue;
            $roleIds[] = $venue->id;
        }

        $selectedCurators = $request->input('curators', []);
        $selectedCurators = array_map(function ($id) {
            return UrlUtils::decodeId($id);
        }, $selectedCurators);

        // What the user ACTUALLY ticked, before the preservation loop below starts appending
        // attached-but-invisible schedules to $selectedCurators. syncCuratorSources() reads this
        // to decide whether a curator's earlier removal has been undone, and re-ticking is the
        // only way to undo one - so it has to be the submitted tab, not the post-preservation
        // array. Reading the mutated array meant a curator the saving user cannot even see (the
        // normal case for a cross-user source) counted as "just re-ticked", the tombstone was
        // skipped and the accept loop had already flipped the row back to accepted: the event
        // reappeared on the curator's public page against their explicit removal, for good.
        $tickedCurators = $selectedCurators;

        $existingAttachedIds = ($event && $event->exists)
            ? $event->roles()->pluck('roles.id')->toArray()
            : [];

        $availableSchedules = $user->availableEventSchedules();
        $userVisibleIds = $availableSchedules->pluck('id')->toArray();

        // Roles owned by the dedicated venue field / members section. Empty for a brand-new
        // event; populated from the existing attachments just below.
        $previousVenueIds = [];
        $previousTalentIds = [];

        // The schedules tab pre-checks every attached schedule (including the
        // venue/talent on the event), but the dedicated venue field and members
        // section may have been changed by the user without touching the tab.
        // Treat those stale pre-checks as overridden by the dedicated sections.
        if ($event && $event->exists) {
            $previousVenueIds = $event->roles()
                ->where('roles.type', 'venue')
                ->pluck('roles.id')
                ->toArray();
            foreach ($previousVenueIds as $oldVenueId) {
                if ($venue && $venue->id === $oldVenueId) {
                    continue;
                }
                $selectedCurators = array_values(array_diff($selectedCurators, [$oldVenueId]));
            }

            $submittedMemberRoleIds = [];
            foreach ((array) ($request->members ?? []) as $memberId => $member) {
                if (! $memberId || strpos($memberId, 'new_') === 0) {
                    continue;
                }
                $submittedMemberRoleIds[] = UrlUtils::decodeId($memberId);
            }
            $submittedMemberRoleIds = array_merge($submittedMemberRoleIds, $reusedMemberIds);
            $previousTalentIds = $event->roles()
                ->where('roles.type', 'talent')
                ->pluck('roles.id')
                ->toArray();
            foreach ($previousTalentIds as $oldTalentId) {
                if (in_array($oldTalentId, $submittedMemberRoleIds)) {
                    continue;
                }
                $selectedCurators = array_values(array_diff($selectedCurators, [$oldTalentId]));
            }
        }

        // Only the interactive event form submits these flags; the API and importers never do, so
        // they fall through to the preservation below and never wipe attachments they did not
        // manage. When the form's participants section / venue field IS submitted, a previously-
        // attached talent/venue that is absent from this request was removed there on purpose.
        $membersSubmitted = $request->boolean('members_submitted');
        $venueSubmitted = $request->boolean('venue_submitted');

        // Preserve attachments the user has no visibility into. Anything visible
        // in the schedules tab is fully managed by this submission.
        foreach ($existingAttachedIds as $attachedId) {
            if (in_array($attachedId, $userVisibleIds)) {
                continue;
            }
            if (in_array($attachedId, $roleIds)) {
                continue;
            }
            if (in_array($attachedId, $selectedCurators)) {
                continue;
            }
            // Talents/venue the user removed in their dedicated form section (only when that
            // section was actually submitted) must not be resurrected here; otherwise preserve
            // them so programmatic callers that omit the section never lose attachments they did
            // not manage.
            if ($membersSubmitted && in_array($attachedId, $previousTalentIds)) {
                continue;
            }
            if ($venueSubmitted && in_array($attachedId, $previousVenueIds)) {
                continue;
            }
            $selectedCurators[] = $attachedId;
        }

        foreach ($selectedCurators as $curatorId) {
            $curator = Role::find($curatorId);
            if ($curator) {
                $roles[] = $curator;
                $roleIds[] = $curator->id;
            }
        }

        // "Also list on" is authoritative for the schedules it lists: one that was attached before
        // this save, is visible to the user and is not in curators[] is detached.
        //
        // But not the event's own venue or participants. Those are decided by the venue field and
        // the participants section, and the list no longer offers them: it used to, as ticked
        // boxes, and to win - unticking the venue there took it off the event while the Event tab
        // still showed it picked. So what those two sections posted on THIS request is exempt.
        // Only when they were actually submitted, as everywhere else in this method.
        $ownVenueIds = ($venueSubmitted && $venue) ? [$venue->id] : [];
        $ownMemberIds = [];
        if ($membersSubmitted) {
            foreach ((array) ($request->members ?? []) as $memberId => $member) {
                if ($memberId && strpos($memberId, 'new_') !== 0) {
                    $ownMemberIds[] = UrlUtils::decodeId($memberId);
                }
            }
            $ownMemberIds = array_merge($ownMemberIds, $reusedMemberIds);
        }

        if ($currentRole && ! empty($existingAttachedIds)) {
            foreach ($availableSchedules as $schedule) {
                if ($schedule->subdomain === $currentRole->subdomain) {
                    continue;
                }
                if (! in_array($schedule->id, $existingAttachedIds)) {
                    continue;
                }
                if (in_array($schedule->id, $selectedCurators)) {
                    continue;
                }
                if (in_array($schedule->id, $ownVenueIds) || in_array($schedule->id, $ownMemberIds)) {
                    continue;
                }
                $key = array_search($schedule->id, $roleIds);
                if ($key !== false) {
                    unset($roleIds[$key]);
                    $roles = array_values(array_filter($roles, fn ($r) => $r->id !== $schedule->id));
                }
            }
            $roleIds = array_values(array_unique($roleIds));
        }

        // The creator schedule's own pivot row is not optional. $roleIds is assembled from the
        // form - talent members[], the venue field, curators[] - and none of those sections
        // necessarily names the schedule that CREATED the event, so sync() below would delete its
        // event_role row while events.creator_role_id, written once at insert (see the $isNewEvent
        // block above), keeps pointing at it.
        //
        // That divergence is invisible to the owner, who reads sales through events.user_id, and
        // total for a team member, whose only route is the event_role EXISTS in
        // Event::scopeManagedThrough() - no is_accepted value and no plan can rescue a row that is
        // not there. Api\ApiEventController::update() reaches it on every call: it picks
        // $currentRole from an unordered $event->roles loop and its request whitelist never
        // carries the creator.
        //
        // The loop above already protects $currentRole unconditionally for the same reason; the
        // creator simply was never considered. Restored to $roleIds only, deliberately not to
        // $roles: that would re-run autoAcceptsEventFrom() and could flip a deliberate decline
        // back to accepted, and arm 1 of the scope ignores is_accepted for the creator anyway.
        if ($event->creator_role_id && ! in_array($event->creator_role_id, $roleIds)) {
            $creatorRole = Role::find($event->creator_role_id);

            if ($creatorRole && ! $creatorRole->is_deleted) {
                $roleIds[] = $creatorRole->id;
            }
        }

        // sync() below detaches any curator that is visible to the saving user but absent from
        // curators[], which for a co-owned curator happens on every programmatic save. The rows
        // it drops are rebuilt by CuratorSourceService further down, so snapshot their
        // is_accepted first: a false there is a removal the curator made on purpose (Uncurate,
        // or unticking this box on an earlier save) and re-linking must not undo it.
        $autoSourcedBefore = $event->exists
            ? DB::table('event_role')
                ->where('event_id', $event->id)
                ->where('is_auto_sourced', true)
                ->pluck('is_accepted', 'role_id')
            : collect();

        // is_accepted is not the only thing worth keeping. linkMissing() rebuilds a dropped row
        // from five columns, so everything else on the pivot is silently reset: the curator's
        // hand-filed sub-schedule reverts to the source's default, the paid-for translations are
        // discarded and re-bought, and the CalDAV dedup keys are lost. Snapshot them and put them
        // back after the relink.
        $pivotBefore = $event->exists
            ? DB::table('event_role')
                ->where('event_id', $event->id)
                ->where('is_auto_sourced', true)
                ->get()
                ->keyBy('role_id')
            : collect();

        $event->roles()->sync($roleIds);

        $curatorGroups = $request->input('curator_groups', []);

        // Only an actually-authenticated user counts as the submitter: $user falls back to
        // $currentRole->user above for guest posts, and treating that owner as the submitter
        // would auto-accept every guest submission onto the schedule it was sent to.
        $actingUser = auth()->user() ? $user : null;

        // Schedules the caller carried over rather than named. Api\ApiEventController::update()
        // lists everything an event is already on, so that an update which mentions none of it
        // does not detach it, and this loop would then ANSWER for each one: a venue or a
        // performer that had turned the event down was accepted again by a rename. Nothing else
        // sends the key, and all it can do is leave an answer as it is.
        $acceptanceKeptFor = array_map('intval', (array) $request->input('acceptance_kept_for', []));

        // An event a member made on ANOTHER schedule, which sells tickets or takes sign-ups, waits as
        // a request on a schedule whose ticket preset switch binds that member: accepted at once,
        // it was their prices on the owner's calendar, which is what the switch exists to stop.
        $sellsOrSignsUp = $event->tickets_enabled || $event->rsvp_enabled || filled($event->registration_url);

        foreach ($roles as $role) {
            if (! in_array((int) $role->id, $acceptanceKeptFor, true) && $role->autoAcceptsEventFrom($actingUser, $currentRole)
                && ! ($actingUser && $sellsOrSignsUp && (int) $role->id !== (int) $event->creator_role_id
                    && TicketPresets::lockedFor($actingUser, $role))) {
                $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);
            }

            // If this is a curator and curator_groups is provided, add it to the pivot.
            // The group has to belong to the schedule it is being filed under - both sibling
            // writers check (EventController's guest request, RoleController::saveEventSources) -
            // or a hand-crafted save writes another schedule's groups.id onto this pivot.
            if ($role && $role->isCurator()) {
                $curatorEncodedId = UrlUtils::encodeId($role->id);
                if (isset($curatorGroups[$curatorEncodedId]) && $curatorGroups[$curatorEncodedId]) {
                    $groupId = UrlUtils::decodeId($curatorGroups[$curatorEncodedId]);
                    if ($this->groupBelongsToRole($groupId, $role->id)) {
                        $event->roles()->updateExistingPivot($role->id, ['group_id' => $groupId]);
                    }
                }
            }

            // current_role_group_id names a sub-schedule of whichever attached role OWNS it, and
            // that is not always the subdomain being edited: event/edit.blade.php renders the
            // options from $effectiveRole->groups (the event's creator role) and reads the value
            // back with getGroupIdForSubdomain($effectiveRole->subdomain). Matching on
            // $currentRole meant that whenever the two differed - an event created under a talent
            // and opened from a venue the user also administers - the ownership check failed and
            // the user's choice was silently discarded. Groups are per-role, so at most one
            // attached role can own the posted id, and writing it there is what the form reads.
            if ($role && $request->has('current_role_group_id') && $request->current_role_group_id) {
                $groupId = UrlUtils::decodeId($request->current_role_group_id);
                if ($this->groupBelongsToRole($groupId, $role->id)) {
                    $event->roles()->updateExistingPivot($role->id, ['group_id' => $groupId]);
                }
            }
        }

        $this->syncCuratorSources($event, $request, $currentRole, $userVisibleIds, $tickedCurators, $autoSourcedBefore);

        $this->restoreAutoSourcedPivots($event, $pivotBefore);

        return $roles;
    }

    private function saveFlyerImage($request, Event $event, $currentRole, ?UploadedFile $flyer): void
    {
        // A flyer the caller hands over as a file of its own (the API, for a picture it fetched
        // from an address) stands where an uploaded one would, and outranks the two below
        // exactly as an upload does.
        $flyerFile = $flyer ?? ($request->hasFile('flyer_image') ? $request->file('flyer_image') : null);

        if ($flyerFile) {
            $this->storeFlyer($event, $flyerFile);
        }

        // The name EventController::generateFlyer() wrote, posted back by the form. It is stored and
        // the flyer it replaces deleted, so it has to be a name issued to the schedule this event
        // is saved under (AiImageIssuance). The shape check alone accepted any PNG flyer, which an
        // uploaded one is too, and refused every AI flyer saved as a JPEG or WebP. Anything else is
        // ignored and deletes nothing; the name already stored is the same form posted again.
        if (! $flyerFile && $request->input('ai_flyer_image')) {
            $aiFilename = $request->input('ai_flyer_image');

            if ($aiFilename !== ($event->getAttributes()['flyer_image_url'] ?? null)) {
                $aiFilename = $currentRole ? AiImageIssuance::accept('flyer', $aiFilename, $currentRole) : null;

                if ($aiFilename) {
                    if ($event->flyer_image_url) {
                        $path = $event->getAttributes()['flyer_image_url'];
                        if (config('filesystems.default') == 'local') {
                            $path = 'public/'.$path;
                        }
                        Storage::delete($path);
                    }
                    $event->flyer_image_url = $aiFilename;
                    $event->save();

                    // Used up right after the save that stores it, not when accepted: a save that
                    // failed before this point can be posted again. Not at the end of saveEvent()
                    // either, or a create that failed past here would let its retry put the same
                    // file on a second event.
                    AiImageIssuance::consume($aiFilename);
                } else {
                    $this->aiImageRejected = true;
                }
            }
        }

        // Cloned events carry the source flyer's raw filename. Copy it to a fresh file so the
        // clone's flyer is independent: deleting or replacing it never touches the original's
        // file. Lowest priority - skipped if the user uploaded or AI-generated a flyer instead.
        // Read + re-write (not Storage::copy) so the destination inherits the disk's default
        // public visibility - the same write path as a normal upload. Storage::copy() would
        // instead retain the source ACL, which is unreliable on S3/Spaces and could 403.
        if (! $flyerFile && ! $request->input('ai_flyer_image') && $request->input('clone_flyer_image')) {
            $cloneFilename = $request->input('clone_flyer_image');
            if (is_string($cloneFilename) && preg_match('/^flyer_[a-z0-9]+\.(jpg|jpeg|png|gif|webp)$/', $cloneFilename)) {
                $sourcePath = config('filesystems.default') == 'local' ? 'public/'.$cloneFilename : $cloneFilename;
                if (Storage::exists($sourcePath)) {
                    $extension = strtolower(pathinfo($cloneFilename, PATHINFO_EXTENSION));
                    $newFilename = strtolower('flyer_'.Str::random(32).'.'.$extension);
                    $newPath = config('filesystems.default') == 'local' ? 'public/'.$newFilename : $newFilename;
                    $contents = Storage::get($sourcePath);
                    if ($contents !== null && Storage::put($newPath, $contents)) {
                        $event->flyer_image_url = $newFilename;
                        $event->save();
                    }
                }
            }
        }
    }

    private function inviteUnclaimedSchedules($request, Event $event, array $roles): void
    {
        if (config('app.hosted') && ! $event->is_draft) {
            $sendEmailToMembers = $request->input('send_email_to_members', []);
            $sendSmsToMembers = $request->input('send_sms_to_members', []);

            foreach ($roles as $role) {
                if (! $role->isClaimed() && $role->is_subscribed) {
                    $shouldSendEmail = false;
                    $shouldSendSms = false;

                    if ($role->email) {
                        if ($role->isVenue()) {
                            $shouldSendEmail = ! empty($request->input('send_email_to_venue', false));
                        } elseif ($role->isTalent()) {
                            $shouldSendEmail = ! empty($sendEmailToMembers[$role->email]);
                        }
                    } elseif ($role->phone && SmsService::isConfigured()) {
                        if ($role->isVenue()) {
                            $shouldSendSms = ! empty($request->input('send_sms_to_venue', false));
                        } elseif ($role->isTalent()) {
                            $shouldSendSms = ! empty($sendSmsToMembers[$role->phone]);
                        }
                    }

                    if ($shouldSendEmail) {
                        // $role->language_code, not the request locale: this is the fourth
                        // argument SendQueuedEmail has always taken and this call has never
                        // passed, so an invitation rendered in whatever language the CURATOR
                        // happened to be using. The third stays null on purpose - a null roleId
                        // is what keeps this on the platform mailer instead of metering it
                        // against a schedule's own allowance and dropping it inside their SMTP
                        // failure window.
                        if ($role->isVenue()) {
                            SendQueuedEmail::dispatch(
                                new ClaimVenue($event),
                                $role->email,
                                null,
                                $role->language_code
                            );
                        } elseif ($role->isTalent()) {
                            // $role, explicitly: ClaimRole used to resolve its own recipient as
                            // $event->role(), the FIRST talent on the bill, so every act after the
                            // first was mailed about someone else and handed that someone's email
                            // address and unsubscribe link.
                            SendQueuedEmail::dispatch(
                                new ClaimRole($event, $role),
                                $role->email,
                                null,
                                $role->language_code
                            );
                        }
                    } elseif ($shouldSendSms) {
                        $token = Str::random(40);
                        Cache::put('sms_signup_'.$token, $role->phone, now()->addDays(30));
                        $url = route('sign_up', ['sms_token' => $token]);
                        $eventName = str_replace(["\r", "\n"], ' ', Str::limit($event->name, 60));
                        $message = __('messages.sms_claim_message', ['event' => $eventName, 'url' => $url]);
                        SendQueuedSms::dispatch($role->phone, $message);
                    }
                }
            }
        }
    }

    private function syncTickets($request, Event $event, $currentRole, bool $mayEditTickets, bool $ticketExtrasAllowed, bool $seatingAllowed): void
    {
        if (! $mayEditTickets) {
            // Not theirs to change: see $mayEditTickets at the top.
        } elseif ($event->tickets_enabled) {
            $ticketData = $request->input('tickets', []);
            $ticketIds = [];
            $hasPassTicket = false;
            // Fetched at most once per save, not once per ticket.
            $seatingPlanForBands = null;

            foreach ($ticketData as $data) {
                // Process custom_fields with name_en translation
                $ticketCustomFields = isset($data['custom_fields']) ? json_decode($data['custom_fields'], true) : null;

                if (! empty($ticketCustomFields)) {
                    foreach ($ticketCustomFields as $fieldKey => $fieldData) {
                        if (isset($fieldData['options'])) {
                            $ticketCustomFields[$fieldKey]['options'] = implode(',', array_map('trim', explode(',', $fieldData['options'])));
                        }
                    }
                }

                if (! empty($ticketCustomFields) && $currentRole && $currentRole->offersTranslation()) {
                    $existingTicket = ! empty($data['id']) ? Ticket::find($data['id']) : null;
                    $existingCustomFields = $existingTicket && $existingTicket->custom_fields ? $existingTicket->custom_fields : [];
                    $fieldsNeedingTranslation = [];

                    foreach ($ticketCustomFields as $fieldKey => $fieldData) {
                        if (empty($fieldData['name'])) {
                            continue;
                        }

                        if (empty($fieldData['name_en'])) {
                            $existingField = $existingCustomFields[$fieldKey] ?? null;
                            $existingName = $existingField['name'] ?? null;
                            $existingNameEn = $existingField['name_en'] ?? null;

                            if ($existingNameEn && $existingName === $fieldData['name']) {
                                $ticketCustomFields[$fieldKey]['name_en'] = $existingNameEn;
                            } else {
                                $fieldsNeedingTranslation[$fieldKey] = $fieldData['name'];
                            }
                        }
                    }

                    if (! empty($fieldsNeedingTranslation)) {
                        try {
                            $translations = GeminiUtils::translateCustomFieldNames(
                                array_values($fieldsNeedingTranslation),
                                $currentRole->language_code,
                                $currentRole->translation_language_code,
                                TranslationGlossary::relevant(TranslationGlossary::forRole($currentRole), array_values($fieldsNeedingTranslation))
                            );

                            foreach ($fieldsNeedingTranslation as $fieldKey => $fieldName) {
                                if (isset($translations[$fieldName])) {
                                    $ticketCustomFields[$fieldKey]['name_en'] = $translations[$fieldName];
                                }
                            }
                        } catch (\Exception $e) {
                            \Log::error('Failed to translate ticket custom field names: '.$e->getMessage());
                        }
                    }
                }

                // De-duplicate indices as a safety net
                if (! empty($ticketCustomFields)) {
                    $usedIndices = [];
                    foreach ($ticketCustomFields as $fieldKey => $fieldData) {
                        $index = $fieldData['index'] ?? null;
                        if ($index && ! in_array($index, $usedIndices)) {
                            $usedIndices[] = $index;
                        } elseif ($index) {
                            for ($i = 1; $i <= 10; $i++) {
                                if (! in_array($i, $usedIndices)) {
                                    $ticketCustomFields[$fieldKey]['index'] = $i;
                                    $usedIndices[] = $i;
                                    break;
                                }
                            }
                        }
                    }
                }

                $salesStartAt = ! empty($data['sales_start_at']) ? $data['sales_start_at'] : null;
                $salesEndAt = ! empty($data['sales_end_at']) ? $data['sales_end_at'] : null;

                $volumeDiscount = null;
                if (array_key_exists('volume_discount', $data)) {
                    $volumeDiscountRaw = null;
                    if (! empty($data['volume_discount'])) {
                        $volumeDiscountRaw = is_string($data['volume_discount'])
                            ? json_decode($data['volume_discount'], true)
                            : $data['volume_discount'];
                    }
                    $volumeDiscount = TicketVolumeDiscount::normalizeRule(is_array($volumeDiscountRaw) ? $volumeDiscountRaw : null);
                } elseif (! empty($data['id'])) {
                    $existingVolTicket = Ticket::find($data['id']);
                    if ($existingVolTicket && $existingVolTicket->event_id == $event->id) {
                        $volumeDiscount = $existingVolTicket->volume_discount;
                    }
                }

                // Pass / subscription configuration. A pass is a single redeemable
                // unit valid across one or more events; it is now allowed on any
                // event (not only recurring), so subscriptions can be sold on a
                // dedicated "Subscriptions" event.
                //
                // Passes are Pro (see $ticketExtrasAllowed). Scrubbed rather than rejected, so a
                // hand-posted flag on a free schedule saves as an ordinary ticket instead of failing
                // the whole event. An existing pass ticket keeps its stored flag: this only refuses
                // to turn one ON, so a lapsed Pro schedule does not have its sold passes rewritten.
                $isPass = (bool) ($data['is_pass'] ?? false);
                if ($isPass && ! $ticketExtrasAllowed) {
                    // Gate on the STORED value, not on whether an id was posted. The previous
                    // `empty($data['id'])` test only caught brand-new rows, and the edit form always
                    // posts an id for existing ones - so a free schedule could create an ordinary
                    // ticket and flip it into a pass on the very next save. An existing pass keeps
                    // its flag, so a lapsed Pro schedule's sold passes are never rewritten.
                    $existing = ! empty($data['id'])
                        ? Ticket::where('event_id', $event->id)->find($data['id'])
                        : null;
                    $isPass = (bool) $existing?->is_pass;
                }
                $hasPassTicket = $hasPassTicket || $isPass;

                $passUsageType = $isPass ? ($data['pass_usage_type'] ?? 'per_occurrence') : 'per_occurrence';
                $passScope = $isPass ? ($data['pass_scope'] ?? 'this_event') : 'this_event';

                // per_occurrence (legacy season pass) only applies to recurring
                // events and is always scoped to this event.
                if ($passUsageType === 'per_occurrence' && empty($event->days_of_week)) {
                    $passUsageType = 'total';
                }
                if ($passUsageType === 'per_occurrence') {
                    $passScope = 'this_event';
                }

                $passMaxUses = ($isPass && $passUsageType === 'total' && ! empty($data['pass_max_uses']))
                    ? max(1, (int) $data['pass_max_uses'])
                    : null;
                $passValidDays = ($isPass && ! empty($data['pass_valid_days']))
                    ? max(1, (int) $data['pass_valid_days'])
                    : null;
                $passScopeGroupId = ($isPass && $passScope === 'sub_schedule' && ! empty($data['pass_scope_group_id']))
                    ? UrlUtils::decodeId($data['pass_scope_group_id'])
                    : null;
                $passEventIds = null;
                if ($isPass && $passScope === 'specific_events' && ! empty($data['pass_event_ids'])) {
                    $rawIds = is_string($data['pass_event_ids'])
                        ? json_decode($data['pass_event_ids'], true)
                        : $data['pass_event_ids'];
                    if (is_array($rawIds)) {
                        $decodedIds = array_values(array_filter(array_map(
                            fn ($id) => UrlUtils::decodeId($id),
                            $rawIds
                        )));

                        // Tenant isolation: a pass may only cover events in its own
                        // schedule. Drop ids that don't belong to the current
                        // schedule (defends against forged/cross-tenant ids). With no
                        // schedule context, keep the decoded ids - Ticket::covers()
                        // still scopes coverage to the home schedule at redemption.
                        if (! empty($decodedIds) && $currentRole) {
                            $passEventIds = $currentRole->events()
                                ->whereIn('events.id', $decodedIds)
                                ->pluck('events.id')
                                ->map(fn ($id) => (int) $id)
                                ->values()
                                ->all();
                        } else {
                            $passEventIds = $decodedIds;
                        }
                    }
                }

                // Advance booking: holders reserve a seat for a specific occurrence
                // ahead of time (drawing from the shared pool), with an optional
                // per-occurrence cap protecting walk-up inventory.
                $passAllowBooking = $isPass && ! empty($data['pass_allow_booking']);
                $passSeatsPerOccurrence = ($passAllowBooking && ! empty($data['pass_seats_per_occurrence']))
                    ? max(1, (int) $data['pass_seats_per_occurrence'])
                    : null;

                // Cancellation deadline for advance bookings. Not empty(): 0 is a
                // valid cutoff ("credited until the event starts"), '' means none.
                // Gated on $isPass, NOT $passAllowBooking: toggling advance
                // booking off must not erase the configured policy (it stays
                // stored, inert, and still governs leftover bookings).
                $passCancelCutoffHours = ($isPass
                    && isset($data['pass_cancel_cutoff_hours'])
                    && $data['pass_cancel_cutoff_hours'] !== '')
                    ? max(0, (int) $data['pass_cancel_cutoff_hours'])
                    : null;
                $passLateCancelPolicy = in_array($data['pass_late_cancel_policy'] ?? null, ['forfeit', 'block'], true)
                    ? $data['pass_late_cancel_policy']
                    : 'forfeit';

                // People admitted per event (holder plus any guests), always at
                // least 1. Lets the holder bring guests without consuming extra
                // visits; the QR is scanned once per admitted person.
                $passAdmitsPerEvent = $isPass ? max(1, (int) ($data['pass_admits_per_event'] ?? 1)) : null;

                // A pass is one redeemable unit per sale, so cap it at 1 per order.
                $maxPerOrder = $isPass
                    ? 1
                    : (! empty($data['max_per_order']) ? (int) $data['max_per_order'] : null);

                $passAttributes = [
                    'is_pass' => $isPass,
                    'pass_usage_type' => $passUsageType,
                    'pass_max_uses' => $passMaxUses,
                    'pass_valid_days' => $passValidDays,
                    'pass_scope' => $passScope,
                    'pass_scope_group_id' => $passScopeGroupId,
                    'pass_event_ids' => $passEventIds,
                    'pass_allow_booking' => $passAllowBooking,
                    'pass_seats_per_occurrence' => $passSeatsPerOccurrence,
                    'pass_cancel_cutoff_hours' => $passCancelCutoffHours,
                    'pass_late_cancel_policy' => $passLateCancelPolicy,
                    'pass_admits_per_event' => $passAdmitsPerEvent,
                ];

                // A blank price field posts '' (ConvertEmptyStringsToNull normally turns that
                // into null, but the decimal column must never see '' if that ever changes).
                $ticketPrice = ($data['price'] ?? '') === '' ? null : $data['price'];

                // Allocated seating: a ticket may name the band it sells. Only meaningful while a
                // plan is attached and the schedule is Enterprise, and never on a pass - a pass
                // draws on its own pool.
                //
                // The QUANTITY is derived from the plan rather than taken from the form, because
                // the two would otherwise drift: the organizer sets the price, the plan decides how
                // many seats exist. The field is rendered read-only for a banded ticket for the
                // same reason.
                // Preserve what is already stored unless the form actually posted a band. Two ways
                // this used to wipe live seating: a schedule whose Enterprise lapsed (the band
                // select stops rendering, so nothing is posted) and a plan that was soft-deleted.
                // Either way the next unrelated save nulled every band while the event kept its
                // plan and its sold seats - the same reason seating_plan_id is preserved above.
                $existingTicket = ! empty($data['id'])
                    ? Ticket::where('event_id', $event->id)->find($data['id'])
                    : null;

                $seatingBand = $existingTicket?->seating_band;
                $ticketQuantity = $data['quantity'] ?? null;
                $rawBand = $data['seating_band'] ?? null;

                if (! array_key_exists('seating_band', $data)) {
                    // Not posted at all: leave the stored value alone.
                } elseif (! $seatingAllowed || ! $event->seating_plan_id || $isPass) {
                    // Posted but not permitted: also leave it alone rather than clearing it.
                } elseif (! is_scalar($rawBand) || trim((string) $rawBand) === '') {
                    // Explicitly cleared by the organizer.
                    $seatingBand = null;
                }

                if ($seatingAllowed && $event->seating_plan_id && ! $isPass && is_scalar($rawBand)) {
                    $band = mb_substr(trim((string) $rawBand), 0, 100);

                    if ($band !== '') {
                        $seatingBand = $band;
                        // fall through to derive the quantity from the plan
                        $seatingPlanForBands ??= SeatingPlan::where('is_deleted', false)
                            ->find($event->seating_plan_id);

                        if ($seatingPlanForBands) {
                            // Seated bands count seats; a standing band counts its capacity. Zero
                            // for either means the band no longer exists in the plan, so the posted
                            // quantity is left alone rather than silently zeroing a live ticket.
                            $derived = $seatingPlanForBands->seatCountForBand($band)
                                ?: $seatingPlanForBands->standingCapacityForBand($band);

                            if ($derived > 0) {
                                $ticketQuantity = $derived;
                            }
                        }
                    }
                }

                if (! empty($data['id'])) {
                    $ticket = Ticket::find($data['id']);
                    // Guard before dereferencing: a bogus id used to 500 mid-save, after the event
                    // row had already been written.
                    if ($ticket && $ticket->event_id == $event->id) {
                        $ticketIds[] = $ticket->id;
                        $ticket->update(array_merge([
                            'type' => $data['type'] ?? null,
                            'quantity' => $ticketQuantity,
                            'seating_band' => $seatingBand,
                            'max_per_order' => $maxPerOrder,
                            'price' => $ticketPrice,
                            'description' => $data['description'] ?? null,
                            'sales_start_at' => $salesStartAt,
                            'sales_end_at' => $salesEndAt,
                            'custom_fields' => $ticketCustomFields,
                            'volume_discount' => $volumeDiscount,
                        ], $passAttributes));
                    }
                } else {
                    $ticket = Ticket::create(array_merge([
                        'event_id' => $event->id,
                        'type' => $data['type'] ?? null,
                        'quantity' => $ticketQuantity,
                        'seating_band' => $seatingBand,
                        'max_per_order' => $maxPerOrder,
                        'price' => $ticketPrice,
                        'description' => $data['description'] ?? null,
                        'sales_start_at' => $salesStartAt,
                        'sales_end_at' => $salesEndAt,
                        'custom_fields' => $ticketCustomFields,
                        'volume_discount' => $volumeDiscount,
                    ], $passAttributes));
                    $ticketIds[] = $ticket->id;
                }
            }

            $event->tickets()
                ->whereNotIn('id', $ticketIds)
                ->update(['is_deleted' => true]);

            // Re-point every already-snapshotted date at the new mapping. Without this a recurring
            // event's existing maps keep the ticket ids they were copied under, so renaming a band,
            // adding a ticket or deleting one would leave older dates selling at the old price -
            // or at no price at all. Cheap: one UPDATE per band, not per section.
            if ($event->seating_plan_id) {
                app(SeatingMapService::class)->applyBandMapping($event->fresh());
            }

            // Subscriptions are single redeemable units; per-person individual
            // ticketing doesn't apply, so disable it when a pass is present.
            if ($hasPassTicket && $event->individual_tickets) {
                $event->individual_tickets = false;
                $event->save();
            }
        } else {
            $event->tickets()->update(['is_deleted' => true]);
        }
    }

    private function syncAddons($request, Event $event, bool $mayEditTickets, bool $ticketExtrasAllowed): void
    {
        // Save add-ons (Pro; see $ticketExtrasAllowed)
        if (! $mayEditTickets) {
            // Not theirs to change: see $mayEditTickets at the top.
        } elseif ($event->tickets_enabled && $ticketExtrasAllowed) {
            $addonData = $request->input('addons', []);
            $addonImageData = $request->input('addon_image_data', []);
            $addonIds = [];

            foreach ($addonData as $index => $data) {
                if (empty($data['type'])) {
                    continue;
                }

                if (! empty($data['id'])) {
                    $addon = Ticket::find($data['id']);
                    if ($addon && $addon->event_id == $event->id && $addon->is_addon) {
                        $addon->update([
                            'type' => $data['type'] ?? null,
                            'quantity' => $data['quantity'] ?? null,
                            'max_per_order' => ! empty($data['max_per_order']) ? (int) $data['max_per_order'] : null,
                            'price' => $data['price'] ?? null,
                            'description' => $data['description'] ?? null,
                            'url' => $data['url'] ?? null,
                        ]);
                        $addonIds[] = $addon->id;
                    }
                } else {
                    $addon = Ticket::create([
                        'event_id' => $event->id,
                        'type' => $data['type'] ?? null,
                        'quantity' => $data['quantity'] ?? null,
                        'max_per_order' => ! empty($data['max_per_order']) ? (int) $data['max_per_order'] : null,
                        'price' => $data['price'] ?? null,
                        'description' => $data['description'] ?? null,
                        'url' => $data['url'] ?? null,
                        'is_addon' => true,
                    ]);
                    $addonIds[] = $addon->id;
                }

                // Handle addon image removal
                if (! empty($data['remove_image'])) {
                    $rawImageUrl = $addon->getAttributes()['image_url'] ?? null;
                    if ($rawImageUrl) {
                        $path = $rawImageUrl;
                        if (config('filesystems.default') == 'local') {
                            $path = 'public/'.$path;
                        }
                        Storage::delete($path);
                    }
                    $addon->update(['image_url' => null]);
                }

                // Handle addon image from base64 data URL
                if (isset($addonImageData[$index]) && str_starts_with($addonImageData[$index], 'data:image/')) {
                    $dataUrl = $addonImageData[$index];
                    $commaPos = strpos($dataUrl, ',');

                    if ($commaPos !== false) {
                        $header = substr($dataUrl, 0, $commaPos);
                        $base64Data = substr($dataUrl, $commaPos + 1);

                        if (preg_match('/^data:image\/(jpe?g|png|gif|webp);base64$/', $header, $matches)) {
                            $extension = ($matches[1] === 'jpeg' || $matches[1] === 'jpg') ? 'jpg' : $matches[1];
                            $content = base64_decode($base64Data, true);

                            if ($content !== false) {
                                $imageInfo = @getimagesizefromstring($content);
                                if ($imageInfo !== false) {
                                    $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                                    if (in_array($imageInfo['mime'], $allowedMimeTypes)) {
                                        // Delete old image if exists
                                        $rawImageUrl = $addon->getAttributes()['image_url'] ?? null;
                                        if ($rawImageUrl) {
                                            $path = $rawImageUrl;
                                            if (config('filesystems.default') == 'local') {
                                                $path = 'public/'.$path;
                                            }
                                            Storage::delete($path);
                                        }

                                        $filename = strtolower('addon_'.Str::random(32).'.'.$extension);
                                        Storage::put(
                                            config('filesystems.default') == 'local' ? 'public/'.$filename : $filename,
                                            $content
                                        );
                                        $addon->update(['image_url' => $filename]);
                                    }
                                }
                            }
                        }
                    }
                }
            }

            // Clean up images for addons being soft-deleted
            $addonsToDelete = $event->addons()
                ->whereNotIn('id', $addonIds)
                ->whereNotNull('image_url')
                ->get();
            foreach ($addonsToDelete as $addonToDelete) {
                $rawImageUrl = $addonToDelete->getAttributes()['image_url'] ?? null;
                if ($rawImageUrl) {
                    $path = $rawImageUrl;
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }
            }

            $event->addons()
                ->whereNotIn('id', $addonIds)
                ->update(['is_deleted' => true]);
        } elseif ($ticketExtrasAllowed) {
            // Only wipe add-ons when the schedule is actually allowed to manage them. Without the
            // $ticketExtrasAllowed guard, a free schedule saving any event would fall in here and
            // silently destroy the add-ons a previously-Pro schedule still owns. Dormant is correct;
            // deleted is not, and they come back on upgrade.

            // Clean up images for all addons before soft-deleting
            $addonsWithImages = $event->addons()
                ->whereNotNull('image_url')
                ->get();
            foreach ($addonsWithImages as $addonToDelete) {
                $rawImageUrl = $addonToDelete->getAttributes()['image_url'] ?? null;
                if ($rawImageUrl) {
                    $path = $rawImageUrl;
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }
            }

            $event->addons()->update(['is_deleted' => true]);
        }
    }

    private function syncPromoCodes($request, Event $event, bool $mayEditTickets, bool $ticketExtrasAllowed): void
    {
        // Save promo codes (Pro; see $ticketExtrasAllowed)
        if (! $mayEditTickets) {
            // Not theirs to change: see $mayEditTickets at the top.
        } elseif ($event->tickets_enabled && $ticketExtrasAllowed) {
            $promoData = $request->input('promo_codes', []);
            $promoIds = [];

            foreach ($promoData as $data) {
                if (empty($data['code'])) {
                    continue;
                }

                $ticketIds = null;
                if (! empty($data['ticket_ids'])) {
                    $decoded = is_string($data['ticket_ids']) ? json_decode($data['ticket_ids'], true) : $data['ticket_ids'];
                    $ticketIds = ! empty($decoded) ? $decoded : null;
                }

                $promoFields = [
                    'event_id' => $event->id,
                    'code' => strtoupper(trim($data['code'])),
                    'type' => $data['type'] ?? 'percentage',
                    'value' => $data['value'] ?? 0,
                    'max_uses' => ! empty($data['max_uses']) ? $data['max_uses'] : null,
                    'expires_at' => ! empty($data['expires_at']) ? $data['expires_at'] : null,
                    'is_active' => ! empty($data['is_active']),
                    'ticket_ids' => $ticketIds,
                ];

                if (! empty($data['id'])) {
                    $promoCode = PromoCode::find($data['id']);
                    if ($promoCode && $promoCode->event_id == $event->id) {
                        $promoCode->update($promoFields);
                        $promoIds[] = $promoCode->id;
                    }
                } else {
                    $promoCode = PromoCode::create($promoFields);
                    $promoIds[] = $promoCode->id;
                }
            }

            PromoCode::where('event_id', $event->id)
                ->whereNotIn('id', $promoIds)
                ->delete();

            // Clear cached IN subscription so it gets recreated with updated promo code
            if ($event->invoiceninja_subscription_id) {
                $event->invoiceninja_subscription_id = null;
                $event->invoiceninja_subscription_url = null;
                $event->save();
            }
        }
    }

    private function syncParts($request, Event $event): void
    {
        // Save event parts
        $partsData = $request->input('event_parts', []);
        $partIds = [];
        foreach ($partsData as $index => $partData) {
            if (empty($partData['name'])) {
                continue;
            }
            if (! empty($partData['id'])) {
                $part = EventPart::find($partData['id']);
                if ($part && $part->event_id == $event->id) {
                    $partFields = ['name' => $partData['name'], 'sort_order' => $index];
                    // Only what was sent. Read with "?? null", a field the form did not post was
                    // deleted - and the form left a part's times off the page whenever "Show times"
                    // was unticked, so hiding a column deleted its contents. A field sent empty is
                    // still cleared. AgendaSettingsTest.
                    foreach (['description', 'start_time', 'end_time'] as $optional) {
                        if (array_key_exists($optional, $partData)) {
                            $partFields[$optional] = $partData[$optional];
                        }
                    }
                    $part->update($partFields);
                    $partIds[] = $part->id;
                }
            } else {
                $part = EventPart::create([
                    'event_id' => $event->id,
                    'name' => $partData['name'],
                    'description' => $partData['description'] ?? null,
                    'start_time' => $partData['start_time'] ?? null,
                    'end_time' => $partData['end_time'] ?? null,
                    'sort_order' => $index,
                ]);
                $partIds[] = $part->id;
            }
        }
        // Delete removed parts
        $event->parts()->whereNotIn('id', $partIds)->delete();
    }

    private function afterSave($request, Event $event, $currentRole, $user, bool $wasDraftBeforeSave, bool $wasJustUnpublished, ?array $notifyOld, bool $notifyRequested): void
    {
        $event->load(['tickets', 'addons', 'roles']);

        // A draft a calendar sync was holding, published on the form: the owner's decision, which
        // the sync honours for the text it was made on (CalendarArrival).
        if ($wasDraftBeforeSave && ! $event->is_draft) {
            CalendarArrival::decide($event, auth()->id(), CalendarArrival::DECISION_PUBLISHED);
        }

        // An event the operator's page lists is read again when its text is saved, so taking the
        // passcode out here takes it off that list (CalendarExposureWatch). Only one already
        // listed: the sweep finds the rest.
        if (CalendarExposureWatch::tablesReady() && CalendarExposure::where('event_id', $event->id)->exists()) {
            CalendarExposureWatch::record($event);
        }

        // Skip external sync and webhooks for draft events
        if (! $event->is_draft) {
            $isNewOrJustPublished = $event->wasRecentlyCreated || $wasDraftBeforeSave;

            $this->announceSave($event, $currentRole, $isNewOrJustPublished);
        } elseif ($wasJustUnpublished) {
            // Remove from external calendars when un-publishing
            if ($currentRole && $currentRole->syncsToGoogle()) {
                $event->syncToGoogleCalendar('delete');
            } elseif ($currentRole) {
                // Delete from member calendars even when owner sync is not enabled
                foreach ($currentRole->getMembersWithCalendarSync() as $member) {
                    if ($member->google_token) {
                        SyncEventToGoogleCalendar::dispatchSync(
                            $event, $currentRole, 'delete', $member, $member->pivot->google_calendar_id
                        );
                    }
                }
            }
            if ($currentRole && $currentRole->syncsToMicrosoft()) {
                $event->syncToMicrosoftCalendar('delete');
            }
            if ($currentRole && $currentRole->syncsToCalDAV()) {
                $event->syncToCalDAV('delete');
            }
        }

        // Audit log: single chokepoint for every create/update path (web, API,
        // imports, webhooks). wasRecentlyCreated distinguishes insert from update.
        AuditService::log(
            $event->wasRecentlyCreated ? AuditService::EVENT_CREATE : AuditService::EVENT_UPDATE,
            $user?->id,
            'Event',
            $event->id,
            null,
            null,
            $event->name,
        );

        // Notify registered attendees of a material change (issue #94). $event is reloaded above, so
        // $event->venue reflects the NEW venue. Date changes only fire for non-recurring events; venue /
        // online-link changes fire for all (recurring scoped to upcoming occurrences in the notifier).
        if ($notifyOld && ! $event->is_draft && ! $wasDraftBeforeSave) {
            $changes = self::detectMaterialChanges($notifyOld, [
                'starts_at' => $event->starts_at,
                'duration' => $event->duration,
                'days_of_week' => $event->days_of_week,
                'event_url' => $event->event_url,
                'venue_id' => $event->venue?->id,
                'venue_name' => $event->venue?->getDisplayName(),
            ]);

            if (! empty($changes)) {
                // Bump the iCal sequence so subscribed calendars pick up the change.
                $event->forceFill(['ical_sequence' => (int) $event->ical_sequence + 1])->saveQuietly();

                $isPast = ! $event->days_of_week
                    && $event->starts_at
                    && Carbon::createFromFormat('Y-m-d H:i:s', $event->starts_at, 'UTC')->isPast();

                // hasAnyoneToTell(), not hasRecipients(): the latter counts SALES only, so an
                // event with an interest list and no sales never dispatched at all and the
                // interest half of notifyChange() was unreachable - while event_interest_help
                // promised a note "if the date or venue changes and the organizer sends one".
                if ($notifyRequested && ! $isPast && EventChangeNotifier::hasAnyoneToTell($event)) {
                    $note = $request->input('notify_message');
                    NotifyEventChange::dispatch($event->id, $changes, $note ? Str::limit($note, 280, '') : null);
                    // notifiableCount(), not recipientCount(): the latter counts buyers who
                    // EXIST, and this number is used to tell the organizer who was told. A
                    // schedule on the platform mailer cannot write to its buyers at all, and an
                    // event with an interest list and no sales was reporting 0 - so the app showed
                    // "saved without notifying" while the mail went out.
                    $this->lastNotifiedCount = EventChangeNotifier::notifiableCount($event);
                    // The GATED count, matching what notifyInterested() will actually send. The raw
                    // interestedCount() would report people the 50-recipient ceiling refuses.
                    $this->lastNotifiedInterestCount = EventChangeNotifier::interestedNotifiableCount($event);
                }
            }
        }

        // The schedules are settled now: a correction written for another language than the one
        // the event is now translated into (it moved venue) is given back to app:translate.
        $event->dropCorrectionsInAnotherLanguage();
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

    /**
     * Relink this event onto the curators that pull from its schedules, and preserve any
     * removal the curator made by hand.
     *
     * This is the one hook CuratorSourceService needs. Everything else it covers on its own
     * from app:sync-curator-sources; here it also repairs the rows roles()->sync() just
     * detached, which is why it has to run after that and after the accept loop.
     *
     * @param  Collection  $autoSourcedBefore  role_id => is_accepted, as of before sync()
     */
    /**
     * Put back the pivot columns a detach-and-relink cycle would otherwise have reset.
     *
     * CuratorSourceService::linkMissing() rebuilds a dropped auto-sourced row from
     * (event_id, role_id, is_accepted, is_auto_sourced, group_id) only, so a row that was
     * detached by sync() and re-added comes back stripped of everything else on the pivot.
     * Only rows that came back are touched, and only columns that are now empty, so a value the
     * relink DID carry (group_id, taken from the source's configured sub-schedule) still wins.
     *
     * @param  Collection  $pivotBefore  keyed by role_id
     */
    protected function restoreAutoSourcedPivots(Event $event, $pivotBefore): void
    {
        if ($pivotBefore->isEmpty()) {
            return;
        }

        $columns = [
            // group_id first, because it is the one a user actually chose. linkMissing() rebuilds
            // the row with rs.group_id - the SOURCE's configured sub-schedule, usually null - so
            // without this the curator's per-event filing silently reverts on any save that does
            // not carry curators[]. The null-check below is what keeps a genuinely configured
            // rs.group_id winning over a stale snapshot.
            'group_id',
            'name_translated',
            'description_translated',
            'description_html_translated',
            'short_description_translated',
            'google_event_id',
            'caldav_event_uid',
            'caldav_event_etag',
        ];

        $rows = DB::table('event_role')
            ->where('event_id', $event->id)
            ->whereIn('role_id', $pivotBefore->keys()->all())
            // Only the auto-sourced rows. A row that came back HAND-CURATED (ticked in the
            // schedules tab, so sync() re-attached it with is_auto_sourced = 0) is a different
            // row conceptually, and grafting the old auto-sourced values onto it is not what
            // this method is for.
            ->where('is_auto_sourced', true)
            ->get();

        foreach ($rows as $row) {
            $before = $pivotBefore->get($row->role_id);

            if (! $before) {
                continue;
            }

            $restore = [];

            foreach ($columns as $column) {
                if (property_exists($before, $column) && $before->{$column} !== null && $row->{$column} === null) {
                    $restore[$column] = $before->{$column};
                }
            }

            if ($restore) {
                DB::table('event_role')->where('id', $row->id)->update($restore);
            }
        }
    }

    /** A sub-schedule may only be used by the schedule that owns it. */
    protected function groupBelongsToRole($groupId, int $roleId): bool
    {
        return $groupId && Group::where('id', $groupId)->where('role_id', $roleId)->exists();
    }

    protected function syncCuratorSources(Event $event, $request, ?Role $currentRole, array $userVisibleIds, array $tickedCurators, $autoSourcedBefore): void
    {
        app(CuratorSourceService::class)->syncEvent($event);

        $tombstoned = [];

        // A removal made on an earlier request. Restore it however this one arrived: without
        // this a plain API update - which sends no curators[] at all - detaches the curator,
        // syncEvent() relinks it accepted, and a removal from days ago quietly reverses.
        //
        // Unless the user has just ticked that curator back on, which is the only way to undo a
        // removal. Read from the submitted tab, so a request that never rendered it (the API,
        // importers, calendar sync) cannot clear a removal by omission.
        $reTicked = $request->boolean('curators_submitted') ? $tickedCurators : [];

        foreach ($autoSourcedBefore as $roleId => $wasAccepted) {
            if ($wasAccepted !== null && ! $wasAccepted && ! in_array((int) $roleId, $reTicked)) {
                $tombstoned[] = (int) $roleId;
            }
        }

        // A removal made on this request. The schedules tab is only authoritative when it was
        // actually rendered, so without the marker (the API, importers, calendar sync) an absent
        // curators[] means "not managed here" rather than "unticked". Read the relinked rows back
        // rather than the pre-save snapshot, so a hand-curated row the source has now adopted is
        // caught too.
        if ($request->boolean('curators_submitted')) {
            // The schedule being edited is deliberately left out of that tab
            // (event/edit.blade.php filters it from $schedules), so it is absent from
            // curators[] on every save and must never be read as an untick - otherwise
            // saving a sourced event from the curator's own form drops it off that
            // curator. Same guard the detach loop above uses.
            $unticked = array_values(array_diff(
                $userVisibleIds,
                $tickedCurators,
                array_filter([$currentRole?->id])
            ));

            if ($unticked) {
                $tombstoned = array_merge($tombstoned, DB::table('event_role')
                    ->where('event_id', $event->id)
                    ->whereIn('role_id', $unticked)
                    ->where('is_auto_sourced', true)
                    ->pluck('role_id')
                    ->map(fn ($id) => (int) $id)
                    ->all());
            }
        }

        $tombstoned = array_unique($tombstoned);

        if (! $tombstoned) {
            return;
        }

        DB::table('event_role')
            ->where('event_id', $event->id)
            ->whereIn('role_id', $tombstoned)
            ->where('is_auto_sourced', true)
            ->update(['is_accepted' => false]);
    }

    /**
     * Give a generated slug a "-2"/"-3" suffix when a sibling schedule already serves that address.
     *
     * events.slug carries no unique constraint and SlugPatternUtils::generateSlug() applies no
     * uniqueness of its own, so a pattern like {venue}-{day_pad}-{month} collides twice over: two
     * shows at one venue on one night, and the same calendar date next year. getEvent()'s bare-slug
     * lookup answers a collision with ONE row, so the other row is unreachable at that address and
     * banks no page views at all - it is simply absent from /analytics, which is what "this event
     * is missing from statistics" turned out to mean.
     *
     * Scope: the read this defends is scoped by an accepted event_role pivot, but the pivot is not
     * written until roles()->sync() much further down, so it cannot be consulted here. The schedules
     * knowable at generation time - the acting schedule, the venue, the creator, and (for an
     * existing event) whatever it is already attached to - are a superset of the reported case and a
     * subset of the true read scope. A collision across two schedules that share neither is not
     * caught; CheckData's duplicate-event-slugs arm is what finds those.
     *
     * Only ever renumbers a slug that is being generated, so no existing address moves on deploy.
     */
    private function uniqueSlugFor(Event $event, string $slug, ?Role $currentRole, ?Role $venue): string
    {
        if ($slug === '' || $slug === $event->getOriginal('slug')) {
            // Idempotent: a save that regenerates the same slug must not turn "x" into "x-2", and
            // the next one into "x-2-3".
            return $slug;
        }

        $roleIds = array_values(array_unique(array_filter([
            $currentRole?->id,
            $venue?->id,
            $event->creator_role_id,
            ...($event->exists ? $event->roles()->pluck('roles.id')->all() : []),
        ])));

        if (! $roleIds) {
            return $slug;
        }

        $taken = Event::query()
            ->when($event->exists, fn ($q) => $q->where('id', '!=', $event->id))
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug)->orWhere('slug', 'like', $slug.'-%');
            })
            ->where(function ($q) use ($roleIds) {
                $q->whereIn('creator_role_id', $roleIds)
                    ->orWhereHas('roles', fn ($r) => $r->whereIn('roles.id', $roleIds));
            })
            ->pluck('slug')
            ->flip();

        if (! $taken->has($slug)) {
            return $slug;
        }

        // Same "-2"/"-3" shape RoleController::updateAllSlugs() produces, so the two paths cannot
        // hand out differently-shaped addresses for the same collision.
        for ($suffix = 2; $suffix <= 50; $suffix++) {
            if (! $taken->has($candidate = $slug.'-'.$suffix)) {
                return $candidate;
            }
        }

        return $slug.'-'.Str::lower(Str::random(6));
    }

    /**
     * How many recurring series upcomingForGuest() considers. Each costs a nextOccurrenceFrom()
     * scan, so this bounds the CPU a schedule page can spend on them.
     */
    public const UPCOMING_SERIES_LIMIT = 30;

    /**
     * The event a schedule page's month leads with (#gp-next-event), from upcomingForGuest()'s
     * rows: the next one that has not begun, inside $category when one is named.
     *
     * The first row is not always that. A series is dated by its next occurrence from TODAY,
     * and today's still counts once it has started (the list shows the day), so the first row
     * can be this morning's class, hours over, ahead of tonight's show. Such a series is asked
     * for the occurrence after it and takes its place by that. A one-off that has begun and is
     * still on (a festival in its second day) leads only when nothing else is to come.
     *
     * The rows are in order, so the walk ends at the first one that has not begun: nothing
     * after it can be sooner, except a series met on the way.
     *
     * @param  Collection<int, array{event: Event, date: string}>  $upcoming
     * @return array{event: Event, date: string}|null
     */
    public function leadOf(Collection $upcoming, string $category = ''): ?array
    {
        $rows = $upcoming
            ->filter(fn (array $row) => $category === '' || (string) $row['event']->category_id === $category)
            ->take(40)
            ->values();

        $ahead = [];
        foreach ($rows as $row) {
            $event = $row['event'];
            $zone = $event->scheduleTimezone();
            $starts = $event->getStartDateTime($row['date'], true, $zone);
            $begun = $starts->lte(Carbon::now($zone));

            if ($begun && $event->days_of_week) {
                $next = $this->occurrenceAfterToday($event);
                if ($next) {
                    $ahead[] = ['event' => $event, 'date' => $next, 'at' => $event->getStartDateTime($next, true, $zone)->getTimestamp()];
                }

                continue;
            }

            if (! $begun) {
                $ahead[] = ['event' => $event, 'date' => $row['date'], 'at' => $starts->getTimestamp()];

                break;
            }
        }

        usort($ahead, fn (array $a, array $b) => $a['at'] <=> $b['at']);
        $lead = $ahead[0] ?? $rows->first();

        return $lead ? ['event' => $lead['event'], 'date' => $lead['date']] : null;
    }

    /**
     * The next few events the month leads with (#gp-next-event): leadOf()'s first, then the ones
     * after it, each event once (a weekly class is not three of the three) and at most one for
     * each venue and performer, soonest first. The
     * same rules as leadOf(): a series whose occurrence today has begun is counted by its next
     * one, and a one-off that has begun only when nothing else is to come.
     *
     * @param  Collection<int, array{event: Event, date: string}>  $upcoming
     * @return array<int, array{event: Event, date: string}>
     */
    public function leadRowsOf(Collection $upcoming, string $category = '', int $count = 3, ?int $ownRoleId = null): array
    {
        $first = $this->leadOf($upcoming, $category);
        if (! $first) {
            return [];
        }

        // At most one event for each venue and each performer, so three nights at one bar are
        // not the three cards; the schedule's own page is no venue or act of the three (on a
        // venue's page every event is there). From the roles the list already loaded.
        $keysOf = fn (Event $event) => $event->relationLoaded('roles')
            ? $event->roles->filter(fn ($role) => in_array($role->type, ['venue', 'talent'], true) && $role->id !== $ownRoleId)->pluck('id')->all()
            : [];
        $used = array_fill_keys($keysOf($first['event']), true);

        $picked = [$first];
        $seen = [$first['event']->id => true];
        $rows = $upcoming
            ->filter(fn (array $row) => $category === '' || (string) $row['event']->category_id === $category)
            ->take(40);

        $ahead = [];
        foreach ($rows as $row) {
            $event = $row['event'];
            if (isset($seen[$event->id])) {
                continue;
            }
            $zone = $event->scheduleTimezone();
            $starts = $event->getStartDateTime($row['date'], true, $zone);
            if ($starts->lte(Carbon::now($zone))) {
                if (! $event->days_of_week || ! ($next = $this->occurrenceAfterToday($event))) {
                    continue;
                }
                $row = ['event' => $event, 'date' => $next];
                $starts = $event->getStartDateTime($next, true, $zone);
            }
            $seen[$event->id] = true;
            $ahead[] = ['event' => $event, 'date' => $row['date'], 'at' => $starts->getTimestamp()];
        }

        usort($ahead, fn (array $a, array $b) => $a['at'] <=> $b['at']);
        foreach ($ahead as $row) {
            if (count($picked) >= $count) {
                break;
            }
            $keys = array_fill_keys($keysOf($row['event']), true);
            if (array_intersect_key($keys, $used)) {
                continue;
            }
            $used += $keys;
            $picked[] = ['event' => $row['event'], 'date' => $row['date']];
        }

        return $picked;
    }

    /**
     * A series' first occurrence after today's, once today's has begun: what leadOf() asks.
     *
     * Remembered, for the reason upcomingSeriesDates() below remembers its own answer: an
     * 'after_events' series counts every occurrence since it started to say whether a day is
     * one of its days, and this runs on every view of a schedule page, once for each series
     * that has already begun today (a studio with thirty daily classes, by the evening). The
     * answer cannot change before midnight where the event is, so the day is in the key, with
     * updated_at so an edit is seen at once.
     */
    private function occurrenceAfterToday(Event $event): ?string
    {
        $today = Carbon::now($event->scheduleTimezone())->format('Y-m-d');
        $key = 'guest_lead_next:'.$event->id.':'.$today.':'.$event->updated_at?->getTimestamp();

        // '' and not null for "none": a null is not kept, and would be asked for again.
        return Cache::remember($key, self::UPCOMING_CACHE_SECONDS, fn () => $event->occurrencesAfter(null, 1)[0] ?? '') ?: null;
    }

    /**
     * The public events coming up on a schedule's guest page, soonest first, each with the date
     * it next happens on: [['event' => Event, 'date' => 'Y-m-d'], ...].
     *
     * Its head reads this (the "Upcoming Events" title and the "Upcoming: ..." line of the meta
     * description), so it answers the same for every visitor: public events only - no drafts, no
     * cancelled or unlisted events - accepted on this schedule (and on $group's sub-schedule when
     * one is selected), whoever is looking.
     *
     * One-off events come from one bounded query, dated by their schedule-local start
     * (saleEventDateFromStartsAt()). A recurring series is dated by its NEXT occurrence, which SQL
     * cannot compute, so at most UPCOMING_SERIES_LIMIT series are loaded and each is asked
     * nextOccurrenceFrom() within 60 days; one with no occurrence in that window is left out. Series
     * that can no longer be running (Event::constrainSitemapWindow(): an end date or an
     * after_events count already behind them, or no weekday at all) are dropped in SQL first, so
     * they cannot use up that budget - nextOccurrenceFrom() is the authority either way.
     *
     * The occurrence dates are cached per schedule and sub-schedule for UPCOMING_CACHE_SECONDS,
     * because an 'after_events' series answers matchesDate() by counting every occurrence since it
     * started (countOccurrences()), which a long-running series makes slow. The events themselves
     * are always read fresh, so a series that has since been cancelled, unlisted or deleted is
     * still left out.
     *
     * Dates are in each event's schedule timezone (Event::scheduleTimezone()), like every other
     * occurrence date.
     *
     * $seriesHorizonDays is how far ahead a series' next occurrence may be. The page keeps to 60: a
     * newsletter asks for a year, because it announces a weekly night months before its first date
     * as readily as it does a one-off, which has no horizon here at all.
     *
     * $narrow is applied to both queries, for a caller that wants fewer events or more relations
     * (the Events graphic asks for flyered events only, with their tickets and venue). It may only
     * narrow: the visibility rules above are the list's, whoever asks.
     *
     * @return Collection<int, array{event: Event, date: string}>
     */
    /**
     * @param  ?Carbon  $oneOffFrom  the instant a one-off must still be on at (now when null). A
     *                               newsletter's date range reads its events as of the moment its send
     *                               was claimed, which a batch sent an hour later is not.
     * @param  ?\Closure  $narrowOneOff  narrows the ONE-OFF query only. $narrow reaches the series
     *                                   query too, where a bound on starts_at (a series' FIRST date)
     *                                   would drop every series that began before it.
     */
    public function upcomingForGuest(Role $role, ?Group $group = null, int $limit = 50, int $seriesHorizonDays = 60, ?\Closure $narrow = null, ?Carbon $oneOffFrom = null, ?\Closure $narrowOneOff = null): Collection
    {
        $base = fn () => Event::query()
            ->where('events.is_draft', false)
            ->where('events.is_cancelled', false)
            ->where('events.is_private', false)
            // A password gate hides the event's details on the calendar; this list feeds the
            // schedule's JSON-LD (venue address, flyer), its meta description and the noscript
            // list, so a gated event must not appear here at all. is_private normally travels with
            // a password, but rows that predate that rule do not. The scope, not an `= ''` test:
            // the column pads with spaces, so that also let a password of only spaces through.
            ->notPasswordProtected()
            ->whereIn('events.id', fn ($pivot) => $pivot->select('event_id')
                ->from('event_role')
                ->where('role_id', $role->id)
                ->where('is_accepted', true)
                ->when($group, fn ($q) => $q->where('group_id', $group->id)))
            ->with(['roles', 'creatorRole'])
            ->withCount('polls')
            ->when($narrow, fn ($query) => $narrow($query));

        $oneOff = $base()
            ->whereNull('events.days_of_week')
            ->upcomingOrOngoing(($oneOffFrom ?? Carbon::now('UTC'))->copy()->setTimezone('UTC'))
            ->when($narrowOneOff, fn ($query) => $narrowOneOff($query))
            ->orderBy('events.starts_at')
            ->limit($limit)
            ->get()
            ->map(fn (Event $event) => ['event' => $event, 'date' => $event->saleEventDateFromStartsAt()])
            ->filter(fn (array $row) => $row['date'] !== null);

        // Only series that can still be running reach the budget below. Filtering just the ended
        // 'on_date' ones let long-finished 'after_events' series and '0000000' rows fill all
        // UPCOMING_SERIES_LIMIT slots by age, so a newer series that IS running never got looked at.
        // The sitemap's window answers "still running" in SQL for every end type, with a grace
        // period that only lets a just-ended series through to nextOccurrenceFrom(), which then
        // drops it.
        //
        // A failure here costs the series, not the page, as it does in the sitemap: this runs on
        // every visit to the schedule page, and the window's SQL has overflowed before (a count of
        // 9223372036854775807 raised ERROR 1690 and 500'd the page for every visitor).
        try {
            $series = $base()
                ->whereNotNull('events.days_of_week')
                ->where(fn ($q) => Event::constrainSitemapWindow($q, Carbon::now('UTC')))
                ->orderBy('events.starts_at')
                ->orderBy('events.id')
                ->limit(self::UPCOMING_SERIES_LIMIT)
                ->get();
        } catch (QueryException $e) {
            report($e);

            $series = collect();
        }

        $seriesDates = $this->upcomingSeriesDates($role, $group, $series, $seriesHorizonDays);

        $series = $series
            ->map(fn (Event $event) => ['event' => $event, 'date' => $seriesDates[$event->id] ?? null])
            ->filter(fn (array $row) => $row['date'] !== null);

        // Same day: by the time it starts, in its own schedule's clock.
        return $oneOff->concat($series)
            ->sortBy(fn (array $row) => $row['date'].' '.$row['event']->localTimeOfDay())
            ->take($limit)
            ->values();
    }

    /** How long upcomingForGuest() trusts a series' next-occurrence date. */
    public const UPCOMING_CACHE_SECONDS = 600;

    /**
     * [event id => next occurrence date or null] for $series, cached per schedule and sub-schedule.
     *
     * The key also carries each series' id and updated_at, so adding, removing or editing one
     * (excluding a date, moving the end) is never answered from the old map, and the schedule's
     * date, so yesterday's answer does not outlive midnight.
     *
     * @param  Collection<int, Event>  $series
     * @return array<int, ?string>
     */
    private function upcomingSeriesDates(Role $role, ?Group $group, Collection $series, int $horizonDays = 60): array
    {
        if ($series->isEmpty()) {
            return [];
        }

        $fingerprint = $series->sortBy('id')
            ->map(fn (Event $event) => $event->id.'@'.$event->updated_at?->getTimestamp())
            ->implode(',');
        $today = Carbon::now($role->timezone ?: config('app.timezone'))->format('Y-m-d');
        // The horizon is part of the key: the page's 60 days must never be answered from a
        // newsletter's year, or the other way round.
        $key = 'guest_upcoming_series:'.$role->id.':'.($group?->id ?? 0).':'.$today.':'.$horizonDays.':'.md5($fingerprint);

        return Cache::remember($key, self::UPCOMING_CACHE_SECONDS, fn () => $series
            ->mapWithKeys(fn (Event $event) => [$event->id => $this->nextOccurrenceOrNull($event, $horizonDays)])
            ->all());
    }

    /**
     * nextOccurrenceFrom() within $days (60 for the page), or null when the series' recurrence
     * cannot be read.
     *
     * matchesDate() trusts what saveEvent() writes, and a restored backup never went through it:
     * an on_date end or an exclude date that is not a date, an every_n_weeks interval of 0 (a
     * modulo by zero) and a days_of_week shorter than seven characters all throw. One such series
     * is reported and left out, rather than taking the schedule page down with it.
     */
    private function nextOccurrenceOrNull(Event $event, int $days = 60): ?string
    {
        try {
            return $event->nextOccurrenceFrom(null, $days);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public function getEvent($subdomain, $slug, $date = null, $eventId = null, ?Role $role = null)
    {
        $event = null;

        $subdomainRole = $role ?? Role::where('subdomain', $subdomain)->first();
        // Use explicit event ID if provided, otherwise try to decode from slug
        $lookupEventId = $eventId ?: UrlUtils::decodeId($slug);

        // Parse dates with timezone context - local timezone first, then UTC as fallback
        $roleTimezone = $subdomainRole?->timezone ?? config('app.timezone');
        // A real calendar date, not just the shape of one: Carbon::parse() throws on 2026-13-45.
        $validDate = Event::isOccurrenceDate($date);
        $eventDateLocal = $validDate ? Carbon::parse($date, $roleTimezone) : null;
        $eventDateUtc = $validDate ? Carbon::parse($date, 'UTC') : null;

        if ($subdomainRole && $lookupEventId) {
            $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                ->where('id', $lookupEventId)
                ->where('is_draft', false)
                ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
                ->first();

            if ($event) {
                return $event;
            }
        }

        // Only load $slugRole when actually needed (ID lookup failed)
        $slugRole = Role::where('subdomain', $slug)->first();

        // Find events attached to both roles (handles all combinations: venue+talent, curator+venue, curator+talent, etc.)
        if ($subdomainRole && $slugRole && $slugRole->isClaimed()) {
            // Try local timezone interpretation first
            if ($eventDateLocal) {
                $event = $this->findEventForBothRoles($subdomainRole, $slugRole, $eventDateLocal);
            }

            // Fallback to UTC interpretation if local didn't find anything
            if (! $event && $eventDateUtc && $eventDateLocal->format('Y-m-d') !== $eventDateUtc->format('Y-m-d')) {
                $event = $this->findEventForBothRoles($subdomainRole, $slugRole, $eventDateUtc);
            }

            // No date provided - find most recent/upcoming
            if (! $event && ! $date) {
                $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $slugRole->id)->where('is_accepted', true))
                    ->where('is_draft', false)
                    ->where(function ($q) {
                        $q->where('starts_at', '>=', now()->subDay())
                            ->orWhere(function ($q2) {
                                $q2->where('duration', '>=', 24)
                                    ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                            });
                    })
                    ->orderBy('starts_at')
                    ->first();

                if (! $event) {
                    $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                        ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
                        ->whereHas('roles', fn ($q) => $q->where('role_id', $slugRole->id)->where('is_accepted', true))
                        ->where('is_draft', false)
                        ->where('starts_at', '<', now())
                        ->orderBy('starts_at', 'desc')
                        ->first();
                }
            }

            if ($event) {
                return $event;
            }
        }

        // Try slug-based search with local timezone first
        if ($eventDateLocal) {
            $event = $this->findEventBySlug($subdomain, $slug, $eventDateLocal);

            // Fallback to UTC interpretation if local didn't find anything
            if (! $event && $eventDateLocal->format('Y-m-d') !== $eventDateUtc->format('Y-m-d')) {
                $event = $this->findEventBySlug($subdomain, $slug, $eventDateUtc);
            }
        } else {
            $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                ->where('slug', $slug)
                ->where('is_draft', false)
                ->where(function ($q) {
                    $q->where('starts_at', '>=', now()->subDay())
                        // A recurring event stores only its FIRST occurrence in starts_at, so a
                        // live weekly residency older than a day fell out of this arm entirely and
                        // was answered by the past-events fallback below - which orders DESC and so
                        // hands back the series' anchor rather than treating it as current.
                        // findEventBySlug() (the dated sibling) has always carried this arm; only
                        // the undated branch was missing it. Bounded on the one end SQL can
                        // evaluate, exactly as AnalyticsService::getEventsForSchedule() bounds it,
                        // so a series that ended in 2019 cannot outrank a real upcoming event.
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('days_of_week')
                                ->where(function ($q3) {
                                    $q3->where('recurring_end_type', '!=', 'on_date')
                                        ->orWhereNull('recurring_end_type')
                                        ->orWhereNull('recurring_end_value')
                                        ->orWhere('recurring_end_value', '>=', now()->toDateString());
                                });
                        })
                        ->orWhere(function ($q2) {
                            $q2->where('duration', '>=', 24)
                                ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                        });
                })
                ->where(function ($query) use ($subdomain) {
                    $query->whereHas('roles', function ($q) use ($subdomain) {
                        $q->where('subdomain', $subdomain)->where('is_accepted', true);
                    });
                })
                // ASCENDING, matching findEventBySlug() (the dated sibling) and the both-roles
                // upcoming branch above. events.slug is not unique and a {day}-{month} pattern
                // collides every year, so DESC meant a bare /slug resolved to NEXT year's event
                // while /slug/{date} resolved to this year's - two addresses for one show, each
                // banking its views on a different row. A bare slug means "the next one".
                ->orderBy('starts_at')
                ->first();

            if (! $event) {
                $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                    ->where('slug', $slug)
                    ->where('is_draft', false)
                    ->where('starts_at', '<', now())
                    ->where(function ($query) use ($subdomain) {
                        $query->whereHas('roles', function ($q) use ($subdomain) {
                            $q->where('subdomain', $subdomain)->where('is_accepted', true);
                        });
                    })
                    ->orderBy('starts_at', 'desc')
                    ->first();
            }
        }

        if ($event) {
            return $event;
        }

        // Final fallback: try subdomain-based search with local timezone first
        if ($eventDateLocal) {
            $event = $this->findEventBySubdomain($subdomain, $eventDateLocal);

            // Fallback to UTC interpretation if local didn't find anything
            if (! $event && $eventDateLocal->format('Y-m-d') !== $eventDateUtc->format('Y-m-d')) {
                $event = $this->findEventBySubdomain($subdomain, $eventDateUtc);
            }
        }

        return $event;
    }

    private static function slugPatternFieldsChanged(string $pattern, Event $event): bool
    {
        // Date/time variables -> starts_at/ends_at
        if (preg_match('/\{(day|day_pad|month|month_pad|year|day_name|day_short|date_dmy|date_mdy|date_full_dmy|date_full_mdy|month_name|month_short|time|end_time|duration)\}/', $pattern)
            && $event->isDirty(['starts_at', 'ends_at'])) {
            return true;
        }

        // Event name variable -> name/short_name
        if (str_contains($pattern, '{event_name}')
            && $event->isDirty(['name', 'short_name', 'name_en', 'short_name_en'])) {
            return true;
        }

        // Venue variables -> venue_id
        if (preg_match('/\{(venue|city|address|state|country)\}/', $pattern)
            && $event->isDirty('venue_id')) {
            return true;
        }

        // Custom field variables -> custom_field_values
        if (str_contains($pattern, '{custom_')
            && $event->isDirty('custom_field_values')) {
            return true;
        }

        return false;
    }
}
