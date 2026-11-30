<?php

namespace App\Actions\Events\Save;

/**
 * The listing part of a SaveEventInput: what a save said about the schedules the event is on
 * ("Also list on" and its sub-schedules, the posted performer rows, which sections were on the
 * page, the schedules a carry-over kept rather than named, the current schedule's sub-schedule).
 * Read by SyncListings.
 *
 * It answers what the request answered for its keys, the way the request did: the magic read
 * (`$choice->members`), input() with its default, has() and boolean(). fromRequest() takes each
 * answer from the request itself.
 */
final readonly class ListingChoice
{
    public const KEYS = [
        'curators', 'curator_groups', 'curators_submitted', 'members', 'members_submitted',
        'venue_submitted', 'acceptance_kept_for', 'current_role_group_id',
    ];

    /**
     * @param  array<string, mixed>  $reads  key => the request's magic read
     * @param  array<string, mixed>  $sent  key => input(), for the keys input() found
     * @param  array<string, bool>  $present  key => has()
     * @param  array<string, bool>  $flags  key => boolean()
     */
    public function __construct(
        private array $reads,
        private array $sent,
        private array $present,
        private array $flags,
    ) {}

    public static function fromRequest($request): self
    {
        $absent = new \stdClass;
        $reads = $sent = $present = $flags = [];
        foreach (self::KEYS as $key) {
            $reads[$key] = $request->{$key};
            $value = $request->input($key, $absent);
            if ($value !== $absent) {
                $sent[$key] = $value;
            }
            $present[$key] = $request->has($key);
            $flags[$key] = $request->boolean($key);
        }

        return new self($reads, $sent, $present, $flags);
    }

    public function __get(string $key): mixed
    {
        return $this->reads[$key] ?? null;
    }

    /** As the request's own: `$choice->members ?? []` asks this first. */
    public function __isset(string $key): bool
    {
        return isset($this->reads[$key]);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->sent) ? $this->sent[$key] : $default;
    }

    public function has(string $key): bool
    {
        return $this->present[$key] ?? false;
    }

    public function boolean(string $key): bool
    {
        return $this->flags[$key] ?? false;
    }
}
