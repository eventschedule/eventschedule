<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\EventInterest;
use App\Models\Role;
use App\Models\User;
use App\Services\Payments\PaymentGatewayDriver;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\Razorpay\RazorpayClient;
use Illuminate\Support\ViewErrorBag;

/**
 * What the Payment row of the event form's Tickets tab and "Tickets elsewhere" start from
 * (resources/js/pages/event-edit/EventPayment.vue and EventTicketsElsewhere.vue): which gateways
 * this owner has connected and which of them can take the event's currency, what the row says
 * when none can, the currencies, their words and what the server refused in them. The event's
 * fields are the form's (the data island's event, laid over by a refused save in event/edit),
 * because the row's summary, the presets and the save bar read them too; so does the band above
 * the ticket types, which reads paymentRowWarning, and the presets read selectableGateways.
 */
final class TicketPaymentEditor
{
    public readonly PaymentGatewayManager $paymentGateways;

    /** @var array<string, PaymentGatewayDriver> */
    public readonly array $connectedGateways;

    /** @var array<string, PaymentGatewayDriver> */
    public readonly array $selectableGateways;

    /** @var array<string, PaymentGatewayDriver> */
    public readonly array $onlineGateways;

    public readonly ?string $paymentRowWarning;

    public readonly ?PaymentGatewayDriver $storedGateway;

    /** @var array<string, array<string, bool>> */
    public readonly array $gatewayCapabilities;

    /**
     * @param  array<int, object>  $currencies  storage/currencies.json, as EventFormPage reads it
     * @param  int  $interestCount  how many asked to be told when tickets go on sale (EventFormPage)
     */
    public function __construct(private Event $event, private User $user, private Role $role, private ViewErrorBag $errors, private array $currencies, private bool $currencyLocked, private int $interestCount = 0)
    {
        $event = $this->event;
        $user = $this->user;

        // The gateway registry, consulted three ways on the Payment tab: which gateways this owner has
        // actually connected (drives the setup nudge), which of those can take this event's currency
        // (drives the dropdown), and what each one supports (drives the Vue gates further down).
        $paymentGateways = payment_gateways();
        $connectedGateways = $paymentGateways->connectedFor($user);
        $selectableGateways = $paymentGateways->availableFor($user, $event->ticket_currency_code);

        // Connected is not the same question as usable HERE. connectedFor() is currency-blind, so an owner
        // whose only gateway cannot settle this event's currency - Payfast is rand-only, and a selfhost
        // install can supply it to everyone from .env - passes the "has connected something" test while the
        // dropdown offers nothing but cash. Without this they would be shown a healthy-looking form and
        // publish a paid event that can only be settled by hand.
        $onlineGateways = array_diff_key($selectableGateways, ['cash' => true]);

        // What the Tickets tab's Payment row says when a price has nowhere to go: the same two questions,
        // in the same order, as the Payment pane it opens. "Connect Stripe" is wrong advice for an owner
        // who IS connected to something that cannot take this currency, so it is never sent to one.
        $paymentRowWarning = null;
        if (! $connectedGateways) {
            $paymentRowWarning = __('messages.connect_stripe_to_get_paid');
        } elseif (! $onlineGateways && ! ($user->stripe_account_id && ! $user->stripe_completed_at)) {
            $paymentRowWarning = __('messages.no_payment_method_for_currency', ['currency' => $event->ticket_currency_code]);
        }

        // The saved method when it is no longer on offer - currency changed after saving, or the gateway
        // was disconnected. Computed here rather than inside the select because the select itself has to
        // render for it: with nothing connected the whole block is otherwise hidden, leaving the stale
        // value invisible AND unchangeable, which is the state this is meant to rescue.
        $storedGateway = null;
        if ($event->payment_method && ! array_key_exists($event->payment_method, $selectableGateways)) {
            $candidate = $paymentGateways->get($event->payment_method);
            // isSelectableForEvents() keeps this aligned with the in: rule on the form request, which is
            // built from selectableKeys() - otherwise a future non-selectable driver would render an
            // option the request then rejects with no field-level message.
            $storedGateway = ($candidate && $candidate->isSelectableForEvents()) ? $candidate : null;
        }
        $gatewayCapabilities = $paymentGateways->capabilityMap();

        $this->paymentGateways = $paymentGateways;
        $this->connectedGateways = $connectedGateways;
        $this->selectableGateways = $selectableGateways;
        $this->onlineGateways = $onlineGateways;
        $this->paymentRowWarning = $paymentRowWarning;
        $this->storedGateway = $storedGateway;
        $this->gatewayCapabilities = $gatewayCapabilities;
    }

    /** Both components' values and the currencies they share, under one key of the island (its lines are a budget). */
    public function setup(): array
    {
        return [
            'currencies' => array_map(fn ($currency) => ['value' => $currency->value, 'label' => $currency->label], $this->currencies),
            'payment' => $this->payment(),
            'elsewhere' => $this->elsewhere(),
        ];
    }

    private function payment(): array
    {
        // Which of the three the row opens with, asked in the order the page always asked: nothing
        // connected, a Stripe account still being verified, nothing that can take this currency.
        $notice = null;
        if (! $this->connectedGateways) {
            $notice = 'connect';
        } elseif ($this->user->stripe_account_id && ! $this->user->stripe_completed_at) {
            $notice = 'verifying';
        } elseif (! $this->onlineGateways) {
            $notice = 'currency';
        }
        $paypalSandbox = ! empty($this->paymentGateways->get('paypal')?->credentialsFor($this->user)['paypal_sandbox']);
        $razorpayTest = RazorpayClient::isTestKey($this->paymentGateways->get('razorpay')?->credentialsFor($this->user)['razorpay_key_id'] ?? null);

        // A notice's words are sent only where it is shown, as the page printed only those: it says
        // nothing that does not apply.
        $noticeWords = match ($notice) {
            'connect' => $this->words(['connect_stripe_to_get_paid', 'connect_stripe_to_get_paid_body', 'connect_stripe', 'connect_stripe_reload_hint']),
            'verifying' => $this->words(['stripe_verifying']),
            'currency' => [
                'no_payment_method_for_currency' => __('messages.no_payment_method_for_currency', ['currency' => $this->event->ticket_currency_code]),
                'no_payment_method_for_currency_body' => __('messages.no_payment_method_for_currency_body', ['currency' => $this->event->ticket_currency_code]),
            ],
            default => [],
        };

        return [
            'notice' => $notice,
            'paypalSandbox' => $paypalSandbox,
            'razorpayTest' => $razorpayTest,
            'showMethod' => (bool) ($this->connectedGateways || $this->storedGateway),
            // Ordered by config('payments.gateways'), as selectableGateways is.
            'methods' => array_values(array_map(fn (string $key) => ['value' => $key, 'label' => $this->selectableGateways[$key]->label($this->user)], array_keys($this->selectableGateways))),
            'stored' => $this->storedGateway ? ['value' => $this->event->payment_method, 'label' => $this->storedGateway->label($this->user)] : null,
            'connected' => (bool) $this->connectedGateways,
            'currencyLocked' => $this->currencyLocked,
            'capabilities' => $this->gatewayCapabilities,
            'contentDir' => content_dir($this->role),
            'manageUrl' => route('profile.edit').'#section-payment-methods',
            'errors' => [
                'ticket_currency_code' => $this->errors->get('ticket_currency_code'),
            ],
            'words' => $this->words([
                'payment_method', 'manage_payment_methods', 'currency', 'payment_instructions',
                'label_optional_suffix', 'payment_instructions_help', 'installments_label', 'pro', 'installments_help',
                'installment_count', 'installment_count_help', 'installment_final_days_before', 'installment_final_days_before_help',
                'installment_min_order_amount', 'installment_min_order_amount_help',
                'installments_does_not_fit', 'installment_preview', 'due_today',
            ]) + $noticeWords
                + ($paypalSandbox ? $this->words(['paypal_test_mode_warning']) : [])
                + ($razorpayTest ? $this->words(['razorpay_test_mode_warning']) : [])
                + ($this->storedGateway ? $this->words(['payment_method_unavailable']) : [])
                + ($this->currencyLocked ? $this->words(['currency_locked_after_sales']) : []),
        ];
    }

    private function elsewhere(): array
    {
        return [
            'currencyLocked' => $this->currencyLocked,
            'errors' => [
                'ticket_price_max' => $this->errors->get('ticket_price_max'),
                'ticket_currency_code' => $this->errors->get('ticket_currency_code'),
                'coupon_code' => $this->errors->get('coupon_code'),
                'coupon_discount' => $this->errors->get('coupon_discount'),
                'external_sale_state' => $this->errors->get('external_sale_state'),
            ],
            'interest' => $this->interest(),
            'words' => $this->words([
                'registration_url', 'registration_url_help', 'price', 'ticket_price_max', 'ticket_price_max_placeholder',
                'ticket_price_from', 'ticket_price_from_help', 'external_price_help',
                'ticket_status', 'ticket_status_on_sale', 'ticket_status_not_yet', 'sold_out',
                'ticket_status_not_yet_help', 'ticket_status_card_off_help', 'announce_list_link', 'coupon_code', 'label_optional_suffix', 'discount', 'coupon_discount_help',
            ]) + ($this->currencyLocked ? $this->words(['currency_locked_after_sales']) : []),
        ];
    }

    /**
     * What the Ticket status row of "Tickets elsewhere" says about the "Tell me when tickets go on
     * sale" card: whether the creator schedule's switch is on (EventSelling::offersInterestCapture()
     * reads the CREATOR's), where it is when this person may change it, how many are waiting, and how
     * many the "on sale" mail would reach when the status moves from Not on sale yet to On sale
     * (those not yet told; app:send-event-interest-mail).
     */
    private function interest(): array
    {
        /** @var Role|null $creator */
        $creator = $this->event->creatorRole ?? $this->role;
        $waiting = null;
        $willEmail = null;
        if ($this->event->exists && $this->interestCount > 0) {
            $waiting = trans_choice('messages.event_interest_waiting_count', $this->interestCount, ['count' => $this->interestCount]);
            $untold = EventInterest::where('event_id', $this->event->id)->confirmed()->whereNull('tickets_notified_at')->distinct()->count('email');
            $willEmail = $untold > 0 ? trans_choice('messages.ticket_status_will_email', $untold, ['count' => $untold]) : null;
        }

        $cardOn = (bool) $creator?->show_event_interest;

        return [
            'cardOn' => $cardOn,
            // Where the switch is, said only while it is off and only to someone who may turn it on
            // (the form's own schedule is one the person edits: EventController asked).
            'settingsUrl' => ! $cardOn && $creator && $creator->subdomain
                && ($creator->id === $this->role->id || $this->user->isEditor($creator->subdomain))
                ? route('role.edit', ['subdomain' => $creator->subdomain]).'#engagement-tab-mailing-list' : null,
            // The status the event was saved with ('' is On sale), which the save bar measures against.
            'savedState' => (string) ($this->event->exists ? $this->event->getOriginal('external_sale_state') : ''),
            'waiting' => $waiting,
            'willEmail' => $willEmail,
        ];
    }

    /** @param  list<string>  $keys */
    private function words(array $keys): array
    {
        $words = [];
        foreach ($keys as $key) {
            $words[$key] = __('messages.'.$key);
        }

        return $words;
    }
}
