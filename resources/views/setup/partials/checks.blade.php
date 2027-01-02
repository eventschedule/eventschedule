{{-- What we guessed (SetupProgress::checks()), beside the page and ahead of the button that publishes it. --}}
@if ($checks)
<div class="part checks">
    <h2>{{ __('messages.describe_check_title') }}</h2>
    <ul>
        @foreach ($checks as $check)
        <li @isset($check['ref']) id="made-{{ $check['ref'] }}" @endisset><div>@isset($check['title'])<b>{{ $check['title'] }}</b>@endisset<bdi>{{ $check['text'] }}</bdi>@if ($isTheirs && isset($check['does']))<a class="text" href="{{ $check['url'] }}">{{ $check['does'] }}</a>@endif</div>@if ($isTheirs && ! isset($check['does']))<a class="text" href="{{ $check['url'] }}">{{ __('messages.describe_fix') }}</a>@endif</li>
        @endforeach
    </ul>
</div>
@endif
