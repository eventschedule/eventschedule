{{-- A forgotten password where no mail leaves the install. Two people read this: the one who cannot get
     in, who is told whom to ask, and the one who runs the server, whose way is folded away below. The
     words are the same whatever address is typed: who may have an account here is not said. --}}
@php
    $commands = \App\Services\Install\ServerCommands::class;
    $linkIsLogged = \App\Services\Mail\InstallMail::keepsALog();
@endphp
@include('auth.partials.setup-more-styles')
<style {!! nonce_attr() !!}>
    .reset-own { padding-top: .5rem; font-size: .9375rem; line-height: 1.5rem; color: var(--as-quiet); }
    .reset-own #reset-command { margin-top: 0; height: auto; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .875rem; }
</style>

<p class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.no_mail_title') }}</p>
<p class="auth-split-lead !mt-1">{{ __('messages.no_mail_reset_ask') }}</p>
<a href="{{ route('login') }}" class="auth-split-go mt-6">{{ __('messages.back_to_log_in') }}</a>

<details class="setup-more" @if (session('status') || $errors->any()) open @endif>
    <summary>{{ __('messages.no_mail_reset_mine') }}</summary>
    <div class="reset-own">
        <p>{{ __($commands::inContainer() ? 'messages.no_mail_reset_admin_docker' : 'messages.no_mail_reset_admin') }}</p>
        <x-copy-link id="reset-command" class="mt-3" quiet :value="$commands::setPassword()" :label="__('messages.no_mail_reset_mine')" :copy="__('messages.copy')" />

        @if ($linkIsLogged)
        <p class="mt-6">{{ __('messages.no_mail_reset_log') }}</p>
        @if (session('status'))
        <p role="status" class="mt-3 font-medium text-gray-900 dark:text-gray-100">{{ __('messages.no_mail_reset_logged') }}</p>
        @endif
        <form method="POST" action="{{ route('password.email') }}" class="mt-4">
            @csrf
            <x-honeypot />
            <x-input-label for="email" :value="__('messages.email')" />
            <x-text-input id="email" class="block w-full" type="email" name="email" :value="old('email', request()->email)" required autocomplete="email" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
            <x-turnstile />
            <x-secondary-button type="submit" class="mt-4">{{ __('messages.no_mail_reset_write') }}</x-secondary-button>
        </form>
        @endif
    </div>
</details>
