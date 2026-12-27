<?php

namespace Tests\Feature\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * What a guest page's script does once somebody has the page open (partials/guest-view): posts the
 * page's own signed context, which is what counts the view (App\Services\Analytics\GuestViewBeacon).
 */
trait ReportsGuestViews
{
    /** The context a page carries, or null where its view does not count. */
    protected function guestViewContext(TestResponse $page): ?array
    {
        if (! preg_match('/var context = (\{[^\n]*\});/', (string) $page->getContent(), $found)) {
            return null;
        }

        return json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /** Headers as sendBeacon() sends them: a browser's, but no document's Accept. */
    protected function reportGuestView(TestResponse $page, string $ip = '203.0.113.60', array $with = [], array $server = []): TestResponse
    {
        $context = $this->guestViewContext($page);
        $this->assertNotNull($context, 'the page carries nothing to count');

        return $this->postGuestView(['c' => $context] + $with + ['r' => '', 'q' => (object) []], $ip, $server);
    }

    protected function postGuestView(mixed $body, string $ip = '203.0.113.60', array $server = []): TestResponse
    {
        return $this->call('POST', '/api/guest-view', [], [], [], $server + [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/140 Safari/537.36',
            'HTTP_ACCEPT' => '*/*',
            'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_CF_CONNECTING_IP' => $ip,
            'REMOTE_ADDR' => $ip,
        ], json_encode($body));
    }
}
