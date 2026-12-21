<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class AdminPlanUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'plan_type' => ['required', 'in:free,pro,enterprise'],
            'plan_term' => ['nullable', 'in:month,year'],
            'plan_expires' => ['nullable', 'date'],
            // Give every schedule the owner makes from now on this plan too (GrantedNewSchedules).
            'owner_new_schedules' => ['nullable', 'boolean'],
        ];
    }
}
