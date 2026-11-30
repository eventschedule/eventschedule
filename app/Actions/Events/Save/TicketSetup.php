<?php

namespace App\Actions\Events\Save;

/**
 * The tickets part of a SaveEventInput: the Tickets tab's four lists (ticket types, add-ons, the
 * add-on pictures and promo codes). Read by SyncTicketSetup.
 *
 * input() answers as the request's input() did: the value sent, or the default when the key was
 * not sent at all. fromFields() takes each list from the fields (Save\EventFields) at the moment it is called.
 */
final readonly class TicketSetup
{
    public const KEYS = ['tickets', 'addons', 'addon_image_data', 'promo_codes'];

    /** @param  array<string, mixed>  $sent  key => value, for the keys that were sent */
    public function __construct(private array $sent) {}

    public static function fromFields(EventFields $fields): self
    {
        $absent = new \stdClass;
        $sent = [];
        foreach (self::KEYS as $key) {
            $value = $fields->input($key, $absent);
            if ($value !== $absent) {
                $sent[$key] = $value;
            }
        }

        return new self($sent);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->sent) ? $this->sent[$key] : $default;
    }
}
