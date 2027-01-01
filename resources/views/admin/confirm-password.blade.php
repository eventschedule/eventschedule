<x-auth-layout>
    <x-slot name="topBar">
        <p class="auth-split-switch"><a href="{{ route('home') }}">{{ __('messages.dashboard') }}</a></p>
    </x-slot>
    <h1 class="auth-split-title is-long">{{ __('messages.confirm_password') }}</h1>

    <p class="auth-split-lead mb-8">{{ __('messages.admin_confirm_password') }}</p>

    @if (session('warning'))
        <div class="mb-4 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
            <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <span>{{ session('warning') }}</span>
            </p>
        </div>
    @endif

    {{-- From the dashboard's invitation to join the network: the settings it opens are behind
         this confirm, which would otherwise be a password box with no word about why. --}}
    @if (! empty($fromFederationInvite))
        <p class="mb-3 text-sm font-medium text-gray-900 dark:text-white">
            {{ __('messages.federation_invite_confirm_context', ['site' => parse_url((string) config('app.nexus_url'), PHP_URL_HOST) ?: 'eventschedule.com']) }}
        </p>
    @endif

    <form method="POST" action="{{ route('admin.password.confirm') }}">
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
