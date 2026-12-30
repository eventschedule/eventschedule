<?php

namespace App\Actions\Events\Save;

use App\Actions\Events\SaveEvent;
use App\Models\Event;
use App\Models\Role;
use App\Models\SeatingPlan;
use App\Models\TicketPreset;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\DefaultCategory;
use App\Services\Events\EventTranslationEdits;
use App\Services\Events\EventUrls;
use App\Services\Events\SlugPatternUtils;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Ticketing\ElsewherePrice;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\TicketPresets;
use App\Utils\MoneyUtils;
use App\Utils\SlugUtils;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Lays what was sent over an event's columns, none of them saved yet: the answers to the schedule's
 * questions, the form's fields held to what the plan allows, the visibility, the start in UTC, the
 * address and the recurrence (a step of App\Actions\Events\SaveEvent, moved from it).
 */
final class FillEvent
{
    public function __construct(private ApplyRecurrence $applyRecurrence, private EventPictures $eventPictures) {}

    /**
     * Returns a preset the form named that is new to the event, for WriteEvent to check against the
     * tickets once they are saved.
     */
    public function handle(PreparedEvent $save, Event $event, bool $isNewEvent, ?Role $venue): ?TicketPreset
    {
        [$fields, $currentRole] = [$save->fields, $save->currentRole];

        $keepOtherScheduleCustomFieldValues = $this->applyCustomFieldValues($fields, $currentRole, $event);

        // Not the columns only the server writes: see SERVER_OWNED_FIELDS.
        $event->fill($fields->except(SaveEvent::SERVER_OWNED_FIELDS));

        // A person's corrections to the automatic translation (the Translation row under About).
        // Only a signed-in person's: the guest forms and the imports correct nothing. Absent says
        // nothing, so an API update or a form without the row keeps every correction.
        if (auth()->check()) {
            EventTranslationEdits::apply($event, $fields);
        }

        $presetToConfirm = $this->linkTicketPreset($fields, $event, $save->appliedPreset, $save->presetLocked, $save->mayEditTickets, $save->presetOwningRole);

        $this->recordCustomFieldValuesOwner($fields, $event, $currentRole, $keepOtherScheduleCustomFieldValues);

        $this->coerceBooleanFlags($fields, $event);

        $this->guardSeatingPlan($event, $currentRole, $save->seatingAllowed);

        $this->scrubTicketExtras($fields, $event, $save->ticketExtrasAllowed);

        $this->applyDefaultCategory($event, $isNewEvent, $currentRole);

        $this->applyVisibility($event, $currentRole);

        $this->anchorStartsAt($event, $save->captureTimezone, $venue, $save->user);

        $this->applySlug($fields, $event, $isNewEvent, $currentRole, $venue);

        $this->applyRecurrence->handle($save->input->recurrence ?? RecurrenceChoice::fromFields($fields), $event);

        $this->applyFanSettings($fields, $event, $currentRole);

        $this->eventPictures->putOn($event, $save->pictures);

        return $presetToConfirm;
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

    /**
     * The preset the event's tickets came from. Returns a preset the form named that is new to the
     * event, which WriteEvent::confirmTicketPreset() checks against the tickets once they are saved.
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

    private function applyDefaultCategory(Event $event, bool $isNewEvent, $currentRole): void
    {
        if ($isNewEvent && ! $event->category_id && $currentRole) {
            $defaultId = DefaultCategory::idFor($currentRole);
            if ($defaultId) {
                $event->category_id = $defaultId;
            }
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
            $event->starts_at = self::inUtc($event->starts_at, $timezone);
            $event->timezone = $timezone;
        } else {
            // No time means no meaningful capture timezone; never persist a client-supplied value
            // ('timezone' is fillable for backup round-tripping).
            $event->timezone = null;
        }
    }

    /** The start as it was entered, on a clock in this timezone, as it is stored. */
    public static function inUtc($startsAt, $timezone): string
    {
        return Carbon::createFromFormat('Y-m-d H:i:s', $startsAt, $timezone)->setTimezone('UTC')->format('Y-m-d H:i:s');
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
}
