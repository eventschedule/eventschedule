<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\ApplyRecurrence;
use App\Actions\Events\Save\EventFields;
use App\Actions\Events\Save\KeepSoldFirstDate;
use App\Actions\Events\Save\KeepUnsent;
use App\Actions\Events\Save\LimitPerformers;
use App\Actions\Events\Save\ListingChoice;
use App\Actions\Events\Save\ParticipantsChoice;
use App\Actions\Events\Save\RecurrenceChoice;
use App\Actions\Events\Save\ResolveParticipants;
use App\Actions\Events\Save\ResolveVenue;
use App\Actions\Events\Save\StoredRows;
use App\Actions\Events\Save\SyncFaqs;
use App\Actions\Events\Save\SyncListings;
use App\Actions\Events\Save\SyncTicketSetup;
use App\Actions\Events\Save\TicketSetup;
use App\Actions\Events\Save\VenueChoice;
use App\Exceptions\EventCreationLimitException;
use App\Jobs\NotifyEventChange;
use App\Jobs\SendQueuedEmail;
use App\Jobs\SendQueuedSms;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Mail\ClaimRole;
use App\Mail\ClaimVenue;
use App\Models\CalendarExposure;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Models\SeatingPlan;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\AiImageIssuance;
use App\Services\Ai\Translator;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\CalendarExposureWatch;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\DefaultCategory;
use App\Services\Events\EventAnnouncer;
use App\Services\Events\EventCalendarSync;
use App\Services\Events\EventChangeNotifier;
use App\Services\Events\EventFlyer;
use App\Services\Events\EventTranslationEdits;
use App\Services\Events\EventTranslations;
use App\Services\Events\EventUrls;
use App\Services\Events\Occurrences;
use App\Services\Events\SlugPatternUtils;
use App\Services\Messaging\SmsService;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleCalendars;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Schedules\ScheduleSelling;
use App\Services\Schedules\SponsorUtils;
use App\Services\Seating\SeatingMapService;
use App\Services\Storage\StoredFiles;
use App\Services\Ticketing\ElsewherePrice;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\TicketPresets;
use App\Services\Translation\TranslationGlossary;
use App\Utils\MoneyUtils;
use App\Utils\SlugUtils;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Save an event: what every door that writes one calls (docs/REFACTOR_PLAN.md S2.7(b)). Moved
 * verbatim from EventRepo::saveEvent(). It reads what the door sent from Save\EventFields, which
 * answers every question the request answered and takes the changes the request took, and who
 * saves from the input's actor, never from a Request.
 *
 * The four public properties are what the last handle() call reported; SaveEvent copies them back
 * for the doors that read them there.
 */
final class SaveEvent
{
    /** Number of attendees notified by the most recent save (drives the AP toast); null if none. */
    public ?int $lastNotifiedCount = null;

    /** How many of lastNotifiedCount are interest-list rows rather than ticket holders. */
    public ?int $lastNotifiedInterestCount = null;

    /** Whether the most recent save ignored a posted ai_flyer_image that was not issued to the schedule. */
    public bool $aiImageRejected = false;

    public function __construct(private EventFlyer $flyers, private EventAnnouncer $announcer, private ResolveVenue $resolveVenue, private ResolveParticipants $resolveParticipants, private LimitPerformers $limitPerformers, private SyncTicketSetup $syncTicketSetup, private SyncListings $syncListings, private ApplyRecurrence $applyRecurrence, private KeepSoldFirstDate $keepSoldFirstDate) {}

    /**
     * Columns only the server writes: which schedule an event belongs to, its sold counter and its
     * bookkeeping. They are fillable for the code that sets them by hand, and saveEvent() fills
     * the event from the whole request, so without this list whoever could save an event could
     * post them. A curator that merely listed an event posted its own id as creator_role_id and
     * became the event's owner - the schedule that sells its tickets and sees its sales
     * (EventSelling::ticketingRole()). EventOwnershipTest holds the list to the fillable columns.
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
        'registration_url', 'ticket_currency_code', 'ticket_price', 'ticket_price_max', 'ticket_price_from', 'external_sale_state',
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
        // Ticket presets (App\Services\Ticketing\TicketPresets): which preset, whether it was pressed, the
        // "Save these tickets as a preset" switch with its name and default, and which Tickets tab
        // was on the page (the full one, or a bound team member's presets).
        'ticket_preset_id', 'ticket_preset_apply', 'ticket_panel',
        'save_ticket_preset', 'ticket_preset_name', 'ticket_preset_default',
    ];

    /**
     * Decide what a save does with ticket presets (App\Services\Ticketing\TicketPresets), before any write.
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
    private function settleTicketPreset($currentRole, EventFields $fields, ?Event $event, bool $mayEditTickets, ?User $actor): array
    {
        $owning = ($event?->exists ? (new EventSelling($event))->ticketingRole() : null) ?? $currentRole;
        $postedId = $fields->input('ticket_preset_id');
        $wantsApply = $fields->boolean('ticket_preset_apply');
        $panel = $fields->input('ticket_panel');
        $fields->removeFromBody('ticket_preset_apply');

        if (! $owning || ($event && $event->isAppointment())) {
            return [false, null, $owning, false];
        }

        $locked = TicketPresets::lockedFor($actor, $owning);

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
                $this->dropTicketPanelInput($fields);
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
                $this->dropTicketPanelInput($fields);

                return [false, null, $owning, true];
            }

            throw ValidationException::withMessages([
                'ticket_preset_id' => __('messages.ticket_preset_choose'),
            ]);
        }

        // Whose account is paid: a bound member's new event is the owner's (saveEvent() stamps it),
        // an existing one keeps the account it has. One currency for the check and the fields.
        $payee = $event?->exists ? $event->user : ($locked ? $owning->user : $actor);
        $fallbackCurrency = $event?->ticket_currency_code ?: MoneyUtils::getCurrencyForCountry($owning->country_code);
        TicketPresets::assertPayable($preset, $payee, $fallbackCurrency);

        $this->dropTicketPanelInput($fields);
        TicketPresets::applyTo($fields, $preset, $fallbackCurrency);

        return [$locked, $preset, $owning, false];
    }

    /**
     * Remove everything the Tickets panel posts from a request, wherever the client put it.
     *
     * input() reads the body (form or JSON) merged with the query string, and all() adds uploads,
     * so each of those bags is cleared: a field left in any one of them would still reach fill().
     */
    private function dropTicketPanelInput(EventFields $fields): void
    {
        foreach (self::TICKET_PANEL_FIELDS as $field) {
            $fields->removeFromBody($field);
            $fields->removeFromQuery($field);
            $fields->removeFile($field);

            if ($fields->isJson()) {
                $fields->removeFromJson($field);
            }
        }
    }

    /**
     * Reject pass tickets that are configured but missing required fields, before
     * any DB writes - otherwise a misconfigured pass saves silently (e.g. a "visit
     * pass" with no limit behaves as unlimited; a sub-schedule / specific-events
     * pass with nothing selected covers no events and never redeems).
     */
    private function validatePassConfiguration(EventFields $fields): void
    {
        $usageTypes = ['per_occurrence', 'total', 'per_event', 'unlimited'];
        $scopes = ['this_event', 'all_events', 'sub_schedule', 'specific_events'];

        foreach ((array) $fields->input('tickets', []) as $index => $data) {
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
     * $allowExistingVenueClaim lets this caller honour "I manage this venue" for a venue that
     * ALREADY EXISTS (ownerless ones only - see claimVenueOwnership()). It is a capability the
     * caller grants explicitly, and it defaults to false, because there is nothing about the
     * request itself that can tell the two cases apart safely - see the gate below.
     */
    public function handle(SaveEventInput $input): SaveEventOutcome
    {
        [$currentRole, $fields, $actor, $event, $followNewRoles, $timezoneOverride, $allowExistingVenueClaim, $importSource, $importBatch, $externalId, $flyer]
            = [$input->schedule, $input->fields, $input->actor, $input->event, $input->followNewRoles, $input->timezoneOverride, $input->allowExistingVenueClaim, $input->importSource, $input->importBatch, $input->externalId, $input->flyer];

        $keptNotNamed = $this->begin($input);

        [$mayEditTickets, $presetLocked, $appliedPreset, $presetOwningRole] = $this->ticketRights($fields, $event, $actor, $currentRole);

        $this->validatePassConfiguration($fields);

        $this->keepSoldFirstDate->handle($input->recurrence ?? RecurrenceChoice::fromFields($fields), $event, $fields->input('starts_at'), $timezoneOverride ?? $currentRole?->timezone);

        $user = $actor;
        $venue = null;

        [$ticketExtrasAllowed, $seatingAllowed] = $this->planGates($currentRole, $event, $user);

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
        // The venue fields, as the request has them (the venue step reads these, never the request).
        $venueChoice = $input->venue ?? VenueChoice::fromFields($fields);

        [$venue, $postedVenueIsGone] = $this->resolveVenue->picked($venueChoice);

        // events.user_id is NOT NULL, so an anonymous save has to borrow somebody. The schedule's
        // owner is the least-wrong choice, but they are a stand-in and never a submitter - flag it
        // so EventListingController::decline() does not mail them about a request they never made.
        $isGuestSubmission = false;
        if (! $user) {
            $user = $currentRole->user;
            $isGuestSubmission = true;
        }

        [$wantsClaim, $mayClaimExisting] = $this->venueClaim($venueChoice, $actor, $allowExistingVenueClaim);

        $venue = $this->resolveVenue->handle($venueChoice, $currentRole, $venue, $user, $followNewRoles, $captureTimezone, $postedVenueIsGone, $wantsClaim, $mayClaimExisting, $actor, $input->writesExistingSchedules);

        // Only the performers already on the event, when its schedule has adding them off (LimitPerformers).
        $participants = $this->limitPerformers->handle($input->participants ?? ParticipantsChoice::fromFields($fields), $event, $currentRole);

        [$roles, $roleIds, $reusedMemberIds] = $this->resolveParticipants->handle($participants, $currentRole, $user, $isGuestSubmission, $followNewRoles, $captureTimezone, $event, $input->writesExistingSchedules);

        // Ensure current role is included if it's not already in the list
        if ($currentRole && ! in_array($currentRole->id, $roleIds)) {
            $roles[] = $currentRole;
            $roleIds[] = $currentRole->id;
        }

        $venueId = $venue ? $venue->id : null;

        $isNewEvent = ! $event;
        if ($isNewEvent) {
            $event = $this->newEvent($user, $isGuestSubmission, $creatorRoleId, $presetLocked, $presetOwningRole, $importSource, $importBatch, $externalId);
        }

        $this->applyOrderCustomFields($fields, $currentRole, $event);

        $keepOtherScheduleCustomFieldValues = $this->applyCustomFieldValues($fields, $currentRole, $event);

        // Not the columns only the server writes: see SERVER_OWNED_FIELDS.
        $event->fill($fields->except(self::SERVER_OWNED_FIELDS));

        // A person's corrections to the automatic translation (the Translation row under About).
        // Only a signed-in person's: the guest forms and the imports correct nothing. Absent says
        // nothing, so an API update or a form without the row keeps every correction.
        if (auth()->check()) {
            EventTranslationEdits::apply($event, $fields);
        }

        $presetToConfirm = $this->linkTicketPreset($fields, $event, $appliedPreset, $presetLocked, $mayEditTickets, $presetOwningRole);

        $this->recordCustomFieldValuesOwner($fields, $event, $currentRole, $keepOtherScheduleCustomFieldValues);

        $this->coerceBooleanFlags($fields, $event);

        $this->guardSeatingPlan($event, $currentRole, $seatingAllowed);

        $this->scrubTicketExtras($fields, $event, $ticketExtrasAllowed);

        $this->applyDefaultCategory($event, $isNewEvent, $currentRole);

        $this->applyVisibility($event, $currentRole);

        $this->anchorStartsAt($event, $captureTimezone, $venue, $user);

        $this->applySlug($fields, $event, $isNewEvent, $currentRole, $venue);

        $this->applyRecurrence->handle($input->recurrence ?? RecurrenceChoice::fromFields($fields), $event);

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

        $this->applyFanSettings($fields, $event, $currentRole);

        $this->applySponsors($fields, $event, $currentRole);

        [$wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested] = $this->beforeSave($fields, $event, $isNewEvent);

        $this->saveTakingSeatMap($event);

        // Anti-abuse: count this newly-created event toward the schedule's / user's daily cap.
        // Hosted-only and silent-fail inside track(); mirrors the enforcement guard above.
        if ($isNewEvent && $currentRole) {
            UsageTrackingService::track(UsageTrackingService::EVENT_CREATE, $currentRole->id);
        }

        $roles = $this->syncListings->handle($input->listing ?? ListingChoice::fromFields($fields), $event, $currentRole, $user, $venue, $roles, $roleIds, $reusedMemberIds, $keptNotNamed);

        $this->saveFlyerImage($fields, $event, $currentRole, $flyer);

        $this->inviteUnclaimedSchedules($fields, $event, $roles);

        $this->syncTicketSetup->handle($input->tickets ?? TicketSetup::fromFields($fields), $event, $currentRole, $mayEditTickets, $ticketExtrasAllowed, $seatingAllowed);

        $this->confirmTicketPreset($presetToConfirm, $event);

        $this->syncParts($fields, $event, $input);

        $this->afterSave($fields, $event, $currentRole, $user, $wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested);

        return new SaveEventOutcome($event, $this->lastNotifiedCount, $this->lastNotifiedInterestCount, $this->aiImageRejected, $this->memberKeyMap());
    }

    /**
     * What this save may do to the event's tickets, settled before any write: whether the person
     * may change them at all, and what the ticket presets decide (settleTicketPreset()).
     *
     * @return array{0: bool, 1: bool, 2: ?TicketPreset, 3: ?Role}
     */
    private function ticketRights(EventFields $fields, ?Event $event, ?User $actor, $currentRole): array
    {
        // Someone who may not see an event's ticket setup is not shown the Tickets panel, so their
        // save carries none of its fields. Reading that absence as "remove every ticket" is how a
        // curator editing an event it merely lists wiped the creator's ticket types and promo
        // codes. Their save leaves the whole ticket setup exactly as stored: the three blocks
        // below are skipped, and the panel's fields are dropped first so nothing hand-posted
        // reaches fill() either. Same predicate as the panel itself (event/edit.blade.php).
        //
        // A new event, and a caller with no signed-in user (imports, calendar sync, the console),
        // are not affected: there is nothing stored to protect, or nobody to refuse.
        $mayEditTickets = ! $event || ! $actor || $actor->canViewEventData($event);
        if (! $mayEditTickets) {
            $this->dropTicketPanelInput($fields);
        }

        // Ticket presets (issue #130). Read before anything can drop the two fields, and settled
        // before any write: a refusal here must leave nothing behind.
        [$presetLocked, $appliedPreset, $presetOwningRole, $presetKeepsTickets] = $this->settleTicketPreset($currentRole, $fields, $event, $mayEditTickets, $actor);
        if ($presetKeepsTickets) {
            $mayEditTickets = false;
        }

        return [$mayEditTickets, $presetLocked, $appliedPreset, $presetOwningRole];
    }

    /**
     * What the schedule's plan lets this save keep (the Pro ticket extras, Enterprise seating), and
     * the daily cap on new events, refused before any write.
     *
     * @return array{0: bool, 1: bool}
     */
    private function planGates($currentRole, ?Event $event, ?User $user): array
    {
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
        $seatingAllowed = $currentRole && (new ScheduleSelling($currentRole))->seatingEnabled();

        if ($event === null && $currentRole && ! (new ScheduleLimits($currentRole))->canCreateEvent($user)) {
            throw new EventCreationLimitException;
        }

        return [$ticketExtrasAllowed, $seatingAllowed];
    }

    /**
     * Whether the save claims the venue it names, and whether it may claim one that already exists.
     *
     * @return array{0: bool, 1: bool}
     */
    private function venueClaim(VenueChoice $venueChoice, ?User $actor, bool $allowExistingVenueClaim): array
    {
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
        $wantsClaim = $venueChoice->boolean('claim_venue_ownership') && $actor && ! is_demo_mode();
        $mayClaimExisting = $wantsClaim && $allowExistingVenueClaim;

        return [$wantsClaim, $mayClaimExisting];
    }

    /**
     * A new event's row before the form is laid over it: whose account it is on, whether a guest
     * sent it, the schedule that owns it, and the import that made it.
     */
    private function newEvent($user, bool $isGuestSubmission, $creatorRoleId, bool $presetLocked, ?Role $presetOwningRole, ?string $importSource, ?string $importBatch, ?string $externalId): Event
    {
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

        return $event;
    }

    /**
     * The preset the event's tickets came from. Returns a preset the form named that is new to the
     * event, which confirmTicketPreset() checks against the tickets once they are saved.
     */
    private function linkTicketPreset(EventFields $fields, Event $event, ?TicketPreset $appliedPreset, bool $presetLocked, bool $mayEditTickets, ?Role $presetOwningRole): ?TicketPreset
    {
        $presetToConfirm = null;

        // Which preset the event's tickets came from. Not fillable: a preset applied above names
        // itself; otherwise the event form names the preset its tab still matches (or none, after a
        // hand edit) and the API's carry-over never mentions it, so absent keeps what is stored.
        if ($appliedPreset) {
            $event->ticket_preset_id = $appliedPreset->id;
        } elseif (! $presetLocked && $mayEditTickets && $fields->has('ticket_preset_id')) {
            $presetNamed = TicketPresets::find($presetOwningRole, $fields->input('ticket_preset_id'));
            // The link the event already has is kept as it is, even when the preset changed since:
            // that is what tells the team "older prices". Only a NEW link is checked against what
            // was saved.
            $presetToConfirm = $presetNamed && (int) $presetNamed->id !== (int) $event->getOriginal('ticket_preset_id') ? $presetNamed : null;
            $event->ticket_preset_id = $presetNamed?->id;
        }

        return $presetToConfirm;
    }

    private function recordCustomFieldValuesOwner(EventFields $fields, Event $event, $currentRole, bool $keepOtherScheduleCustomFieldValues): void
    {
        // Record whose field definitions key those values: this form showed $currentRole's fields,
        // and it need not be the creator (a venue editing a talent's event). Not fillable, so set
        // here rather than merged. See CustomFieldDisplay::customFieldValuesBelongTo().
        if ($keepOtherScheduleCustomFieldValues) {
            $event->custom_field_values = $event->getOriginal('custom_field_values');
        } elseif ($fields->has('custom_field_values')) {
            $event->custom_field_values_role_id = $event->custom_field_values ? $currentRole->id : null;
        }
    }

    private function applyDefaultCategory(Event $event, bool $isNewEvent, $currentRole): void
    {
        if ($isNewEvent && ! $event->category_id && $currentRole) {
            $defaultId = DefaultCategory::idFor($currentRole);
            if ($defaultId) {
                $event->category_id = $defaultId;
            }
        }
    }

    /**
     * What afterSave() needs to know about the event as it was, read before save() resets the
     * dirty tracking: whether it leaves or enters draft, and what attendees would be told changed.
     *
     * @return array{0: bool, 1: bool, 2: ?array, 3: bool}
     */
    private function beforeSave(EventFields $fields, Event $event, bool $isNewEvent): array
    {
        // Capture draft transition before save() resets dirty tracking
        $wasDraftBeforeSave = $event->isDirty('is_draft') && $event->getOriginal('is_draft');
        $wasJustUnpublished = $event->isDirty('is_draft') && $event->getOriginal('is_draft') === false && $event->is_draft;

        // Snapshot OLD values for attendee change notifications + the iCal sequence bump (issue #94).
        // Captured for any existing, non-cancelled event update so a material change still advances the
        // iCal SEQUENCE even when the organizer chooses not to notify; the notification itself is
        // dispatched below only when notify_attendees was set. The venue is read here, before
        // roles()->sync() runs below, so $event->venue is still the OLD venue.
        $notifyRequested = $fields->boolean('notify_attendees');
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

        return [$wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested];
    }

    private function saveTakingSeatMap(Event $event): void
    {
        // A one-time event that moves takes its seat map with it. Recurring events are excluded:
        // their occurrences are generated from the pattern and each date already has its own map,
        // so shifting starts_at is not a rename of a single occurrence.
        $seatingOldDate = ($event->seating_plan_id && empty($event->days_of_week) && $event->isDirty('starts_at'))
            ? (new Occurrences($event))->saleEventDateFor($event->getOriginal('starts_at'))
            : null;

        $event->save();

        if ($seatingOldDate) {
            app(SeatingMapService::class)
                ->rekeyOccurrence($event, $seatingOldDate, $event->saleEventDateFromStartsAt());
        }
    }

    private function confirmTicketPreset(?TicketPreset $presetToConfirm, Event $event): void
    {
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
    }

    private function applyOrderCustomFields(EventFields $fields, $currentRole, Event $event): void
    {
        // Per-order questions (the event's own custom_fields) are Pro. The form shows their editor
        // only on Pro and does not post them below it, but this method stored whatever was posted,
        // so the API or a hand-made post set them on a Free schedule. The plan that counts is the
        // current schedule's OR the event's own (as for sponsors below), and a request that does not
        // carry the field changes nothing: a Free save leaves stored questions as they are.
        if ($fields->has('custom_fields')) {
            $orderFieldsOwnRole = $event->exists ? (new EventSelling($event))->ticketingRole() : null;
            $orderFieldsOnPlan = ($currentRole && $currentRole->isPro())
                || ($orderFieldsOwnRole && $orderFieldsOwnRole->isPro());

            if (! $orderFieldsOnPlan) {
                $fields->removeFromBody('custom_fields');
                $fields->removeFromQuery('custom_fields');
                if ($fields->isJson()) {
                    $fields->removeFromJson('custom_fields');
                }
            }
        }

        // Decode event-level custom_fields from JSON string
        if ($fields->has('custom_fields')) {
            $customFields = json_decode($fields->input('custom_fields'), true);

            if (! empty($customFields)) {
                foreach ($customFields as $fieldKey => $fieldData) {
                    if (isset($fieldData['options'])) {
                        $customFields[$fieldKey]['options'] = implode(',', array_map('trim', explode(',', $fieldData['options'])));
                    }
                }
            }

            // Handle name_en for event-level custom fields
            if (! empty($customFields) && $currentRole && $currentRole->offersTranslation()) {
                $existingCustomFields = $event->custom_fields ? $event->custom_fields : [];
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
                        $translations = Translator::translateCustomFieldNames(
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

            $fields->merge([
                'custom_fields' => $customFields,
            ]);
        }
    }

    private function applyCustomFieldValues(EventFields $fields, $currentRole, Event $event): bool
    {
        // Handle custom_field_values (event metadata fields defined at schedule level).
        // Note input() returns null - not the default - when the key is present but null, which
        // guest JSON payloads do send; ScheduleCustomFields::sanitizeCustomFieldValues() casts before filtering.
        //
        // A form that had nothing to say about ANOTHER schedule's answers leaves them alone: the
        // venue editing a talent's event is shown blank inputs for its own fields (see
        // customFieldValuesBelongTo()), and saving those blanks must not wipe the talent's values.
        $keepOtherScheduleCustomFieldValues = false;
        if ($fields->has('custom_field_values')) {
            $customFieldValues = (new ScheduleCustomFields($currentRole))->sanitizeCustomFieldValues($fields->input('custom_field_values', []));

            $keepOtherScheduleCustomFieldValues = empty($customFieldValues)
                && $event->exists
                && ! empty($event->custom_field_values)
                && ! CustomFieldDisplay::customFieldValuesBelongTo($event, $currentRole, unknownCounts: true);

            $fields->merge([
                'custom_field_values' => ! empty($customFieldValues) ? $customFieldValues : null,
            ]);
        }

        return $keepOtherScheduleCustomFieldValues;
    }

    private function coerceBooleanFlags(EventFields $fields, Event $event): void
    {
        // NOT NULL boolean flags are submitted as Vue-bound hidden inputs (`:value="..."`),
        // so a client that doesn't run the Vue bundle (old browser, JS disabled, bot) submits
        // them empty; ConvertEmptyStringsToNull turns "" into null, which violates the columns'
        // NOT NULL constraint on insert. Re-coerce any that were actually submitted back to a
        // concrete boolean. Guarding on has() leaves an omitted flag at its model/DB default
        // (false), so a partial update is never silently reset.
        foreach ([
            'tickets_enabled', 'rsvp_enabled', 'ticket_price_from',
            'ask_phone', 'require_phone', 'country_code_phone',
            'individual_tickets', 'individual_ticket_fields',
            'sell_after_start', 'show_unavailable_tickets',
            'is_draft', 'is_private', 'is_internal',
            'installments_enabled',
            'donations_enabled', 'donation_custom',
        ] as $boolField) {
            if ($fields->has($boolField)) {
                $event->$boolField = $fields->boolean($boolField);
            }
        }
    }

    private function guardSeatingPlan(Event $event, $currentRole, bool $seatingAllowed): void
    {
        // events.seating_plan_id is fillable (so ClonePayload::of() carries it on clone), which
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

    private function scrubTicketExtras(EventFields $fields, Event $event, bool $ticketExtrasAllowed): void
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
        // and checkout asks the plan again on every order (EventSelling::offersDonations()).
        if (! $ticketExtrasAllowed && $event->donations_enabled && ! $event->getOriginal('donations_enabled')) {
            $event->donations_enabled = false;
        }

        // Up to three suggested amounts, positive, in what the currency can charge; anything else
        // dropped rather than refusing the save. None at all reads as the currency's defaults.
        if ($fields->has('donation_amounts')) {
            $decimals = MoneyUtils::decimalsFor($event->ticket_currency_code ?: 'USD');
            $amounts = array_values(array_unique(array_filter(array_map(
                fn ($amount) => EventSelling::parseMoneyText(is_scalar($amount) ? $amount : '', $decimals) ?? 0,
                (array) $fields->input('donation_amounts', [])
            ), fn ($amount) => $amount > 0 && $amount <= 100000000), SORT_REGULAR));
            $event->donation_amounts = $amounts ? array_slice($amounts, 0, 3) : null;
        }

        if ($fields->has('donation_line')) {
            $line = trim(strip_tags((string) $fields->input('donation_line')));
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

        // A price range under "Tickets elsewhere": a top equal to the price, or with no price, is none.
        ElsewherePrice::settle($event);
        // The ticket status of an event sold elsewhere, cleared in any other mode.
        ElsewhereSaleState::settle($event);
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
        $visibilityOwnRole = $event->exists ? (new EventSelling($event))->ticketingRole() : null;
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
            $timezone = $captureTimezone ?? $venue->timezone ?? $user->timezone ?? config('app.timezone');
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

    private function applySlug(EventFields $fields, Event $event, bool $isNewEvent, $currentRole, ?Role $venue): void
    {
        // Handle slug update for existing events
        if (! $isNewEvent) {
            if ($fields->filled('slug')) {
                // Romanize before falling back, otherwise typing a Hebrew custom slug reports
                // success and silently changes nothing. A new slug a schedule route owns is stored
                // with "-event" after it (EventUrls::storableSlug()); the slug the event already has is
                // left as it is, since the form posts it back whenever the field is open.
                $typed = SlugUtils::slugOrRomanize($fields->slug);
                $event->slug = match (true) {
                    $typed === '' => $event->getOriginal('slug'),
                    $typed === $event->getOriginal('slug') => $typed,
                    default => EventUrls::storableSlug($typed),
                };
            } elseif ($currentRole?->slug_pattern
                && self::slugPatternFieldsChanged($currentRole->slug_pattern, $event)) {
                $event->slug = $this->uniqueSlugFor($event, SlugPatternUtils::generateSlug(
                    $currentRole->slug_pattern,
                    $fields->short_name ?: $fields->name,
                    $fields->short_name_en ?: $fields->name_en,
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
                $fields->short_name ?: $fields->name,
                $fields->short_name_en ?: $fields->name_en,
                $event,
                $currentRole,
                $venue  // Pass venue directly since relationship isn't loaded yet
            ), $currentRole, $venue);
        }
    }

    private function applyFanSettings(EventFields $fields, Event $event, $currentRole): void
    {
        // Handle nullable feedback_enabled (empty string = null = use schedule default)
        if ($currentRole && $currentRole->isPro() && $fields->has('feedback_enabled')) {
            $val = $fields->input('feedback_enabled');
            $event->feedback_enabled = $val === '' || $val === null ? null : (bool) $val;
        }

        // Handle nullable fan content fields (empty string = null = use schedule default)
        foreach (['fan_comments_enabled', 'fan_photos_enabled', 'fan_videos_enabled'] as $fanField) {
            if ($fields->has($fanField)) {
                $val = $fields->input($fanField);
                $event->$fanField = $val === '' || $val === null ? null : (bool) $val;
            }
        }
    }

    private function applySponsors(EventFields $fields, Event $event, $currentRole): void
    {
        // An event's own sponsors (a Pro feature), changed by the Sponsors tab and by nothing else.
        //
        // The plan that counts is the event's OWN schedule's as well as the one the form was opened
        // from: gated on $currentRole alone, the same owner saving from their Free venue schedule,
        // and a Free curator that listed the event, each wiped its sponsors. And only a request
        // that carries sponsor_mode had the tab on the page: read with a default, every update
        // through the API (which never sends it) switched the event back to the schedule's
        // sponsors and deleted its logo files. EventSponsorProtectionTest holds each of these.
        $ownRole = $event->exists ? (new EventSelling($event))->ticketingRole() : null;
        $sponsorsOnPlan = ($currentRole && $currentRole->isPro()) || ($ownRole && $ownRole->isPro());

        if (is_demo_mode() || ($sponsorsOnPlan && ! $fields->has('sponsor_mode'))) {
            // Nothing here was asked to change. Put back what is stored: both columns are fillable,
            // so the fill() above has already taken whatever the request posted for them.
            $event->sponsor_mode = $event->getOriginal('sponsor_mode');
            $event->sponsor_logos = $event->getOriginal('sponsor_logos');
        } elseif ($sponsorsOnPlan) {
            $sponsorMode = $fields->input('sponsor_mode', 'default');
            $event->sponsor_mode = in_array($sponsorMode, ['default', 'none', 'custom']) ? $sponsorMode : 'default';

            if ($sponsorMode === 'custom') {
                $oldSponsors = json_decode($event->getOriginal('sponsor_logos') ?? '[]', true) ?: [];
                $oldLogoFiles = array_filter(array_column($oldSponsors, 'logo'));

                // Process existing sponsors (reordered via drag-and-drop). The browser builds this
                // list, so a logo in it is kept only when this event already holds it.
                $existingSponsorsJson = $fields->input('existing_event_sponsors', '[]');
                $sponsors = SponsorUtils::keepStoredLogos(json_decode($existingSponsorsJson, true), $oldLogoFiles);

                // Process new sponsor uploads
                $newFiles = $fields->file('event_sponsor_logos', []);
                $newNames = $fields->input('event_sponsor_names', []);
                $newUrls = $fields->input('event_sponsor_urls', []);
                $newTiers = $fields->input('event_sponsor_tiers', []);
                // Where each upload stands in the list on the screen. Without it (the API, a page
                // from before it was sent) the uploads go after the others, as they always did.
                $newPositions = $fields->input('event_sponsor_positions', []);

                $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                $maxSponsors = config('app.max_sponsors');
                $uploaded = [];

                foreach ($newFiles as $index => $file) {
                    if (count($sponsors) + count($uploaded) >= $maxSponsors) {
                        break;
                    }

                    $extension = strtolower($file->getClientOriginalExtension());
                    if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                        continue;
                    }

                    $filename = strtolower('sponsor_'.Str::random(32).'.'.$extension);
                    StoredFiles::store($file, $filename);

                    $uploaded[] = ['at' => is_array($newPositions) ? ($newPositions[$index] ?? null) : null, 'sponsor' => [
                        'name' => $newNames[$index] ?? '',
                        'logo' => $filename,
                        'url' => ! empty($newUrls[$index]) ? $newUrls[$index] : null,
                        'tier' => $newTiers[$index] ?? '',
                    ]];
                }

                $sponsors = array_slice(SponsorUtils::placeUploads($sponsors, $uploaded), 0, $maxSponsors);

                // Delete orphaned logo files
                $currentLogoFiles = array_filter(array_column($sponsors, 'logo'));
                $orphanedFiles = array_diff($oldLogoFiles, $currentLogoFiles);
                foreach ($orphanedFiles as $orphanedFile) {
                    StoredFiles::delete($orphanedFile);
                }

                $event->sponsor_logos = ! empty($sponsors) ? json_encode(array_values($sponsors)) : null;
            } else {
                // Switching away from custom: clean up old logo files
                $oldSponsors = json_decode($event->getOriginal('sponsor_logos') ?? '[]', true) ?: [];
                foreach ($oldSponsors as $sponsor) {
                    StoredFiles::delete($sponsor['logo'] ?? null);
                }
                $event->sponsor_logos = null;
            }
        } else {
            // Neither schedule is on a plan with sponsors: cleared, as it always was.
            $event->sponsor_mode = null;
            $event->sponsor_logos = null;
        }
    }

    private function saveFlyerImage(EventFields $fields, Event $event, $currentRole, ?UploadedFile $flyer): void
    {
        // A flyer the caller hands over as a file of its own (the API, for a picture it fetched
        // from an address) stands where an uploaded one would, and outranks the two below
        // exactly as an upload does.
        $flyerFile = $flyer ?? ($fields->hasFile('flyer_image') ? $fields->file('flyer_image') : null);

        if ($flyerFile) {
            $this->flyers->store($event, $flyerFile);
        }

        // The name EventAiController::generateFlyer() wrote, posted back by the form. It is stored and
        // the flyer it replaces deleted, so it has to be a name issued to the schedule this event
        // is saved under (AiImageIssuance). The shape check alone accepted any PNG flyer, which an
        // uploaded one is too, and refused every AI flyer saved as a JPEG or WebP. Anything else is
        // ignored and deletes nothing; the name already stored is the same form posted again.
        if (! $flyerFile && $fields->input('ai_flyer_image')) {
            $aiFilename = $fields->input('ai_flyer_image');

            if ($aiFilename !== ($event->getAttributes()['flyer_image_url'] ?? null)) {
                $aiFilename = $currentRole ? AiImageIssuance::accept('flyer', $aiFilename, $currentRole) : null;

                if ($aiFilename) {
                    StoredFiles::delete($event->getAttributes()['flyer_image_url'] ?? null);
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
        if (! $flyerFile && ! $fields->input('ai_flyer_image') && $fields->input('clone_flyer_image')) {
            $cloneFilename = $fields->input('clone_flyer_image');
            if (is_string($cloneFilename) && preg_match('/^flyer_[a-z0-9]+\.(jpg|jpeg|png|gif|webp)$/', $cloneFilename)) {
                $sourcePath = StoredFiles::path($cloneFilename);
                if (Storage::exists($sourcePath)) {
                    $extension = strtolower(pathinfo($cloneFilename, PATHINFO_EXTENSION));
                    $newFilename = strtolower('flyer_'.Str::random(32).'.'.$extension);
                    $newPath = StoredFiles::path($newFilename);
                    $contents = Storage::get($sourcePath);
                    if ($contents !== null && Storage::put($newPath, $contents)) {
                        $event->flyer_image_url = $newFilename;
                        $event->save();
                    }
                }
            }
        }
    }

    private function inviteUnclaimedSchedules(EventFields $fields, Event $event, array $roles): void
    {
        if (config('app.hosted') && ! $event->is_draft) {
            $sendEmailToMembers = $fields->input('send_email_to_members', []);
            $sendSmsToMembers = $fields->input('send_sms_to_members', []);

            foreach ($roles as $role) {
                if (! $role->isClaimed() && $role->is_subscribed) {
                    $shouldSendEmail = false;
                    $shouldSendSms = false;

                    if ($role->email) {
                        if ($role->isVenue()) {
                            $shouldSendEmail = ! empty($fields->input('send_email_to_venue', false));
                        } elseif ($role->isTalent()) {
                            $shouldSendEmail = ! empty($sendEmailToMembers[$role->email]);
                        }
                    } elseif ($role->phone && SmsService::isConfigured() && SmsService::mayNotify($role->phone)) {
                        if ($role->isVenue()) {
                            $shouldSendSms = ! empty($fields->input('send_sms_to_venue', false));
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

    private function syncParts(EventFields $fields, Event $event, SaveEventInput $input): void
    {
        // The FAQ is the agenda's neighbour: written only when a door sent it (Save\FaqRows).
        if ($input->faqs !== null) {
            app(SyncFaqs::class)->handle($input->faqs, $event, $input->actor);
        }

        // Save event parts
        $partsData = StoredRows::layOver($fields->input('event_parts', []), fn () => $event->parts()->get(), fn (EventPart $row) => StoredRows::part($row));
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

    private function afterSave(EventFields $fields, Event $event, $currentRole, $user, bool $wasDraftBeforeSave, bool $wasJustUnpublished, ?array $notifyOld, bool $notifyRequested): void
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

            $this->announcer->announceSave($event, $currentRole, $isNewOrJustPublished);
        } elseif ($wasJustUnpublished) {
            // Remove from external calendars when un-publishing
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToGoogle()) {
                (new EventCalendarSync($event))->syncToGoogleCalendar('delete');
            } elseif ($currentRole) {
                // Delete from member calendars even when owner sync is not enabled
                foreach ((new NotificationEmails($currentRole))->getMembersWithCalendarSync() as $member) {
                    if ($member->google_token) {
                        SyncEventToGoogleCalendar::dispatchSync(
                            $event, $currentRole, 'delete', $member, $member->pivot->google_calendar_id
                        );
                    }
                }
            }
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToMicrosoft()) {
                (new EventCalendarSync($event))->syncToMicrosoftCalendar('delete');
            }
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToCalDAV()) {
                (new EventCalendarSync($event))->syncToCalDAV('delete');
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
            $changes = EventChangeNotifier::detectMaterialChanges($notifyOld, [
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
                    $note = $fields->input('notify_message');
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
        (new EventTranslations($event))->dropCorrectionsInAnotherLanguage();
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

    /**
     * Before anything reads the fields: a door that names the sections it did not send has
     * what is stored laid in for each (Save\KeepUnsent), so the save reads it as sent. Returns the
     * schedules those keeps carried rather than named, for the accept loop to leave alone.
     *
     * @return list<int>
     */
    private function begin(SaveEventInput $input): array
    {
        $this->aiImageRejected = false;

        if ($input->keep !== null && $input->event) {
            return KeepUnsent::apply($input->fields, $input->event, $input->schedule, $input->keep);
        }

        return [];
    }

    /** @return array<string, int> */
    public function memberKeyMap(): array
    {
        return $this->resolveParticipants->memberKeyMap();
    }
}
