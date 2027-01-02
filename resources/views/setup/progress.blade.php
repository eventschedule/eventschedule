{{-- A request being set up, and what it became (App\View\Setups\SetupProgress). Every state is this one
     page: while the work goes on the script asks for the state, and when it moves it fetches the page
     again and plays what is new (resources/js/pages/setup.js). Without script it loads itself. --}}
<x-setup.layout :title="$title" :state="$state">
<div class="wrap" data-setup data-state="{{ $state }}" @if ($tab) data-tab="{{ $tab }}" @endif data-now-url="{{ route('setup.now', $secret) }}" data-play="{{ json_encode($played, JSON_UNESCAPED_UNICODE) }}" data-says="{{ json_encode(['see' => __('messages.describe_see_it'), 'putting' => __('messages.describe_putting'), 'copied' => __('messages.describe_copied'), 'reading' => $words !== '' ? __('messages.describe_read_title') : '', 'pictures' => $given ? trans_choice('messages.describe_wait_pictures', count($given)) : '', 'saved' => __('messages.saved'), 'failed' => __('messages.describe_live_failed')], JSON_UNESCAPED_UNICODE) }}">
    @if ($state === 'work')<noscript><meta http-equiv="refresh" content="20"></noscript>@endif
    <div class="top">
        <div>
            <h1 data-title>{{ $title }}</h1>
            <p class="lead" data-lead>{{ $isTheirs || $state !== 'ready' ? $lead : __($isOther ? 'messages.describe_ready_lead_other' : 'messages.describe_ready_lead_out') }}</p>
            @if ($state === 'live')
            <p class="address"><a class="mono" href="{{ $url }}" dir="ltr">{{ $site['address'] }}</a><button class="text" type="button" data-copy="{{ $url }}"><span>{{ __('messages.copy') }}</span></button></p>
            @endif
        </div>
        @if ($isTheirs && $state === 'ready')
        <form class="acts hold" method="post" action="{{ route('setup.live', $secret) }}" data-go-live>
            @csrf
            <a class="btn quiet" href="{{ $closed ? $form : '#change' }}">{{ __('messages.describe_change') }}</a>
            <button class="btn {{ $isEmpty ? 'quiet' : 'go' }}"><span>{{ __('messages.describe_put_live') }}</span></button>
        </form>
        @elseif ($state === 'live')
        <div class="acts hold">
            <a class="btn quiet" href="{{ $url }}" target="_blank" rel="noopener">{{ __('messages.describe_see_page') }}</a>
            <button class="btn go" type="button" data-share="{{ $url }}" data-name="{{ $role->name }}"><span>{{ __('messages.describe_share') }}</span></button>
        </div>
        @elseif ($state === 'ready' && $isOther)
        <form class="acts hold is-one" method="post" action="{{ route('logout') }}">
            @csrf
            <button class="btn go">{{ __('messages.log_out') }}</button>
        </form>
        @elseif ($state === 'ready')
        <div class="acts hold is-one"><a class="btn go" href="{{ route('setup.sign_in', $secret) }}">{{ __('messages.describe_sign_in_live') }}</a></div>
        @elseif ($state === 'slow' || $state === 'held')
        <div class="instead"><p>{{ __('messages.describe_no_wait') }}</p>@include('setup.partials.other-ways', ['class' => 'acts', 'both' => true])</div>
        @endif
        <p class="fine wrong" role="alert" data-oops>{{ $errors->first('live') }}</p>
    </div>
    <div @class(['build', 'is-alone' => ! $site && $state !== 'work'])>
        <div class="pane">
            @if ($isEmpty && $isTheirs)
            @include('setup.partials.change')
            @endif
            @if ($next)
            @include('setup.partials.next')
            @else
            <div class="note">
                <h2 class="lab">{{ __('messages.describe_yours') }}</h2>
                @include('setup.partials.note')
            </div>
            @endif
            @if ($site && $state !== 'work')
            @include('setup.partials.checks')
            @includeWhen($isTheirs && ! $isEmpty, 'setup.partials.change')
            @endif
        </div>
        @if ($site || $state === 'work')
        <div class="sitebox">
            @if ($site)
            @include('setup.partials.site')
            @if ($isTheirs && $state !== 'work')
            <p class="under">@if (! $closed && ! $isEmpty)<span class="needs-pointing">{{ __('messages.describe_point') }}</span> @endif @if ($state === 'ready' && $given){{ __('messages.describe_put_live_pictures') }}@endif</p>
            @endif
            @else
            <div class="card site is-blank" aria-hidden="true">
                <div class="site-bar"><div class="dots"><i></i><i></i><i></i></div><div class="mono"></div><span class="who"></span></div>
                <div class="inner"><div class="name"><div><i></i><i></i></div></div><ul class="classes">@for ($n = 0; $n < 4; $n++)<li style="--n: {{ $n }}"><i></i><div><i></i><i></i></div></li>@endfor</ul></div>
            </div>
            @endif
        </div>
        @endif
    </div>
    @if ($site && $state !== 'work')
    @include('setup.partials.after')
    @endif
</div>
</x-setup.layout>
