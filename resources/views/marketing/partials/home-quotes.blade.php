{{-- What schedules on the platform say, as the operator typed it in (App\Services\Marketing\HomeQuotes):
     each quote is the schedule's, under its own name, picture and page, so a reader can go and
     look. Nothing is printed until there is a quote. One is a pull quote, two stand side by
     side, three are a row. --}}
@if (! empty($homeQuotes))
    <section id="quotes" class="hm-quotes-sec hm-night" aria-labelledby="hp-quotes-title">
        <div class="hm-w">
            <h2 id="hp-quotes-title">Organizers on Event Schedule, in their words</h2>
            <div class="hp-quotes is-{{ count($homeQuotes) }}">
                @foreach ($homeQuotes as $homeQuote)
                    {{-- Said by a person when the operator named one (their name first, then what
                         they do); otherwise by the schedule. A long quote is set smaller, so a
                         customer's whole paragraph reads as a quote and not as a wall. --}}
                    @php
                        $quoteBy = $homeQuote['person'] !== '' ? $homeQuote['person'] : $homeQuote['name'];
                        $quoteAs = $homeQuote['title'] !== '' ? $homeQuote['title'] : ($homeQuote['person'] !== '' ? $homeQuote['name'] : '');
                    @endphp
                    <figure @class(['hp-quote', 'is-long' => mb_strlen($homeQuote['quote']) > 240])>
                        <blockquote><p><bdi>&ldquo;{{ $homeQuote['quote'] }}&rdquo;</bdi></p></blockquote>
                        <figcaption>
                            @if ($homeQuote['image'])
                                <img src="{{ $homeQuote['image'] }}" alt="" width="48" height="48" loading="lazy" decoding="async">
                            @else
                                <span class="hp-quote-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($homeQuote['name'], 0, 1)) }}</span>
                            @endif
                            <span class="hp-quote-who">
                                <b><bdi>{{ $quoteBy }}</bdi></b>
                                @if ($quoteAs !== '')
                                    <i><bdi>{{ $quoteAs }}</bdi></i>
                                @endif
                            </span>
                            <a href="{{ $homeQuote['url'] }}" class="hp-more">See their schedule<span class="sr-only">: {{ $homeQuote['name'] }}</span> {!! $hmArrow !!}</a>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif
