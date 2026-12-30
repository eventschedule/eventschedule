<?php

namespace Tests\Support\RouteAccess;

use Stripe\HttpClient\ClientInterface;

/**
 * Stripe for a walk: every call succeeds, and one that does something is noted like a mail or a job.
 * An answer echoes what was sent over a plain object of the kind the address names; an ask says more
 * about it by kind: 'stripe' => ['setup_intent' => ['customer' => 'cus_1']].
 */
final class StripeStub implements ClientInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $says = [];

    public function __construct(private \Closure $note) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
    {
        $path = explode('/', trim((string) parse_url($absUrl, PHP_URL_PATH), '/'));
        array_shift($path); // v1
        $verbs = ['confirm', 'cancel', 'capture', 'attach', 'detach'];
        $kinds = array_values(array_filter($path, fn (string $part): bool => ! in_array($part, $verbs, true) && (! preg_match('/_|\d/', $part) || str_ends_with($part, 's'))));
        $kind = rtrim((string) end($kinds), 's');
        $named = end($path) !== end($kinds) || in_array(end($path), $verbs, true);
        $id = collect($path)->last(fn (string $part): bool => (bool) preg_match('/^[a-z]+_\w*$/', $part) && ! in_array($part, $kinds, true));

        if (strtolower($method) !== 'get') {
            ($this->note)('asked Stripe to '.strtolower($method).' '.implode('/', $path));
        }

        $object = array_replace([
            'id' => $id ?? $kind.'_1', 'object' => $kind, 'status' => 'succeeded', 'client_secret' => $kind.'_1_secret', 'url' => 'https://stripe.test/'.$kind,
            'created' => time(), 'metadata' => [], 'deleted' => strtolower($method) === 'delete',
        ], $params, $this->says[$kind] ?? []);

        $answer = strtolower($method) === 'get' && ! $named
            ? ['object' => 'list', 'data' => isset($this->says[$kind]) ? [$object] : [], 'has_more' => false, 'url' => parse_url($absUrl, PHP_URL_PATH)]
            : $object;

        return [json_encode($answer), 200, []];
    }
}
