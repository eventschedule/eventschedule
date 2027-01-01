<x-auth-layout>
    <x-slot name="topBar">
        <p class="auth-split-switch"><a href="{{ route('login') }}">{{ __('messages.log_in') }}</a></p>
    </x-slot>
    <h1 class="auth-split-title mb-8">{{ __('messages.reset_password') }}</h1>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @php
        $mailSends = \App\Services\Mail\InstallMail::sends();
        $linkIsLogged = \App\Services\Mail\InstallMail::keepsALog();
    @endphp
    @if (! $mailSends)
    {{-- The same words for everybody, whatever address is typed: who may have an account here is not said. --}}
    <div class="mb-6 rounded-lg border border-amber-200 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-4 text-sm text-gray-700 dark:text-gray-300">
        <p class="font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.no_mail_title') }}</p>
        <p class="mt-1">{{ __('messages.no_mail_reset_ask') }}</p>
        <p class="mt-3">{{ __('messages.no_mail_reset_admin') }}</p>
        <code dir="ltr" class="mt-1 block break-words text-start font-mono text-gray-900 dark:text-gray-100">{{ \App\Services\Install\ServerCommands::setPassword() }}</code>
        @if ($linkIsLogged)
        <p class="mt-3">{{ __('messages.no_mail_reset_log') }}</p>
        @endif
    </div>
    @endif

    @if ($mailSends || $linkIsLogged)
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-honeypot />

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('messages.email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email', request()->email)" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-turnstile />

        <div class="flex items-center justify-between mt-6">
            <a class="hover:underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[var(--brand-blue)] dark:focus:ring-offset-gray-800" href="{{ route('login') }}">
                {{ __('messages.cancel') }}
            </a>
            <x-primary-button>
                {{ __($mailSends ? 'messages.email_password_reset_link' : 'messages.reset_password') }}
            </x-primary-button>
        </div>
    </form>
    @endif
</x-auth-layout>
