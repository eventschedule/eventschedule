{{-- `quiet` shows nothing unless Cloudflare wants a challenge. Its token then arrives on its own a
     moment after load, so the form that asks for it must wait for one at submit (auth/login). --}}
@props(['quiet' => false])
@if (\App\Utils\TurnstileUtils::isEnabled())
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer {!! nonce_attr() !!}></script>
    @endonce
    <div class="cf-turnstile {{ $quiet ? '' : 'mt-4' }}" data-sitekey="{{ \App\Utils\TurnstileUtils::getSiteKey() }}" data-size="flexible" @if ($quiet) data-appearance="interaction-only" data-before-interactive-callback="turnstileShown" data-after-interactive-callback="turnstileHidden" @endif></div>
    <x-input-error :messages="$errors->get('cf-turnstile-response')" class="mt-2" />
@endif
