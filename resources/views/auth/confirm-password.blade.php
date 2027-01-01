<x-auth-layout>
    <x-slot name="topBar">
        <p class="auth-split-switch"><a href="{{ route('home') }}">{{ __('messages.dashboard') }}</a></p>
    </x-slot>
    <h1 class="auth-split-title is-long mb-8">{{ __('messages.confirm_password') }}</h1>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('messages.password')" />

            <x-password-input id="password" class="block mt-1 w-full"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <button type="submit" class="auth-split-go mt-6">{{ __('messages.confirm') }}</button>
    </form>
</x-auth-layout>
