{{-- Under it: what only they can do, and what the app has not got. --}}
@if ($yours || $topics)
<div @class(['after', 'is-one' => ! $yours || ! $topics])>
    @if ($yours)
    <div class="part">
        <h2>{{ __('messages.describe_you_title') }}</h2>
        <ul>
            @foreach ($yours as $thing)
            <li id="made-{{ $thing['key'] }}"><div><b>@if ($isTheirs)<a href="{{ $thing['url'] }}">{{ $thing['title'] }}</a>@else{{ $thing['title'] }}@endif</b><span>{{ $thing['line'] }}</span></div></li>
            @endforeach
        </ul>
        @foreach ($plans as $plan)<p class="fine">{{ $plan }}</p>@endforeach
    </div>
    @endif
    @if ($topics)
    <div class="part">
        <h2>{{ __('messages.describe_mark_not_yet') }}</h2>
        <ul>
            @foreach ($topics as $topic)
            <li id="made-{{ $topic['key'] }}"><div>
                <b>{{ $topic['title'] }}</b><span>{{ $topic['line'] }}</span>
                @if ($isTheirs)
                <form method="post" action="{{ route('setup.tell', $secret) }}" data-tell>
                    @csrf
                    <input type="hidden" name="topic" value="{{ $topic['key'] }}">
                    <label class="tell"><input type="checkbox" name="wants" value="1" @checked($topic['wanted'])>{{ __('messages.describe_tell') }}</label>
                    <span class="said" role="status"></span>
                    <noscript><button class="text">{{ __('messages.save') }}</button></noscript>
                </form>
                @endif
            </div></li>
            @endforeach
        </ul>
    </div>
    @endif
</div>
@endif
@if ($next && ($words !== '' || $given))
<details class="sent">
    <summary class="text">{{ __('messages.describe_yours') }}</summary>
    <div class="note">@include('setup.partials.note')</div>
</details>
@endif
