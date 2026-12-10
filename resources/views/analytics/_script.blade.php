{{-- The page's script, resources/js/pages/analytics.js. The filters reload the page with the new
     selection; the event picker is a small Vue app (it searches a list of the schedule's events);
     everything else is plain DOM on purpose. The cards hold names somebody else wrote (an event, a
     site, a campaign), and a Vue mount over them would compile those names as a template. So the
     switches in a card and "Show all" are a few listeners, and the charts are drawn from the plain
     data each tab pushes onto window.anCharts. What the server tells it is the island below; the
     module is named on the request, so layouts/app loads it ahead of app.js. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/analytics.js']));
    $analyticsEventPicker = $selectedRoleId && $tab !== 'realtime';
    $analyticsPageConfig = ['eventPicker' => $analyticsEventPicker];
    if ($analyticsEventPicker) {
        $analyticsPageConfig['events'] = $events;
        $analyticsPageConfig['selectedEventId'] = $selectedEventId ? \App\Utils\UrlUtils::encodeId($selectedEventId) : '';
    }
@endphp
<script {!! nonce_attr() !!}>
    window.AnalyticsPageConfig = @json($analyticsPageConfig);
</script>
