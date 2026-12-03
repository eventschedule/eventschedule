<?php

namespace App\Actions\Admin;

use App\Models\User;

/**
 * What the network card of /admin/settings posted, as values (docs/REFACTOR_PLAN.md 6.2, "An
 * Action's input"). Built by AdminSettingsController::updateSettings() after its validation.
 */
final readonly class SaveNetworkSharingInput
{
    /**
     * @param  mixed  $contactEmail  as posted (null when left empty)
     * @param  array|null  $listSchedules  the encoded ids of the schedules ticked, as posted
     * @param  bool  $demoMode  the demo account is saving (is_demo_mode())
     */
    public function __construct(
        public User $admin,
        public bool $enabled,
        public mixed $contactEmail,
        public ?array $listSchedules,
        public bool $demoMode,
    ) {}
}
