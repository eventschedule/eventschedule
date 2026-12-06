<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleRefund;
use App\Services\Ticketing\SaleRefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * PayPal refunds, and the reason SaleRefundService grew a driver hook to support them.
 *
 * Its exception ladder names Stripe's classes literally. This driver throws Laravel's, which are
 * plain \Exception subclasses, so every failure - definite refusals included - used to reach the
 * conservative \Throwable arm and be PARKED. A parked claim keeps its amount in refundedTotal()
 * forever, so refundableRemaining() never recovers and the sale can never be refunded through the
 * app again, though nothing moved.
 */
class PayPalRefundTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private $owner;

    private $event;

    private $sale;

    /** @var \Closure|null */
    private $refundResponse = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->refundResponse = null;

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/v1/oauth2/token')) {
                return Http::response(['access_token' => 'fake-token', 'expires_in' => 32400]);
            }

            if (str_contains($request->url(), '/refund')) {
                return $this->refundResponse
                    ? ($this->refundResponse)($request)
                    : Http::response(['id' => 'REFUND00000000001', 'status' => 'COMPLETED']);
            }

            return Http::response([], 404);
        });

        $this->owner = $this->createOwner();
        $this->owner->forceFill([
            'paypal_client_id' => 'AaBbCc-client-id',
            'paypal_client_secret' => 'super-secret',
            'paypal_sandbox' => true,
        ])->save();

        $role = $this->createRole($this->owner);
        $this->event = $this->createEvent($role, [
            'tickets_enabled' => true,
            'payment_method' => 'paypal',
            'ticket_currency_code' => 'USD',
        ]);

        $this->sale = $this->createSale($this->event, $role, [
            'payment_method' => 'paypal',
            'status' => 'paid',
            'payment_amount' => 50,
            'transaction_reference' => 'CAPTURE000000001A',
        ]);
    }

    private function refund(?float $amount = null): \App\Services\Ticketing\SaleRefundResult
    {
        return app(SaleRefundService::class)->refund(
            $this->sale->fresh(), $amount, $this->owner->id, null, null, 'req-key-1'
        );
    }

    public function test_a_full_refund_moves_the_money_and_records_the_refund_id(): void
    {
        $result = $this->refund();

        $this->assertSame('REFUND00000000001', SaleRefund::where('sale_id', $this->sale->id)->firstOrFail()->gateway_refund_id);
        $this->assertSame('refunded', $this->sale->fresh()->status);
        $this->assertTrue($result->moved());
    }

    public function test_a_full_refund_sends_no_amount(): void
    {
        $this->refund();

        $body = collect(Http::recorded())
            ->first(fn ($pair) => str_contains($pair[0]->url(), '/refund'))[0]->data();

        // Null means "everything PayPal still holds", which is NOT the sale's expected total: an
        // amount_mismatch sale is parked precisely because what arrived was not what we asked for.
        $this->assertArrayNotHasKey('amount', (array) $body);
    }

    public function test_a_partial_refund_sends_the_amount_and_leaves_the_sale_paid(): void
    {
        $this->refund(20.0);

        $body = (array) collect(Http::recorded())
            ->first(fn ($pair) => str_contains($pair[0]->url(), '/refund'))[0]->data();

        $this->assertSame('20.00', $body['amount']['value']);
        $this->assertSame('USD', $body['amount']['currency_code']);
        $this->assertSame('paid', $this->sale->fresh()->status);
    }

    /**
     * The whole point of the driver hook.
     */
    public function test_paypal_refusing_a_refund_fails_the_claim_and_releases_the_ceiling(): void
    {
        $this->refundResponse = fn () => Http::response(
            ['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'REFUND_AMOUNT_EXCEEDED']]],
            422
        );

        $this->refund(20.0);

        $claim = SaleRefund::where('sale_id', $this->sale->id)->firstOrFail();

        // failed, NOT awaiting_reconciliation. A parked claim holds its amount forever, so the sale
        // could never be refunded through the app again even though nothing moved.
        $this->assertSame('failed', $claim->status);
        $this->assertNotContains($claim->status, SaleRefund::CLAIMING_STATUSES);
        $this->assertSame(50.0, (float) $this->sale->fresh()->refundableRemaining());
    }

    /**
     * A 2xx from the refund endpoint means PayPal ACCEPTED the instruction, not that money moved.
     *
     * The refund object carries its own status - COMPLETED | PENDING | FAILED | CANCELLED - and it
     * used to be discarded, so a PENDING refund (a hold on the funding source, or too little
     * balance in the merchant account) was banked as `succeeded` and the sale flipped to
     * `refunded`: seats back, gift card credited, sale.refunded fired, owner told it worked.
     *
     * Nothing would ever correct it. WEBHOOK_EVENTS deliberately omits PAYMENT.CAPTURE.REFUNDED,
     * so a refund that later went FAILED left the buyer unpaid with the ledger saying otherwise.
     * Parking is the only safe answer: it holds the amount against refundableRemaining() and puts
     * the sale in front of a human on /admin/revenue.
     *
     * Note the asymmetry this closes: the CAPTURE path has always insisted on status COMPLETED.
     */
    public function test_a_refund_paypal_reports_as_pending_is_parked_not_banked(): void
    {
        $this->refundResponse = fn () => Http::response(['id' => 'REFUND00000000009', 'status' => 'PENDING']);

        $this->refund(20.0);

        $claim = SaleRefund::where('sale_id', $this->sale->id)->firstOrFail();

        $this->assertSame('awaiting_reconciliation', $claim->status,
            'a refund PayPal has not completed must never be recorded as succeeded');
        $this->assertStringContainsString('PENDING', (string) $claim->last_error);
        $this->assertStringContainsString('REFUND00000000009', (string) $claim->last_error,
            'the refund id has to survive so it can be chased at PayPal');

        $this->assertSame('paid', $this->sale->fresh()->status,
            'the sale must not flip to refunded on money that has not moved');
    }

    /**
     * Refunding the remainder after a partial must NAME the figure on PayPal.
     *
     * "Omit the amount and let the gateway give back what it holds" is right for Stripe, which
     * reads an omitted amount as the unrefunded balance. PayPal reads it as the WHOLE capture and
     * refuses one that has already been partly refunded - so the shared "asking for the whole
     * remainder IS a full refund" shortcut turned "give back the remaining 30" into a request for
     * the original 50. PayPal answers 422, classifyRefundFailure() calls that a definite refusal,
     * the claim is released and the owner is told a perfectly valid refund failed. The sale can
     * then never reach `refunded` through the UI, because the dialog prefills the remainder every
     * time and every attempt takes the same path.
     *
     * The split lives on the driver (omittedRefundAmountMeansRemainder), not in a name check, so
     * the next gateway declares its own semantics instead of inheriting Stripe's by accident.
     */
    public function test_refunding_the_remainder_after_a_partial_names_the_amount(): void
    {
        $sent = [];
        $this->refundResponse = function ($request) use (&$sent) {
            $sent[] = $request->data();

            return Http::response(['id' => 'REFUND'.count($sent), 'status' => 'COMPLETED']);
        };

        // $20 of the $50 sale goes back, leaving $30.
        $this->refund(20.0);
        $this->assertSame('paid', $this->sale->fresh()->status, 'a partial refund leaves the sale paid');

        // Now the remainder. The tolerance check inside claim() marks this "full"; on PayPal that
        // must still send an explicit amount.
        app(SaleRefundService::class)->refund(
            $this->sale->fresh(), 30.0, $this->owner->id, null, null, 'req-key-2'
        );

        $this->assertCount(2, $sent);
        $this->assertArrayHasKey('amount', $sent[1],
            'PayPal must be told the remainder - an omitted amount asks it for the whole capture');
        $this->assertSame('30.00', $sent[1]['amount']['value']);
        $this->assertSame('refunded', $this->sale->fresh()->status);
    }

    /**
     * The other half of the same rule: the FIRST refund still omits the amount.
     *
     * That omission is what stops a grouped order stranding a cent - our own total is a sum of
     * per-seat decimals that settlement only reconciled to within one - so the fix above must not
     * quietly start naming a figure on every refund.
     */
    public function test_a_first_full_refund_still_omits_the_amount(): void
    {
        $sent = [];
        $this->refundResponse = function ($request) use (&$sent) {
            $sent[] = $request->data();

            return Http::response(['id' => 'REFUND00000000001', 'status' => 'COMPLETED']);
        };

        $this->refund();

        $this->assertCount(1, $sent);
        $this->assertArrayNotHasKey('amount', $sent[0],
            'nothing has gone back yet, so PayPal should give back exactly what it holds');
    }

    /**
     * A capture taken with the INSTALL's credentials is still refundable after the owner connects
     * their own PayPal account.
     *
     * The capture path already walks candidateCredentials() for exactly this: an owner may connect
     * between checkout and settlement. The refund path asked credentialsFor() only, which resolves
     * to the owner's new account - and PayPal answers 404 RESOURCE_NOT_FOUND for a capture that
     * lives in a different merchant account. classifyRefundFailure() reads a 4xx as a definite
     * refusal, so the claim was released and the owner told the refund failed, permanently.
     *
     * Only a 404 may step to the next set. A 422 or a 5xx might mean the money moved, and retrying
     * those against a second account is how one refund becomes two - see the assertion below.
     */
    public function test_a_refund_falls_through_to_the_install_account_when_the_owner_has_moved_on(): void
    {
        // platformCredentials() returns [] when hosted - each owner connects their own account
        // there - so the install-wide set only exists off-platform, which is where this matters.
        config([
            'app.hosted' => false,
            'payments.paypal.client_id' => 'platform-client-id',
            'payments.paypal.client_secret' => 'platform-secret',
            'payments.paypal.sandbox' => true,
        ]);

        $seen = [];
        $this->refundResponse = function ($request) use (&$seen) {
            $seen[] = $request->header('Authorization')[0] ?? '';

            // The owner's own account does not hold this capture; the install's does.
            return count($seen) === 1
                ? Http::response(['name' => 'RESOURCE_NOT_FOUND'], 404)
                : Http::response(['id' => 'REFUND00000000007', 'status' => 'COMPLETED']);
        };

        $result = $this->refund();

        $this->assertTrue($result->moved(), 'the refund must succeed against the second account');
        $this->assertCount(2, $seen, 'both credential sets have to be tried');
        $this->assertSame('succeeded', SaleRefund::where('sale_id', $this->sale->id)->firstOrFail()->status);
    }

    /**
     * The guard rail on the fall-through above: anything that is NOT a definite 404 stops there.
     *
     * A 422 could mean PayPal took the instruction and refused it for a reason that still moved
     * money, and a second attempt against another account is how one refund becomes two. Exactly
     * one call may leave the machine.
     */
    public function test_a_refund_refusal_is_never_retried_against_a_second_account(): void
    {
        // platformCredentials() returns [] when hosted - each owner connects their own account
        // there - so the install-wide set only exists off-platform, which is where this matters.
        config([
            'app.hosted' => false,
            'payments.paypal.client_id' => 'platform-client-id',
            'payments.paypal.client_secret' => 'platform-secret',
            'payments.paypal.sandbox' => true,
        ]);

        $calls = 0;
        $this->refundResponse = function () use (&$calls) {
            $calls++;

            return Http::response(['name' => 'REFUND_AMOUNT_EXCEEDED'], 422);
        };

        $this->refund(20.0);

        $this->assertSame(1, $calls, 'a refusal must not be replayed against another account');
    }

    public function test_a_paypal_server_error_parks_rather_than_failing(): void
    {
        $this->refundResponse = fn () => Http::response(['name' => 'INTERNAL_SERVER_ERROR'], 500);

        $this->refund(20.0);

        // A 5xx means PayPal took the call and we do not know what it did with it. Failing would
        // tell the owner nothing moved; they would click again and the buyer would be paid twice.
        $this->assertContains(
            SaleRefund::where('sale_id', $this->sale->id)->firstOrFail()->status,
            SaleRefund::CLAIMING_STATUSES
        );
    }

    /**
     * The third arm of the classifier, and the one with the most at stake: no response at all.
     *
     * A timeout or a reset means the refund may well have been issued, so the claim must be parked
     * for a person rather than released. Releasing it would tell the owner nothing moved; they would
     * click again, and the buyer would be paid twice.
     */
    public function test_an_unreachable_paypal_parks_rather_than_failing(): void
    {
        $this->refundResponse = fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out');

        $this->refund(20.0);

        $this->assertContains(
            SaleRefund::where('sale_id', $this->sale->id)->firstOrFail()->status,
            SaleRefund::CLAIMING_STATUSES
        );
    }

    public function test_a_sale_marked_paid_by_hand_offers_no_gateway_refund(): void
    {
        $this->sale->forceFill(['transaction_reference' => __('messages.manual_payment')])->saveQuietly();

        // PayPal ids carry no prefix to test, so shape is the only signal - and this is exactly the
        // sentinel DemoService writes. Anything not capture-shaped gets Mark as Refunded instead.
        $this->assertNull(
            payment_gateways()->get('paypal')->refundReferenceFor($this->sale->fresh())
        );
    }
}
