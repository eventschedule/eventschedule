{{-- Real events, standing in a street at night with the visitor's own poster the brightest
     (App\View\Marketing\HomeStreet; the lights, the clocks and the walk are homepage/street.js). Each
     carries data-discovery-event, which a platform admin's pills are put on by the script. With too
     few there is no street. With no script, or with motion off, every light is on. --}}
@if ($home['street'])
    @php $hmOne = $home['first']['events'][0]; @endphp
    <section class="hm-street hm-night" id="discover" data-hm-street>
        <div data-discovery-notice hidden></div>
        <div class="hm-w hm-st-hd">
            <h2>Already in lights.</h2>
            <p>Real events coming up on Event Schedule. <a class="hm-tl" href="{{ marketing_url('/browse') }}">Browse them all</a></p>
        </div>
        <div class="hm-st-stage">
            <ul class="hm-st-run" data-hm-run>
                @foreach ($home['street'] as $hmSign => $hmPosters)
                    <li class="hm-st-day" data-hm-lamp style="--n: {{ strlen($hmSign) }};"><span class="hm-vh">{{ $hmSign }}</span><span class="hm-st-say-day" aria-hidden="true">@foreach (str_split(strtoupper($hmSign)) as $hmLetter)<i>{!! $hmLetter === ' ' ? '&nbsp;' : $hmLetter !!}</i>@endforeach</span></li>
                    @foreach ($hmPosters as $hmPoster)
                        <li class="hm-st-one" data-hm-lamp data-discovery-event="{{ $hmPoster['hash'] }}" style="--r: {{ $hmPoster['ratio'] }}; --k: {{ $hmPoster['tall'] }};">
                            <a href="{{ $hmPoster['url'] }}" target="_blank" rel="noopener">
                                <span class="hm-st-pic"><img src="{{ $hmPoster['image'] }}"@if ($hmPoster['srcset']) srcset="{{ $hmPoster['srcset'] }}" sizes="{{ $hmPoster['sizes'] }}"@endif alt="" width="{{ $hmPoster['width'] }}" height="{{ $hmPoster['height'] }}" loading="lazy" decoding="async"></span>
                                <span class="hm-st-say">
                                    <b @class(['hm-st-when', 'is-on' => $hmPoster['live']]) data-hm-at="{{ $hmPoster['at'] }}" data-hm-ends="{{ $hmPoster['ends'] }}" data-hm-clock="{{ $hmPoster['clock'] }}"><span data-hm-when>{{ $hmPoster['when'] }}</span>@if ($hmPoster['every'] !== '') <i>{{ $hmPoster['every'] }}</i>@endif</b>
                                    <strong><bdi>{{ $hmPoster['name'] }}</bdi></strong>
                                    @if ($hmPoster['by'] !== '')
                                        <small><bdi>{{ $hmPoster['by'] }}</bdi></small>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                @endforeach
            </ul>
            {{-- Theirs takes the first poster of the page above: its picture, its name, its light. --}}
            <a href="{{ $home['signUp'] }}" class="hm-bill hm-b1 hm-st-mine" data-hm-event="0" data-hm-mine data-hm-keep aria-label="Your poster. Put it up.">
                <img data-hm-img src="{{ $hmOne['img'] }}" alt="" width="600" height="800" loading="lazy" decoding="async"><span class="hm-sh"></span>
                <span class="hm-dt" data-hm-date>{{ $hmOne['date'] }}</span><span class="hm-dt" data-hm-hour>{{ $hmOne['time'] }}</span>
                <span class="hm-hold"><span class="hm-nm" data-hm-nm><b>Your name</b></span></span>
                <span class="hm-ev" data-hm-title>{{ $hmOne['name'] }}</span><span class="hm-pay">Put it up</span>
            </a>
            <div class="hm-st-go" data-hm-go hidden>
                <button type="button" data-hm-step="-1" aria-label="Earlier events"><svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M17 10H4M9 4.5 3.5 10 9 15.5"/></svg></button>
                <button type="button" data-hm-step="1" aria-label="Later events">{!! $hmArrow !!}</button>
            </div>
        </div>
    </section>
@endif
