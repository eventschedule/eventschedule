<?php

namespace App\Actions\Schedules\Guest;

use App\Models\Event;

/**
 * A guest address that does not resolve to a page: what ResolveGuestPage says instead of a
 * schedule or an event. The door (RoleGuestController::viewGuest()) turns it into the response, so
 * nothing below the door builds one:
 *
 * - notFound: what an address matching no schedule gets (RendersGuestNotFound::platformNotFound()).
 * - redirect: to $url with $status; $reflash keeps a flash that rode in on this request for the
 *   page the redirect lands on.
 * - social: one of the schedule's short links (/facebook, a custom /fb), $social as
 *   resolveSocialLink() gives it; the door counts the click and sends the visitor on.
 * - registration: the event's address with a trailing slash, straight to $url, its registration
 *   link; the door counts the view and sends the visitor off-site.
 * - missing: nothing on this schedule answers to $slug (RendersGuestNotFound::guestNotFound()).
 */
final readonly class GuestPageOutcome
{
    /**
     * @param  array{url: string, key: string}|null  $social
     */
    private function __construct(
        public string $kind,
        public ?string $url = null,
        public int $status = 302,
        public bool $reflash = false,
        public ?array $social = null,
        public ?Event $event = null,
        public ?string $slug = null,
    ) {}

    public static function notFound(): self
    {
        return new self('notFound');
    }

    public static function redirect(string $url, int $status = 302, bool $reflash = false): self
    {
        return new self('redirect', url: $url, status: $status, reflash: $reflash);
    }

    /**
     * @param  array{url: string, key: string}  $social
     */
    public static function social(array $social): self
    {
        return new self('social', social: $social);
    }

    public static function registration(string $url, Event $event): self
    {
        return new self('registration', url: $url, event: $event);
    }

    public static function missing(?string $slug): self
    {
        return new self('missing', slug: $slug);
    }
}
