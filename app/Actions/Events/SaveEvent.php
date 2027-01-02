<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\Save\EventPictures;
use App\Actions\Events\Save\KeepSoldFirstDate;
use App\Actions\Events\Save\KeepUnsent;
use App\Actions\Events\Save\LimitPerformers;
use App\Actions\Events\Save\OutsideTheSave;
use App\Actions\Events\Save\ParticipantsChoice;
use App\Actions\Events\Save\PreparedEvent;
use App\Actions\Events\Save\RecurrenceChoice;
use App\Actions\Events\Save\ResolveParticipants;
use App\Actions\Events\Save\ResolveVenue;
use App\Actions\Events\Save\SyncTicketSetup;
use App\Actions\Events\Save\TicketSetup;
use App\Actions\Events\Save\VenueChoice;
use App\Actions\Events\Save\WriteEvent;
use App\Exceptions\EventCreationLimitException;
use App\Models\Event;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Schedules\ScheduleSelling;
use App\Services\Storage\PendingFiles;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\TicketPresets;
use App\Services\Translation\CustomFieldNames;
use App\Utils\MoneyUtils;
use Closure;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Save an event: what every door that writes one calls (docs/REFACTOR_PLAN.md S2.7(b)). Moved
 * verbatim from EventRepo::saveEvent(). It reads what the door sent from Save\EventFields, which
 * answers every question the request answered and takes the changes the request took, and who
 * saves from the input's actor, never from a Request.
 *
 * It asks and refuses here, before there is anything of the save (prepare()); Save\WriteEvent writes
 * the rows, and Save\OutsideTheSave tells everybody else once they are stored.
 */
final class SaveEvent
{
    public function __construct(private EventPictures $eventPictures, private ResolveVenue $resolveVenue, private ResolveParticipants $resolveParticipants, private LimitPerformers $limitPerformers, private SyncTicketSetup $syncTicketSetup, private KeepSoldFirstDate $keepSoldFirstDate, private WriteEvent $write, private OutsideTheSave $outside) {}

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
     *
     * @param  ?Closure(Event, array<string, int>): void  $beside  rows a door writes beside the event, stored with it or not at all:
     *                                                             called in the save's transaction with the event as saved and what each posted performer
     *                                                             key became, and again when the save is tried again, so it asks and tells nobody outside
     */
    public function handle(SaveEventInput $input, ?Closure $beside = null): SaveEventOutcome
    {
        $files = new PendingFiles;

        try {
            $save = $this->prepare($input, $files);
            $written = $this->write->handle($save, $files, $beside);
        } catch (Throwable $e) {
            // The new pictures no stored row names.
            $files->discard();

            throw $e;
        }

        [$notified, $notifiedInterest] = $this->outside->handle($save, $written);

        return new SaveEventOutcome($written->event, $notified, $notifiedInterest, $save->pictures->aiImageRejected, $written->memberKeyMap);
    }

    private function prepare(SaveEventInput $input, PendingFiles $files): PreparedEvent
    {
        [$currentRole, $fields, $actor, $event, $timezoneOverride]
            = [$input->schedule, $input->fields, $input->actor, $input->event, $input->timezoneOverride];

        $keptNotNamed = $this->begin($input);

        [$mayEditTickets, $presetLocked, $appliedPreset, $presetOwningRole] = $this->ticketRights($fields, $event, $actor, $currentRole);

        $this->validatePassConfiguration($fields);

        $this->keepSoldFirstDate->handle($input->recurrence ?? RecurrenceChoice::fromFields($fields), $event, $fields->input('starts_at'), $timezoneOverride ?? $currentRole?->timezone);

        $user = $actor;

        [$ticketExtrasAllowed, $seatingAllowed] = $this->planGates($currentRole, $event, $user);

        // The timezone the entered wall-clock is anchored to, and the timezone any schedule created
        // along the way inherits. Normally the schedule being saved onto, but guest submissions save
        // onto the submitter's own talent schedule while the time they typed is the curator's local
        // time, so that caller overrides this with the curator's timezone.
        $captureTimezone = $timezoneOverride ?? $currentRole?->timezone;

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

        [$wantsClaim, $mayClaimExisting] = $this->venueClaim($venueChoice, $actor, $input->allowExistingVenueClaim);

        // Only the performers already on the event, when its schedule has adding them off (LimitPerformers).
        $participants = $this->limitPerformers->handle($input->participants ?? ParticipantsChoice::fromFields($fields), $event, $currentRole);

        // The translator, the map service and noembed are asked before the first row is written, for
        // what the steps below will need of them: a save must not hold rows while it waits for one.
        $this->applyOrderCustomFields($fields, $currentRole, $event);
        $tickets = $input->tickets ?? TicketSetup::fromFields($fields);
        $ticketsEnabled = $fields->has('tickets_enabled') ? $fields->boolean('tickets_enabled') : (bool) $event?->tickets_enabled;
        $this->syncTicketSetup->askAhead($tickets, $event, $currentRole, $mayEditTickets && $ticketsEnabled);
        $this->resolveVenue->askAhead($venueChoice, $currentRole, $venue, $postedVenueIsGone, $input->writesExistingSchedules);
        $this->resolveParticipants->askAhead($participants, $isGuestSubmission ? null : $user, $input->writesExistingSchedules);

        // And the new pictures are stored: a file that is no picture, or that the disk does not take,
        // refuses the save while there is nothing of it.
        $pictures = $this->eventPictures->prepare($fields, $event, $currentRole, $input->flyer, $files, $input->waitingFlyer);
        $addonPictures = $this->syncTicketSetup->storePictures($tickets, $mayEditTickets && $ticketsEnabled && $ticketExtrasAllowed, $files);

        return new PreparedEvent(
            input: $input,
            currentRole: $currentRole,
            fields: $fields,
            actor: $actor,
            user: $user,
            isGuestSubmission: $isGuestSubmission,
            event: $event,
            captureTimezone: $captureTimezone,
            venueChoice: $venueChoice,
            venue: $venue,
            postedVenueIsGone: $postedVenueIsGone,
            wantsClaim: $wantsClaim,
            mayClaimExisting: $mayClaimExisting,
            participants: $participants,
            tickets: $tickets,
            mayEditTickets: $mayEditTickets,
            ticketExtrasAllowed: $ticketExtrasAllowed,
            seatingAllowed: $seatingAllowed,
            presetLocked: $presetLocked,
            appliedPreset: $appliedPreset,
            presetOwningRole: $presetOwningRole,
            keptNotNamed: $keptNotNamed,
            pictures: $pictures,
            addonPictures: $addonPictures,
        );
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

    private function applyOrderCustomFields(EventFields $fields, $currentRole, ?Event $event): void
    {
        // Per-order questions (the event's own custom_fields) are Pro. The form shows their editor
        // only on Pro and does not post them below it, but this method stored whatever was posted,
        // so the API or a hand-made post set them on a Free schedule. The plan that counts is the
        // current schedule's OR the event's own (as for sponsors below), and a request that does not
        // carry the field changes nothing: a Free save leaves stored questions as they are.
        if ($fields->has('custom_fields')) {
            $orderFieldsOwnRole = $event?->exists ? (new EventSelling($event))->ticketingRole() : null;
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
            $fields->merge([
                'custom_fields' => CustomFieldNames::complete(json_decode($fields->input('custom_fields'), true), $event?->custom_fields ?: [], $currentRole),
            ]);
        }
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
        if ($input->keep !== null && $input->event) {
            return KeepUnsent::apply($input->fields, $input->event, $input->schedule, $input->keep, $input->actor);
        }

        return [];
    }
}
