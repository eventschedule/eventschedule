{{-- Both App Update pages: an update that is in but not finished (AppUpdateService::
     unfinishedUpdate(), read after the page's own finishUpdate()), said plainly with what will
     finish it. The pages used to say "You're up to date!" over each of these. --}}
@php($ltrVersion = fn (?string $version) => '<bdi dir="ltr">'.e((string) $version).'</bdi>')
@switch($unfinished['state'])
    @case('stale')
        <x-page-notice tone="info">{!! __('messages.app_update_unfinished_stale', ['version' => $ltrVersion($unfinished['version']), 'installed' => $ltrVersion($version_installed)]) !!}</x-page-notice>
        @break
    @case('failed')
        <x-page-notice tone="error">
            {!! __('messages.app_update_unfinished_failed', ['version' => $ltrVersion($unfinished['version'])]) !!}
            @if (auth()->user()?->isAdmin())
                <x-slot name="action"><x-link :href="route('admin.logs')">{{ __('messages.logs') }}</x-link></x-slot>
            @endif
        </x-page-notice>
        @break
    @case('manual')
        <x-page-notice tone="warn">{!! __('messages.app_update_unfinished_manual', ['version' => $ltrVersion($unfinished['version'])]) !!}</x-page-notice>
        @break
    @default
        <x-page-notice tone="warn">{!! __('messages.app_updated_unfinished', ['version' => $ltrVersion($unfinished['version'])]) !!}</x-page-notice>
@endswitch
