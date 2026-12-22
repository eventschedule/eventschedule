<?php

namespace App\View\Schedules;

/**
 * What the check of a venue's address starts from on the schedule form (Address in role/edit.blade.php,
 * resources/js/pages/role-edit/address.js): where Validate asks, and the words the page answers in while it
 * waits, when nothing was found, when asking failed, and when there is no address to look up on a map. The page
 * draws Validate and Accept only where a Google key is set.
 */
final class AddressCheckEditor
{
    /** @return array{validateAddressUrl: string, csrfToken: string|null, t: array<string, string>} */
    public function setup(): array
    {
        return [
            'validateAddressUrl' => route('validate_address'),
            'csrfToken' => csrf_token(),
            't' => [
                'searching_u' => __('messages.searching'),
                'address_not_found_u' => __('messages.address_not_found'),
                'an_error_occurred_u' => __('messages.an_error_occurred'),
                'please_enter_address_u' => __('messages.please_enter_address'),
            ],
        ];
    }
}
