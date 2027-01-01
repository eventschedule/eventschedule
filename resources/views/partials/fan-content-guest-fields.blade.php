{{--
    Name / email for fan content submitted without an account.

    Rendered only for signed-out visitors on schedules that accept guest submissions;
    everyone else either already has a user attached or is sent to sign in first.
    EventFanContentController::guestSubmitterAttributes() validates these server-side.

    The anti-spam token is a hidden field here rather than a widget per form: these
    forms repeat once per event part, and rendering a Turnstile widget in each would
    put dozens on a page. One shared widget (partials.fan-content-turnstile) fills
    every form's token on submit.

    The honeypot lives here too, so it renders under exactly the same condition as the
    server-side check in EventFanContentController::guestSubmitterAttributes(). Turnstile is off
    whenever TURNSTILE_* is unset (every selfhost install) and on custom domains, so on
    those the honeypot is the only anti-spam layer these forms have.
--}}
@php $fanGuestRole = $role ?? null; @endphp
@if ($fanGuestRole && ! auth()->check() && ! $fanGuestRole->fan_content_require_account)
<x-honeypot />
<div class="flex flex-col sm:flex-row gap-2">
    <input type="text" name="guest_name" value="{{ old('guest_name') }}" required maxlength="255"
           placeholder="{{ __('messages.name') }}" autocomplete="name"
           class="w-full text-sm rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
    <input type="email" name="guest_email" value="{{ old('guest_email') }}" required maxlength="255"
           placeholder="{{ __('messages.email') }}" autocomplete="email"
           class="w-full text-sm rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
</div>
{{-- isActiveForRequest(), not isEnabled(): the site key is registered for the platform domain,
     so on a custom domain the widget can never issue a token. ValidTurnstile skips the check
     there for the same reason, so the token field must not render either. --}}
@if (\App\Utils\TurnstileUtils::isActiveForRequest())
<input type="hidden" name="cf-turnstile-response" class="fan-content-turnstile-token">
@endif
@endif
