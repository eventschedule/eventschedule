{{-- A platform admin's Hide buttons for one poster on the homepage, rendered by
     DiscoveryController::discoveryControls() and put under the poster by the page's script
     (daylight/admin-pills.js), because the page itself is the edge's anonymous copy. $schedule is null
     where hiding it would not take this poster away (a curator's listing). --}}
<span class="by admin">
    @if ($event->is_hidden_from_discovery || $scheduleHidden)
        <b>Hidden</b>
    @endif
    <form method="POST" action="{{ route('marketing.discovery.toggle', $event->hashedId()) }}">
        @csrf
        <input type="hidden" name="hide" value="{{ $event->is_hidden_from_discovery ? 0 : 1 }}">
        <input type="hidden" name="anchor" value="discover">
        <button class="linkish" type="submit" aria-label="{{ $event->is_hidden_from_discovery ? 'Restore event to discovery' : 'Hide event from discovery' }}">{{ $event->is_hidden_from_discovery ? 'Unhide' : 'Hide event' }}</button>
    </form>
    @if ($schedule)
        <form method="POST" action="{{ route('marketing.discovery.schedule', \App\Utils\UrlUtils::encodeId($schedule->id)) }}">
            @csrf
            <input type="hidden" name="hide" value="{{ $scheduleHidden ? 0 : 1 }}">
            <input type="hidden" name="anchor" value="discover">
            <button class="linkish" type="submit" aria-label="{{ $scheduleHidden ? 'Restore' : 'Hide' }} {{ $schedule->name }}'s events {{ $scheduleHidden ? 'to' : 'from' }} the homepage, Browse and search">{{ $scheduleHidden ? 'Unhide schedule' : 'Hide schedule' }}</button>
        </form>
    @endif
</span>
