{{-- Real events, their flyers whole and at one height, soonest first, and a place for the visitor's own
     at the end (App\View\Marketing\HomeStreet; what is on now, the arrows and the drag are
     homepage/street.js). Each carries data-discovery-event, which a platform admin's pills are put
     on by the script. With too few there is no row. --}}
@if ($home['street'])
    <section class="hm-street hm-night" id="discover" data-hm-street>
        <div data-discovery-notice hidden></div>
        <div class="hm-w hm-st-hd">
            <h2>Already in lights.</h2>
            <p>Real events coming up on Event Schedule. <a class="hm-tl" href="{{ marketing_url('/browse') }}">Browse them all</a></p>
        </div>
        <div class="hm-w hm-st-stage">
            <ul class="hm-st-run" data-hm-run>
                @foreach ($home['street'] as $hmPoster)
                    <li class="hm-st-one" data-discovery-event="{{ $hmPoster['hash'] }}" style="--r: {{ $hmPoster['ratio'] }};">
                        <a href="{{ $hmPoster['url'] }}" target="_blank" rel="noopener">
                            <img src="{{ $hmPoster['image'] }}"@if ($hmPoster['srcset']) srcset="{{ $hmPoster['srcset'] }}" sizes="{{ $hmPoster['sizes'] }}"@endif alt="" width="{{ $hmPoster['width'] }}" height="{{ $hmPoster['height'] }}" loading="lazy" decoding="async">
                            <b class="hm-st-when" data-hm-at="{{ $hmPoster['at'] }}" data-hm-ends="{{ $hmPoster['ends'] }}"><span data-hm-when>{{ $hmPoster['when'] }}</span>@if ($hmPoster['every'] !== ''), {{ $hmPoster['every'] }}@endif</b>
                            <strong><bdi>{{ $hmPoster['name'] }}</bdi></strong>
                            @if ($hmPoster['by'] !== '')
                                <small><bdi>{{ $hmPoster['by'] }}</bdi></small>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            {{-- Theirs: the name in its light, or the flyer they dropped. --}}
            <a href="{{ $home['signUp'] }}" class="hm-st-mine" data-hm-mine data-hm-keep>
                <span class="hm-st-card"><span class="hm-hold" aria-hidden="true"><span class="hm-nm" data-hm-nm><b>Your</b><b>name</b></span></span><img data-hm-img alt=""></span>
                <span class="hm-st-say">
                    <b class="hm-st-when" data-hm-date>Your date</b>
                    <strong data-hm-title>This spot is yours</strong>
                    <span class="hm-tl">Put it up</span>
                </span>
            </a>
        </div>
        <div class="hm-w hm-st-go" data-hm-go hidden>
            <button type="button" data-hm-step="-1" aria-label="Earlier events"><svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M17 10H4M9 4.5 3.5 10 9 15.5"/></svg></button>
            <button type="button" data-hm-step="1" aria-label="Later events">{!! $hmArrow !!}</button>
        </div>
    </section>
@endif
