<?php

namespace App\Services\Payments;

/**
 * A provider's own call, as it arrived.
 *
 * $body is the bytes that were sent, and the only thing a signature may be checked over: a copy
 * that was decoded and written again is another text (the order of the fields, the empty ones, the
 * spaces), and genuine notices would be refused.
 */
final class WebhookNotice
{
    /**
     * @param  array<string, list<string|null>>  $headers  by lower-case name, every value of each
     * @param  array<array-key, mixed>  $payload  the body read as JSON, empty when it is not
     * @param  ?string  $ip  the address it came from, which behind a proxy is the proxy's
     */
    public function __construct(
        public readonly string $body,
        public readonly array $headers = [],
        public readonly array $payload = [],
        public readonly ?string $ip = null,
    ) {}

    public function header(string $name): string
    {
        return (string) ($this->headers[strtolower($name)][0] ?? '');
    }
}
