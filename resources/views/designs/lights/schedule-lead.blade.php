{{-- The Lights design's posters: the schedule's next events, each flyer shown whole, an event with
     no flyer as a poster made of its own date and name, then what can be booked. On a schedule with
     no event at all, what the page says until there is one. Expects $role, $upcoming,
     $leadCategory, $leadNarrowed, $leadQuery and $headActions.
     Inside the header's v-pre: nothing here is a Vue template. --}}
@php
    $lightsRows = $leadNarrowed ? [] : app(\App\Queries\Events\UpcomingEvents::class)->leadRowsOf(
        $upcoming ?? collect(), $leadCategory, \App\Services\GuestPages\LightsDesign::POSTERS, varied: false
    );
    $lightsMore = \App\Services\GuestPages\LightsDesign::listAdds($role, $lightsRows);
    // A list that would say nothing the posters do not is left out (is-whole-bill, by the styles).
    // The posters are the list then, and not the `#gp-next-event` an owner's CSS may hide.
    $lightsWhole = ! $lightsMore && ! $leadNarrowed && $role->activeEventLayout() === 'list';
    $lightsRows = $lightsWhole ? $lightsRows : array_slice($lightsRows, 0, \App\Services\GuestPages\LightsDesign::POSTERS_ABOVE_LIST);
    $lightsTypes = $headActions['book'] ? $role->bookableAppointmentTypes()->take(4) : collect();
    $lightsCount = count($lightsRows) + ($lightsTypes->isNotEmpty() ? 1 : 0);
    // The row is as tall as its tallest poster: a row of wide flyers leaves no gap above itself.
    $lightsShapes = array_map(fn ($row) => \App\Services\GuestPages\LightsDesign::shape($row['event']), $lightsRows);
    $lightsTop = $lightsTypes->isNotEmpty() ? 1 : max([0, ...array_column($lightsShapes, 'tall')]);
    $lightsSum = array_sum(array_map(fn ($shape) => $shape['ratio'] * $shape['tall'], $lightsShapes)) + ($lightsTypes->isNotEmpty() ? .75 : 0);
@endphp
@if ($lightsCount)
<div class="gk-posters {{ $lightsWhole ? 'is-whole-bill' : '' }} {{ $lightsCount === 1 ? 'is-solo' : ($lightsCount <= 4 ? 'is-row' : '') }}" @if (! $lightsWhole) id="gp-next-event" @endif style="--top: {{ $lightsTop }}; --sum: {{ $lightsSum }}">
    {{-- The posters' tickets, and the plan their price depends on, in one query each (the fifty events of $upcoming are loaded without theirs). --}}
    @php (new \Illuminate\Database\Eloquent\Collection(array_column($lightsRows, 'event')))->loadMissing(['tickets', ...\App\Http\Controllers\RoleGuestController::creatorPlanRelations()]); @endphp
    @foreach ($lightsRows as $lightsRow)
        @include('designs.lights.poster', ['poster' => \App\View\Schedules\LeadCard::facts($lightsRow, $role, $leadQuery), 'posterShape' => $lightsShapes[$loop->index], 'posterDate' => $lightsRow['date'], 'posterFirst' => $loop->first, 'posterInk' => $loop->index % 3])
    @endforeach
    @if ($lightsTypes->isNotEmpty())
    <a class="gk-poster is-booking" style="--r: .75; --t: 1" href="{{ route('appointments.book', ['subdomain' => $role->subdomain]) }}">
        <span class="gk-poster-pic"><span class="gk-poster-made is-book">
            <strong>{{ $role->customLabel('book_a_time') }}</strong>
            <span class="gk-poster-times">
                @foreach ($lightsTypes as $lightsType)
                <span><bdi>{{ $lightsType->name }}</bdi><small>{{ $lightsType->duration_minutes }} {{ __('messages.minutes') }}</small></span>
                @endforeach
            </span>
        </span></span>
    </a>
    @endif
</div>
@elseif (! $lightsMore)
<div class="gk-dark-house {{ $lightsWhole ? 'is-whole-bill' : '' }}">
    <p>{{ __('messages.lights_empty') }}</p>
    @if ($headActions['manage'])
    <a class="gk-btn gk-btn-secondary" href="{{ app_url(route('event.create', ['subdomain' => $role->subdomain], false)) }}">{{ __('messages.add_event') }}</a>
    @endif
</div>
@endif
