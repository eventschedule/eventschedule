<?php

namespace App\Services\Accounts;

/**
 * A verified provider identity whose email matches an account that has its own way in (a password
 * or Google), until somebody signs in to that account. App\Http\Sessions\WaitingSocialLink keeps
 * it, and SocialLoginUtils::linkPending() joins the two.
 */
final readonly class PendingSocialLink
{
    /** How long the person has to sign in. */
    public const TTL_SECONDS = 600;

    private function __construct(
        public string $provider,
        public string $providerId,
        public string $email,
        private int $expires,
    ) {}

    public static function of(string $provider, string $providerId, string $email): self
    {
        return new self($provider, $providerId, strtolower($email), now()->addSeconds(self::TTL_SECONDS)->getTimestamp());
    }

    /** From what a session holds, or null when that is nothing of the kind. */
    public static function fromStored(mixed $stored): ?self
    {
        return is_array($stored)
            ? new self((string) ($stored['provider'] ?? ''), (string) ($stored['id'] ?? ''), (string) ($stored['email'] ?? ''), (int) ($stored['expires'] ?? 0))
            : null;
    }

    /** @return array{provider: string, id: string, email: string, expires: int} */
    public function toArray(): array
    {
        return ['provider' => $this->provider, 'id' => $this->providerId, 'email' => $this->email, 'expires' => $this->expires];
    }

    public function isOver(): bool
    {
        return $this->expires < now()->getTimestamp();
    }
}
