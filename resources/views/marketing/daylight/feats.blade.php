{{-- One bank's features as a list under its heading: what each does, its plan and its own page. --}}
<div class="feats">
    @foreach ($board[$bank] as $key => $feature)
        <div class="f" data-p="{{ $feature['plan'] }}" data-feature="{{ $key }}"><h3><a href="{{ $feature['url'] }}">{{ $feature['name'] }}</a> <span class="tag {{ $feature['plan'] }}">{{ \App\View\Marketing\FeaturesPage::PLANS[$feature['plan']] }}</span></h3><p>{{ $feature['says'] }}</p></div>
    @endforeach
</div>
