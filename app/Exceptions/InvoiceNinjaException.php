<?php

namespace App\Exceptions;

/**
 * Thrown when Invoice Ninja, or a proxy in front of it, rejects an API request.
 *
 * The message is safe to show to the account owner who configured the integration: it
 * carries the HTTP status, the curl error, or Invoice Ninja's own "message" field, never
 * the API token. reasonKey() names a messages.* string describing the likely cause so the
 * UI can show a plain language explanation above the technical detail.
 *
 * nothingWasMade() is for a call that asks Invoice Ninja to make something a person can pay: true only
 * when it is certain that the call made nothing.
 *
 * Extends \Exception so the existing catch (\Exception) blocks at every call site
 * (TicketCheckoutController, GiftCardController, InvoiceNinjaController) keep working.
 */
class InvoiceNinjaException extends \Exception
{
    public function __construct(string $message, private string $reasonKey = 'invoiceninja_error_generic', private bool $nothingWasMade = false)
    {
        parent::__construct($message);
    }

    public function reasonKey(): string
    {
        return $this->reasonKey;
    }

    /**
     * The call never reached Invoice Ninja, or was turned away before anything was written. False when
     * that is not known: no answer in time, an answer cut off, an error of its own or a page nobody can
     * read may each come after the invoice was made and mailed.
     */
    public function nothingWasMade(): bool
    {
        return $this->nothingWasMade;
    }
}
