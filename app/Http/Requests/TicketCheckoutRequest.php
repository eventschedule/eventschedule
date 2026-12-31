<?php

namespace App\Http\Requests;

use App\Actions\Ticketing\CheckOutInput;
use App\Http\Sessions\PromoterTrails;
use App\Http\Sessions\SeatHoldToken;
use App\Models\Event;
use App\Models\User;
use App\Rules\NoFakeEmail;
use App\Rules\NotBlocklisted;
use App\Rules\ValidTurnstile;
use App\Services\Ticketing\PromoterLinks;
use App\Utils\UrlUtils;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

class TicketCheckoutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('tickets')) {
            $this->merge([
                'tickets' => array_filter($this->tickets, fn ($qty) => $qty > 0),
            ]);
        }

        if (is_array($this->input('legs'))) {
            $this->merge([
                'legs' => array_map(function ($leg) {
                    if (isset($leg['tickets']) && is_array($leg['tickets'])) {
                        $leg['tickets'] = array_filter($leg['tickets'], fn ($qty) => $qty > 0);
                    }

                    return $leg;
                }, $this->input('legs')),
            ]);
        }
    }

    /** True when the buyer is paying for several events in one checkout. */
    private function isMultiLeg(): bool
    {
        return is_array($this->input('legs')) && $this->input('legs') !== [];
    }

    /**
     * Validation fails before the controller runs, so the cart's marker has to be set here too -
     * otherwise a refused cart checkout looks, to the panel, exactly like the single-event form on
     * the same page failing, and the panel would either steal those errors or ignore its own.
     */
    protected function failedValidation(Validator $validator)
    {
        if ($this->isMultiLeg()) {
            session()->flash('cart_submitted', true);
        }

        parent::failedValidation($validator);
    }

    /**
     * The events this checkout touches. One for a single-event purchase, several for a cart.
     *
     * Rules that are per-event on the form - the phone field in particular - become the union
     * across legs: if any event asks, the buyer is asked; if any requires, it is required.
     */
    private function checkoutEvents(): Collection
    {
        $ids = $this->isMultiLeg()
            ? collect($this->input('legs'))->pluck('event_id')
            : collect([$this->event_id]);

        // Scalars only: this runs while the rules are still being built, so nothing has rejected a
        // crafted legs[0][event_id][]=x yet, and UrlUtils::decodeId() is untyped - an array reaches
        // Sqids and throws a TypeError, turning a bad request into a 500.
        return $ids->filter(fn ($id) => is_string($id) || is_numeric($id))
            ->map(fn ($id) => Event::find(UrlUtils::decodeId($id)))
            ->filter()
            ->values();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'cf-turnstile-response' => [new ValidTurnstile],
            // The single-event path reaches Carbon the same way the legs do, via
            // canSellTickets(), so it needs the same scalar guard.
            'event_date' => ['nullable', 'string', 'max:10'],
            // Presence means "pay monthly". Everything about whether that is ALLOWED is decided
            // server-side in checkout(); this only keeps a hand-posted value to a scalar.
            'installments' => ['nullable', 'string', 'max:1'],

        ];

        // The mandate has to be genuinely given, not merely displayed. The checkbox used to carry
        // no name at all, so it was never submitted and only disabled the button in the browser -
        // while createPlan() stamped mandate_accepted_at unconditionally. That made the one
        // artefact defending a disputed charge a record we could not stand behind.
        //
        // Applied conditionally rather than as `nullable|accepted|required_with`: `nullable` does
        // NOT exempt `accepted`, so that form rejected every ordinary checkout in the app.
        if ($this->filled('installments')) {
            $rules['installments_consent'] = ['accepted'];
        }

        $events = $this->checkoutEvents();
        $event = $events->first();

        if ($events->contains(fn ($candidate) => $candidate->ask_phone)) {
            $rules['phone'] = $events->contains(fn ($candidate) => $candidate->require_phone)
                ? ['required', 'string', 'max:50']
                : ['nullable', 'string', 'max:50'];
        }

        if ($this->isMultiLeg()) {
            // Capped: checkoutEvents() below resolves one Event per leg, and checkout() then
            // row-locks every leg's tickets inside a single transaction. Unbounded, one request
            // could hold ticket locks across arbitrarily many events for as long as it ran.
            $rules['legs'] = ['required', 'array', 'min:1', 'max:20'];
            $rules['legs.*.event_id'] = ['required', 'string'];
            $rules['legs.*.tickets'] = ['required', 'array', 'min:1'];
            $rules['legs.*.tickets.*'] = ['integer', 'min:1'];
            // Nullable: a one-time event legitimately posts none, and legs()
            // falls back to the event's own start date. Typed, because it is handed straight to
            // Carbon by canSellTickets() -> getStartDateTime() BEFORE checkout()'s try block, so
            // an array here was an uncaught TypeError. legs() already guards
            // event_id against exactly this; event_date was missed.
            $rules['legs.*.event_date'] = ['nullable', 'string', 'max:10'];
            $rules['legs.*.promo_code'] = ['nullable', 'string', 'max:50'];
        } else {
            // Payment link mode: tickets are selected on Invoice Ninja, not here. It cannot appear
            // in a cart at all - LegGate::check() refuses Invoice Ninja outright.
            $isPaymentLink = $event
                && $event->payment_method === 'invoiceninja'
                && $event->user->invoiceninja_mode === 'payment_link';

            if (! $isPaymentLink) {
                $rules['tickets'] = ['required', 'array'];
                $rules['tickets.*'] = ['integer', 'min:1'];
            }
        }

        $rules['addons'] = ['nullable', 'array'];
        $rules['addons.*'] = ['integer', 'min:0'];

        $rules['gift_card_code'] = ['nullable', 'string', 'max:20'];

        // A donation (EventSelling::offersDonations()). Only its shape here: the event's own limits, its
        // currency's decimals and whether it asks at all are LegGate::check()'s.
        $rules['donation_amount'] = ['nullable', 'numeric', 'min:0', 'max:100000000'];
        $rules['legs.*.donation_amount'] = ['nullable', 'numeric', 'min:0', 'max:100000000'];

        if (! auth()->user() && $this->create_account && config('app.hosted')) {
            $rules['email'] = ['required', 'string', 'email', 'max:255', 'unique:'.User::class, new NoFakeEmail, new NotBlocklisted];
            $rules['password'] = ['required', 'string', 'min:8'];
            $rules['terms'] = ['accepted'];
        }

        // Individual tickets: validate guest data
        if ($event && $event->individual_tickets && $this->has('guests') && is_array($this->guests) && count($this->guests) > 1) {
            $rules['guests.*.name'] = ['required', 'string', 'max:255'];
            $rules['guests.*.email'] = ['required', 'string', 'email', 'max:255'];
            if ($event->ask_phone) {
                $rules['guests.*.phone'] = $event->require_phone
                    ? ['required', 'string', 'max:50']
                    : ['nullable', 'string', 'max:50'];
            }
        }

        return $rules;
    }

    /**
     * True when the request carried legs[], the cart's shape. Keyed on that, not on the leg COUNT:
     * a one-item cart posts through the same panel and deserves the same treatment, while the flat
     * single-event form is normalised into one leg and must keep its aborts.
     */
    public function isCart(): bool
    {
        return $this->isMultiLeg();
    }

    /**
     * The checkout read as one leg per event.
     *
     * Without legs[] this returns a single leg built from the flat fields - every request the
     * single-event form has ever sent - so the multi-leg path is additive rather than a rewrite of
     * the wire format.
     *
     * Order-level fields (name, email, phone, gift card, account creation) stay on the request;
     * only what differs per event lives here. Was ResolveLegs::resolveCheckoutLegs() (S1.2).
     */
    public function legs(): array
    {
        $raw = $this->input('legs');

        if (! is_array($raw) || $raw === []) {
            $raw = [[
                'event_id' => $this->input('event_id'),
                'event_date' => $this->input('event_date'),
                'tickets' => $this->input('tickets', []),
                'addons' => $this->input('addons', []),
                'guests' => $this->input('guests', []),
                'event_custom_values' => $this->input('event_custom_values', []),
                'ticket_custom_values' => $this->input('ticket_custom_values', []),
                'guest_ticket_custom_values' => $this->input('guest_ticket_custom_values', []),
                'promo_code' => $this->input('promo_code'),
                'donation_amount' => $this->input('donation_amount'),
            ]];
        }

        return array_map(fn ($leg) => [
            // Scalar or nothing: an array here would reach UrlUtils::decodeId() and throw.
            'event_id' => is_array($leg) && (is_string($leg['event_id'] ?? null) || is_numeric($leg['event_id'] ?? null))
                ? $leg['event_id']
                : null,
            'event_date' => $leg['event_date'] ?? null,
            'tickets' => array_filter((array) ($leg['tickets'] ?? []), fn ($qty) => (int) $qty > 0),
            'addons' => (array) ($leg['addons'] ?? []),
            'guests' => (array) ($leg['guests'] ?? []),
            'event_custom_values' => (array) ($leg['event_custom_values'] ?? []),
            'ticket_custom_values' => (array) ($leg['ticket_custom_values'] ?? []),
            'guest_ticket_custom_values' => (array) ($leg['guest_ticket_custom_values'] ?? []),
            'promo_code' => $leg['promo_code'] ?? null,
            'donation' => is_numeric($leg['donation_amount'] ?? null) ? max(0.0, (float) $leg['donation_amount']) : 0.0,
        ], array_values($raw));
    }

    /**
     * The one place the web door builds the CheckOut Action's input, once LegGate has passed the
     * legs and any stub account is open.
     *
     * The attribution is read HERE, after the stub account: opening one forgets the session's
     * utm_* keys, so a sale made beside a new account has always taken the cookie's.
     *
     * @param  list<array>  $legs  LegGate::check()'s legs, each with its Event
     */
    public function toInput(array $legs, string $subdomain, ?User $user, ?string $language): CheckOutInput
    {
        $utm = $this->session()->get('utm_params', []);
        if (empty($utm) && $this->cookie('utm_params')) {
            $utm = json_decode($this->cookie('utm_params'), true) ?? [];
        }

        $trail = PromoterTrails::read($this);
        $promoterLinkIds = [];
        foreach ($legs as $leg) {
            $promoterLinkIds[$leg['event']->id] = PromoterLinks::linkFor($trail, $leg['event'])?->id;
        }

        // Asked only where a leg has seats to claim: SeatHoldToken::of() gives a visitor without one a
        // fresh token, which is what the claim has always been handed.
        $seated = collect($legs)->contains(fn ($leg) => $leg['event']->hasAllocatedSeating());

        return new CheckOutInput(
            subdomain: $subdomain,
            legs: $legs,
            user: $user,
            name: $this->input('name'),
            email: $this->input('email'),
            phone: $this->input('phone'),
            language: $language,
            adConsent: consent_granted('marketing', $this),
            utm: $utm,
            promoterLinkIds: $promoterLinkIds,
            seatHoldToken: $seated ? SeatHoldToken::of($this) : null,
            audienceOptIn: $this->boolean('audience_opt_in'),
            giftCardCode: $this->gift_card_code,
            isCart: $this->isCart(),
        );
    }
}
