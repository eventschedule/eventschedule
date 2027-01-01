<x-auth-layout>
    <x-slot name="topBar">
        <p class="auth-split-switch"><a href="{{ route('login') }}">{{ __('messages.log_in') }}</a></p>
    </x-slot>
    <div id="totp-section">
        <h1 class="auth-split-title is-long">{{ __('messages.two_factor_challenge') }}</h1>
        <p class="auth-split-lead mb-8">{{ __('messages.two_factor_challenge_description') }}</p>

        <form method="POST" action="{{ route('two-factor.challenge') }}">
            @csrf
            <x-honeypot />

            <div>
                <x-input-label for="code" :value="__('messages.two_factor_code')" />
                <x-text-input id="code" class="block mt-1 w-full" type="text" name="code" autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]*" maxlength="6" />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>

            <button type="submit" class="auth-split-go mt-6">{{ __('messages.verify') }}</button>
            <p class="auth-split-switch mt-2"><button type="button" id="show-recovery">{{ __('messages.two_factor_use_recovery_code') }}</button></p>
        </form>
    </div>

    <div id="recovery-section" class="hidden">
        <h1 class="auth-split-title is-long">{{ __('messages.two_factor_recovery') }}</h1>
        <p class="auth-split-lead mb-8">{{ __('messages.two_factor_recovery_description') }}</p>

        <form method="POST" action="{{ route('two-factor.challenge') }}">
            @csrf
            <x-honeypot />

            <div>
                <x-input-label for="recovery_code" :value="__('messages.two_factor_recovery_code')" />
                <x-text-input id="recovery_code" class="block mt-1 w-full" type="text" name="recovery_code" autocomplete="off" />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
            </div>

            <button type="submit" class="auth-split-go mt-6">{{ __('messages.verify') }}</button>
            <p class="auth-split-switch mt-2"><button type="button" id="show-totp">{{ __('messages.two_factor_use_authenticator') }}</button></p>
        </form>
    </div>

    <script {!! nonce_attr() !!}>
        document.getElementById('show-recovery').addEventListener('click', function() {
            document.getElementById('totp-section').classList.add('hidden');
            document.getElementById('recovery-section').classList.remove('hidden');
            document.getElementById('recovery_code').focus();
        });
        document.getElementById('show-totp').addEventListener('click', function() {
            document.getElementById('recovery-section').classList.add('hidden');
            document.getElementById('totp-section').classList.remove('hidden');
            document.getElementById('code').focus();
        });
    </script>
</x-auth-layout>
