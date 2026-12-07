<?php

namespace App\Services\Events\Api;

use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\ScheduleCategories;

/**
 * What the API calls by a name: a category of the schedule, and a venue or a performer among the
 * schedules the caller owns or follows.
 */
final class EventReferences
{
    private ?array $roleIds = null;

    public function __construct(private readonly User $user) {}

    /**
     * The id of the schedule's category of that name, null when it has none.
     *
     * Matched on normalizeForMatch(), not Str::slug(): Str::slug returns "" for Hebrew, CJK and
     * anything else it cannot transliterate, so on a schedule with non-Latin categories every
     * name compared equal to every other and the first one always won - the API answered 201
     * with the event filed under a category the caller never asked for.
     */
    public static function categoryId(Role $role, ?string $name): mixed
    {
        $wanted = NameMatch::normalizeForMatch($name);

        // An input that normalizes away entirely must not match anything.
        if ($wanted !== '') {
            foreach ((new ScheduleCategories($role))->getEventCategories() as $entry) {
                if (NameMatch::normalizeForMatch($entry['name']) === $wanted) {
                    return $entry['id'];
                }
            }
        }

        return null;
    }

    public function venue(string $name, string $address): ?Role
    {
        return Role::where('name', $name)
            ->where('address1', $address)
            ->where('type', 'venue')
            ->where('is_deleted', false)
            ->whereIn('id', $this->roleIds())
            ->orderBy('id')
            ->first();
    }

    /** By the name, the email address, or both. */
    public function performer(mixed $memberData): ?Role
    {
        return Role::where('is_deleted', false)
            ->when(isset($memberData['name']), function ($q) use ($memberData) {
                $q->where('name', $memberData['name']);
            })
            ->when(isset($memberData['email']), function ($q) use ($memberData) {
                $q->where('email', $memberData['email']);
            })
            ->where('type', 'talent')
            ->whereIn('id', $this->roleIds())
            ->orderBy('id')
            ->first();
    }

    private function roleIds(): array
    {
        return $this->roleIds ??= RoleUser::where('user_id', $this->user->id)
            ->whereIn('level', ['owner', 'follower'])
            ->orderBy('id')->pluck('role_id')->toArray();
    }
}
