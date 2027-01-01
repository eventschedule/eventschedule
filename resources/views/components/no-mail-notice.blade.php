{{-- No mail leaves this install, and what that means on this page (the slot). Setting mail up is for
     whoever runs the server, so a team member is told whom to ask and gets no link. --}}
@if (! \App\Services\Mail\InstallMail::sends())
@php($runsTheSite = auth()->user()?->isAdmin())
<x-page-notice tone="warn" {{ $attributes }} :title="__('messages.no_mail_title')">
    <p class="news-notice-body">{{ $slot }}@if (! $runsTheSite) {{ __('messages.no_mail_ask_admin') }}@endif</p>
    @if ($runsTheSite)
    <x-slot name="action">
        <x-link :href="\App\Services\Mail\InstallMail::setupUrl()" target="_blank">{{ __('messages.how_to_set_up_email') }}</x-link>
    </x-slot>
    @endif
</x-page-notice>
@endif
