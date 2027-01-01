<x-auth-layout>
    <x-slot name="topBar">
        <p class="auth-split-switch"><a href="{{ route('login') }}">{{ __('messages.log_in') }}</a></p>
    </x-slot>
    <h1 class="auth-split-title mb-8">{{ __('messages.reset_password') }}</h1>

@if (\App\Services\Mail\InstallMail::sends())
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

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
                {{ __('messages.email_password_reset_link') }}
            </x-primary-button>
        </div>
    </form>
@else
@include('auth.partials.forgot-password-no-mail')
@endif
</x-auth-layout>
