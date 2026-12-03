{{-- Check again (AppUpdateService::pageFilesCheck()): both App Update pages keep their walk of
     the app's files for a few minutes, and this forgets it, so a fix made on the server shows now.
     A POST, as it changes what the page shows. $from: 'admin' returns to Admin > App Update. --}}
<form method="POST" action="{{ route('app.update.check_files') }}">
    @csrf
    <input type="hidden" name="from" value="{{ $from ?? 'settings' }}">
    <x-secondary-button type="submit">{{ __('messages.app_update_check_files_again') }}</x-secondary-button>
</form>
