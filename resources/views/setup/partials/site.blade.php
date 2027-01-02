{{-- The schedule's own page, drawn small (App\View\Setups\SetupPreview): in its colours, its light and its
     type (SetupLook), which are the public page's own, whatever day or night this page is in. Each part
     carries the same data-ref as the words it came from. It is a picture of the page: for whoever may change
     it, a press on a part (data-point) starts the change box with its name (setup/progress.js). --}}
@php($point = fn (string $words) => $isTheirs && ! $closed && $state !== 'work' ? new \Illuminate\Support\HtmlString('data-point="'.e($words).'"') : '')
@if ($site['look']['fontCss'])<link rel="stylesheet" href="{{ $site['look']['fontCss'] }}">@endif
<div class="card site" role="group" aria-label="{{ __('messages.describe_page_of') }}">
    <div class="site-bar">
        <div class="dots"><i></i><i></i><i></i></div>
        <div class="mono" dir="ltr"><span data-ref="name">{{ $site['address'] }}</span></div>
        <span class="bar-end">@if ($isTheirs && $state === 'ready')<a class="text" href="{{ $form }}#section-address" aria-label="{{ __('messages.describe_fix') }}: {{ $site['address'] }}">{{ __('messages.describe_fix') }}</a>@endif<span class="who">{{ $state === 'live' ? __('messages.describe_is_live') : __('messages.describe_only_you_see') }}</span></span>
    </div>
    <div class="inner" data-mode="{{ $site['look']['mode'] }}" style="{{ $site['look']['css'] }}">
        <div class="sky" aria-hidden="true">@if ($site['look']['aurora'])@include('partials.aurora-layer', ['aurora' => $site['look']['aurora'], 'still' => true])@endif</div>
        @if ($site['photo'])
        <div class="cover" {{ $point(__('messages.describe_pic_photo')) }}><img src="{{ $site['photo'] }}" alt="" data-ref="photo" id="made-photo"></div>
        @endif
        <div class="name">
            @if ($site['logo'])<img class="face" {{ $point(__('messages.describe_pic_logo')) }} src="{{ $site['logo'] }}" alt="" data-ref="logo" id="made-logo">@endif
            <div>
                <b data-ref="name" id="made-name" {{ $point($site['name']) }} style="font-family: '{{ $site['look']['font'] }}', Rubik, sans-serif"><bdi>{{ $site['name'] }}</bdi></b>
                @if ($site['line'] !== '')<span data-ref="about" id="made-about" {{ $point($site['line']) }}><bdi>{{ $site['line'] }}</bdi></span>@endif
                @if ($site['place'] !== '')<span class="fact" data-ref="place" id="made-place" {{ $point($site['place']) }}><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.2 7-11.5A7 7 0 005 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><bdi>{{ $site['place'] }}</bdi></span>@endif
            </div>
            @if ($site['asks'])<span class="follow" data-ref="requests" id="made-requests">{{ __('messages.submit_event') }}</span>@endif
        </div>
        @if ($site['parts'])
        <ul class="parts" data-ref="parts" id="made-parts">@foreach ($site['parts'] as $part)<li><bdi>{{ $part }}</bdi></li>@endforeach</ul>
        @endif
        <h3>{{ __('messages.upcoming_events') }}</h3>
        @if ($site['rows'])
        <ul class="classes">
            @foreach ($site['rows'] as $row)
            <li data-ref="events" @if ($loop->first) id="made-events" @endif {{ $point($row['name'].($row['time'] ? ', '.$row['weekday'].' '.$row['time'] : '')) }}>
                <div class="date"><small>{{ $row['weekday'] }}</small><b>{{ $row['day'] }}</b><small>{{ $row['month'] }}</small></div>
                <div class="one">
                    @if ($row['time'])<bdi class="at" dir="ltr" data-ref="times" @if ($loop->first) id="made-times" @endif>{{ $row['time'] }}</bdi>@endif
                    @if ($row['picture'])<img src="{{ $row['picture'] }}" alt="" data-ref="{{ $row['pictureRef'] }}" @if ($loop->first && $row['pictureRef'] === 'photo') id="made-photo" @endif>@endif
                    <div class="what"><b><bdi>{{ $row['name'] }}</bdi></b><span>@foreach ($row['says'] as $says)<em data-ref="{{ $says['ref'] }}" @if ($loop->parent->first && $says['ref'] !== 'about') id="made-{{ $says['ref'] }}" @endif>@if (! $loop->first) · @endif<bdi>{{ $says['text'] }}</bdi></em>@endforeach @if ($row['signup'])<em>@if ($row['says']) · @endif{{ __('messages.free_entry') }}</em>@endif</span></div>
                    <span class="leads" @if ($row['signup']) data-ref="signup" @if ($loop->first) id="made-signup" @endif @endif><span @if ($row['signup']) data-ref="places" @if ($loop->first) id="made-places" @endif @endif>{{ $row['signup'] ? __('messages.register') : __('messages.details') }}</span></span>
                </div>
            </li>
            @endforeach
        </ul>
        @if ($site['more'])<p class="empty">{{ __('messages.describe_more_dates') }}</p>@endif
        @else
        <p class="empty" data-ref="events" id="made-events">{{ __('messages.describe_no_events') }}</p>
        @endif
    </div>
</div>
