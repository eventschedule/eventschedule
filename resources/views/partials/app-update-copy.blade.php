{{-- Both App Update pages: that a release is waiting and what to do before pressing Update; or,
     up to date, where to read more. What is new is above it (partials/app-update-notes), or, where
     its notes did not come with it, behind a link. Versions are
     left-to-right tokens in any language. --}}
@php($docsUrl = marketing_url('/docs/selfhost/installation#updating'))
@php($ltrVersion = fn (?string $version) => '<bdi dir="ltr">'.e((string) $version).'</bdi>')
<div class="space-y-3 text-sm text-gray-600 dark:text-gray-400" data-app-update-offer>
    @if ($update_available)
        @unless ($release_notes)
        <p>
            {!! __('messages.app_update_is_available', ['version' => $ltrVersion($version_available)]) !!}
            <x-link :href="$notes_available_url" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($version_available)]) !!}</x-link>
        </p>
        @endunless
        <x-page-notice tone="warn">{{ ltr_runs(__('messages.app_update_backup_warning')) }}</x-page-notice>
        <p>
            {{ __('messages.app_update_note') }}
            <x-link :href="$docsUrl" target="_blank">{{ __('messages.app_update_how_it_works') }}</x-link>
        </p>
    @else
        <p class="flex flex-wrap gap-x-4 gap-y-1">
            @unless ($release_notes)
            <x-link :href="$notes_installed_url" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($version_installed)]) !!}</x-link>
            @endunless
            @unless ($release_notes)
            <x-link :href="$notes_all_url" target="_blank">{{ __('messages.app_update_all_releases') }}</x-link>
            @endunless
            <x-link :href="$docsUrl" target="_blank">{{ __('messages.app_update_how_it_works') }}</x-link>
        </p>
    @endif
</div>
