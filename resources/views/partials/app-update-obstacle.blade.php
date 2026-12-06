{{-- Both App Update pages, in place of the Update button, when something known before the download
     stands in the way (App\Services\Updates\UpdatePreflight): an install updated another way (git,
     Docker), a PHP too old for the release, a disk without room. What is waiting, why it is not
     installed from here, and what to do; a command, where one is the way, and what to do where that
     command does not work. --}}
@php($ltrVersion = fn (?string $version) => '<bdi dir="ltr">'.e((string) $version).'</bdi>')
<div class="space-y-3 text-sm text-gray-600 dark:text-gray-400">
    @unless ($release_notes)
    <p>
        {!! __('messages.app_update_is_available', ['version' => $ltrVersion($version_available)]) !!}
        <x-link :href="$notes_available_url" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($version_available)]) !!}</x-link>
    </p>
    @endunless
    <x-page-notice tone="warn">{!! __($obstacle->key, collect($obstacle->with)->map($ltrVersion)->all()) !!}</x-page-notice>
    @if ($obstacle->command)
        <x-copy-command id="app-update-obstacle-command" :value="$obstacle->command" :label="__($obstacle->key, $obstacle->with)" />
    @endif
    @if ($obstacle->hint)
        <p>{!! __($obstacle->hint, ['setting' => '<code class="whitespace-nowrap" dir="ltr">'.e($obstacle::BUTTON_SETTING).'</code>']) !!}</p>
    @endif
    <p><x-link :href="marketing_url($obstacle->kind === 'docker' ? '/docs/selfhost/docker#updating' : '/docs/selfhost/installation#updating')" target="_blank">{{ __('messages.app_update_how_it_works') }}</x-link></p>
</div>
