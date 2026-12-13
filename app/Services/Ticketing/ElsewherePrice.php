<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;

/**
 * The price an organizer types under "Tickets elsewhere" (the event sold on another site), which
 * may be a range: `ticket_price` is the lowest, `ticket_price_max` the highest ("60 - 80":
 * presale and door, or several types on the other site). The top is optional, and is stored only
 * above the lowest price: one price is `ticket_price` alone, with `ticket_price_max` null.
 * `ticket_price_from` ("Starting price") marks a price with no known top ("From 60"); it is kept
 * only beside a price above zero and no top.
 *
 * What the range SAYS is EventPrices::elsewherePrice(), worded by the same rule as tickets sold
 * here (EventPrices::priceWording()). Whatever needs one number (a slug, a coupon's base, the
 * growth export) keeps reading `ticket_price`, the lowest.
 */
final class ElsewherePrice
{
    /** The rule for the top, on every door that takes one (the event form, guest submit, AI import). */
    public static function rules(): array
    {
        return ['ticket_price_max' => ['nullable', 'numeric', 'min:0', 'max:9999999999']];
    }

    /**
     * rules() and check() on their own, for a door that validates a bare request (guest submit, the
     * AI import's save). Throws a ValidationException keyed `ticket_price_max`.
     */
    public static function validate(array $input): void
    {
        ValidatorFacade::make($input, self::rules(), [], ['ticket_price_max' => __('messages.ticket_price_max')])
            ->after(fn (Validator $validator) => self::check($validator, $input))
            ->validate();
    }

    /**
     * Refuses a top with no lowest price, and a top below it. $input is what was sent;
     * $storedPrice answers the event's own lowest price, for a request that does not send one
     * (asked only then).
     */
    public static function check(Validator $validator, array $input, ?callable $storedPrice = null): void
    {
        $max = $input['ticket_price_max'] ?? null;
        if ($max === null || $max === '' || ! is_numeric($max) || $validator->errors()->has('ticket_price_max')) {
            return;
        }

        $min = array_key_exists('ticket_price', $input) ? $input['ticket_price'] : ($storedPrice ? $storedPrice() : null);
        if ($min === null || $min === '') {
            $validator->errors()->add('ticket_price_max', __('messages.ticket_price_max_needs_min'));
        } elseif (is_numeric($min) && (float) $max < (float) $min) {
            $validator->errors()->add('ticket_price_max', __('messages.ticket_price_max_below_min'));
        }
    }

    /**
     * Whether a price as a source writes it is a starting price with no top: "from £60", "ab 60 €",
     * "desde 60", "vanaf €60", "£60+". Read by the AI import and the flyer maker.
     */
    public static function saysFrom(string $price): bool
    {
        return preg_match('/^\W*(?:from|starting\s+(?:at|from)|ab|desde|dès|à\s+partir\s+de|a\s+partir\s+de|a\s+partire\s+da|vanaf|alates|от|من|החל\s+מ|מ־)(?=[\s\d\p{Sc}])|[\d,.]+\s*\p{Sc}?\s*\+/iu', trim($price)) === 1;
    }

    /**
     * Keeps the stored pair one of the two shapes: a top equal to the lowest price is one price,
     * and a top with no lowest price beside it (the price cleared, "Not needed" pressed, a preset
     * applied) goes with it. Read raw, because a blank would fail the decimal cast on the way out.
     */
    public static function settle(Event $event): void
    {
        $max = $event->getAttributes()['ticket_price_max'] ?? null;
        $min = $event->getAttributes()['ticket_price'] ?? null;
        $hasMin = $min !== null && $min !== '' && is_numeric($min);

        if ($max !== null && ($max === '' || ! is_numeric($max) || ! $hasMin || (float) $max <= (float) $min)) {
            $event->ticket_price_max = null;
        }

        // "Starting price" says the top is unknown: it goes with a top typed beside it (a range
        // already says "From" where room is short), and with no price, or a free one ("From Free"
        // is not a thing).
        if ($event->ticket_price_from && (! $hasMin || (float) $min <= 0 || $event->ticket_price_max !== null)) {
            $event->ticket_price_from = false;
        }
    }
}
