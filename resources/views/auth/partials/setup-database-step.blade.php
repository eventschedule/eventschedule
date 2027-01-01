{{-- Step 1 of the setup wizard. A reload fills these in again from the tab's own storage, all but the
     password, which is kept nowhere (resources/js/pages/selfhost-signup.js). --}}
@php
    $database = config('database.connections.mysql');
    $elsewhere = $errors->hasAny(['database_host', 'database_port']);
@endphp
<fieldset id="database-step" class="min-w-0">
    <h1 class="setup-welcome">{{ __('messages.setup_welcome_title') }}</h1>
    <p class="setup-welcome-text">{{ __('messages.setup_welcome_text') }}</p>

    <div class="setup-step">
        <p><b>{{ __('messages.setup_step_of', ['current' => 1, 'total' => 2]) }}</b></p>
        <span class="setup-bars" aria-hidden="true"><i class="is-on"></i><i></i></span>
    </div>
    <h2 class="auth-split-title is-setup" tabindex="-1">{{ __('messages.setup_database_title') }}</h2>
    <p class="auth-split-lead">{{ __('messages.setup_database_text') }}
        <a href="{{ $guide }}#database" target="_blank" rel="noopener noreferrer" class="setup-how">{{ __('messages.setup_database_how') }}</a></p>

    <div class="mt-6">
        @include('auth.partials.setup-address-notice')
        @if ($page->envIsReadOnly())
        <div class="setup-warning" role="alert">
            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" width="20" height="20" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            </svg>
            <p>{!! str_replace('.env', '<bdi dir="ltr">.env</bdi>', e(__('messages.env_not_writable'))) !!} <a href="https://eventschedule.com/docs/selfhost/installation#permissions" target="_blank" rel="noopener noreferrer">{{ __('messages.learn_more') }}</a></p>
        </div>
        @endif
    </div>

    <div id="database-error" role="alert" class="setup-alert" @unless ($errors->has('database_host')) hidden @endunless>
        <p><b data-title></b></p>
        <p data-text>{{ $errors->first('database_host') }}</p>
        <button type="button" id="use-anyway" class="setup-quiet" hidden>{{ __('messages.setup_db_use_anyway') }}</button>
    </div>

    <div class="mt-5">
        <x-input-label for="database_name" :value="__('messages.setup_database_name')" />
        <x-text-input id="database_name" class="block w-full" type="text" name="database_name" :value="old('database_name', $database['database'])" required
            dir="ltr" autocapitalize="off" spellcheck="false" maxlength="255" aria-describedby="database-name-help" />
        <p id="database-name-help" class="setup-help">{!! str_replace('sam_events', '<bdi dir="ltr">sam_events</bdi>', e(__('messages.setup_database_prefix'))) !!}</p>
        <x-input-error :messages="$errors->get('database_name')" class="mt-2" />
    </div>
    <div class="mt-5">
        <x-input-label for="database_username" :value="__('messages.setup_database_user')" />
        <x-text-input id="database_username" class="block w-full" type="text" name="database_username" :value="old('database_username', $database['username'])" required
            dir="ltr" autocapitalize="off" spellcheck="false" maxlength="255" />
        <x-input-error :messages="$errors->get('database_username')" class="mt-2" />
    </div>
    <div class="mt-5">
        <x-input-label for="database_password" :value="__('messages.setup_database_password')" />
        <x-password-input id="database_password" class="block w-full" name="database_password" required dir="ltr" autocomplete="new-password" maxlength="255" aria-describedby="database-password-help" />
        <p id="database-password-help" class="setup-help">{{ __('messages.setup_database_stays') }}</p>
        <x-input-error :messages="$errors->get('database_password')" class="mt-2" />
    </div>

    <details id="database-elsewhere" class="setup-more" @if ($elsewhere) open @endif>
        <summary>{{ __('messages.setup_database_elsewhere') }}</summary>
        <div class="setup-more-fields">
            <div>
                <x-input-label for="database_host" :value="__('messages.setup_database_server')" />
                <x-text-input id="database_host" class="block w-full" type="text" name="database_host" :value="old('database_host', $database['host'])" required
                    dir="ltr" autocapitalize="off" spellcheck="false" maxlength="255" />
            </div>
            <div>
                <x-input-label for="database_port" :value="__('messages.port')" />
                <x-text-input id="database_port" class="block w-full" type="text" name="database_port" :value="old('database_port', $database['port'])" required
                    dir="ltr" inputmode="numeric" maxlength="5" />
            </div>
        </div>
        <x-input-error :messages="$errors->get('database_port')" class="mt-2" />
    </details>

    <button type="submit" id="connect-database" class="auth-split-go mt-6" @disabled($page->envIsReadOnly()) data-busy="{{ __('messages.connecting') }}">{{ __('messages.signup_continue') }}</button>
</fieldset>
