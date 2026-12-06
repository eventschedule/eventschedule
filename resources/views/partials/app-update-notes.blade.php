{{-- App Update: what is new, in the words of the releases' own notes (App\View\AppUpdatePanel,
     sanitized by App\Services\Updates\ReleaseNotes): the newest open while it is what the page is
     about (waiting, or just installed), the ones before it a click away. Notes are written in
     English, whatever the page is in. A long one scrolls in place, so Update stays in reach. --}}
@if ($release_notes)
<style {!! nonce_attr() !!}>
    .app-update-notes > :first-child { margin-top: 0; }
    .app-update-notes ul { padding-inline-start: 1.25rem; }
    .app-update-notes li + li { margin-top: 0.25rem; }
</style>
<div class="divide-y divide-gray-200 dark:divide-gray-700 rounded-xl border border-gray-200 dark:border-gray-700">
    @foreach ($release_notes as $notes)
    <details class="px-4 sm:px-5" @if ($loop->first && ($update_available || ($update_progress['step'] ?? null) === 'done')) open @endif>
        <summary class="cursor-pointer py-3 text-sm font-semibold text-gray-900 dark:text-gray-100">
            {!! __('messages.app_update_whats_new', ['version' => '<bdi dir="ltr">'.e($notes['version']).'</bdi>']) !!}
            @if ($notes['date'])
            <span class="ms-2 font-normal text-gray-500 dark:text-gray-400">{{ $notes['date']->localDate(true, false) }}</span>
            @endif
        </summary>
        <div class="custom-content app-update-notes max-h-72 overflow-y-auto pb-4 text-sm text-gray-600 dark:text-gray-400" lang="en" dir="ltr" tabindex="0" role="region" aria-label="{{ __('messages.app_update_whats_new', ['version' => $notes['version']]) }}" v-pre>{!! $notes['html'] !!}</div>
    </details>
    @endforeach
    <p class="px-4 sm:px-5 py-3 text-sm"><x-link :href="$notes_all_url" target="_blank">{{ __('messages.app_update_all_releases') }}</x-link></p>
</div>
@endif
