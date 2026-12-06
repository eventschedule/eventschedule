<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Services\Imports\ImportOptions;

/**
 * A schedule's booking form: whether it uses one and wants an account for it, its options read with
 * every key present and typed (normalizeBookingFormConfig()), and which fields it requires.
 * BOOKING_FORM_REQUIRABLE_FIELDS stays on the model, which the schedule form and tests read. Moved
 * verbatim from App\Models\Role (REFACTOR_PLAN.md P-B); callers build it with the schedule.
 */
final class BookingForm
{
    public function __construct(private Role $role) {}

    public function usesBookingForm()
    {
        if ($this->role->isTalent()) {
            return true;
        }

        return $this->role->event_request_form === 'booking';
    }

    /**
     * Whether a visitor who submits without an account is sent to the booking form. The owner's
     * choice, except that "AI import" with no AI key on the install would only show the visitor the
     * operator's setup steps, so the booking form stands in for it.
     */
    public function guestsGetBookingForm(): bool
    {
        return $this->usesBookingForm() || ! ImportOptions::aiAvailable();
    }

    /**
     * Whether the booking form opens for a visitor at all. Beside the schedules that chose it, a
     * venue or curator on "AI import" with no account required offers it too, as the "fill in the
     * details yourself" way past the AI box (a visitor with nothing to paste, or a day's AI reads
     * used up). One that requires an account still goes through RoleGuestController::request().
     */
    public function bookingFormOpens(): bool
    {
        return $this->usesBookingForm() || ! $this->role->require_account;
    }

    /**
     * Whether a guest has to create an account to send a booking-form request.
     *
     * Never on a talent schedule. roles.require_account defaults to true and the settings page has
     * no toggle for it on a talent, so every talent carries a true it never chose - and a request to
     * book a performer is read by hand anyway (see RoleGuestController::request()).
     */
    public function bookingFormRequiresAccount(): bool
    {
        return ! $this->role->isTalent() && (bool) $this->role->require_account;
    }

    /**
     * The booking form options with every key present and typed, whatever is stored.
     *
     * @return array{required_fields: array<string, bool>, allow_online: bool, ask_phone: bool}
     */
    public function bookingFormConfig(): array
    {
        return self::normalizeBookingFormConfig($this->role->booking_form_config);
    }

    /**
     * Null (never saved) and anything malformed resolve to the defaults: nothing required and the
     * Online option offered, which is how the form behaved before these options existed.
     *
     * @return array{required_fields: array<string, bool>, allow_online: bool, ask_phone: bool}
     */
    public static function normalizeBookingFormConfig(mixed $config): array
    {
        $config = is_array($config) ? $config : [];
        $stored = is_array($config['required_fields'] ?? null) ? $config['required_fields'] : [];

        $required = [];
        foreach (Role::BOOKING_FORM_REQUIRABLE_FIELDS as $field) {
            $required[$field] = filter_var($stored[$field] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        return [
            'required_fields' => $required,
            'allow_online' => array_key_exists('allow_online', $config)
                ? filter_var($config['allow_online'], FILTER_VALIDATE_BOOLEAN)
                : true,
            // Defaults to FALSE, unlike allow_online: an existing schedule's form must not sprout a
            // field its owner never asked for.
            'ask_phone' => filter_var($config['ask_phone'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function bookingFormRequires(string $field): bool
    {
        // A venue schedule's booking form has no location to fill in: the venue is the location.
        if ($field === 'location' && $this->role->isVenue()) {
            return false;
        }

        // A field the form does not ask for cannot be required. Keeps a stored `phone => true` inert
        // while the owner has the phone field switched off, so an out-of-sync page or a stale config
        // can never produce a requirement the visitor has no way to satisfy.
        if ($field === 'phone' && ! $this->bookingFormAsksPhone()) {
            return false;
        }

        return $this->bookingFormConfig()['required_fields'][$field] ?? false;
    }

    /**
     * @return array<string, bool> requirable field => whether this schedule requires it
     */
    public function bookingFormRequiredFields(): array
    {
        $required = [];
        foreach (Role::BOOKING_FORM_REQUIRABLE_FIELDS as $field) {
            $required[$field] = $this->bookingFormRequires($field);
        }

        return $required;
    }

    public function bookingFormAllowsOnline(): bool
    {
        return $this->bookingFormConfig()['allow_online'];
    }

    /**
     * Whether the booking form asks the visitor for a phone number at all.
     *
     * Asked of signed-in visitors too, unlike the name and email: the account supplies those, and a
     * phone number is the one contact detail it does not have.
     */
    public function bookingFormAsksPhone(): bool
    {
        return $this->bookingFormConfig()['ask_phone'];
    }
}
