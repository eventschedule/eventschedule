<?php

namespace App\Services\Schedules;

use App\Models\Role;

/**
 * How a schedule's address is written: the geocoder's formatted address or the composed one, the short
 * forms a card and a venue line use (in the reader's language, English, or a language asked for), the
 * full address with the country as it is written on a letter, and the raw one the geocoder is asked.
 * ADDRESS_PARTS stays on the model, which the saving hook reads. Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); callers build it with the schedule, except for bestAddress(), which some
 * twenty files ask, and shortVenue(), which Event::shortVenue() calls; both keep their delegates.
 */
final class ScheduleAddress
{
    public function __construct(private Role $role) {}

    public function bestAddress()
    {
        if ($this->role->formatted_address) {
            return $this->role->formatted_address;
        } else {
            return $this->fullAddress();
        }
    }

    public function shortAddress()
    {
        $str = '';

        if ($this->role->translatedAddress1()) {
            $str .= $this->role->translatedAddress1();
        }

        if ($this->role->translatedCity()) {
            if ($str) {
                $str .= ', ';
            }

            $str .= $this->role->translatedCity();
        }

        return $str;
    }

    /**
     * Get a short display string for the venue.
     * Format priority:
     * 1. Name | City (if both have values)
     * 2. Name | Address (else if both have values)
     * 3. Address (else if address has value)
     * 4. City (else)
     */
    public function shortVenue($translate = true, $forceEnglish = false, ?string $want = null)
    {
        if ($forceEnglish) {
            $name = $this->role->englishName();
            $city = $this->role->englishCity();
            $address = $this->role->englishAddress1();
        } elseif ($want !== null) {
            $name = $this->role->textInLanguage('name', $want);
            $city = $this->role->textInLanguage('city', $want);
            $address = $this->role->textInLanguage('address1', $want);
        } else {
            $name = $translate ? $this->role->translatedName() : $this->role->name;
            $city = $translate ? $this->role->translatedCity() : $this->role->city;
            $address = $translate ? $this->role->translatedAddress1() : $this->role->address1;
        }

        // A venue that is only an address is said by the address alone, not "address | address".
        if (! $this->role->hasOwnName()) {
            $name = null;
        }

        if ($name && $city) {
            return $name.' | '.$city;
        }
        if ($name && $address) {
            return $name.' | '.$address;
        }
        if ($address) {
            return $address;
        }

        return $city ?: '';
    }

    public function fullAddress()
    {
        $str = '';

        if ($this->role->translatedAddress1()) {
            $str .= $this->role->translatedAddress1().', ';
        }

        if ($this->role->translatedAddress2()) {
            $str .= $this->role->translatedAddress2().', ';
        }

        if ($this->role->translatedCity()) {
            $str .= $this->role->translatedCity().', ';
        }

        if ($this->role->translatedState()) {
            $str .= $this->role->translatedState().', ';
        }

        if ($this->role->postal_code) {
            $str .= $this->role->postal_code.', ';
        }

        // The code is stored lowercase ("us"); a reader is shown it as it is written on a letter.
        if ($str && $this->role->country_code) {
            $str .= strtoupper($this->role->country_code);
        }

        return $str;
    }

    public function fullAddressRaw()
    {
        $str = '';

        foreach (Role::ADDRESS_PARTS as $part) {
            if ($this->role->{$part}) {
                $str .= $this->role->{$part}.', ';
            }
        }

        if ($str && $this->role->country_code) {
            $str .= $this->role->country_code;
        }

        return $str;
    }
}
