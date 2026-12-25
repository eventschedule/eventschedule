{{-- One event on a wall: App\Services\Marketing\BrowseWall's tile. Everything here is somebody else's
     text, escaped by Blade. The whole card is one link, laid over it, so the schedule's name can be a
     link of its own. A listing from another site leads straight to it, and is followable on purpose.
     $share: its part of a row; null in an even grid. $site: drawn with the site's address on top. --}}
@php
    $share ??= null;
    $site ??= false;
    $admin ??= false;
    $eager ??= false;
    $remote = ! empty($tile['remote']);
    $badge = $tile['kind'] === 'type';
    $sizes = $share
        ? '(min-width: 981px) '.(int) ceil(1200 * $share).'px, (min-width: 641px) 24vw, 47vw'
        : '(min-width: 981px) 225px, (min-width: 641px) 24vw, 47vw';
    $where = implode(', ', array_filter([$tile['place'], $tile['country']]));
    $detail = implode(', ', array_filter([$tile['when'], $tile['time'], $tile['rhythm'] ? lcfirst($tile['rhythm']) : null]));
@endphp
<article @if ($remote) id="l-{{ $tile['hash'] }}" @endif data-poster
    @class(['ev', 'on' => ! empty($tile['live']), 'wide' => $share && $tile['ratio'] > 1.8, 'is-hidden' => ! empty($tile['hidden'])])
    @if ($share) style="flex: {{ $tile['ratio'] }} 1 0; --r: {{ $tile['ratio'] }}" @endif>
    @if ($remote)
        <a class="over" href="{{ $tile['url'] }}" target="_blank" rel="noopener" data-federated-click="{{ $tile['hash'] }}" aria-label="{{ $tile['name'] }}{{ $tile['source'] ? ', on '.$tile['source'] : '' }}, opens in a new tab"></a>
    @else
        <a class="over" href="{{ $tile['url'] }}" target="_blank" rel="noopener" aria-label="{{ $tile['name'] }}, {{ $detail }}"></a>
    @endif
    @if ($site)
        <span class="bar"><bdi dir="ltr">{!! implode('.<wbr>', array_map('e', explode('.', (string) $tile['source']))) !!}</bdi><svg width="13" height="13" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l8-8M5 3h6v6"></path></svg></span>
    @endif
    <span @class(['pic', 'round' => $badge, 'whole' => ! $badge && ! $site && empty($tile['exact'])]) style="aspect-ratio: {{ $share ? $tile['ratio'] : '3 / 4' }}">
        @if ($tile['image'])
            <img src="{{ $tile['image'] }}" @if ($tile['srcset']) srcset="{{ $tile['srcset'] }}" sizes="{{ $sizes }}" @endif alt="{{ $tile['name'] }}" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async">
        @endif
        @if (! empty($tile['live']))<span class="live">On now</span>@endif
    </span>
    <span class="when">{{ $detail }}</span>
    <b role="heading" aria-level="3"><bdi>{{ $tile['name'] }}</bdi></b>
    <span class="by">@if ($tile['schedule'])@if ($tile['scheduleUrl'])<a href="{{ $tile['scheduleUrl'] }}" target="_blank" rel="noopener"><bdi>{{ $tile['schedule'] }}</bdi></a>@else<bdi>{{ $tile['schedule'] }}</bdi>@endif{{ $where ? ', ' : '' }}@endif<bdi>{{ $where }}</bdi></span>
    @if ($remote && ! $site && $tile['source'])
        <span class="by site"><span class="sr">From another site:</span><bdi dir="ltr">{!! implode('.<wbr>', array_map('e', explode('.', $tile['source']))) !!}</bdi></span>
    @endif
    @if ($admin)
        <span class="by admin">
            @if ($remote)
                <form method="POST" action="{{ route('marketing.federation.block', $tile['hash']) }}">@csrf<button class="linkish" type="submit" aria-label="Hide this listing from discovery">Hide</button></form>
            @else
                <form method="POST" action="{{ route('marketing.discovery.toggle', $tile['hash']) }}">
                    @csrf
                    <input type="hidden" name="hide" value="{{ $tile['hidden'] ? 0 : 1 }}">
                    <input type="hidden" name="anchor" value="{{ $tile['hidden'] ? 'hidden-events' : 'events' }}">
                    <button class="linkish" type="submit" aria-label="{{ $tile['hidden'] ? 'Restore event to discovery' : 'Hide event from discovery' }}">{{ $tile['hidden'] ? 'Unhide' : 'Hide event' }}</button>
                </form>
                @if (! empty($tile['scheduleHash']))
                    <form method="POST" action="{{ route('marketing.discovery.schedule', $tile['scheduleHash']) }}">
                        @csrf
                        <input type="hidden" name="hide" value="1">
                        <input type="hidden" name="anchor" value="events">
                        <button class="linkish" type="submit" aria-label="Hide {{ $tile['schedule'] }}'s events from the homepage, Browse and search">Hide schedule</button>
                    </form>
                @endif
            @endif
        </span>
    @endif
</article>
