{{-- Both App Update pages: what a waiting release is, where its notes are and what to do before
     pressing Update; or, up to date, what the installed version brought. $docsUrl is the guide's
     section for the page it is on (the one its Help button opens). Versions are left-to-right
     tokens in any language. --}}
@php($ltrVersion = fn (?string $version) => '<bdi dir="ltr">'.e((string) $version).'</bdi>')
<div class="space-y-3 text-sm text-gray-600 dark:text-gray-400" data-app-update-offer>
    @if ($update_available)
        <p>
            {!! __('messages.app_update_is_available', ['version' => $ltrVersion($version_available)]) !!}
            <x-link :href="$notes_available_url" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($version_available)]) !!}</x-link>
        </p>
        <x-page-notice tone="warn">{{ __('messages.app_update_backup_warning') }}</x-page-notice>
        <p>
            {{ __('messages.app_update_note') }}
            <x-link :href="$docsUrl" target="_blank">{{ __('messages.app_update_how_it_works') }}</x-link>
        </p>
    @else
        <p class="flex flex-wrap gap-x-4 gap-y-1">
            <x-link :href="$notes_installed_url" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($version_installed)]) !!}</x-link>
            <x-link :href="$notes_all_url" target="_blank">{{ __('messages.app_update_all_releases') }}</x-link>
            <x-link :href="$docsUrl" target="_blank">{{ __('messages.app_update_how_it_works') }}</x-link>
        </p>
    @endif
</div>
