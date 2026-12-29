<?php

namespace App\Services\Payments;

/**
 * A buyer coming back from a gateway's page: whether they were inside an embed, and what the gateway
 * put on the address. It proves nothing about a payment by itself.
 */
final class BuyerReturn
{
    /** @param  array<string, mixed>  $query  the address's own fields, never a posted form's */
    public function __construct(public readonly bool $isEmbed = false, private readonly array $query = []) {}

    /** One field of the address, empty when it is not there. */
    public function query(string $key): string
    {
        return (string) ($this->query[$key] ?? '');
    }
}
