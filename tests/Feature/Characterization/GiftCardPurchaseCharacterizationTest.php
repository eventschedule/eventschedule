<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Buying a gift card: the row it makes, what Stripe is asked for and where the buyer is sent, for each way
 * a schedule can be paid. Stripe is stood in for at its HTTP client, so the real call is built and nothing
 * leaves the process. Invoice Ninja's half is in InvoiceNinjaCheckoutCharacterizationTest, which runs one
 * of its own.
 */
class GiftCardPurchaseCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const STRIPE_PAGE = 'https://checkout.stripe.com/c/pay/cs_test_card';

    private User $owner;

    private Role $role;

    /** Stripe's answer, or what is thrown when none comes. */
    public array|\Throwable $stripe = [['id' => 'cs_1', 'object' => 'checkout.session', 'url' => self::STRIPE_PAGE], 200];

    /** What Stripe was asked: [method and path, the connected account or null, the key, the fields]. */
    public array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false, 'services.stripe_platform.secret' => 'sk_test_direct', 'services.stripe.key' => 'sk_test_connect']);
        Http::preventStrayRequests();
        Exceptions::fake();
        Queue::fake();

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private GiftCardPurchaseCharacterizationTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                $sent = fn (string $name) => collect($headers)->map(fn ($line) => explode(': ', $line, 2))->first(fn ($line) => $line[0] === $name)[1] ?? null;
                $this->test->asked[] = [$method.' '.parse_url($absUrl, PHP_URL_PATH), $sent('Stripe-Account'), $sent('Authorization'), $params];
                if ($this->test->stripe instanceof \Throwable) {
                    throw $this->test->stripe;
                }

                return [json_encode($this->test->stripe[0]), $this->test->stripe[1], []];
            }
        });
        $this->beforeApplicationDestroyed(fn () => ApiRequestor::setHttpClient(null));

        $this->owner = $this->createOwner();
        $this->owner->forceFill(['payment_url' => 'https://pay.example.org/organizer', 'payment_secret' => 'test-payment-secret'])->save();
        $this->role = $this->createRole($this->owner);
        $this->sells('cash');
    }

    private function sells(string $method, array $over = []): void
    {
        $this->role->forceFill($over + [
            'gift_cards_enabled' => true, 'gift_card_amounts' => [25, 50.5], 'gift_card_currency_code' => 'USD',
            'gift_card_valid_days' => 365, 'gift_card_payment_method' => $method,
        ])->save();
    }

    private function page(): string
    {
        return route('gift_card.purchase', ['subdomain' => $this->role->subdomain]);
    }

    private function buy(array $input = []): TestResponse
    {
        return $this->from($this->page())->post(route('gift_card.purchase.store', ['subdomain' => $this->role->subdomain]), $input + [
            'amount' => '50.5', 'purchaser_name' => ' Alice <b>Buyer</b> ', 'purchaser_email' => ' Alice@Cards.test ',
            'recipient_name' => "Bob\nRecipient", 'recipient_email' => 'BOB@cards.test', 'message' => "Happy <i>birthday</i>\t!",
        ]);
    }

    private function bought(): GiftCard
    {
        return GiftCard::where('role_id', $this->role->id)->sole();
    }

    public function test_the_row_a_purchase_makes(): void
    {
        $response = $this->buy();
        $card = $this->bought();
        $response->assertRedirect($card->getViewUrl());

        $this->assertSame([
            'amount' => '50.500', 'remaining_amount' => '50.500', 'currency_code' => 'USD', 'status' => 'unpaid', 'payment_method' => 'cash',
            'transaction_reference' => null, 'purchaser_name' => 'Alice Buyer', 'purchaser_email' => 'alice@cards.test',
            'recipient_name' => 'Bob Recipient', 'recipient_email' => 'bob@cards.test', 'message' => 'Happy birthday !', 'valid_days' => 365,
            'activated_at' => null, 'expires_at' => null,
        ], $card->only(['amount', 'remaining_amount', 'currency_code', 'status', 'payment_method', 'transaction_reference', 'purchaser_name', 'purchaser_email', 'recipient_name', 'recipient_email', 'message', 'valid_days', 'activated_at', 'expires_at']));
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{12}$/', $card->code);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $card->secret);
        $log = AuditLog::where('model_type', 'GiftCard')->sole();
        $this->assertSame(['gift_card.created', null, $card->id, 'role_id:'.$this->role->id], [$log->action, $log->user_id, $log->model_id, $log->metadata]);
        Queue::assertNothingPushed();
    }

    public function test_a_card_for_oneself_by_somebody_signed_in(): void
    {
        $buyer = User::factory()->create();
        $this->sells('cash', ['gift_card_currency_code' => 'ils', 'gift_card_valid_days' => null]);
        $this->actingAs($buyer)->buy(['send_to_self' => '1', 'message' => '', 'amount' => '25'])->assertRedirect($this->bought()->getViewUrl());

        $card = $this->bought();
        $this->assertSame(['Alice Buyer', 'alice@cards.test', null, 'ILS', null, 25.0], [$card->recipient_name, $card->recipient_email, $card->message, $card->currency_code, $card->valid_days, (float) $card->amount]);
        $this->assertSame($buyer->id, AuditLog::where('model_type', 'GiftCard')->sole()->user_id);
    }

    public function test_a_purchase_that_is_refused_makes_nothing(): void
    {
        $this->buy(['amount' => '30'])->assertRedirect($this->page())->assertSessionHas('error', __('messages.gift_card_invalid_amount'))->assertSessionHasInput('purchaser_email');
        $this->buy(['website' => 'spam'])->assertRedirect($this->page())->assertSessionHas('error', __('messages.invalid_request'));
        $this->sells('payment_url');
        $this->owner->forceFill(['payment_secret' => null])->save();
        $this->buy()->assertNotFound();

        $this->assertSame(0, GiftCard::count());
        $this->assertSame([], $this->asked);
    }

    public function test_a_payment_link_card_goes_to_the_owners_page(): void
    {
        $this->sells('payment_url');
        $this->buy()->assertRedirect('https://pay.example.org/organizer');

        $this->assertSame(['unpaid', 'payment_url'], [$this->bought()->status, $this->bought()->payment_method]);
    }

    public function test_a_stripe_card_goes_to_stripes_page(): void
    {
        $this->sells('stripe');
        $this->buy()->assertRedirect(self::STRIPE_PAGE);

        $card = $this->bought();
        $this->assertSame(['unpaid', null], [$card->status, $card->transaction_reference]);
        $id = UrlUtils::encodeId($card->id);
        [$what, $account, $key, $fields] = $this->asked[0];
        $this->assertSame(['post /v1/checkout/sessions', null, 'Bearer sk_test_direct', 1], [$what, $account, $key, count($this->asked)]);
        $this->assertSame([
            'line_items' => [['price_data' => ['currency' => 'USD', 'product_data' => ['name' => __('messages.gift_card').' - '.$this->role->name], 'unit_amount' => 5050], 'quantity' => 1]],
            'mode' => 'payment',
            'customer_email' => 'alice@cards.test',
            'metadata' => ['gift_card_id' => $id],
            'payment_intent_data' => ['metadata' => ['gift_card_id' => $id]],
            'success_url' => route('gift_card.success', ['subdomain' => $this->role->subdomain, 'gift_card_id' => $id]).'?session_id={CHECKOUT_SESSION_ID}&direct=1',
            'cancel_url' => route('gift_card.cancel', ['subdomain' => $this->role->subdomain, 'gift_card_id' => $id]).'?secret='.$card->secret,
        ], $fields);
    }

    /** On the hosted install the money goes to the owner's own Stripe account; a currency with no cents is asked for whole. */
    public function test_a_stripe_card_on_the_owners_own_account(): void
    {
        config(['app.hosted' => true]);
        $this->owner->forceFill(['stripe_account_id' => 'acct_owner', 'stripe_completed_at' => now()])->save();
        $this->role->email_settings = ['host' => 'smtp.cards.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'u', 'password' => 'p', 'from_address' => 'a@cards.test', 'from_name' => 'T'];
        $this->sells('stripe', ['gift_card_currency_code' => 'JPY', 'gift_card_amounts' => [5000]]);
        $this->buy(['amount' => '5000'])->assertRedirect(self::STRIPE_PAGE);

        [, $account, $key, $fields] = $this->asked[0];
        $this->assertSame(['acct_owner', 'Bearer sk_test_connect', 5000], [$account, $key, $fields['line_items'][0]['price_data']['unit_amount']]);
        $this->assertStringEndsWith('?session_id={CHECKOUT_SESSION_ID}', $fields['success_url']);
    }

    public function test_a_purchase_that_cannot_start_goes_back_with_what_was_typed(): void
    {
        $this->sells('stripe');
        $this->stripe = [['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500];
        $this->buy()->assertRedirect($this->page())->assertSessionHas('error', __('messages.error'))->assertSessionHasInput('recipient_name', "Bob\nRecipient");

        $this->assertCount(1, Exceptions::reported());
        // The buyer never saw a page to pay on, so nothing waits for them.
        $this->assertSame('cancelled', $this->bought()->status);
        $log = AuditLog::where('action', 'gift_card.cancelled')->sole();
        $this->assertSame([null, ['status' => 'unpaid'], ['status' => 'cancelled'], 'checkout_failed:role_id:'.$this->role->id], [$log->user_id, $log->old_values, $log->new_values, $log->metadata]);
    }
}
