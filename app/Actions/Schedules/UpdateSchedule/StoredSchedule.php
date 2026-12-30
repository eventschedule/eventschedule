<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Models\Role;
use App\View\Schedules\ScheduleLook;

/**
 * What a schedule save compares with, read before the fill replaces it with what was posted. Further
 * down "is this field new?" and "have its options changed?" are questions about what is SAVED.
 */
final readonly class StoredSchedule
{
    public function __construct(
        public string $subdomain,
        public ?string $customDomainMode,
        public ?string $customDomainHost,
        public ?string $customDomainStatus,
        /** @var array<string, mixed> */
        public array $emailSettings,
        public mixed $eventCategories,
        public string $listAnimation,
        public mixed $curatorIds,
        /** @var array<string, mixed> */
        public array $customFields,
        /** @var array<string, mixed> */
        public array $customLabels,
    ) {}

    public static function read(Role $role): self
    {
        return new self(
            subdomain: (string) $role->getOriginal('subdomain'),
            customDomainMode: $role->custom_domain_mode,
            customDomainHost: $role->custom_domain_host,
            customDomainStatus: $role->custom_domain_status,
            emailSettings: $role->getEmailSettings(),
            eventCategories: $role->event_categories,
            listAnimation: (new ScheduleLook($role))->listAnimation(),
            curatorIds: $role->default_curator_ids,
            customFields: (array) $role->event_custom_fields,
            customLabels: (array) $role->custom_labels,
        );
    }
}
