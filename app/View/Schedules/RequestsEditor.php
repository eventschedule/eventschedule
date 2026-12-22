<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Schedules\BookingForm;

/**
 * What the booking form's options start from in the schedule form's Requests row (Engagement > Requests in
 * role/edit.blade.php): the stored options and the fields an owner may require. The row's script
 * (resources/js/pages/role-edit/requests.js) reads the page alone, so nothing here goes in the island.
 */
final class RequestsEditor
{
    /** @var array{required_fields: array<string, bool>, allow_online: bool, ask_phone: bool}|null */
    private ?array $options = null;

    public function __construct(private Role $role) {}

    /** @return array{required_fields: array<string, bool>, allow_online: bool, ask_phone: bool} */
    public function bookingOptions(): array
    {
        return $this->options ??= (new BookingForm($this->role))->bookingFormConfig();
    }

    /**
     * The fields that are always on the booking form, each with one checkbox that requires it. `phone` is
     * requirable but deliberately not here: it answers two questions (ask at all, then require), so it has a
     * nested block of its own under the list.
     *
     * @return array<string, string>
     */
    public function bookingFields(): array
    {
        $fields = [
            'event_name' => __('messages.event_name'),
            'date_time' => __('messages.date_and_time'),
            'description' => __('messages.description'),
            'location' => __('messages.location'),
        ];
        // A venue is its own location, so that requirement never applies there.
        if ($this->role->isVenue()) {
            unset($fields['location']);
        }

        return $fields;
    }
}
