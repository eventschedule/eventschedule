<?php

namespace App\Services\Payments;

use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\DB;

/**
 * One payment gateway, as far as the rest of the app is concerned.
 *
 * An abstract class rather than a bare interface on purpose: nearly every question the app asks a
 * gateway has a sensible answer for a plain redirect-and-notify gateway, which is what most of them
 * are. A new driver declares its key, its label, whether it is configured and how a checkout starts,
 * and inherits the rest. That is the difference between adding a gateway being one class and being
 * the five-endpoint copy-paste job it used to be.
 *
 * The capability methods below exist because each one replaced a hardcoded payment-method string
 * somewhere in a blade, a query or a validation rule. When adding a capability, put it here rather
 * than reaching for another in_array() at the call site - the whole point is that call sites stop
 * naming gateways.
 */
abstract class PaymentGatewayDriver
{
    // ---------------------------------------------------------------- identity

    /**
     * The value stored in events.payment_method and sales.payment_method. Both are MySQL enums, so a
     * new key needs an ALTER on both before it can be selected or sold.
     */
    abstract public function key(): string;

    /**
     * What the owner sees in the event Payment dropdown, e.g. "Payfast - MyStore". Includes the
     * connected account name where the gateway knows it, because owners connect more than one
     * gateway and the bare product name is not enough to tell them apart.
     */
    abstract public function label(?User $owner): string;

    /**
     * Does this owner have working credentials?
     *
     * This is where hosted-versus-selfhost divergence belongs. Stripe is the example: hosted checks
     * the owner's completed Connect onboarding, selfhost checks whether the installation has
     * platform keys at all.
     */
    abstract public function isConfiguredFor(?User $owner): bool;

    // ------------------------------------------------------------ capabilities

    /**
     * False for the provenance markers. sales.payment_method also carries 'rsvp' and 'import', which
     * describe where a row came from rather than how it gets paid, and must never appear in the
     * event Payment dropdown or an API validation rule.
     */
    public function isSelectableForEvents(): bool
    {
        return true;
    }

    /**
     * Does this gateway have to be connected before it can be used?
     *
     * False only for cash, and the distinction is load-bearing. Cash is always selectable, but an
     * owner who has connected nothing must still see the "connect a gateway to get paid" nudge
     * rather than a dropdown whose only entry is cash - which is why the event form asks two
     * separate questions: what can I offer (includes cash) and has this owner set anything up
     * (does not).
     */
    public function needsCredentials(): bool
    {
        return true;
    }

    public function supportsCurrency(string $currencyCode): bool
    {
        return true;
    }

    /**
     * Gateway-imposed bounds on a single payment, in major units, as [min, max] with null for "no
     * bound". Enforced before the owner can pick the gateway and before a buyer is sent to it, so a
     * gateway with a floor (Payfast will not take under R5) fails as a setup error rather than as an
     * unexplained rejection on the gateway's own page.
     *
     * @return array{0: float|null, 1: float|null}
     */
    public function amountLimits(string $currencyCode): array
    {
        return [null, null];
    }

    /**
     * Can several events be bought in one payment?
     *
     * Only rails that settle a whole multi-event order in a single transaction qualify. Invoice
     * Ninja does not: its invoice and payment-link modes are both per event.
     */
    public function supportsCart(): bool
    {
        return false;
    }

    /**
     * Can a buyer come back to an unpaid sale and finish paying it? False for cash, which is settled
     * in person and has nothing for the buyer to return to.
     */
    public function canResumePayment(?Sale $sale = null): bool
    {
        return true;
    }

    /**
     * Can the buyer be back from paying BEFORE this sale is marked paid?
     *
     * True for a rail whose confirmation reaches us on its own, separately from the buyer's
     * return (a webhook, an ITN): the buyer arrives on their ticket a moment ahead of it, and for
     * that moment the sale is still unpaid though they have just paid. The ticket page asks this
     * so it can say "Confirming your payment" and look again, instead of stamping NOT PAID across
     * the code of somebody who has their receipt open in the next tab.
     *
     * It takes the sale because a rail can settle on the return itself and still leave one row
     * waiting (PayPal: a capture under review).
     */
    public function awaitsConfirmation(Sale $sale): bool
    {
        return false;
    }

    /**
     * Does paying navigate the buyer to a third-party page?
     *
     * Embedded ticket widgets need to know: a checkout form inside someone else's iframe has to
     * break out with target="_top" or the gateway's page renders in a widget-sized box, and many
     * gateways refuse to be framed at all. Deliberately separate from canResumePayment() even though
     * the two agree on every gateway today - an on-site modal would resume without redirecting.
     */
    public function redirectsOffsite(): bool
    {
        return true;
    }

    /**
     * Can this gateway charge a stored card later, unattended? Installments depend on it, which is
     * why they are Stripe-only today.
     */
    public function supportsInstallments(): bool
    {
        return false;
    }

    /**
     * Can this gateway send money back programmatically?
     *
     * False by default, and the default is the honest answer for most rails here: cash never took
     * money through us, a payment link is a redirect we hear nothing back from, and Payfast and
     * Invoice Ninja could refund in principle but neither client implements it. A gateway that
     * says false gets "Mark as refunded" in the UI instead of "Refund", so an owner is never told
     * money moved when it did not.
     */
    public function supportsRefunds(): bool
    {
        return false;
    }

    /**
     * Can it refund PART of a charge? Separate from supportsRefunds() because the UI has to decide
     * whether to offer an amount field at all, and a gateway can perfectly well do one and not the
     * other.
     */
    public function supportsPartialRefunds(): bool
    {
        return false;
    }

    /**
     * The gateway-side identifier a refund for this sale would be issued against, or null if there
     * is not a usable one.
     *
     * Asked of the driver rather than derived from sales.payment_method at the call site, because
     * the payment method is NOT sufficient to decide refundability. Marking a sale paid by hand
     * writes the translated string __('messages.manual_payment') into transaction_reference, and
     * the selfhost checkout.session.completed path can leave it null - so a row can read
     * payment_method = 'stripe' and carry nothing a gateway could act on. Only the driver knows
     * what its own references look like.
     *
     * $leg is set when refunding one installment: a plan is N charges with their own references,
     * and the sale's single transaction_reference cannot identify them.
     */
    public function refundReferenceFor(Sale $sale, ?SaleInstallment $leg = null): ?string
    {
        return null;
    }

    /**
     * Send $amount back, returning the gateway's own refund id.
     *
     * $currency is the code the money was TAKEN in, snapshotted onto the sale_refunds row at claim
     * time. Always prefer it over $sale->event->ticket_currency_code: an owner may edit the event's
     * currency after a sale, and that field is what scales the minor units. Editing USD to JPY made
     * a $10.00 Stripe refund compute round(10 * 1) = 10 minor units, so $0.10 went back and the
     * ledger recorded $10. Null falls back to the event, for any caller that has no claim in hand.
     *
     * A null $amount means the WHOLE charge, which is not the same as passing the sale's expected
     * total: an `amount_mismatch` sale is parked precisely because what arrived was not what we
     * asked for, so only the gateway knows what there is to give back.
     *
     * Called AFTER the claiming transaction has committed and with no row lock held - holding one
     * across a gateway round trip is what SaleSettlementService's comment forbids. $idempotencyKey
     * is the claim row's key, so a retried HTTP request settles once.
     *
     * Throws on failure; SaleRefundService decides whether the failure was definite or unknown.
     */
    public function refund(Sale $sale, ?float $amount, string $idempotencyKey, ?SaleInstallment $leg = null, ?string $currency = null): string
    {
        throw new \LogicException(static::class.' does not support refunds.');
    }

    /**
     * Was a failed refund a definite refusal, or an outcome we cannot rule out?
     *
     * SaleRefundService asks this BEFORE its own catch ladder, which names Stripe's exception
     * classes literally. Any driver built on Laravel's Http client throws RequestException or
     * ConnectionException - both plain \Exception subclasses - so without this hook every one of
     * its failures, definite refusals included, would fall through to the conservative
     * \Throwable arm and be parked. A parked claim holds its amount forever: refundableRemaining()
     * is permanently reduced and the sale can never be refunded through the app again, though
     * nothing moved.
     *
     * Return 'fail' only when the gateway ANSWERED and refused. Return 'park' whenever the request
     * might have arrived. Getting it wrong in the 'fail' direction is how one refund becomes two,
     * which is why the default is to decide nothing and leave the existing ladder in charge.
     *
     * @return string|null 'fail', 'park', or null to defer
     */
    public function classifyRefundFailure(\Throwable $e): ?string
    {
        return null;
    }

    /**
     * Does the owner write their own instructions for how to pay, rather than the gateway collecting
     * the money? Cash only.
     */
    public function usesPaymentInstructions(): bool
    {
        return false;
    }

    /**
     * Should unpaid sales on this rail be auto-expired to give the seats back?
     *
     * False for cash: a cash order is settled at the door, sometimes long after the window, so
     * releasing it would cancel a sale the organizer is still expecting to collect. See
     * ReleaseTickets, which used to spell this out as `payment_method != 'cash'` in two queries.
     */
    public function expiresUnpaidSales(): bool
    {
        return true;
    }

    /**
     * May an owner pick this gateway for a paid appointment type?
     *
     * Every booking is an event of its own, so a gateway that sets something up per event leaves
     * one behind for every booking. False where that is so.
     */
    public function supportsAppointments(): bool
    {
        return true;
    }

    /**
     * Hours an unpaid appointment booking holds its slot before app:release-tickets frees it
     * (copied to events.expire_unpaid_tickets when the booking is made). Zero never releases.
     *
     * A payment that arrives after the release does not bring the booking back - the slot may
     * already be someone else's - so a gateway whose confirmation can come late must hold at least
     * that long. The default suits a gateway that confirms within the checkout or soon after it.
     */
    public function appointmentHoldHours(): int
    {
        return $this->expiresUnpaidSales() ? 1 : 0;
    }

    /**
     * When refund() is given a null amount, does this gateway send back what is LEFT of the
     * capture, or the WHOLE original capture?
     *
     * Stripe reads an omitted amount as the unrefunded balance, so omitting it after a partial is
     * both safe and preferable: it is the only way to refund the remainder of a charge whose
     * earlier claim we PARKED, where we genuinely do not know whether the money moved and naming
     * our own figure would under-refund the buyer.
     *
     * PayPal reads it as the whole capture and refuses one that has already been partly refunded,
     * so on that rail the same omission turns "refund the remaining 70" into a request for the
     * original 100 and a 422 - leaving a sale that can never reach `refunded` through the UI.
     *
     * True here because it is the older behaviour and the one every gateway but PayPal wants;
     * SaleRefundService names the figure explicitly for anything that answers false.
     */
    public function omittedRefundAmountMeansRemainder(): bool
    {
        return true;
    }

    /**
     * The specific instruments this gateway can be told to offer, as code => translated label.
     *
     * Non-empty means the owner may narrow it - Payfast can be pinned to card, Instant EFT, Capitec
     * Pay and so on. Empty means the gateway decides, which is the common case.
     *
     * @return array<string, string>
     */
    public function paymentTypes(): array
    {
        return [];
    }

    // ----------------------------------------------------------- settings form

    /**
     * @return list<CredentialField>
     */
    public function credentialFields(): array
    {
        return [];
    }

    /**
     * Validation rules for the credentialFields() payload, keyed by field name. $owner is whose
     * form it is: a secret they have already stored may be left blank.
     *
     * @return array<string, mixed>
     */
    public function credentialRules(?User $owner): array
    {
        return [];
    }

    /**
     * An already-translated sentence shown above the credentials form, or null. Typically where to
     * find these values in the gateway's own dashboard.
     */
    /**
     * 'required' on a first connect, 'nullable' once a value is stored - the blank-means-unchanged
     * convention the credentials form uses for every secret.
     *
     * Lives here rather than on one driver because every credential-form gateway needs it: it was
     * private on PayfastGateway until PayPal became the second caller.
     */
    protected function requiredUnlessStored(string $field, ?User $owner): string
    {
        return $owner?->{$field} ? 'nullable' : 'required';
    }

    public function credentialHelp(): ?string
    {
        return null;
    }

    // ------------------------------------------------------- credential resolution

    /**
     * Credentials the INSTALLATION supplies on behalf of every owner, keyed by credentialFields()
     * name, or [] when this gateway is owner-configured only.
     *
     * The selfhost answer to "one merchant account for the whole install". Stripe has had this since
     * the beginning - STRIPE_PLATFORM_SECRET makes every owner able to charge - but it was hardcoded
     * into User::canAcceptStripePayments() rather than expressed as a capability, so Payfast (issue
     * #113) shipped without it and a selfhost operator had to hand their merchant key to every user.
     *
     * A driver implementing this MUST return [] when config('app.hosted'): on a hosted install the
     * money has to reach the event owner's own account, never the operator's.
     *
     * Read config() here, do not memoize into a property. PaymentGatewayManager is a singleton, so a
     * driver instance outlives any config change - the same trap PlatformCurrency::flush() exists for.
     *
     * @return array<string, mixed>
     */
    public function platformCredentials(): array
    {
        return [];
    }

    /**
     * Has this owner supplied a complete set of their own?
     *
     * Every credentialFields() entry marked required. Distinct from isConfiguredFor(), which asks the
     * broader question "can this owner take money" and is satisfied by the installation's credentials
     * too - the settings form needs this narrower one, or it offers to unlink credentials the owner
     * never entered.
     */
    public function hasOwnCredentials(?User $owner): bool
    {
        if (! $owner) {
            return false;
        }

        $required = array_filter($this->credentialFields(), fn (CredentialField $field) => $field->required);

        // No required fields means there is nothing an owner could have supplied that would make this
        // their account, so they have not. Covers both a gateway that declares no fields at all
        // (Stripe, Invoice Ninja and Payment Link all connect through a settingsView() of their own)
        // and a hypothetical one whose every field is optional, which would otherwise be reported as
        // owner-configured for everybody.
        if ($required === []) {
            return false;
        }

        foreach ($required as $field) {
            // The RAW column, not the cast value. EncryptedString::get() swallows a DecryptException
            // and returns null, so an owner whose secrets were encrypted under a previous APP_KEY -
            // rotated, or a database restored into a different install - would read as an owner who
            // never connected anything, and credentialsFor() would quietly settle their sales into
            // the installation's account. "Did they store one" is a question about the row, not
            // about whether we can still read it.
            //
            // blank() rather than a truthiness test, so a legal value of "0" counts as present.
            // PayfastSignature says the same of a passphrase of "0", twice.
            if (blank($owner->getRawOriginal($field->name))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The credentials to start a new checkout with: the owner's own if complete, else the
     * installation's, else null when this gateway cannot take money for them at all.
     *
     * ALL-OR-NOTHING, never a field-by-field merge. A merchant id from one account paired with a
     * passphrase from another produces a signature that verifies against nothing, which is a payment
     * taken and a ticket never issued.
     *
     * Null for a null owner, deliberately: no owner, no credentials. The settings tab strip calls
     * label(null) to get the bare product name, and resolving that to the installation's set would
     * put the connected account (or "Test mode") on a tab that is meant to say only "Payfast".
     *
     * @return array<string, mixed>|null
     */
    public function credentialsFor(?User $owner): ?array
    {
        if (! $owner) {
            return null;
        }

        if ($this->hasOwnCredentials($owner)) {
            $own = [];

            foreach ($this->credentialFields() as $field) {
                $own[$field->name] = $owner->{$field->name};
            }

            foreach ($this->credentialFields() as $field) {
                // Stored, but it does not decrypt. Refuse outright rather than falling through to the
                // installation's set: this owner HAS an account, and quietly settling their sales into
                // somebody else's is far worse than not offering the gateway - which is exactly what
                // happened before installation-wide credentials existed.
                if ($field->required && blank($own[$field->name])) {
                    return null;
                }
            }

            return $own;
        }

        return $this->platformCredentials() ?: null;
    }

    /**
     * Every credential set that may legitimately settle this owner's payments, owner-first.
     *
     * Normally one. Two only where an installation set exists AND the owner has their own, which
     * matters for a gateway whose notification can arrive hours after checkout: an owner who connects
     * their own account while an Instant EFT is still clearing would otherwise have that payment
     * verified against a passphrase it was never signed with, and the buyer would be charged for a
     * ticket that is never issued.
     *
     * @return list<array<string, mixed>>
     */
    public function candidateCredentials(?User $owner): array
    {
        if (! $owner) {
            return [];
        }

        $sets = [];

        if ($resolved = $this->credentialsFor($owner)) {
            $sets[] = $resolved;
        }

        $platform = $this->platformCredentials();

        if ($platform && $platform !== ($sets[0] ?? null)) {
            $sets[] = $platform;
        }

        return $sets;
    }

    /**
     * Persist validated credentials. The default writes each declared field straight onto the owner,
     * which is all a form-based gateway needs; encryption is handled by the model's casts rather
     * than here, so a driver never sees ciphertext.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveCredentials(User $owner, array $input): ?string
    {
        foreach ($this->credentialFields() as $field) {
            if (! array_key_exists($field->name, $input)) {
                continue;
            }

            $value = $input[$field->name];

            // A blank secret means "leave it alone", so an owner can correct a merchant id without
            // retyping a key they cannot read back. Same sentinel the Invoice Ninja form uses.
            if ($field->isSecret() && ($value === null || $value === '')) {
                continue;
            }

            // Multi-selects arrive as an array of checked values and are stored as a comma list, with
            // empty meaning "no restriction" rather than "nothing allowed".
            if ($field->type === 'multiselect') {
                $value = implode(',', array_intersect(
                    array_map('strval', (array) $value),
                    array_keys($field->options),
                ));
            }

            if ($field->type === 'toggle') {
                $value = (bool) $value;
            }

            $owner->{$field->name} = $value;
        }

        $owner->save();

        return null;
    }

    /**
     * Clear this gateway's credentials. The default nulls every declared field.
     */
    public function disconnect(User $owner): void
    {
        foreach ($this->credentialFields() as $field) {
            $owner->{$field->name} = $field->type === 'toggle' ? false : null;
        }

        $owner->save();
    }

    /**
     * A blade partial for gateways whose connect flow is not a form, or null to use the generic
     * credentialFields() tab. Stripe (OAuth) and Invoice Ninja (validate then register a webhook)
     * are the only two that need this.
     */
    public function settingsView(): ?string
    {
        return null;
    }

    /**
     * What the Payment Methods row says after "Connected" for an owner's own credentials, beyond
     * that they are there: test keys, a missing optional part that costs something. Each entry is
     * already translated; the row joins them. Empty by default.
     *
     * @return list<string>
     */
    public function settingsStatusNotes(?User $owner): array
    {
        return [];
    }

    // ---------------------------------------------------------------- checkout

    /**
     * Whether there is anywhere to send a buyer who owes this owner money. Asked by the CheckOut
     * Action before the order is committed, so an order nobody could ever pay is never written. Only
     * for what a driver knows for certain without calling anybody; what it learns from a provider is
     * refuseCheckout()'s, which gives the seats back.
     */
    public function canSendToPay(?User $owner): bool
    {
        return true;
    }

    /**
     * Send the buyer to pay.
     *
     * Says where the buyer goes next (NextPage) and leaves the going to the door. Not simply an
     * address, because not every gateway is reachable by a 302: Payfast needs a signed POST, so its
     * driver asks for a self-submitting form.
     *
     * The default collects nothing online and simply lands the buyer on their ticket, leaving the
     * sale unpaid for the owner to settle in person. That is cash's real behaviour, so CashGateway
     * needs no override; any gateway that actually takes money must provide one.
     */
    public function startCheckout(CheckoutContext $context): NextPage
    {
        return $this->purchaseLanding($context->sale, $context->event, $context->isEmbed);
    }

    /**
     * Where the buyer lands on the way back from a successful payment.
     *
     * The default assumes the gateway's own callback is what settles the sale, which is the safe
     * assumption: a return URL is a browser redirect the buyer can tamper with, replay or simply
     * never reach. Drivers that also learn something authoritative here (Stripe reads the session to
     * stamp the reference) override it.
     */
    public function handleReturn(BuyerReturn $return, Sale $sale): NextPage
    {
        return $this->purchaseLanding($sale, $sale->event, $return->isEmbed);
    }

    /**
     * Buyer abandoned the payment: release the seats and put them back on the tickets page.
     */
    public function handleCancel(BuyerReturn $return, Sale $sale): NextPage
    {
        // A booking keeps its hold. The guest goes back to the booking's own page, which says the
        // payment was cancelled and nothing was charged, how long the time is held, and offers to
        // pay again or cancel - as a Stripe booking always has (its cancel_url is that page). The
        // hold lapses on its own clock (ReleaseTickets). No landing is marked: Payfast always
        // reports awaitsConfirmation(), and a landing would say "Confirming your payment" to
        // somebody who has just backed out.
        if ($sale->event?->appointment_type_id) {
            return NextPage::at($this->appointmentManageUrl($sale).'?payment=cancelled');
        }

        $expired = DB::transaction(function () use ($sale) {
            $locked = Sale::lockForUpdate()->find($sale->id);
            if (! $locked || $locked->status !== 'unpaid') {
                return false;
            }

            $locked->status = 'expired';
            $locked->save();

            return true;
        });

        if ($expired) {
            AuditService::log(AuditService::SALE_EXPIRED, $sale->user_id, 'Sale', $sale->id,
                ['status' => 'unpaid'], ['status' => 'expired'],
                $this->key().'_abandon:event_id:'.$sale->event_id);
        }

        $event = $sale->event;

        // Unconditional: the ticket surfaces handle a closed gate themselves. The embed renders
        // its "not available" state, and the guest page falls through to Add to Calendar. Dropping
        // the param instead would land an embedded buyer on the whole schedule grid inside the
        // ticket iframe, because ?embed=true alone selects role/show-guest-embed.
        $url = $event->getGuestUrl($sale->subdomain, $sale->event_date).'?tickets=true';

        // Same courtesy handleReturn() extends: an embedded buyer who cancels should land back in an
        // embedded page, not the full guest site.
        if ($return->isEmbed) {
            $url .= '&embed=true';
        }

        // The page is told only by the request that let the sale go (PaymentReturns::flashCancelled()).
        return $expired ? NextPage::at($url)->afterCancelling($sale) : NextPage::at($url);
    }

    // -------------------------------------------------------------- settlement

    /**
     * The gateway calling us back to report a payment. $sale is null for account-level callbacks
     * that are not addressed to one sale, in which case the driver resolves it from the payload.
     * Nobody is on the other end to be shown a page or told anything through a session.
     *
     * Default is a 204 so an unimplemented gateway acknowledges rather than making the provider
     * retry forever.
     */
    public function handleWebhook(WebhookNotice $notice, ?Sale $sale): WebhookAnswer
    {
        return WebhookAnswer::received();
    }

    /**
     * Which owner an account-level callback belongs to, for gateways whose webhook is registered
     * once per merchant account rather than per sale. Compare shared secrets with hash_equals here,
     * never a plain string compare.
     */
    public function resolveOwnerFromWebhook(WebhookNotice $notice, ?Sale $sale = null): ?User
    {
        return null;
    }

    // --------------------------------------------------------------- reporting

    /**
     * Deep link to this payment in the gateway's own dashboard, for the admin sales table, or null
     * when the gateway has no such page. The driver owns the format of its own
     * sales.transaction_reference, which is the column this reads.
     */
    public function referenceUrl(Sale $sale): ?string
    {
        return null;
    }

    // ----------------------------------------------------------------- helpers

    /**
     * Give back the seats of a sale the buyer can never complete.
     *
     * A driver that refuses a checkout AFTER the CheckOut Action committed the sale rows must call this,
     * or the inventory is held indefinitely: SaleTicket::created already incremented `sold`, the only
     * release is SaleObserver's status transition off `unpaid`, and ReleaseTickets sweeps by event
     * opt-in (events.expire_unpaid_tickets defaults to 0) so it will never come back on its own.
     */
    protected function releaseAbandonedSale(Sale $sale, string $reason): void
    {
        $released = DB::transaction(function () use ($sale) {
            $locked = Sale::lockForUpdate()->find($sale->id);

            if (! $locked || $locked->status !== 'unpaid') {
                return false;
            }

            // SaleObserver turns this into the seat and gift-card restore.
            $locked->status = 'expired';
            $locked->save();

            return true;
        });

        if ($released) {
            AuditService::log(AuditService::SALE_EXPIRED, $sale->user_id, 'Sale', $sale->id,
                ['status' => 'unpaid'], ['status' => 'expired'], $reason.':event_id:'.$sale->event_id);
        }
    }

    /**
     * Refuse a checkout this gateway cannot start, with a message for the buyer.
     *
     * A ticket sale gives its seats back first (releaseAbandonedSale()) and returns the buyer to the
     * form. A booking keeps its hold and goes back to its own page, which offers to pay again: its
     * event always carries a hold that ReleaseTickets sweeps, so nothing is held forever, and a
     * refusal is often a passing one (PayPal's API timing out) that used to cancel a booking the
     * guest had kept by backing out. No landing is marked, or Payfast would say "Confirming".
     */
    protected function refuseCheckout(Sale $sale, string $reason, string $message): NextPage
    {
        if ($sale->event?->appointment_type_id) {
            return NextPage::at($this->appointmentManageUrl($sale))->saying('error', $message);
        }

        $this->releaseAbandonedSale($sale, $reason);

        return NextPage::refused($message);
    }

    protected function appointmentManageUrl(Sale $sale): string
    {
        return route('appointments.manage', [
            'event_id' => UrlUtils::encodeId($sale->event_id),
            'secret' => $sale->secret,
        ]);
    }

    /** Where the buyer lands when the payment page is behind them: their ticket, or the booking's own page. */
    protected function purchaseLanding(Sale $sale, Event $event, bool $isEmbed = false): NextPage
    {
        // An appointment booking has no ticket to show. Its page is the secret manage URL, which
        // reads the sale as it now stands: confirming, confirmed, pending approval, or still
        // awaiting payment. The landing is marked for its "Confirming your payment" state; the rest
        // of what a landing says belongs to ticket checkout. A booking never counts checkout_start,
        // so a checkout_done here would be an end with no beginning in the guest funnel, and it
        // never goes through the guest cart.
        if ($event->appointment_type_id) {
            return NextPage::at($this->appointmentManageUrl($sale).'?new=1')->afterPaying($sale);
        }

        return NextPage::landing($sale, $event, $isEmbed);
    }
}
