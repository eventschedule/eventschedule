<?php

namespace App\Actions\Schedules;

use App\Services\Venues\GeocodingService;

/**
 * The schedule form's Validate button: asks Google about the address typed so far and answers the
 * form's fields as Google has them (RoleController::validateAddress() is its door, and words each
 * refusal as it always has). Through GeocodingService::lookup(), fresh: someone is waiting on it.
 */
final class ValidateAddress
{
    public const NO_ADDRESS = 'no_address';

    public const NOT_CONFIGURED = 'not_configured';

    public const NOT_FOUND = 'not_found';

    public const FAILED = 'failed';

    /**
     * @param  string|null  $address  the address composed from the posted fields (ScheduleAddress::fullAddress())
     * @return array<string, mixed>|string the form's fields, or one of the codes above
     */
    public function handle(?string $address): array|string
    {
        if (! $address) {
            return self::NO_ADDRESS;
        }

        // Through the shared cache, like the saving hook, so an address already resolved is
        // not paid for twice. Anything but a hit is asked again: someone is waiting on this.
        $geocode = GeocodingService::lookup($address, fresh: true);

        if ($geocode['status'] === GeocodingService::NOT_CONFIGURED) {
            return self::NOT_CONFIGURED;
        }

        // Only Google saying "no such address" is a verdict on what was typed. A timeout, an
        // exhausted quota or a rejected key is ours, and must not read as a wrong address.
        if (GeocodingService::isDefinitiveMiss($geocode)) {
            return self::NOT_FOUND;
        }

        if (! GeocodingService::isResolved($geocode)) {
            return self::FAILED;
        }

        $addressComponents = $geocode['address_components'];

        $addressParts = [
            'street_number' => '',
            'route' => '',
            'sublocality_level_1' => '',
            'locality' => '',
            'administrative_area_level_1' => '',
            'postal_code' => '',
            'country' => '',
        ];

        foreach ($addressComponents as $component) {
            foreach ($component['types'] as $type) {
                if (array_key_exists($type, $addressParts)) {
                    $addressParts[$type] = $type == 'country' ? $component['short_name'] : $component['long_name'];
                }
            }
        }

        $address1 = trim($addressParts['street_number'].' '.$addressParts['route']);
        $address2 = $addressParts['sublocality_level_1'];
        $city = $addressParts['locality'] ?: $addressParts['sublocality_level_1'];
        $state = $addressParts['administrative_area_level_1'];
        $postal_code = $addressParts['postal_code'];
        $country = $addressParts['country'];

        return [
            'address1' => $address1,
            'address2' => $address2,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postal_code,
            'country' => $country,
            'formatted_address' => $address1.' '.$city.' '.$state.' '.$postal_code,
            'lat' => $geocode['lat'],
            'lng' => $geocode['lng'],
        ];
    }
}
