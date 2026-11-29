<?php

namespace App\Http\Controllers;

use App\Actions\Ticketing\CheckOut;
use App\Actions\Ticketing\CheckOutRefused;
use App\Exceptions\BusinessException;
use App\Http\Requests\TicketCheckoutRequest;
use App\Models\AnalyticsEventsDaily;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Rules\NoFakeEmail;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\InstallmentService;
use App\Services\Payments\CheckoutContext;
use App\Services\Payments\PaymentGatewayDriver;
use App\Services\PromoterLinks;
use App\Services\SaleSettlementService;
use App\Services\Ticketing\AudienceOptIn;
use App\Services\Ticketing\Checkout\LegGate;
use App\Services\Ticketing\SaleDate;
use App\Services\WebhookService;
use App\Utils\GuestFunnel;
use App\Utils\HoneypotUtils;
use App\Utils\MoneyUtils;
use App\Utils\TurnstileUtils;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stripe\StripeClient;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class TicketCheckoutController extends Controller
{
    public function checkout(TicketCheckoutRequest $request, $subdomain)
    {
        // Honeypot. withInput() matters: a bare back() on a false positive returns the
        // buyer to an emptied form with no explanation, and the next click looks dead.
        if (HoneypotUtils::isTripped($request)) {
            return back()->withInput()->with('error', __('messages.invalid_request'));
        }

        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = Role::findForGuestOrFail($subdomain);
        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        // The language the buyer read this schedule's page in, which every mail about the order
        // follows (Sale::guestLanguage()).
        $guestLanguage = Sale::languageFromRequest($request, $role);

        // One leg per event in the cart. A request without legs[] is a single leg built from the
        // flat fields, which is every request the single-event form has ever sent.
        $legs = $request->legs();

        // A cart's refusals name the leg at fault and keep the buyer on the page; the flat
        // single-event form keeps its aborts (LegGate::check()).
        $isCart = $request->isCart();

        // Marks this request as the cart's, so the panel only claims errors it actually caused.
        // $errors is a shared bag and the single-event form on the same page posts to this same
        // route, so without a marker its validation errors surfaced inside the cart popover.
        // Flashed once here rather than at each refusal, so no bail-out path can forget it; on a
        // successful checkout it rides to the ticket page, which does not render the cart.
        if ($isCart) {
            session()->flash('cart_submitted', true);
        }

        $legs = LegGate::check($legs, $role, $isMemberOrAdmin, $isCart);

        if ($legs instanceof CheckOutRefused) {
            return $this->refused($legs);
        }

        $event = $legs[0]['event'];

        if (! $user && $request->create_account && config('app.hosted')) {

            $utmParams = session('utm_params', []);

            // Fall back to cookie if session has no UTM data
            if (empty($utmParams) && $request->cookie('utm_params')) {
                $utmParams = json_decode($request->cookie('utm_params'), true) ?? [];
            }

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'timezone' => $event->user->timezone,
                'language_code' => $event->user->language_code,
                'utm_source' => $utmParams['utm_source'] ?? null,
                'utm_medium' => $utmParams['utm_medium'] ?? null,
                'utm_campaign' => $utmParams['utm_campaign'] ?? null,
                'utm_content' => $utmParams['utm_content'] ?? null,
                'utm_term' => $utmParams['utm_term'] ?? null,
                'referrer_url' => session('utm_referrer_url') ?? $request->cookie('utm_referrer_url'),
                'landing_page' => session('utm_landing_page') ?? $request->cookie('utm_landing_page'),
                'signup_intent' => 'ticket',
            ]);

            session()->forget(['utm_params', 'utm_referrer_url', 'utm_landing_page']);

            // Record the consent the form just took, as Actions\Accounts\RegisterUser does: the Terms
            // say creating an account is accepting them, so the account carries when it happened.
            if ($request->boolean('terms')) {
                $user->forceFill(['terms_accepted_at' => now()])->save();
            }

            // No follower link: buying a ticket is not following the schedule, and followers get its
            // newsletters. The checkout's own unticked "Email me updates" box is the way onto its list.
        }

        $outcome = app(CheckOut::class)->handle($request->toInput($legs, $subdomain, $user, $guestLanguage));

        if ($outcome instanceof CheckOutRefused) {
            return $this->refused($outcome);
        }

        GuestFunnel::count('checkout_start', $request, $subdomain);

        $sale = $outcome->sale;
        $total = $outcome->total;
        $isEmbed = $request->boolean('embed');

        if ($outcome->settled) {
            return $this->redirectToPurchaseLanding($sale, $event, $isEmbed);
        } else {
            // Installment plan, created HERE rather than inside the pricing transaction above.
            // A gift card can zero an order, in which case the branch above marks the sale paid
            // and returns - a plan created earlier would be left `active` forever, with
            // installments that are never charged, against a sale that owes nothing.
            //
            // Every eligibility condition is re-derived from the database. The guest form's copy
            // of this logic is a convenience for the buyer, never the authority.
            if ($request->filled('installments')
                && payment_gateways()->get($event->payment_method)?->supportsInstallments()
                && count($legs) === 1) {

                $installments = app(InstallmentService::class);
                $currency = $event->ticket_currency_code ?: 'USD';
                $hasPass = $sale->saleTickets->contains(fn ($st) => $st->ticket?->is_pass);

                $reason = $hasPass
                    ? 'messages.installments_not_offered'
                    : $installments->ineligibleReason($event, (float) $total, $currency, $sale->event_date);

                if ($reason === null) {
                    $installments->createPlan(
                        $sale, $event, (float) $total, $currency,
                        $request->ip(), $request->boolean('installments_consent'),
                    );
                }
            }

            // Every gateway drives its own checkout. This used to be a switch on a payment-method
            // string with one arm per rail, each arm's body a few hundred lines further down this
            // file; the bodies now live with their drivers.
            //
            // An unknown method falls back to cash, exactly as the switch's default always did:
            // CashGateway inherits the base startCheckout(), which lands the buyer on their ticket
            // with the sale left unpaid. Reachable for a legacy row whose method an installation has
            // since removed from config('payments.gateways').
            $gateway = payment_gateways()->get($event->payment_method)
                ?? payment_gateways()->get('cash');

            return $gateway->startCheckout(new CheckoutContext($sale, $event, $subdomain, $isEmbed));
        }
    }

    /**
     * A refusal from LegGate, CheckOut or Rsvp, worded for the web: the single-event form's
     * visibility failures abort, a cart's leg is named and marked, and everything else goes back
     * to the form with its message.
     */
    private function refused(CheckOutRefused $refusal)
    {
        return match ($refusal->code) {
            CheckOutRefused::HIDDEN => abort(404),
            CheckOutRefused::NOT_ON_SCHEDULE => abort(403),
            CheckOutRefused::CART_LEG_UNAVAILABLE => $this->refuseCartLeg($refusal->leg, $refusal->event?->translatedName()),
            CheckOutRefused::CART_LEG_NEEDS_OWN_CHECKOUT => $this->refuseCartLeg($refusal->leg, $refusal->event->translatedName(), 'messages.cart_event_needs_own_checkout'),
            default => back()->withInput()->with('error', match ($refusal->code) {
                CheckOutRefused::DONATION_OUT_OF_RANGE => __('messages.donation_out_of_range', [
                    'min' => MoneyUtils::format($refusal->params['min'], $refusal->params['currency']),
                    'max' => MoneyUtils::format($refusal->params['max'], $refusal->params['currency']),
                ]),
                CheckOutRefused::TICKETS_NOT_AVAILABLE => __('messages.tickets_not_available'),
                CheckOutRefused::DONATION_NOT_AVAILABLE => __('messages.donation_not_available'),
                CheckOutRefused::CART_EVENTS_INCOMPATIBLE => __('messages.cart_events_incompatible'),
                CheckOutRefused::CART_PAYMENT_METHOD_UNSUPPORTED => __('messages.cart_payment_method_unsupported'),
                CheckOutRefused::SEATING_PAYMENT_LINK_UNSUPPORTED => __('messages.seating_payment_link_unsupported'),
                CheckOutRefused::RULE => $refusal->message,
                CheckOutRefused::ERROR => __('messages.error'),
            }),
        };
    }

    /**
     * Refuse a cart because one leg cannot be sold, naming the event and pointing the cart at it.
     *
     * The flashed key is what lets the panel mark the offending entry and offer to drop it. Without
     * it the buyer is told only that "something" is unavailable, and since the cart persists they
     * have to remove legs one at a time to find out which - if they even realise that is the fix.
     */
    private function refuseCartLeg(array $leg, ?string $eventName, string $messageKey = 'messages.cart_event_unavailable')
    {
        return back()
            ->withInput()
            ->with('error', __($messageKey, [
                'event' => $eventName ?: __('messages.event'),
            ]))
            ->with('cart_invalid_legs', [$leg['event_id'].'|'.(string) $leg['event_date']]);
    }

    public function rsvp(Request $request, $subdomain)
    {
        // Honeypot. See checkout() for why this returns the input.
        if (HoneypotUtils::isTripped($request)) {
            return back()->withInput()->with('error', __('messages.invalid_request'));
        }

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'event_id' => 'required|string',
            'event_date' => 'required|date_format:Y-m-d',
        ];

        $event = Event::find(UrlUtils::decodeId($request->event_id));
        if ($event && $event->ask_phone) {
            $rules['phone'] = $event->require_phone
                ? 'required|string|max:50'
                : 'nullable|string|max:50';
        }

        if ($event && $event->individual_tickets && $request->has('guests') && is_array($request->input('guests')) && count($request->input('guests')) > 1) {
            $rules['guests.*.name'] = ['required', 'string', 'max:255'];
            $rules['guests.*.email'] = ['required', 'string', 'email', 'max:255'];
            if ($event->ask_phone) {
                $rules['guests.*.phone'] = $event->require_phone
                    ? ['required', 'string', 'max:50']
                    : ['nullable', 'string', 'max:50'];
            }
        }

        $request->validate($rules);

        // Turnstile CAPTCHA validation
        if (TurnstileUtils::isActiveForRequest()) {
            $request->validate([
                'cf-turnstile-response' => 'required',
            ]);

            $turnstileValid = TurnstileUtils::verify($request->input('cf-turnstile-response'));
            if (! $turnstileValid) {
                return back()->withInput()->with('error', __('messages.turnstile_verification_failed'));
            }
        }

        if (! $event) {
            abort(404);
        }

        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = Role::findForGuestOrFail($subdomain);
        if (! $event->roles()->wherePivot('role_id', $role->id)->exists()) {
            abort(403);
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        if ($event->isMembersOnly() && ! $isMemberOrAdmin) {
            abort(404);
        }
        if ($event->is_private
            && ! $isMemberOrAdmin
            && ! ($event->isPasswordProtected() && session()->has('event_password_'.$event->id))
        ) {
            abort(404);
        }

        if (! $event->canAcceptRsvp($request->event_date)) {
            return back()->withInput()->with('error', __('messages.rsvp_unavailable'));
        }

        if (! $user && $request->create_account && config('app.hosted')) {
            $request->validate([
                'email' => ['required', 'string', 'email', 'max:255', 'unique:'.User::class, new NoFakeEmail],
                'password' => ['required', 'string', 'min:8'],
                'terms' => ['accepted'],
            ]);

            $utmParams = session('utm_params', []);
            if (empty($utmParams) && $request->cookie('utm_params')) {
                $utmParams = json_decode($request->cookie('utm_params'), true) ?? [];
            }

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'timezone' => $event->user->timezone,
                'language_code' => $event->user->language_code,
                'utm_source' => $utmParams['utm_source'] ?? null,
                'utm_medium' => $utmParams['utm_medium'] ?? null,
                'utm_campaign' => $utmParams['utm_campaign'] ?? null,
                'utm_content' => $utmParams['utm_content'] ?? null,
                'utm_term' => $utmParams['utm_term'] ?? null,
                'referrer_url' => session('utm_referrer_url') ?? $request->cookie('utm_referrer_url'),
                'landing_page' => session('utm_landing_page') ?? $request->cookie('utm_landing_page'),
                'signup_intent' => 'ticket',
            ]);

            session()->forget(['utm_params', 'utm_referrer_url', 'utm_landing_page']);

            // Record the consent the form just took, as Actions\Accounts\RegisterUser does: the Terms
            // say creating an account is accepting them, so the account carries when it happened.
            if ($request->boolean('terms')) {
                $user->forceFill(['terms_accepted_at' => now()])->save();
            }

            // No follower link: an RSVP is not following the schedule, and followers get its
            // newsletters. The form's own unticked "Email me updates" box is the way onto its list.
        }

        try {
            $sale = DB::transaction(function () use ($request, $event, $user, $subdomain, $role) {
                // Lock the event row to prevent race conditions
                $event = Event::lockForUpdate()->find($event->id);

                SaleDate::assertIsTheEvents($event, $request->event_date);

                // Check capacity
                $guests = $request->input('guests', []);
                $rsvpQuantity = $event->individual_tickets ? max(1, count($guests)) : 1;
                $rsvpSoldCount = $event->rsvpSoldCount($request->event_date);
                if ($event->rsvp_limit && ($rsvpSoldCount + $rsvpQuantity) > $event->rsvp_limit) {
                    throw new BusinessException(__('messages.rsvp_full'));
                }

                // Check for duplicate registration
                $duplicate = Sale::where('event_id', $event->id)
                    ->where('event_date', $request->event_date)
                    ->where('email', $request->email)
                    ->where('payment_method', 'rsvp')
                    ->where('status', 'paid')
                    ->where('is_deleted', false)
                    ->exists();

                if ($duplicate) {
                    throw new BusinessException(__('messages.rsvp_already_registered'));
                }

                // Check for duplicate guest registrations
                if ($event->individual_tickets && count($guests) > 1) {
                    $guestEmails = collect($guests)->pluck('email')->filter()->map(fn ($e) => strtolower(trim($e)));
                    if ($guestEmails->count() !== $guestEmails->unique()->count()) {
                        throw new BusinessException(__('messages.duplicate_guest_emails'));
                    }
                    $duplicateGuests = Sale::where('event_id', $event->id)
                        ->where('event_date', $request->event_date)
                        ->whereIn('email', $guestEmails)
                        ->where('payment_method', 'rsvp')
                        ->where('status', 'paid')
                        ->where('is_deleted', false)
                        ->exists();

                    if ($duplicateGuests) {
                        throw new BusinessException(__('messages.rsvp_already_registered'));
                    }
                }

                $sale = new Sale;
                $sale->name = $request->input('name');
                $sale->email = $request->input('email');
                $sale->phone = $request->input('phone') ? strip_tags(trim($request->input('phone'))) : null;
                $sale->event_date = $request->input('event_date');
                $sale->subdomain = $subdomain;
                $sale->event_id = $event->id;
                $sale->user_id = $user ? $user->id : null;
                $sale->secret = strtolower(Str::random(32));
                $sale->payment_method = 'rsvp';
                $sale->payment_amount = 0;
                $sale->status = 'paid';
                $sale->ad_consent = consent_granted('marketing', $request);
                // The language the guest read the page in, which their mails follow.
                $sale->language_code = Sale::languageFromRequest($request, $role);

                // Capture UTM attribution
                $utmParams = $request->session()->get('utm_params', []);
                if (empty($utmParams) && $request->cookie('utm_params')) {
                    $utmParams = json_decode($request->cookie('utm_params'), true) ?? [];
                }
                $sale->utm_source = $utmParams['utm_source'] ?? null;
                $sale->utm_medium = $utmParams['utm_medium'] ?? null;
                $sale->utm_campaign = $utmParams['utm_campaign'] ?? null;
                if (($utmParams['utm_source'] ?? null) === 'boost' && ($utmParams['utm_campaign'] ?? null)) {
                    // Verify the campaign exists before assigning it: sales.boost_campaign_id
                    // carries a foreign key, so a crafted utm_campaign that decodes to an unknown
                    // id would fail the INSERT and take the whole checkout down with it.
                    $sale->boost_campaign_id = BoostCampaign::whereKey(
                        UrlUtils::decodeId($utmParams['utm_campaign'])
                    )->value('id');
                }
                if (($utmParams['utm_source'] ?? null) === 'newsletter' && ($utmParams['utm_campaign'] ?? null)) {
                    $sale->newsletter_id = UrlUtils::decodeId($utmParams['utm_campaign']);
                }

                $sale->promoter_link_id = PromoterLinks::linkFor($request, $event)?->id;

                if (! $sale->event_date) {
                    $sale->event_date = $event->saleEventDateFromStartsAt();
                }

                // Store event-level custom field values
                $eventCustomValues = $request->input('event_custom_values', []);
                $eventCustomFields = $event->custom_fields ?? [];
                $fallbackIndex = 1;
                foreach ($eventCustomFields as $fieldKey => $fieldConfig) {
                    $index = $fieldConfig['index'] ?? $fallbackIndex;
                    $fallbackIndex++;
                    if ($index >= 1 && $index <= 10) {
                        $value = $eventCustomValues[$fieldKey] ?? null;
                        if (is_array($value)) {
                            $value = implode(', ', array_map('trim', $value));
                        }
                        if ($value !== null) {
                            $value = trim(strip_tags($value));
                        }
                        $sale->{"custom_value{$index}"} = $value;
                    }
                }

                $sale->save();

                AudienceOptIn::captureAudienceOptIn($request->boolean('audience_opt_in'), $event, $sale->email, $sale->name, $subdomain);

                // Individual RSVP: create guest sales
                if ($event->individual_tickets && $rsvpQuantity > 1 && count($guests) > 1) {
                    $sale->group_id = $sale->id;
                    $sale->save();

                    for ($g = 1; $g < count($guests); $g++) {
                        $guestData = $guests[$g];
                        $guestSale = new Sale;
                        $guestSale->name = strip_tags(trim($guestData['name'] ?? ''));
                        $guestSale->email = strip_tags(trim($guestData['email'] ?? ''));
                        $guestSale->phone = ! empty($guestData['phone']) ? strip_tags(trim($guestData['phone'])) : null;
                        $guestSale->event_date = $sale->event_date;
                        $guestSale->subdomain = $subdomain;
                        $guestSale->event_id = $event->id;
                        $guestSale->user_id = null;
                        $guestSale->secret = strtolower(Str::random(32));
                        $guestSale->payment_method = 'rsvp';
                        $guestSale->payment_amount = 0;
                        $guestSale->status = 'paid';
                        $guestSale->group_id = $sale->id;
                        $guestSale->promoter_link_id = $sale->promoter_link_id;
                        $guestSale->language_code = $sale->language_code;

                        // Copy event-level custom values from primary sale
                        for ($cv = 1; $cv <= 10; $cv++) {
                            $guestSale->{"custom_value{$cv}"} = $sale->{"custom_value{$cv}"};
                        }

                        $guestSale->save();
                    }
                }

                // Increment RSVP sold count
                $event->updateRsvpSold($request->event_date, $rsvpQuantity);

                return $sale;
            });
        } catch (QueryException $e) {
            report($e);

            return back()->withInput()->with('error', __('messages.error'));
        } catch (BusinessException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            report($e);

            return back()->withInput()->with('error', __('messages.error'));
        }

        AuditService::log(AuditService::SALE_CHECKOUT, $sale->user_id, 'Sale', $sale->id, null, null, 'rsvp:event_id:'.$event->id);
        GuestFunnel::count('checkout_start', $request, $subdomain);

        // Record RSVP sale in analytics (0 revenue)
        AnalyticsEventsDaily::incrementSale($event->id, 0);

        // Dispatch webhooks
        WebhookService::dispatch('sale.created', $sale);
        WebhookService::dispatch('sale.paid', $sale);
        if ($sale->group_id && $sale->isPrimarySale()) {
            foreach (Sale::where('group_id', $sale->id)->where('id', '!=', $sale->id)->get() as $gs) {
                WebhookService::dispatch('sale.created', $gs);
                WebhookService::dispatch('sale.paid', $gs);
            }
        }

        (new EmailService)->sendSaleConfirmationEmails($sale);

        return $this->redirectToPurchaseLanding($sale, $event, $request->boolean('embed'));
    }

    /**
     * Where a buyer lands after a purchase: the order page when the checkout covered several
     * events, that leg's own ticket otherwise.
     *
     * Every leg keeps its own ticket page and its own scannable QR, so the order page is the only
     * surface that says the other legs exist at all. Dropping a multi-event buyer on one ticket
     * hides the rest of what they just paid for - which is why every post-purchase redirect goes
     * through here rather than building a ticket.view URL by hand.
     */
    private function purchaseLandingUrl($sale, $event, bool $isEmbed = false): string
    {
        $url = $sale->isOrderPrimary()
            ? route('ticket.order', ['order_id' => UrlUtils::encodeId($sale->id), 'secret' => $sale->secret])
            : route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);

        return $isEmbed ? $url.'?embed=true' : $url;
    }

    /**
     * Redirect to the purchase landing page, telling the guest cart what was just bought.
     *
     * The cart lives in localStorage and is rendered only by the guest layout; both landing pages
     * go through x-app-layout, so the widget is not there to empty itself. Left alone, the cart
     * still holds the completed purchase on the buyer's next visit to the schedule, with a live
     * CHECKOUT button that would charge them for it a second time.
     *
     * Flashed rather than cleared unconditionally on the ticket page: a ticket link is permanent
     * and gets opened long after the fact, and re-opening an old ticket must not silently empty a
     * cart the buyer has since refilled.
     */
    private function redirectToPurchaseLanding($sale, $event, bool $isEmbed = false)
    {
        GuestFunnel::countCheckoutDone(request(), $sale);
        PaymentGatewayDriver::markLanded($sale);

        session()->flash('cart_purchased', $sale->orderLegs()->map(fn ($leg) => [
            'subdomain' => $leg->subdomain,
            'event_id' => UrlUtils::encodeId($leg->event_id),
            'event_date' => (string) $leg->event_date,
        ])->values()->all());

        return redirect($this->purchaseLandingUrl($sale, $event, $isEmbed));
    }

    public function success($subdomain, $sale_id)
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));
        $event = $sale->event;

        // Validate session_id parameter exists
        if (! request()->has('session_id')) {
            abort(404);
        }

        $isDirect = request()->query('direct') === '1';
        $verified = false;

        try {
            if ($isDirect) {
                // Self-hosted mode: Use platform Stripe keys
                $stripe = new StripeClient(config('services.stripe_platform.secret'));
                $session = $stripe->checkout->sessions->retrieve(request()->session_id);
            } else {
                // Hosted mode: Use Stripe Connect
                $stripe = new StripeClient(config('services.stripe.key'));
                $session = $stripe->checkout->sessions->retrieve(request()->session_id, [], [
                    'stripe_account' => $sale->event->user->stripe_account_id,
                ]);
            }

            // Verify the session belongs to this sale to prevent cross-sale session reuse
            $sessionSaleId = $session->metadata->sale_id ?? null;
            $verified = $sessionSaleId === UrlUtils::encodeId($sale->id);

            if (! $verified) {
                \Log::warning('Stripe session sale_id mismatch in success()', [
                    'url_sale_id' => $sale->id,
                    'session_sale_id' => $sessionSaleId,
                    'session_id' => request()->session_id,
                ]);
            } else {
                // Store the transaction reference so the webhook can find this sale,
                // but don't set status=paid or overwrite payment_amount here - the webhook
                // handles that with proper locking and amount validation
                if ($sale->status !== 'paid') {
                    $sale->transaction_reference = $session->payment_intent;
                    $sale->save();
                }

                // Backstop the installment card capture.
                //
                // Which of the two Stripe events reports this purchase is a dashboard setting we do
                // not control, and only payment_intent.succeeded carries the intent the capture needs.
                // On an install subscribed to checkout.session.completed alone, a plan was therefore
                // left with no stored card - which is silent and total: chargeDue() skips it, both
                // reminder sweeps filter it out, and the organizer collects installment 1 and nothing
                // else. This path needs no webhook at all.
                //
                // Deliberately NOT done by expanding payment_intent on the session retrieve above:
                // that value is assigned to transaction_reference a few lines up, and expanding it
                // turns a string into an object for EVERY Stripe checkout, not just these.
                app(InstallmentService::class)->captureFromSession($sale->installmentPlan, $session);
            }
        } catch (\Exception $e) {
            // Log the error but don't fail - webhook will handle payment confirmation
            \Log::warning('Stripe session retrieval failed in success(): '.$e->getMessage());
        }

        // The landing URL carries the sale's secret, the only credential its ticket, QR code and
        // booking routes ask for, while the encoded sale_id in this success_url is deliberately NOT
        // secret (and a legacy id is enumerable). So hand it back only once the Stripe session is
        // shown to belong to this sale - the same rule as AppointmentController::checkoutSuccess().
        // An unverified hit goes back to the event page, on the sale's own schedule rather than the
        // $subdomain route parameter, which nothing validates; a real buyer still gets the ticket
        // link by email, and the webhook settles the sale either way. GHSA-fc2p-5626-5rf4.
        if ($verified) {
            return $this->redirectToPurchaseLanding($sale, $event, request()->boolean('embed'));
        }

        return redirect($event ? $sale->getEventUrl() : '/');
    }

    public function cancel($subdomain, $sale_id)
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));

        // Verify the secret from the URL to prevent unauthorized cancellations
        $secret = request()->query('secret');
        if (! $secret || ! hash_equals($sale->secret, $secret)) {
            abort(403);
        }

        $expired = DB::transaction(function () use ($sale) {
            $sale = Sale::lockForUpdate()->find($sale->id);
            if ($sale->status !== 'unpaid') {
                return false;
            }
            $sale->status = 'expired';
            $sale->save();

            return true;
        });

        if ($expired) {
            AuditService::log(AuditService::SALE_EXPIRED, $sale->user_id, 'Sale', $sale->id,
                ['status' => 'unpaid'], ['status' => 'expired'], 'guest_abandon:event_id:'.$sale->event_id);

            PaymentGatewayDriver::flashCancelled($sale);
        }

        $event = $sale->event;
        $cancelRedirectUrl = $event->getGuestUrl($subdomain, $sale->event_date).'?tickets=true';

        // Unconditional ?tickets=true, matching PaymentGatewayDriver::handleCancel(): every
        // ticket surface handles a closed gate itself - the embed shows its not-available state
        // and show-guest falls through to Add to Calendar - so the anchor param is inert rather
        // than broken. No session('error'): show-guest reads that only as a data-show-initial
        // flag and never displays it, and on an RSVP-enabled event it force-opens the RSVP form
        // with no explanation. What the page does read is PaymentGatewayDriver::flashCancelled(),
        // set above: it restores the form and says the payment was cancelled.
        return redirect($cancelRedirectUrl);
    }

    /**
     * $subdomain is unused but must be declared: both route groups put a subdomain ahead of the sale
     * id (a path segment on selfhost, a domain parameter when hosted) and the controller dispatcher
     * fills scalar arguments positionally. Without it this method received the SUBDOMAIN as $sale_id
     * and every payment-URL return 404'd - which is why the rail's callbacks have never worked. Every
     * sibling handler here and in GiftCardController already takes the pair.
     */
    public function paymentUrlSuccess($subdomain, $sale_id)
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));
        $event = $sale->event;
        $user = $event->user;

        // Verify the secret from the URL (using constant-time comparison to prevent timing attacks)
        // Accept either a per-sale HMAC token or the legacy global secret
        $secret = request()->query('secret');
        $gateway = payment_gateways()->get('payment_url');
        if (! $secret || ! $gateway || ! $gateway->verifySecret($secret, $sale, $user)) {
            abort(403, 'Invalid secret');
        }

        // The rail reports no amount - the buyer just says they paid - so there is nothing to
        // reconcile. The reference is the localised "manual payment" sentinel the sales table reads
        // back to render this as a manual payment rather than a gateway id.
        //
        // Three things this settles that the hand-written version got wrong. An expired or refunded
        // sale is no longer revived: cancel-then-success on the same secret used to mint a paid ticket
        // out of released seats. The sale.paid webhooks are now gated on actually transitioning, so
        // re-opening this URL stops re-firing them. And they carry a refreshed sale, where before the
        // stale outer instance made the payload say status "unpaid" inside a sale.paid delivery.
        app(SaleSettlementService::class)->settle(
            $sale,
            __('messages.manual_payment'),
            null,
            'payment_url',
        );

        // This rail builds its own way to the ticket, so it says for itself that an order got there.
        GuestFunnel::countCheckoutDone(request(), $sale->fresh() ?? $sale);

        $url = route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);
        if (request()->boolean('embed')) {
            $url .= '?embed=true';
        }

        return redirect($url);
    }

    public function paymentUrlCancel($subdomain, $sale_id)
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));
        $event = $sale->event;
        $user = $event->user;

        // Verify the secret from the URL (using constant-time comparison to prevent timing attacks)
        // Accept either a per-sale HMAC token or the legacy global secret
        $secret = request()->query('secret');
        $gateway = payment_gateways()->get('payment_url');
        if (! $secret || ! $gateway || ! $gateway->verifySecret($secret, $sale, $user)) {
            abort(403, 'Invalid secret');
        }

        $expired = DB::transaction(function () use ($sale) {
            $sale = Sale::lockForUpdate()->find($sale->id);
            if ($sale->status !== 'unpaid') {
                return false;
            }
            $sale->status = 'expired';
            $sale->save();

            return true;
        });

        if ($expired) {
            AuditService::log(AuditService::SALE_EXPIRED, $sale->user_id, 'Sale', $sale->id,
                ['status' => 'unpaid'], ['status' => 'expired'], 'payment_url_abandon:event_id:'.$sale->event_id);

            // The payment page is the organizer's own: the order was not placed, and whether
            // money moved there is not ours to say.
            PaymentGatewayDriver::flashCancelled($sale, chargeUnknown: true);
        }

        $cancelUrl = $event->getGuestUrl($sale->subdomain, $sale->event_date).'?tickets=true';

        // Unconditional ?tickets=true, matching PaymentGatewayDriver::handleCancel(): every
        // ticket surface handles a closed gate itself - the embed shows its not-available state
        // and show-guest falls through to Add to Calendar - so the anchor param is inert rather
        // than broken. No session('error'): show-guest reads that only as a data-show-initial
        // flag and never displays it, and on an RSVP-enabled event it force-opens the RSVP form
        // with no explanation. What the page does read is PaymentGatewayDriver::flashCancelled(),
        // set above: it restores the form and says the payment was cancelled.
        return redirect($cancelUrl);
    }

    public function release()
    {
        $requestSecret = request()->get('secret');
        $serverSecret = config('app.cron_secret');

        // is_string matters: ?secret[]=x yields an ARRAY, which is truthy and would reach
        // hash_equals() and throw an uncaught TypeError. Same guard as AppController::translateData().
        if (! $serverSecret || ! is_string($requestSecret) || $requestSecret === ''
            || ! hash_equals($serverSecret, $requestSecret)) {
            return response()->json(['error' => __('messages.unauthorized')], 403);
        }

        \Artisan::call('app:release-tickets');

        return response()->json(['success' => true]);
    }

    public function cancelRsvp(Request $request, $sale_id)
    {
        $sale = Sale::findOrFail(UrlUtils::decodeId($sale_id));

        // Verify the secret to prevent unauthorized cancellations
        $secret = $request->input('secret');
        if (! $secret || ! hash_equals($sale->secret, $secret)) {
            abort(403);
        }

        if ($sale->payment_method !== 'rsvp' && $sale->payment_amount != 0) {
            abort(403);
        }

        // Gift-card-paid orders are purchases, not free reservations - self-cancel
        // would be an instant refund-to-card. Cancellation is owner-only for these.
        if ($sale->payment_method !== 'rsvp' && $sale->groupTotalGiftCard() > 0) {
            abort(403);
        }

        $cancelled = DB::transaction(function () use ($sale) {
            $sale = Sale::lockForUpdate()->find($sale->id);
            if ($sale->status !== 'paid') {
                return false;
            }
            $sale->status = 'cancelled';
            $sale->save();

            return true;
        });

        $event = $sale->event;

        if ($cancelled) {
            AuditService::log(AuditService::SALE_CANCEL, $sale->user_id, 'Sale', $sale->id,
                ['status' => 'paid'], ['status' => 'cancelled'], 'rsvp_cancel:event_id:'.$sale->event_id);

            WebhookService::dispatch('sale.cancelled', $sale);
            if ($sale->group_id && $sale->isPrimarySale()) {
                foreach (Sale::where('group_id', $sale->id)->where('id', '!=', $sale->id)->get() as $gs) {
                    WebhookService::dispatch('sale.cancelled', $gs);
                }
            }
        }

        return redirect()->route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);
    }
}
