{{-- Questions beside their heading. `more` are answers a searcher looks for that the page itself does
     not need first: they are on the page, folded under one line. --}}
@props(['title', 'items', 'more' => [], 'top' => '72px', 'moreLabel' => 'More questions'])
<section class="wrap" id="faq" style="padding-top: {{ $top }}; display: flex; flex-wrap: wrap; gap: 32px 72px">
    <div style="flex: 1 1 300px"><h2>{!! $title !!}</h2>{{ $slot }}</div>
    <div class="faq" style="flex: 2 1 560px">
        @foreach ($items as $item)
            <details><summary>{{ $item['q'] }}</summary><p>{{ $item['a'] }}</p></details>
        @endforeach
        @if ($more)
            <details class="faq-more"><summary>{{ $moreLabel }}</summary>
                @foreach ($more as $item)
                    <details><summary>{{ $item['q'] }}</summary><p>{{ $item['a'] }}</p></details>
                @endforeach
            </details>
        @endif
    </div>
</section>
