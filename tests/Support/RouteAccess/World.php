<?php

namespace Tests\Support\RouteAccess;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\User;
use App\Utils\UrlUtils;

/**
 * One organizer's whole install, as RouteAccessTestCase builds it twice: a schedule of each type with
 * the same team on all three, an event with a sale, and whatever rows the area under test adds
 * ($this->rows, read as $world->newsletter). The second one belongs to somebody else, who asks for
 * the first one's rows.
 */
final class World
{
    public User $owner;

    public User $admin;

    public User $viewer;

    public User $follower;

    /** Was an admin here, made the event, and is not on the team any more. */
    public User $removed;

    /** Runs an act that is on this organizer's events and said yes. */
    public User $billed;

    public Role $billedAct;

    /** The venue: the schedule the routes are asked about unless an ask names another. */
    public Role $role;

    public Role $curator;

    public Role $talent;

    public Event $event;

    public Ticket $ticket;

    public Sale $sale;

    /** @var array<string, mixed> what an area adds for its own routes */
    public array $rows = [];

    public function __construct(public string $name) {}

    public function __get(string $key): mixed
    {
        return $this->rows[$key] ?? throw new \LogicException("world {$this->name} has no {$key}: the area's furnish() adds it");
    }

    public function __set(string $key, mixed $value): void
    {
        $this->rows[$key] = $value;
    }

    public function __isset(string $key): bool
    {
        return isset($this->rows[$key]);
    }

    /** The same organizer asking through their curator, which lists the other one's event. */
    public function throughCurator(): self
    {
        $copy = clone $this;
        $copy->role = $this->curator;

        return $copy;
    }

    /** What the app puts in an address for a row. */
    public function hash(string $key): string
    {
        return UrlUtils::encodeId($this->{$key}->id);
    }

    public function sub(): string
    {
        return $this->role->subdomain;
    }

    /** Words of this organizer's that no stranger may read back. */
    public function secret(string $what): string
    {
        return strtolower("{$what}-of-{$this->name}");
    }
}
