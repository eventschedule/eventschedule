<?php

namespace App\Actions\Audience;

use App\Models\Role;

/**
 * What a sign-up form asks for, as the door read it (RoleSubscriberController::store()).
 */
final readonly class JoinAudienceInput
{
    /**
     * @param  string  $email  trimmed and lower case
     * @param  string  $source  the form it came from, as the owner's Followers tab names it
     * @param  bool  $reviewing  the schedule looks at each sign-up before anybody is mailed
     */
    public function __construct(
        public Role $role,
        public string $email,
        public string $name,
        public string $locale,
        public string $source,
        public ?string $ipAddress,
        public bool $reviewing,
    ) {}
}
