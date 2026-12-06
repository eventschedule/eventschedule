{{-- Both App Update pages: how the last update ended, for an hour (AppUpdateService::
     progressForPage()), unless the page was reached by a redirect that already says it. The link to
     what is new in it is in the line under it (partials/app-update-copy). --}}
@php($ltrVersion = fn (?string $version) => '<bdi dir="ltr">'.e((string) $version).'</bdi>')
@if (($update_progress['step'] ?? null) === 'done' && ! ($unfinished ?? null) && ! session()->has('app_update_said'))
    <x-page-notice tone="success" role="status">
        {!! __('messages.app_update_done', ['version' => $ltrVersion($update_progress['to']), 'from' => $ltrVersion($update_progress['from'])]) !!}
    </x-page-notice>
@elseif (($update_progress['step'] ?? null) === 'failed' && ! ($obstacle ?? null) && ! ($files_blocked ?? null) && ! ($unfinished ?? null) && ! session()->has('app_update_refused'))
    <x-page-notice tone="error" role="status">
        {{ $update_progress['message'] }}
        @if (auth()->user()?->isAdmin())
            <x-slot name="action"><x-link :href="route('admin.logs')">{{ __('messages.logs') }}</x-link></x-slot>
        @endif
    </x-page-notice>
@endif
