<?php

namespace App\Services\Payments;

use App\Models\Event;
use App\Models\Sale;
use App\Utils\UrlUtils;

/**
 * What somebody at a checkout is shown next, and what their session is told on the way: a gateway
 * says it, and the door that called the gateway does it (App\Support\PaymentDoor). So a driver
 * never builds an answer or touches the session, and what it decided can be read off the value.
 *
 * Three ways on: an address, the form of its own that a gateway is posted (Payfast), or back to the
 * page the order was sent from with everything still typed in it.
 */
final class NextPage
{
    /**
     * @param  array<string, mixed>  $data  the view's
     * @param  array<string, string>  $flash  said on the next page, by session key
     * @param  ?Sale  $landed  back from paying: the session notes when, and "Confirming" reads it
     * @param  ?Sale  $bought  every leg of it is emptied out of the guest cart
     * @param  ?Sale  $reached  an order that got to its end, for the guest funnel
     * @param  bool  $placed  ... because placing it was the end, whatever its payment
     * @param  ?Sale  $cancelled  backed out of: the event page says so once
     */
    private function __construct(
        public readonly ?string $url = null,
        public readonly ?string $view = null,
        public readonly array $data = [],
        public readonly array $flash = [],
        public readonly ?Sale $landed = null,
        public readonly ?Sale $bought = null,
        public readonly ?Sale $reached = null,
        public readonly bool $placed = false,
        public readonly ?Sale $cancelled = null,
    ) {}

    public static function at(string $url): self
    {
        return new self(url: $url);
    }

    /**
     * A page of the gateway's own making. Whatever it holds is sent as it is drawn: a signed field
     * that is rewritten on its way out (ResolveCustomDomain) no longer matches its signature.
     *
     * @param  array<string, mixed>  $data
     */
    public static function form(string $view, array $data): self
    {
        return new self(view: $view, data: $data);
    }

    /** Back to the form the order was sent from, with what was typed and why it was refused. */
    public static function refused(string $error): self
    {
        return new self(flash: ['error' => $error]);
    }

    /**
     * Where a ticket buyer goes when the payment page is behind them: the order page for an order
     * over several events, that leg's own ticket otherwise.
     *
     * Every leg keeps its own ticket page and its own scannable QR, so the order page is the only
     * surface that says the other legs exist at all. Dropping a multi-event buyer on one ticket
     * hides the rest of what they just paid for.
     */
    public static function landing(Sale $sale, Event $event, bool $isEmbed = false): self
    {
        $url = $sale->isOrderPrimary()
            ? route('ticket.order', ['order_id' => UrlUtils::encodeId($sale->id), 'secret' => $sale->secret])
            : route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);

        return new self(url: $isEmbed ? $url.'?embed=true' : $url, landed: $sale, bought: $sale, reached: $sale);
    }

    /** Said once on the page they get to, under the session key that page reads. */
    public function saying(string $key, string $message): self
    {
        return $this->with(['flash' => [$key => $message] + $this->flash]);
    }

    /** They are back from paying, on a page that is not a ticket's: nothing leaves the cart, no order is counted. */
    public function afterPaying(Sale $sale): self
    {
        return $this->with(['landed' => $sale]);
    }

    /** They backed out, and the sale was let go for it. */
    public function afterCancelling(Sale $sale): self
    {
        return $this->with(['cancelled' => $sale]);
    }

    /** The order counts as placed whatever page comes next: a gateway that leaves by its own way says so itself. */
    public function withOrderPlaced(Sale $sale): self
    {
        return $this->with(['reached' => $sale, 'placed' => true]);
    }

    /** @param  array<string, mixed>  $changes */
    private function with(array $changes): self
    {
        return new self(...$changes + get_object_vars($this));
    }
}
