<?php

namespace App\Http\Requests;

use App\Actions\Events\Save\FaqRows;
use App\Actions\Events\SaveEventInput;
use App\Http\Requests\Concerns\ValidatesCouponDiscount;
use App\Http\Requests\Concerns\ValidatesEventCustomFields;
use App\Http\Requests\Concerns\ValidatesVenueFields;
use App\Models\Role;
use App\Services\Events\EventTranslationEdits;
use App\Services\Events\FlyerHandoff;
use App\Services\Ticketing\ElsewherePrice;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Utils\MoneyUtils;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventCreateRequest extends FormRequest
{
    use ValidatesCouponDiscount, ValidatesEventCustomFields, ValidatesVenueFields;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return array_merge([
            // Each max matches its column exactly - see Event::CLAMPED_COLUMNS, which a schema
            // test holds against the live widths. Length only, deliberately not 'url': only the
            // length is wrong today, whereas a format rule would start rejecting the scheme-less
            // values that currently save. Same reasoning as roles.website in RoleUpdateRequest.
            // agenda_ai_prompt is pointedly absent: it is a hidden input carried by every event
            // save, so a rule on it would reject someone editing tickets with a page-top message
            // naming a field that is not on screen. Its ceiling is the model saving hook instead.
            'event_url' => ['nullable', 'string', 'max:500'],
            'terms_url' => ['nullable', 'string', 'max:255'],
            'donations_enabled' => ['sometimes', 'boolean'],
            'donation_custom' => ['sometimes', 'boolean'],
            'donation_amounts' => ['nullable', 'array', 'max:3'],
            // Text, not numeric: an owner who writes "5,50" is understood (SaveEvent).
            'donation_amounts.*' => ['nullable', 'string', 'max:20'],
            'donation_line' => ['nullable', 'string', 'max:120'],
            'coupon_code' => ['nullable', 'string', 'max:255'],
            'event_password' => ['nullable', 'string', 'max:255'],

            // The dropdown constrains this client-side, but the stored value must be a real
            // registry key: an arbitrary string would fail the MySQL enum write anyway, and a
            // provenance marker like 'rsvp' must never be selectable. Currency fit is deliberately
            // NOT validated here - a stored method can legitimately outlive a currency change, and
            // the checkout-time guards are the authority on whether it can actually charge.
            'payment_method' => ['nullable', 'string', 'in:'.implode(',', payment_gateways()->selectableKeys())],
            // One of the currencies the pickers offer. The column takes any string and the value is
            // printed back on this form and on every price, so a made-up one is refused, not stored.
            // A select locked after a sale posts nothing, and the API has its own rule.
            'ticket_currency_code' => ['nullable', 'string', Rule::in(MoneyUtils::currencyCodes())],
            // Ticket presets (App\Services\Ticketing\TicketPresets): one string each, or a hand-made list would be
            // a 500 where it is read as one.
            'ticket_preset_id' => ['nullable', 'string', 'max:64'],
            'ticket_preset_name' => ['nullable', 'string', 'max:100'],
            'ticket_panel' => ['nullable', 'in:full,presets'],
            'name' => ['required', 'string', 'max:255'],

            'flyer_image_url' => ['image', 'max:2500'],
            // The flyer, under the name its input has. The rule above never ran for it, so the only
            // check was SaveEvent's own, made after the event had been written: a new
            // event was created and then reported as refused, and Save pressed again made a second.
            // The same two questions it asks, and no size limit: a large photo is resized, not refused.
            'flyer_image' => ['nullable', 'file', 'extensions:jpg,jpeg,png,gif,webp', 'mimetypes:image/jpeg,image/png,image/gif,image/webp'],

            'addons.*.url' => ['nullable', 'url', 'max:2000'],
            'addon_image_data.*' => ['nullable', 'string', 'max:3500000'],

            'venue_email' => ['nullable', 'email', 'max:255'],
            'venue_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{1,14}$/'],
            'members.*.phone' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{1,14}$/'],
        ], $this->couponDiscountRules($this->input('coupon_discount_type')),
            $this->venueFieldRules(), $this->eventCustomFieldRules(),
            // A correction to the automatic translation (the Translation row under About).
            EventTranslationEdits::rules(), FaqRows::rules(), ElsewherePrice::rules(), ElsewhereSaleState::rules());
    }

    public function messages(): array
    {
        return FaqRows::messages();
    }

    /** A price range under "Tickets elsewhere": a top needs a price, and is not below it. */
    public function withValidator($validator): void
    {
        $validator->after(fn ($validator) => ElsewherePrice::check($validator, $this->all()));
    }

    public function attributes(): array
    {
        return $this->eventCustomFieldAttributes() + ['ticket_price_max' => __('messages.ticket_price_max')];
    }

    /**
     * The save this form asks for: a new event on the schedule in the address, following the new
     * schedules it names, times read in the zone that schedule captures them in. Every part is
     * taken from this request (App\Actions\Events\SaveEvent builds each from it).
     */
    public function toInput(Role $role): SaveEventInput
    {
        // A flyer handed over by the flyer maker (FlyerHandoff) is saved as an upload would be.
        $ownFlyer = $this->hasFile('flyer_image') || $this->filled('ai_flyer_image') || $this->filled('clone_flyer_image');
        $flyer = FlyerHandoff::fileToSave($this->input('handoff_flyer'), $ownFlyer);

        return SaveEventInput::fromRequest($role, $this, null, true, $role->captureTimezone(), flyer: $flyer, faqs: FaqRows::fromForm($this->boolean('faqs_submitted'), $this->input('faqs')));
    }
}
