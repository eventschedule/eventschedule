<?php

namespace App\Rules;

use App\Services\Messaging\PhoneReader;
use Illuminate\Contracts\Validation\Rule;

/**
 * A number a form requires has a digit in it: "n/a" and "-" got past `required`, and the sale was
 * stored without one. Whether it is a real number is not asked, because PhoneReader keeps what it
 * cannot read, and the schedule can.
 */
class PhoneHasDigits implements Rule
{
    /**
     * The rules of a buyer's phone field, on every form that has one.
     *
     * @return list<string|self>
     */
    public static function field(bool $required): array
    {
        return $required ? ['required', 'string', 'max:50', new self] : ['nullable', 'string', 'max:50'];
    }

    /**
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        return PhoneReader::hasDigits($value);
    }

    /**
     * @return string
     */
    public function message()
    {
        return __('messages.phone_number_required');
    }
}
