<?php

namespace App\Services\Payments;

/**
 * What a provider is told about its call. The status is what it acts on: anything but a 2xx is sent
 * again, for days, and a listener that keeps failing is switched off.
 */
final class WebhookAnswer
{
    private function __construct(public readonly int $status, public readonly string $body = '') {}

    /** Heard, and nothing to say: settled, or nothing a second call could change. */
    public static function received(): self
    {
        return new self(204);
    }

    public static function refused(int $status, string $reason): self
    {
        return new self($status, $reason);
    }
}
