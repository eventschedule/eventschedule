{{-- The Realtime tab's behaviour (analytics/_realtime): one small Vue app over two answers.

     The traffic (RealtimeController::data()) is polled every 15 seconds while the tab is visible
     and every 60 while it is not; it gives up after half an hour hidden (and picks up again when
     the tab comes back), and stops for good when the server says the page is no longer theirs to
     see. It carries the marks on the chart and the checkout figures, which are two cheap reads.

     The Activity rail and the door card (RealtimeController::activity()) are heavier and change
     more slowly, so they are asked for once a minute by the clock, and at once when a mark lands
     on the chart, which is the one moment the rail is known to be stale. Never while the tab is
     hidden. An answer says which schedule it is for and one that does not match is dropped; a
     traffic answer never touches the rail.

     The chart is kept outside Vue's data on purpose: a reactive proxy around a Chart.js instance
     breaks its internals.

     The code is resources/js/pages/analytics-realtime.js, named on the request so layouts/app loads
     it ahead of app.js; what the server tells it is the island below. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/analytics-realtime.js']));
    $analyticsRealtimeConfig = [
        'msg' => $scheduleRealtimeMsg,
        'config' => $scheduleRealtimeConfig,
        'payload' => $payload,
        'activity' => $activity,
        'deviceIcons' => $deviceIcons,
        'activityIcons' => $activityIcons,
        'activityTones' => $activityTones,
    ];
@endphp
<script {!! nonce_attr() !!}>
    window.AnalyticsRealtimeConfig = @json($analyticsRealtimeConfig);
</script>
