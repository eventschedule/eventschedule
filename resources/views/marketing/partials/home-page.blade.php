{{-- The page the name makes, as a schedule's page is really drawn, in either design (Bold is
     App\Services\GuestPages\LightsDesign, its posters under the page's own stylesheet; Calm is the
     classic one). Everything on it can be pressed. A dropped flyer takes the page over
     (resources/js/pages/homepage/flyer.js): the two posters of their own (data-hm-own) stand in for
     the examples, and every word on them can be pressed and changed. "Make it real" leads to
     sign-up with all of it.
     The server draws the first kind of organizer whole; the script refills the same places. --}}
@php
    $hmFirst = $home['first'];
    $hmEvents = $hmFirst['events'];
    $hmBell = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 10a6 6 0 0 1 12 0c0 5 2 6 2 6H4s2-1 2-6M10 19.5a2.2 2.2 0 0 0 4 0"/></svg>';
    $hmShare = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3.5M7.5 7.5 12 3l4.5 4.5M5 12v6.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V12"/></svg>';
@endphp
<section class="hm-page hm-field" id="how-it-works">
    <div class="hm-w">
        <div class="hm-top" data-hm-top>
            <h2>And this is your page.</h2>
            <div class="hm-pick" role="group" aria-label="The design of the page">
                <button type="button" data-hm-design="lights" aria-pressed="true">Bold</button>
                <button type="button" data-hm-design="classic" aria-pressed="false">Calm</button>
                <button type="button" data-hm-design="custom" aria-pressed="false">Custom</button>
            </div>
            <div class="hm-kinds" role="group" aria-label="What do you put on?">
                @foreach ($home['kinds'] as $hmKey => $hmKind)
                    <button type="button" data-hm-kind="{{ $hmKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $hmKind['label'] }}</button>
                @endforeach
            </div>
            <div class="hm-aid" data-hm-aid hidden>
                <p role="status" data-hm-reading>Reading your flyer.</p>
                <div>
                    <label class="hm-tl">Another flyer<input type="file" accept="image/*" class="hm-vh" data-hm-file></label>
                    <button type="button" class="hm-tl" data-hm-off>Take it off</button>
                </div>
                <div data-hm-captcha></div>
            </div>
            @include('marketing.partials.home-lamps')
        </div>
        <div class="hm-desk" data-hm-desk>
            @include('marketing.partials.home-flyer-fields')
            @include('marketing.partials.home-agent')

            <div class="hm-frame" role="group" aria-label="Your page, working" data-hm-frame data-design="lights">
                <div class="hm-adr">
                    <bdi dir="ltr"><b data-hm-slug>your-name</b>{{ $home['suffix'] }}</bdi>
                    <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep>Make it real {!! $hmArrow !!}</a>
                </div>

                <div class="hm-pv" data-hm-pv="lights">
                    <div class="hm-mast" data-hm-lit>
                        <canvas class="hm-gl" aria-hidden="true"></canvas>
                        <div class="hm-box"><div class="hm-sign"><span>Your name</span></div><button type="button" class="hm-hit" data-hm-edit="name" aria-label="Change the name"></button></div>
                        <button type="button" class="hm-says" data-hm-edit="about" data-hm-about hidden></button>
                        <p class="hm-says" data-hm-says>{{ $hmFirst['says'] }}</p>
                        <div class="hm-does">
                            <button type="button" class="is-main" data-hm-follow aria-pressed="false">{!! $hmBell !!}<span>Follow</span></button>
                            <button type="button" data-hm-ask>Request to book</button>
                            <button type="button" class="is-icon" data-hm-share aria-label="Share">{!! $hmShare !!}</button>
                        </div>
                        @include('marketing.partials.home-socials')
                        <p class="hm-facts"><span data-hm-place>{{ $hmFirst['place'] }}</span><span data-hm-count>3 upcoming events</span></p>
                    </div>
                    <div class="gk-posters is-row" data-hm-on style="--top: 1; --sum: 3">
                        @foreach ($hmEvents as $hmEvent)
                        <button type="button" class="gk-poster" data-hm-event="{{ $loop->index }}" style="--r: .75; --t: 1">
                            <span class="gk-poster-pic">@include('marketing.partials.home-bill', ['hmN' => $loop->iteration])</span>
                            <span class="gk-poster-say">
                                <span class="gk-poster-when" data-hm-day>{{ $hmEvent['day'] }}</span>
                                <span class="gk-poster-time" data-hm-hour>{{ $hmEvent['time'] }}</span>
                                <span class="gk-poster-name" data-hm-title>{{ $hmEvent['name'] }}</span>
                                <span class="gk-poster-where" data-hm-where hidden></span>
                                <span class="hm-chip-row" data-hm-chip>{{ $hmEvent['chip'] }}</span>
                            </span>
                        </button>
                        @endforeach
                        <div class="gk-poster" data-hm-own hidden>
                            <button type="button" class="gk-poster-pic" data-hm-event="own" aria-label="Get a ticket to try it"><img data-hm-img alt=""></button>
                            <div class="gk-poster-say">
                                <button type="button" class="gk-poster-when" data-hm-edit="date" data-hm-day></button>
                                <button type="button" class="gk-poster-time" data-hm-edit="time" data-hm-hour></button>
                                <button type="button" class="gk-poster-name" data-hm-edit="title" data-hm-title></button>
                                <button type="button" class="gk-poster-where" data-hm-edit="place" data-hm-where></button>
                                <button type="button" class="hm-chip-row" data-hm-edit="price" data-hm-chip></button>
                            </div>
                        </div>
                        <div class="gk-poster is-booking" style="--r: .75; --t: 1" data-hm-booking>
                            <div class="gk-poster-pic"><div class="gk-poster-made is-book hm-bk">
                                <strong data-hm-book>{{ $hmFirst['book'] }}</strong>
                                <p>{{ $home['bookDay'] }}</p>
                                <div class="hm-ti">
                                    @foreach (['10:00', '11:30', '2:00', '3:30'] as $hmTime)
                                        <button type="button" data-hm-time aria-pressed="false">{{ $hmTime }}</button>
                                    @endforeach
                                </div>
                            </div></div>
                        </div>
                    </div>
                </div>

                <div class="hm-pv hm-calm" data-hm-pv="classic" hidden>
                    <div class="hm-calm-top">
                        <span class="hm-logo" aria-hidden="true" data-hm-letter>Y</span>
                        <div>
                            <p class="hm-calm-name"><span data-hm-shown>Your name</span><button type="button" class="hm-hit" data-hm-edit="name" aria-label="Change the name"></button></p>
                            <p class="hm-facts"><span data-hm-place>{{ $hmFirst['place'] }}</span><span data-hm-count>3 upcoming events</span></p>
                        </div>
                        <div class="hm-does">
                            <button type="button" class="is-main" data-hm-follow aria-pressed="false">{!! $hmBell !!}<span>Follow</span></button>
                            <button type="button" data-hm-ask>Request to book</button>
                            <button type="button" class="is-icon" data-hm-share aria-label="Share">{!! $hmShare !!}</button>
                        </div>
                    </div>
                    <div class="hm-calm-about">
                        <button type="button" class="hm-says" data-hm-edit="about" data-hm-about hidden></button>
                        <p class="hm-says" data-hm-says>{{ $hmFirst['says'] }}</p>
                        @include('marketing.partials.home-socials')
                    </div>
                    <h3>Upcoming events</h3>
                    <div data-hm-on>
                        @foreach ($hmEvents as $hmEvent)
                        <button type="button" class="hm-row" data-hm-event="{{ $loop->index }}">
                            <span class="hm-row-day"><span data-hm-week>{{ $hmEvent['week'] }}</span><b data-hm-num>{{ $hmEvent['num'] }}</b><span data-hm-month>{{ $hmEvent['month'] }}</span></span>
                            <span class="hm-row-card">
                                <span class="hm-row-time" data-hm-hour>{{ $hmEvent['time'] }}</span>
                                <span class="hm-row-pic"><img data-hm-img src="{{ $hmEvent['img'] }}" alt="" width="600" height="800" loading="lazy" decoding="async"></span>
                                <span class="hm-row-say">
                                    <strong data-hm-title>{{ $hmEvent['name'] }}</strong>
                                    <span data-hm-where hidden></span>
                                    <span class="hm-chip-row" data-hm-chip>{{ $hmEvent['chip'] }}</span>
                                </span>
                                <span class="hm-row-act" data-hm-act>{{ $hmEvent['act'] }}</span>
                            </span>
                        </button>
                        @endforeach
                        <div class="hm-row" data-hm-own hidden>
                            <button type="button" class="hm-row-day" data-hm-edit="date"><span data-hm-week></span><b data-hm-num></b><span data-hm-month></span></button>
                            <div class="hm-row-card">
                                <button type="button" class="hm-row-time" data-hm-edit="time" data-hm-hour></button>
                                <button type="button" class="hm-row-pic" data-hm-event="own" aria-label="Get a ticket to try it"><img data-hm-img alt=""></button>
                                <div class="hm-row-say">
                                    <button type="button" class="hm-row-name" data-hm-edit="title" data-hm-title></button>
                                    <button type="button" data-hm-edit="place" data-hm-where></button>
                                    <button type="button" class="hm-chip-row" data-hm-edit="price" data-hm-chip></button>
                                </div>
                                <button type="button" class="hm-row-act" data-hm-event="own" data-hm-act></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hm-mail">
                    <div>
                        <strong>Stay up to date</strong>
                        <p>Get an email when <bdi data-hm-shown>Your name</bdi> adds a new date.</p>
                    </div>
                    <span class="hm-mail-box" aria-hidden="true">Your email</span>
                    <button type="button" data-hm-mail>Keep me posted</button>
                </div>
                <output class="hm-did" data-hm-did hidden></output>
            </div>
        </div>
        <p class="hm-kept" data-hm-kept hidden>AI reads your flyer. We do not save the picture until you press Make it real, and we delete it within three hours if you do not create an account.</p>
        <div class="hm-true">
            <p><b>Weekly dates, limited places.</b> Set it once and every week is on the page.</p>
            <p><b>One link for your bio.</b> Every date you add is already behind it.</p>
            <p><b>Change a date in {{ $hmCalendars }}</b> and it changes here.</p>
        </div>
    </div>
    <div class="hm-tk" data-hm-ticket hidden role="status">
        <div class="hm-in">
            <div class="hm-a">
                <small data-hm-ticket-name></small>
                <span class="hm-hold"><span class="hm-nm" data-hm-ticket-sign></span></span>
                <small data-hm-ticket-when></small>
            </div>
            <button type="button" class="hm-z" data-hm-stub aria-label="Tear me, the ticket"><svg viewBox="0 0 29 29" aria-hidden="true"><path fill="#0b0f1a" fill-rule="evenodd" d="{{ $hmQr }}"/></svg><span>Tear me</span></button>
        </div>
        <div class="hm-say"><span data-hm-ticket-say></span><a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep data-hm-ticket-keep hidden><span data-hm-verb>Start free</span> {!! $hmArrow !!}</a><button type="button" data-hm-ticket-close aria-label="Close"><svg viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="m5 5 10 10M15 5 5 15"/></svg></button></div>
    </div>
</section>
