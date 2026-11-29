<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * A save of a schedule's settings, as values (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). The
 * web form builds it in one place, RoleUpdateRequest::toInput(), after ScheduleSaveGuard has held
 * what the member may not change.
 *
 * The form's fields ride in $form, read with the request's own semantics (a field that was not
 * posted is absent, which every step reads as "leave it alone"). They become explicit fields here,
 * one section at a time, with each `*_submitted` marker as `null` (not sent) or its value and a list
 * that can be emptied as `?array` (A3).
 */
final readonly class UpdateScheduleInput
{
    public function __construct(
        public Role $role,
        public User $user,
        public bool $isOwner,
        public ScheduleForm $form,
        /** The form drew Style > Background (aurora_submitted): Aurora's fields are the form's to save. */
        public bool $auroraSubmitted = false,
        /** The guest page shows the next event (show_next_event); null when the switch was not on the form. */
        public ?bool $showNextEvent = null,
        /** Ticket holders are reminded (ticket_reminders_enabled); null when not on the form. */
        public ?bool $ticketRemindersEnabled = null,
        /** How the reminders switch was drawn (ticket_reminders_shown), to tell a switch left alone from a choice; null when not sent. */
        public ?bool $ticketRemindersShown = null,
        /** Hours before the event the reminder goes (ticket_reminders_hours); null when empty or not sent. */
        public ?int $ticketReminderHours = null,
        /** The main address of a direct custom domain (custom_domain_main_address), as posted; null unless the form drew the choice (custom_domain_main_address_submitted). */
        public mixed $customDomainMainAddress = null,
        /** The page style (page_mode), as posted; null when not sent. */
        public mixed $pageMode = null,
        /** The list's picture size (list_image_size), as posted; null when not sent. */
        public mixed $listImageSize = null,
        /** The venue map is on (show_venues_map); null when the switch was not on the form. */
        public ?bool $showVenuesMap = null,
        /** The map opens on arrival (venues_map_open); null when its switch was not drawn. */
        public ?bool $venuesMapOpen = null,
    ) {}
}
