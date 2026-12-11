<x-app-admin-layout>

<x-slot name="head">
    <script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>
</x-slot>

{{-- One task on one page: the title and the scanner are one column in the middle of the frame
     (the title stood at the frame's edge over a body centred on a width of its own). --}}
<div class="page-shell page-col is-narrow">
{{-- Reached from the schedule's own page, so the way back is the schedule, by name. --}}
<x-page-header :title="__('messages.scan_agenda')" :image="$role->profile_image_url ?: null"
    :back="route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'])" :back-label="$role->name" />

<div id="scan-agenda-app">
    <scan-agenda-app></scan-agenda-app>
</div>
</div>

{{-- The page's script is resources/js/pages/scan-agenda.js, named on the request so layouts/app
     loads it ahead of app.js; what the server tells it is this island, the app's template (a
     partial, rendered here) included. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/scan-agenda.js']));
    $scanAgendaConfig = [
        'events' => $eventsData,
        'selectedEventId' => $selectedEventId,
        'aiPrompt' => $aiPrompt,
        'showTimes' => (bool) ($role->agenda_show_times ?? true),
        'showDescription' => (bool) ($role->agenda_show_description ?? true),
        'saveAgendaImage' => (bool) ($role->agenda_save_image ?? false),
        'parseUrl' => route('event.parse_parts', ['subdomain' => $subdomain]),
        'saveUrl' => route('event.save_parts', ['subdomain' => $subdomain]),
        'csrf' => csrf_token(),
        // The literal began with a newline, which a rendered view cannot (PhpEngine ltrims its output).
        'template' => "\n".view('event.partials.scan-agenda-template')->render(),
        't' => [
            'selectCamera' => __('messages.select_camera'),
            'cameraError' => __('messages.camera_error'),
            'cameraNeedAccess' => __('messages.camera_need_access'),
            'cameraNotFound' => __('messages.camera_not_found'),
            'cameraInUse' => __('messages.camera_in_use'),
            'cameraSomethingWrong' => __('messages.camera_something_wrong'),
            'aiRateLimit' => __('messages.ai_rate_limit'),
            'noEventsFound' => __('messages.no_events_found'),
            'eventParsingFailed' => __('messages.event_parsing_failed'),
            'anErrorOccurred' => __('messages.an_error_occurred'),
        ],
    ];
@endphp
<script {!! nonce_attr() !!}>
window.ScanAgendaConfig = @json($scanAgendaConfig);
</script>

</x-app-admin-layout>
