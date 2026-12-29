<?php

namespace Tests\Feature\Concerns;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Stripe's API stood in for, for a test that buys a ticket by card and needs the sale to be waiting
 * for its payment afterwards. Without it the checkout asks Stripe itself with the placeholder key
 * phpunit.xml sets, is refused, and gives the seats back.
 */
trait FakesStripeCheckout
{
    /** @param  array{0: array, 1: int}|null  $answer  body and status; a session that opened when left out */
    protected function fakeStripeCheckout(?array $answer = null): void
    {
        $answer ??= [['id' => 'cs_test_fake', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_fake'], 200];

        ApiRequestor::setHttpClient(new class($answer) implements ClientInterface
        {
            public function __construct(private array $answer) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                return [json_encode($this->answer[0]), $this->answer[1], []];
            }
        });
        $this->beforeApplicationDestroyed(fn () => ApiRequestor::setHttpClient(null));
    }
}
