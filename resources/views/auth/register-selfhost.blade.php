{{-- The sign-up of a selfhost install: the setup wizard in two steps, or step 2 by itself where the
     database is already there (App\View\Accounts\SelfhostSignup). Hosted signs up at auth/register. --}}
<x-auth-layout>
    @php
        $language = match (true) {
            request()->has('lang') && is_valid_language_code(request('lang')) => request('lang'),
            session()->has('guest_language') => session('guest_language'),
            default => null,
        };
        $config = $page->forScript($language);
        $guide = 'https://eventschedule.com/docs/selfhost/installation';
        $social = ! $page->connectsDatabase && public_registration_enabled() && (config('services.google.client_id') || facebook_login_enabled());
    @endphp
    <x-slot name="head">
        <script {!! nonce_attr() !!}>
            window.SelfhostSignupConfig = @json($config);
        </script>
        @vite('resources/js/pages/selfhost-signup.js')
        @include('auth.partials.selfhost-signup-styles')
    </x-slot>

    <x-slot name="topBar">
        <p class="auth-split-switch">
            @if ($page->connectsDatabase)
            <a href="{{ $guide }}#database" id="setup-guide-link" target="_blank" rel="noopener noreferrer">{{ __('messages.setup_guide_link') }}</a>
            @elseif (! $page->isFirst)
            <span class="is-question">{{ __('messages.already_registered') }}</span>
            <a href="{{ route('login') }}">{{ __('messages.log_in') }}</a>
            @else
            <span aria-hidden="true"></span>
            @endif
        </p>
    </x-slot>

    <form method="POST" action="{{ route('sign_up', array_filter(['lang' => $language])) }}" id="selfhost-signup" class="w-full">
        @csrf
        <input type="hidden" id="timezone" name="timezone"/>
        <input type="hidden" id="language_code" name="language_code"/>

        @if ($page->connectsDatabase)
        @include('auth.partials.setup-database-step')
        @endif

        <fieldset id="account-step" class="min-w-0" @if ($page->connectsDatabase) hidden disabled @endif>
            @if ($page->connectsDatabase)
            <div class="setup-step">
                <p><b>{{ __('messages.setup_step_of', ['current' => 2, 'total' => 2]) }}</b></p>
                <span class="setup-bars" aria-hidden="true"><i class="is-on"></i><i class="is-on"></i></span>
            </div>
            @endif
            @if ($page->isFirst && ! $page->connectsDatabase)
            {{-- The Docker image connects its own database, so this is the first page they see. --}}
            <p class="setup-welcome mb-5">{{ __('messages.setup_welcome_title') }}</p>
            @endif
            <h1 class="auth-split-title is-setup" tabindex="-1">{{ __('messages.setup_guide_step_account') }}</h1>
            @if ($page->isFirst)
            <p class="auth-split-lead">{{ __('messages.setup_account_text') }}</p>
            @endif

            <div id="setup-error" role="alert" class="setup-alert" @unless ($errors->any()) hidden @endunless>
                <p><span data-text>{{ $errors->first() }}</span> <a id="setup-log-in" href="{{ route('login') }}" hidden>{{ __('messages.log_in') }}</a></p>
            </div>

            @if (! empty($smsPhone))
            <input type="hidden" name="sms_token" value="{{ old('sms_token', session('sms_token', request('sms_token'))) }}">
            <div class="mt-6 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 rounded-lg">
                <p class="text-sm text-green-700 dark:text-green-300">{{ __('messages.phone_will_be_verified') }}: <bdi dir="ltr">{{ $smsPhone }}</bdi></p>
            </div>
            @endif

            <div class="mt-6">
                <x-input-label for="name" :value="__('messages.full_name')" />
                <x-text-input id="name" class="block w-full" type="text" name="name" :value="old('name')" required
                    :autofocus="! $page->connectsDatabase" autocomplete="name" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div class="mt-5">
                <x-input-label for="email" :value="__('messages.email')" />
                <x-text-input id="email" class="block w-full" type="email" name="email" required autocomplete="email" autocapitalize="off" spellcheck="false" aria-describedby="email-help"
                    :value="old('email', base64_decode(is_string(request()->email) ? request()->email : ''))" />
                <p id="email-help" class="mt-2 text-sm">{{ __('messages.setup_email_help') }}</p>
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <div class="mt-5">
                <x-input-label for="password" :value="__('messages.password')" />
                <x-password-input id="password" class="block w-full" name="password" required minlength="8"
                    autocomplete="new-password" aria-describedby="password-help" />
                <p id="password-help" class="mt-2 text-sm">{{ __('messages.password_min_chars') }}</p>
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <x-honeypot />
            <x-turnstile />

            <div class="mt-6 flex items-start gap-3" id="terms-field">
                <input id="terms" name="terms" type="checkbox" value="1" {{ old('terms') ? 'checked' : '' }} required class="setup-tick">
                <label for="terms" class="setup-tick-label">
                    {!! str_replace([':terms'], [
                        '<a href="'.policy_url('terms', '/self-hosting-terms-of-service').'" target="_blank">'.__('messages.terms_of_service').'</a>',
                    ], __('messages.i_accept_the_terms')) !!}
                </label>
            </div>
            <x-input-error :messages="$errors->get('terms')" class="mt-2" />

            @if (\App\Services\ErrorReporting\ErrorReportConsent::isAsked())
            <div class="mt-3 flex items-start gap-3">
                <input id="report_errors" name="report_errors" type="checkbox" value="1" class="setup-tick">
                <label for="report_errors" class="setup-tick-label">{{ __('messages.report_errors') }}</label>
            </div>
            @endif

            <button type="submit" class="auth-split-go mt-6">{{ __($page->isFirst ? 'messages.setup_create_site' : 'messages.create_account') }}</button>
            @if ($page->connectsDatabase)
            <button type="button" id="setup-back" class="setup-quiet">{{ __('messages.back') }}</button>
            @endif

            @if ($social)
            <div id="google-signup-section" class="w-full">
                <div class="auth-split-or">{{ __('messages.or') }}</div>
                <div class="space-y-3">
                    @if (config('services.google.client_id'))
                    <x-google-button>{{ __('messages.continue_with_google') }}</x-google-button>
                    @endif
                    @if (facebook_login_enabled())
                    <x-facebook-button>{{ __('messages.continue_with_facebook') }}</x-facebook-button>
                    @endif
                </div>
            </div>
            @endif
        </fieldset>

        @if ($page->connectsDatabase)
        {{-- In place of both steps while the tables are made, a slice per request. --}}
        <div id="setup-building" hidden>
            <h1 class="auth-split-title is-setup" tabindex="-1">{{ __('messages.setup_building_title') }}</h1>
            <p class="auth-split-lead">{{ __('messages.setup_building_text') }}</p>
            <div class="setup-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="{{ __('messages.setup_building_title') }}"><i></i></div>
            <p class="setup-progress-line"><span id="setup-doing" aria-live="polite">{{ __('messages.setting_up_database') }}</span><bdi dir="ltr" id="setup-percent"></bdi></p>
        </div>
        @endif
    </form>
    @includeWhen($social, 'partials.social-login-guard')
</x-auth-layout>
