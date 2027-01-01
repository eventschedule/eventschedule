<?php

namespace App\Http\Requests;

use App\Services\Mail\InstallMailProviders;
use App\Services\Mail\InstallMailSettings;
use App\Services\Schedules\ScheduleSaveGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The mail server a selfhost admin types on /admin/email. What a provider's choice already says (its
 * server, port and encryption, and sometimes its user name) is filled in where it was left empty.
 */
class SaveInstallMailRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Before anything about the form is answered: this page is no page on the hosted service.
        abort_unless(InstallMailSettings::offered(), 404);

        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $chosen = InstallMailProviders::find($this->string('provider')->value());

        $this->merge([
            'host' => strtolower(trim((string) ($this->input('host') ?: ($chosen['host'] ?? '')))),
            'port' => $this->input('port') ?: ($chosen['port'] ?? null),
            'encryption' => $this->input('encryption') ?: ($chosen['encryption'] ?? 'tls'),
            'from_name' => trim((string) $this->input('from_name')) ?: (string) config('mail.configured.from.name', config('app.name')),
        ]);

        if (! $chosen) {
            return;
        }

        $this->merge(['username' => InstallMailProviders::username($chosen, $this->string('username')->value())]);

        // An account of somebody's own sends as itself. And a key is shown in groups that are not part of it.
        if ($chosen['user'] === 'address') {
            $this->merge(['from_address' => $this->input('username')]);
        }
        if ($chosen['secret'] !== 'smtp') {
            $this->merge(['password' => preg_replace('/\s+/u', '', $this->string('password')->value())]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $chosen = InstallMailProviders::find($this->string('provider')->value());
        $asksForUser = $chosen && ! InstallMailProviders::namesItself($chosen);

        return [
            'provider' => ['required', 'string', Rule::in(InstallMailProviders::keys())],
            'host' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                if (! filter_var($value, FILTER_VALIDATE_IP) && ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', (string) $value)) {
                    $fail(__('messages.site_email_server_invalid'));
                }
            }],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'username' => [$asksForUser ? 'required' : 'nullable', 'string', 'max:255', ...(($chosen['user'] ?? null) === 'address' ? ['email'] : [])],
            'password' => ['nullable', 'string', 'max:2048'],
            'from_address' => ['required', 'string', 'email', 'max:255'],
            'from_name' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'provider' => __('messages.site_email_through'),
            'host' => __('messages.site_email_server'),
            'port' => __('messages.port'),
            'username' => __('messages.site_email_user'),
            'password' => __('messages.password'),
            'from_address' => __('messages.from_address'),
            'from_name' => __('messages.from_name'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->filled('password')) {
                return;
            }

            $saved = InstallMailSettings::saved();

            // The saved password belongs to the server and the user it was typed for.
            if ($saved && $saved['has_password']) {
                $lost = InstallMailSettings::passwordIsLost();
                if ($lost || ScheduleSaveGuard::mailServerMovedWithoutPassword(['password' => true] + $saved, $this->settings())) {
                    $validator->errors()->add('password', __($lost ? 'messages.site_email_password_lost' : 'messages.site_email_password_again', ['server' => $saved['host']]));
                }
            } elseif ($this->input('provider') !== InstallMailProviders::OTHER || $this->filled('username')) {
                $validator->errors()->add('password', __('validation.required', ['attribute' => __('messages.password')]));
            }
        });
    }

    /** @return array<string, mixed> what InstallMailSettings::save() keeps, without the password */
    public function settings(): array
    {
        return [
            'provider' => (string) $this->input('provider'),
            'host' => (string) $this->input('host'),
            'port' => (int) $this->input('port'),
            'encryption' => (string) $this->input('encryption'),
            'username' => (string) $this->input('username'),
            'from_address' => (string) $this->input('from_address'),
            'from_name' => (string) $this->input('from_name'),
        ];
    }
}
