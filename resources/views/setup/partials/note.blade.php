{{-- What they sent, with each part that became something (App\View\Setups\SetupSentence), and under it
     one place that says what is happening, then what the marks mean, then what a pressed part became.
     Printed lit: the script puts the lights out only when it is about to play them. --}}
@php
    $marks = array_values(array_intersect(['done', 'you', 'not_yet'], array_column($sentence, 'state')));
    $says = ['done' => __('messages.describe_mark_done'), 'you' => __('messages.describe_mark_you'), 'not_yet' => __('messages.describe_mark_not_yet')];
@endphp
@if ($words !== '')
<p class="said-by" dir="auto" @if ($state === 'work' && ! $site) data-reads @endif @if (mb_strlen($words) > \App\View\Setups\SetupSentence::LONG) data-long tabindex="0" @endif>@foreach ($sentence as $piece)@isset($piece['text']){{ $piece['text'] }}@else<a class="ph on" data-phrase data-state="{{ $piece['state'] }}" data-ref="{{ $piece['ref'] }}" href="#made-{{ $piece['ref'] }}" data-became="{{ $piece['title'] }}" data-more="{{ $piece['line'] }}"><bdi>{{ $piece['start'] }}<span class="end">{{ $piece['end'] }}@include('setup.partials.mark', ['state' => $piece['state']])</span></bdi><span class="sr">, {{ $says[$piece['state']] }}</span></a>@endisset{{ '' }}@endforeach</p>
@endif
@if ($given)
<ul class="given">
    @foreach ($given as $picture)
    <li @class(['on' => $picture['ref'] !== ''])>
        @if ($picture['ref'] !== '')
        <a data-phrase data-state="done" data-ref="{{ $picture['ref'] }}" href="#made-{{ $picture['ref'] }}" data-became="{{ $picture['title'] }}" data-more="{{ $picture['line'] }}"><img src="{{ route('setup.picture', [$secret, $picture['id']]) }}" alt="{{ $picture['label'] }}" width="84" height="84">@include('setup.partials.mark', ['state' => 'done'])<span class="sr">, {{ $says['done'] }}</span></a>
        @else
        <div><img src="{{ route('setup.picture', [$secret, $picture['id']]) }}" alt="{{ __('messages.describe_picture_alt', ['number' => $loop->iteration]) }}" width="84" height="84"></div>
        @endif
        <span>{{ $picture['label'] }}</span>
    </li>
    @endforeach
</ul>
@endif
<div class="now-line" data-now role="status" @if ($line) data-said @endif>
    @if ($state === 'work')
    <i class="sqr"></i>
    <div><b>{{ $line ?? __('messages.describe_read_title') }}</b><p>{{ __('messages.describe_read_line') }}</p></div>
    @elseif ($marks)
    <ul class="keys-of">
        @foreach ($marks as $mark)
        <li class="{{ $mark }}">@include('setup.partials.mark', ['state' => $mark]){{ $says[$mark] }}</li>
        @endforeach
        <li>{{ __('messages.describe_press') }}</li>
    </ul>
    @endif
</div>
