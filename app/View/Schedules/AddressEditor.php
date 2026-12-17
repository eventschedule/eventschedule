<?php

namespace App\View\Schedules;

use App\Models\CustomDomainSetting;
use App\Models\Role;

/**
 * What the schedule form's address and its editor start from (Settings; resources/js/pages/role-edit/
 * schedule-url.js): the address the Copy button hands out, the hostname a direct domain points at, the
 * domain mode the editor opens on and which address is the main one. After a refused save the mode
 * and the main address are the ones sent.
 */
final class AddressEditor
{
    public function __construct(private Role $role) {}

    /** The domain mode the editor opens on: subdomain, redirect or direct. */
    public function mode(): mixed
    {
        return old('custom_domain_mode', $this->role->custom_domain_mode) ?: 'subdomain';
    }

    /** Which address a direct domain's schedule hands out: the domain ("custom") or the subdomain. */
    public function mainAddress(): mixed
    {
        return old('custom_domain_main_address', CustomDomainSetting::mainAddressOf($this->role));
    }

    /** @return array{appHostname: string, scheduleUrl: string} */
    public function setup(): array
    {
        return [
            'appHostname' => (string) config('services.digitalocean.app_hostname'),
            'scheduleUrl' => $this->role->exists ? $this->role->getGuestUrl(true) : '',
        ];
    }
}
