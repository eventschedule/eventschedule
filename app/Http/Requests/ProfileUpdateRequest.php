<?php

namespace App\Http\Requests;

use App\Actions\Accounts\UpdateProfileInput;
use App\Models\User;
use App\Rules\NoFakeEmail;
use App\Rules\NotBlocklisted;
use App\Rules\UsableTimezone;
use App\Support\CurrentSetupGuide;
use App\Utils\TimezoneUtils;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Store the listed name for a backward-compat alias (Asia/Calcutta -> Asia/Kolkata): every
     * schedule this user creates afterwards copies it, and the schedule form's rule and select
     * are both built from the listed names.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('timezone')) && ($timezone = TimezoneUtils::canonicalize($this->input('timezone')))) {
            $this->merge(['timezone' => $timezone]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => array_merge(
                ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($this->user()->id)],
                // Only when the address is changing: an account made before its domain went on
                // the operator's list must still be able to save its settings.
                strtolower((string) $this->input('email')) !== strtolower((string) $this->user()->email) ? [new NotBlocklisted(address: false)] : [],
                config('app.hosted') ? [new NoFakeEmail] : []
            ),
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{1,14}$/', Rule::unique(User::class)->ignore($this->user()->id)],
            'timezone' => ['required', 'string', 'max:255', new UsableTimezone],
            'language_code' => ['required', 'string', 'in:'.implode(',', array_keys(config('app.supported_languages', ['en' => 'english'])))],
            'profile_image' => ['image', 'max:2500'],
            'use_24_hour_time' => ['nullable', 'boolean'],
            'is_subscribed' => ['nullable', 'boolean'],
            'default_role_id' => ['nullable', 'integer', 'exists:roles,id'],
        ];
    }

    /**
     * A profile save as UpdateProfile takes it (ProfileController::update(), the only door): the
     * validated fields with the clock switch as the account stores it, the two switches only when
     * the form posted them (other forms post to the same action without them), the suggestions
     * switch only when posted, and the picture when one was uploaded.
     */
    public function toInput(): UpdateProfileInput
    {
        $validated = $this->validated();
        $validated['use_24_hour_time'] = $this->clock();
        if ($this->has('ask_before_following')) {
            $validated['follow_consent_dismissed'] = ! $this->boolean('ask_before_following');
        }
        if ($this->has('is_subscribed')) {
            $validated['is_subscribed'] = $this->boolean('is_subscribed');
        }

        return new UpdateProfileInput(
            $this->user(),
            $validated,
            $this->has('show_suggestions') ? $this->boolean('show_suggestions') : null,
            $this->hasFile('profile_image') ? $this->file('profile_image') : null,
            CurrentSetupGuide::visit($this),
        );
    }

    /**
     * The clock as the account keeps it. The switch shows the time zone's own clock until the
     * person chooses (uses_24_hour_time()), so one left as it was shown chooses nothing. Turned
     * off it is "not chosen" again, unless the time zone would turn it straight back on.
     */
    private function clock(): ?bool
    {
        $on = $this->boolean('use_24_hour_time');

        if ($on === uses_24_hour_time($this->user(), null)) {
            return $this->user()->use_24_hour_time;
        }

        return $on ?: (detect_24_hour_time($this->validated('timezone'), null) ? false : null);
    }
}
