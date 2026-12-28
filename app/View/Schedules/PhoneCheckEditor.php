<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the check of the schedule's phone number starts from (Details in role/edit.blade.php,
 * resources/js/pages/role-edit/phone-check.js): where a code is asked for, where it is checked, and the word the
 * button goes back to when a code could not be sent. The page draws the check only while the number is unverified.
 */
final class PhoneCheckEditor
{
    public function __construct(private Role $role) {}

    /** @return array{sendCodeUrl: string, verifyCodeUrl: string, csrfToken: string|null, t: array<string, string>} */
    public function setup(): array
    {
        return [
            'sendCodeUrl' => route('role.phone.send_code', ['subdomain' => $this->role->subdomain]),
            'verifyCodeUrl' => route('role.phone.verify_code', ['subdomain' => $this->role->subdomain]),
            'csrfToken' => csrf_token(),
            't' => ['verify_u' => __('messages.verify')],
        ];
    }
}
