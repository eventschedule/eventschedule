{{-- Both App Update pages, when this process cannot write the app's files (AppUpdateService::
     filesBlocked()): said before the click, with the two commands to copy. The folder and the
     user are shown to an admin only: on an old install with no admin account every signed-in
     account can open Settings > App Update (can_self_update()). The pages keep what their walk of
     the files found for a few minutes: Check again looks now. --}}
@if (auth()->user()?->isAdmin())
    @php($ltr = fn (string $text) => '<bdi dir="ltr">'.e($text).'</bdi>')
    <div class="space-y-3">
        <x-page-notice tone="warn">{!! __('messages.app_update_cannot_write', ['user' => $ltr($blocked['user']), 'path' => $ltr($blocked['path'])]) !!}</x-page-notice>
        <p class="text-sm text-gray-600 dark:text-gray-400">{!! __('messages.app_update_cannot_write_own', ['user' => $ltr($blocked['user'])]) !!}</p>
        <x-copy-command id="app-update-own-command" :value="$blocked['own']" :label="__('messages.app_update_cannot_write_own', ['user' => $blocked['user']])" />
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('messages.app_update_cannot_write_root') }}</p>
        <x-copy-command id="app-update-root-command" :value="$blocked['root']" :label="__('messages.app_update_cannot_write_root')" />
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('messages.app_update_files_recheck_hint') }}</p>
        @include('partials.app-update-check-again')
    </div>
@else
    <div class="space-y-3">
        <x-page-notice tone="warn">{{ __('messages.app_update_files_not_writable') }}</x-page-notice>
        @include('partials.app-update-check-again')
    </div>
@endif
