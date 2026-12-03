{{-- Both App Update pages, when their walk of the app's files ran out of time before it had seen
     every file (AppUpdateService::pageFilesCheck()): what it saw was writable, and the click walks
     the rest before anything is downloaded. --}}
@if (($files_check ?? null) && ! $files_check['complete'])
    <div class="space-y-3">
        <x-page-notice tone="info">{{ __('messages.app_update_files_check_cut_short') }}</x-page-notice>
        @include('partials.app-update-check-again')
    </div>
@endif
