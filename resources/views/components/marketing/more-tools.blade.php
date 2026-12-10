{{-- The other free tools, at the foot of a tool's page and above its related strip: once a visitor
     is on one tool, the rest were only on /tools. Every tool the hub lists but this page's own
     (FreeTools::others(), by the page's route), as the hub's cards without their pictures, on the
     hub's grid so every row is full at any count, and a link to the hub itself.
     Prints nothing on a page that is not a tool, or when there is no other tool to offer. --}}
@php
    $routeName = request()->route()?->getName();
    $others = \App\Services\Marketing\FreeTools::isTool($routeName)
        ? \App\Services\Marketing\FreeTools::others($routeName)
        : [];
    $grid = \App\Services\Marketing\FreeTools::grid(count($others));
    $hubUrl = \Illuminate\Support\Facades\Route::has('marketing.tools') ? route('marketing.tools') : null;
    $arrow = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>';
@endphp
@if ($others)
    <style {!! nonce_attr() !!}>
        @include('marketing.partials.tool-card-styles')
        .tl-more-head { display: flex; flex-direction: column; gap: 1rem; margin-bottom: clamp(1.5rem, 3vw, 2.25rem); }
        @media (min-width: 640px) { .tl-more-head { flex-direction: row; align-items: flex-end; justify-content: space-between; } }
        #hp .tl-more-head .hp-h2 { margin-top: 0.75rem; font-size: clamp(1.75rem, 1.6vw + 1rem, 2.5rem); }
        .tl-more-head .hp-more { flex: none; }
    </style>

    <section id="more-tools" class="hp-sec is-tight bg-white dark:bg-[#0a0a0f]" aria-labelledby="more-tools-title">
        <div class="hp-wrap">
            <div class="tl-more-head" data-reveal>
                <div>
                    <span class="hp-kicker">Free tools</span>
                    <h2 id="more-tools-title" class="hp-h2">More free tools</h2>
                </div>
                @if ($hubUrl)
                    <a href="{{ $hubUrl }}" class="hp-more">See all free tools {!! $arrow !!}</a>
                @endif
            </div>

            <ul class="tl-grid" data-lg="{{ $grid['lg'] }}" data-reveal-group="70">
                @foreach ($others as $index => $tool)
                    <li @class([
                        'hp-card tl-card is-compact',
                        'is-wide-sm' => $index < $grid['spanSm'],
                        'is-wide-lg' => $index < $grid['spanLg'],
                    ]) data-reveal="panel">
                        <div class="tl-card-body">
                            <h3 class="hp-h3 tl-card-name">
                                <svg fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tool['icon'] }}" /></svg>
                                {{ $tool['title'] }}
                            </h3>
                            <p class="tl-card-desc">{{ $tool['description'] }}</p>
                            <a href="{{ $tool['url'] }}" class="hp-more">Use it free<span class="sr-only">: {{ $tool['title'] }}</span> {!! $arrow !!}</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
