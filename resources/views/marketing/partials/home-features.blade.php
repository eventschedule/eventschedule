{{-- What it does, in the film's three acts, then the rest as the foot of a bill. The features, with the
     plan each needs (docs/FEATURES.md), are App\View\Marketing\HomeFeatures. --}}
<section class="hm-bill hm-night" id="features">
    <div class="hm-w">
        <h2>Everything you need to fill&nbsp;the&nbsp;room.</h2>
        @foreach (\App\View\Marketing\HomeFeatures::acts() as $hmAct => $hmFeatures)
            <div class="hm-act">
                <h3>{{ $hmAct }}.</h3>
                <ul>
                    @foreach ($hmFeatures as $hmFeature)
                        <li>
                            <h4><a href="{{ $hmFeature['url'] }}">{{ $hmFeature['name'] }}</a>@if ($hmFeature['plan']) <small>{{ $hmFeature['plan'] }}</small>@endif</h4>
                            <p>{{ $hmFeature['says'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
        <div class="hm-also-on">
            <h3>Also on the bill</h3>
            <ul>
                @foreach (\App\View\Marketing\HomeFeatures::more() as $hmName => $hmUrl)
                    <li><a href="{{ $hmUrl }}">{{ $hmName }}</a></li>
                @endforeach
            </ul>
            <p>Some of these come with Pro or Enterprise. <a class="hm-tl" href="{{ marketing_url('/features') }}">See every feature</a></p>
        </div>
    </div>
</section>
