<x-auth-layout>
    {{-- The 2026-12 redesign: the layout draws a page with a top bar in two halves. Google comes
         first (about half of all sign-ins), then the address and password, one button, one line. --}}
    <x-slot name="topBar">
        <p class="auth-split-switch">
            @if (public_registration_enabled())
            <span class="is-question">{{ __('messages.new_here') }}</span>
            <a href="{{ route('sign_up') }}">{{ __('messages.create_account') }}</a>
            @else
            <span aria-hidden="true"></span>
            @endif
        </p>
    </x-slot>
    <h1 class="auth-split-title mb-8">{{ __('messages.log_in') }}</h1>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @php
        $lastLoginMethod = \App\Services\Accounts\SocialLoginUtils::lastMethod();
    @endphp

    {{-- "Continue with Facebook" matched this account by email. Signing in below links it
         (SocialLoginUtils::consumePendingLink), so this is guidance, not an error. --}}
    @if (session('social_link_pending') === 'facebook')
    <div class="mb-4 flex gap-3 rounded-lg border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/20 p-3" role="status">
        <svg class="w-5 h-5 shrink-0 text-[var(--brand-blue)]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
        <p class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.facebook_link_requires_login') }}</p>
    </div>
    @endif

    {{-- Facebook returned no email: a phone-only account, or the permission was unticked. The
         retry asks again with auth_type=rerequest, without which Facebook remembers the "no". --}}
    @if (session('social_email_required') === 'facebook' && facebook_login_enabled())
    <div class="mb-4 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3" role="alert">
        <div class="flex gap-3">
            <svg class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
            <div class="text-sm text-gray-700 dark:text-gray-300">
                <p>{{ __('messages.facebook_email_required') }}</p>
                <x-link href="{{ route('auth.facebook', ['rerequest' => 1]) }}" class="mt-1 inline-block">{{ __('messages.try_again') }}</x-link>
            </div>
        </div>
    </div>
    @endif

    @if (config('services.google.client_id') || facebook_login_enabled())
    <div class="space-y-3">
        @if (config('services.google.client_id'))
        <x-google-button :last-used="$lastLoginMethod === 'google'">{{ __('messages.continue_with_google') }}</x-google-button>
        @endif
        @if (facebook_login_enabled())
        <x-facebook-button :last-used="$lastLoginMethod === 'facebook'">{{ __('messages.continue_with_facebook') }}</x-facebook-button>
        @endif
    </div>
    <div class="auth-split-or">{{ __('messages.or') }}</div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="w-full" id="login-form">
        @csrf
        <x-honeypot />
        <input type="hidden" name="remember" value="on">

        <div>
            <x-input-label for="email" :value="__('messages.email')" />
            {{-- is_string, not a bare request('email'): ?email[]=x hands this an ARRAY, which reaches
                 ComponentAttributeBag::__toString()'s trim() and 500s on an unauthenticated page. --}}
            <x-text-input id="email" class="block w-full" type="email" name="email" :aria-invalid="$errors->has('email') ? 'true' : 'false'"
                :value="old('email', is_string(request('email')) ? request('email') : null)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" role="alert" />
        </div>

        {{-- The reset link sits on the label's line and comes after the field in the page, so Tab
             goes from the address to the password and not to the link. --}}
        <div class="auth-split-pass mt-6">
            <x-input-label for="password" :value="__('messages.password')" />
            <div class="is-field">
                <x-password-input id="password" class="block w-full" name="password" required autocomplete="current-password"
                    :aria-invalid="$errors->has('password') ? 'true' : 'false'" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" role="alert" />
            </div>
            <a class="is-link" href="{{ route('password.request') }}">{{ __('messages.forgot_your_password') }}</a>
        </div>

        <x-turnstile quiet />

        <button type="submit" id="login-btn" class="auth-split-go mt-6">{{ __('messages.log_in') }}</button>

        {{-- Google and Facebook make an account from this page too, so the line is here as well. --}}
        @if (config('app.hosted') && (config('services.google.client_id') || facebook_login_enabled()))
        @include('partials.auth-terms-line')
        @endif
    </form>
    @include('partials.social-login-guard')
    <script {!! nonce_attr() !!}>
        // One press per login, and it waits for Turnstile: the widget is out of sight unless
        // Cloudflare asks something, so a quick press can be ahead of its token. Past eight
        // seconds (not counting a challenge on screen) the form goes anyway and the server answers.
        (function () {
            var form = document.getElementById('login-form');
            var button = document.getElementById('login-btn');
            var widget = form.querySelector('.cf-turnstile');
            var busy = false, asking = false;
            window.turnstileShown = function () { asking = true; widget.classList.add('mt-6'); };
            window.turnstileHidden = function () { asking = false; };
            function token() {
                var field = form.querySelector('input[name="cf-turnstile-response"]');
                return field ? field.value : '';
            }
            form.addEventListener('submit', function (e) {
                if (busy) { e.preventDefault(); return; }
                busy = true;
                button.setAttribute('aria-busy', 'true');
                if (!widget || token()) return;
                e.preventDefault();
                var waited = 0;
                var poll = setInterval(function () {
                    waited += asking ? 0 : 250;
                    if (!token() && waited < 8000) return;
                    clearInterval(poll);
                    form.submit();
                }, 250);
            });
            window.addEventListener('pageshow', function (e) {
                if (!e.persisted) return;
                busy = false;
                button.removeAttribute('aria-busy');
            });
        })();

        document.cookie = "browser_timezone=" + Intl.DateTimeFormat().resolvedOptions().timeZone + ";path=/;max-age=3600;SameSite=Lax";
        (function () {
            // A browser set to Portugal's Portuguese gets pt-PT (its first Portuguese, when it
            // lists several); every other one its two letters.
            var browserLanguage = navigator.language || "en";
            var firstPortuguese = (navigator.languages || [browserLanguage]).filter(function (l) { return /^pt\b/i.test(l); })[0] || "";
            document.cookie = "browser_language=" + (/^pt/i.test(browserLanguage) && /^pt-PT$/i.test(firstPortuguese) ? "pt-PT" : browserLanguage.substring(0, 2)) + ";path=/;max-age=3600;SameSite=Lax";
        })();
    </script>
</x-auth-layout>
