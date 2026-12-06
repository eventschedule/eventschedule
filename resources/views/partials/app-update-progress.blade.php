{{-- Both App Update pages: the update that is running, watched (resources/js/app-update.js, the Vue
     island this mounts). It also sends the Update button's form (form[data-app-update]) when it is
     pressed, so the page stays and shows how far the update has got. Empty until then; without
     script, the form sends itself and this says that one is running; so it does on a server whose
     cached routes are still the version before this one's, right after an update. --}}
@php($watched = Route::has('home.app_update_status'))
<div @if ($watched) id="app-update-progress" @endif class="empty:hidden" data-props="{{ json_encode([
    'status' => ($update_progress['active'] ?? false) ? $update_progress : null,
    'url' => $watched ? route('home.app_update_status', [], false) : '',
    'words' => [
        'starting' => __('messages.app_update_starting'),
        'waiting' => __('messages.app_update_waiting_for_site'),
        'leave' => __('messages.app_update_leave_page'),
    ],
]) }}">@if ($update_running ?? false)<x-page-notice tone="info">{{ $update_running_since ? __('messages.app_update_running', ['time' => $update_running_since->diffForHumans()]) : ($update_progress['step'] === 'queued' ? __('messages.app_update_queued') : $update_progress['label']) }}</x-page-notice>@endif</div>
@if ($watched)
    @vite('resources/js/app-update.js')
@endif
