<?php

namespace App\Services\Ticketing;

use App\Exceptions\BusinessException;

/**
 * A refusal raised from inside an order's transaction (the stock check, the pricing, the seat
 * claim, the sale's date, an RSVP's house), which has to throw so the transaction rolls back.
 * CheckOut and Rsvp catch it and return the CheckOutRefused it carries, which the door words.
 *
 * A BusinessException so anything that catches those still does. Its message is the code, not
 * text for a person: the words are the door's.
 */
final class CheckOutRefusal extends BusinessException
{
    public function __construct(public readonly CheckOutRefused $refusal)
    {
        parent::__construct($refusal->code);
    }

    public static function because(string $code, array $params = []): self
    {
        return new self(new CheckOutRefused($code, $params));
    }
}
