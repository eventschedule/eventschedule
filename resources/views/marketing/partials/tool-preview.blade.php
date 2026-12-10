{{--
    A small mock of what one free tool makes, for its card on /tools: plain HTML and CSS drawn
    with the tl-* rules in marketing/tools, never a screenshot and never a line drawing. It is
    an illustration, so it is hidden from screen readers; the card's own words say what the tool
    does. Everything in it is made-up sample content.

    $tool is one entry of App\Services\Marketing\FreeTools::available(). A preview key this file
    does not know draws the tool's icon on its own.
--}}
<div class="tl-shot" aria-hidden="true">
    @switch($tool['preview'])
        @case('agenda')
            <div class="tl-paper tl-agenda">
                <div class="tl-seg"><span class="is-on">Agenda</span><span>Itinerary</span><span>Run of show</span></div>
                <p class="tl-paper-title">Spring Members' Meeting</p>
                <p class="tl-paper-sub">Saturday, May 9 · Main hall</p>
                <ul class="tl-rows">
                    @foreach ([['9:30 AM', 'Coffee and sign-in'], ['10:00 AM', 'Welcome from the chair'], ['10:15 AM', "Treasurer's report"], ['10:45 AM', 'Vote on the new bylaws']] as [$time, $item])
                        <li><span class="tl-time" dir="ltr">{{ $time }}</span><span class="tl-item">{{ $item }}</span></li>
                    @endforeach
                </ul>
            </div>
            @break

        @case('fees')
            @php
                $feeRates = \App\Services\Marketing\TicketFees::rates();
                $feeTickets = \App\Services\Marketing\TicketFees::EXAMPLE_TICKETS;
                $feePrice = \App\Services\Marketing\TicketFees::EXAMPLE_PRICE;
                $feeRows = array_map(fn ($key) => [
                    'name' => $feeRates[$key]['name'],
                    'ours' => $key === 'eventschedule',
                    'cost' => \App\Services\Marketing\TicketFees::cost($key, $feeTickets, $feePrice, $feeRates),
                ], ['eventbrite', 'ticket-tailor', 'luma', 'eventschedule']);
                $feeMax = max(array_column($feeRows, 'cost')) ?: 1;
                // Competitors' published US rates, as the calculator writes them.
                $feeUsd = fn ($amount) => '$'.number_format($amount);
            @endphp
            <div class="tl-paper tl-fees">
                <p class="tl-paper-title">Fees on {{ number_format($feeTickets) }} tickets at {{ $feeUsd($feePrice) }}</p>
                <ul class="tl-bars">
                    @foreach ($feeRows as $row)
                        <li class="{{ $row['ours'] ? 'is-ours' : '' }}">
                            <span class="tl-bar-name">{{ $row['name'] }}@if ($row['ours'])<em>0% platform fee</em>@endif</span>
                            <span class="tl-bar-track"><span class="tl-bar" style="width: {{ max(6, round($row['cost'] / $feeMax * 100)) }}%"></span></span>
                            <span class="tl-bar-sum" dir="ltr">{{ $feeUsd($row['cost']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            @break

        @case('seating')
            <div class="tl-paper tl-seating">
                <div class="tl-stage">Stage</div>
                <div class="tl-tables">
                    @foreach ([[1, 3, 6], [2, 5], [0, 4, 7], [1, 2, 6]] as $t => $free)
                        <div class="tl-table">
                            <span class="tl-table-top">{{ $t + 1 }}</span>
                            @for ($s = 0; $s < 8; $s++)
                                <i class="tl-chair {{ in_array($s, $free, true) ? '' : 'is-taken' }}" style="--a: {{ $s * 45 }}deg"></i>
                            @endfor
                        </div>
                    @endforeach
                </div>
                <div class="tl-seatrows">
                    @for ($r = 0; $r < 2; $r++)
                        <div>
                            @for ($s = 0; $s < 12; $s++)
                                <i class="{{ ($r * 5 + $s * 3) % 7 < 4 ? 'is-taken' : '' }}"></i>
                            @endfor
                        </div>
                    @endfor
                </div>
            </div>
            @break

        @case('flyer')
            <div class="tl-flyer">
                <span class="tl-flyer-kicker">Live at The Blue Note</span>
                <span class="tl-flyer-title">Summer Jazz Night</span>
                <span class="tl-flyer-when">Fri, June 12 · 8 PM</span>
                <span class="tl-flyer-foot"><span>Tickets at the door</span><i></i></span>
            </div>
            @break

        @case('calendar')
            <div class="tl-paper tl-cal">
                <div class="tl-cal-event">
                    <span class="tl-cal-day"><b>12</b>Jun</span>
                    <span><strong>Summer Jazz Night</strong><small>Fri, 8:00 PM · The Blue Note</small></span>
                </div>
                <span class="tl-cal-btn">Add to calendar <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg></span>
                <ul class="tl-cal-menu">
                    <li>Google Calendar</li>
                    <li>Apple Calendar</li>
                    <li>Outlook</li>
                    <li>Download .ics</li>
                </ul>
            </div>
            @break

        @case('qr')
            @php
                // A made-up 21 by 21 code: the three finder squares where a real one has them,
                // and a fixed scatter elsewhere. It is a picture of a QR code, not a readable one.
                $qrSize = 21;
                $qrFinder = function (int $x, int $y) use ($qrSize): ?bool {
                    foreach ([[0, 0], [$qrSize - 7, 0], [0, $qrSize - 7]] as [$fx, $fy]) {
                        $dx = $x - $fx;
                        $dy = $y - $fy;
                        if ($dx >= -1 && $dx <= 7 && $dy >= -1 && $dy <= 7) {
                            if ($dx < 0 || $dy < 0 || $dx > 6 || $dy > 6) {
                                return false;
                            }

                            return $dx === 0 || $dy === 0 || $dx === 6 || $dy === 6 || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4);
                        }
                    }

                    return null;
                };
            @endphp
            <div class="tl-paper tl-qr">
                <div class="tl-qr-code" style="--n: {{ $qrSize }}">
                    @for ($y = 0; $y < $qrSize; $y++)
                        @for ($x = 0; $x < $qrSize; $x++)
                            @php($qrOn = $qrFinder($x, $y) ?? (crc32('qr'.$x.'.'.$y) % 100 < 46))
                            <i class="{{ $qrOn ? 'is-on' : '' }}"></i>
                        @endfor
                    @endfor
                </div>
                <p class="tl-qr-caption"><strong>Scan for tickets</strong>Summer Jazz Night</p>
            </div>
            @break

        @default
            <div class="tl-paper tl-icon-only">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tool['icon'] }}" /></svg>
            </div>
    @endswitch
</div>
