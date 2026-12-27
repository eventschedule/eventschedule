{{-- The website around the frame shows around the calendar. Until 2026-12 the schedule's own
     background did, a band of colour inside somebody else's page; ?background=true (the Embed
     dialog's switch) asks for it, and an owner whose custom CSS styles the page's background
     keeps what that CSS was written against. --}}
@php $embedBackground = request()->graphic || request()->boolean('background') || (new \App\View\Schedules\ScheduleLook($role))->customCssStylesPageBackground(); @endphp
<x-app-guest-layout :role="$role" :event="$event" :date="$date" :fonts="$fonts" :paint-background="$embedBackground">

    @if (request()->graphic)

        @include('role.partials.calendar-graphic')

    @else

        {{-- The calendar a site embeds, laid on the stage (partials/guest-stage-styles) as the
             schedule page's is: the month lies on the sheet with no panel of its own. The sheet
             runs to the frame's edges, but where the schedule's background was asked for: then
             that shows around it from a tablet up. --}}
        <style {!! nonce_attr() !!}>
          .gk-p-embed-wrap { padding: 0; }
          @if ($embedBackground)
          @media (min-width: 40rem) { .gk-p-embed-wrap { padding: 1rem 1rem 0; } }
          @else
          {{-- As the signup form's frame does it (show-guest-subscribe-embed). --}}
          html, html body { background: transparent !important; }
          @endif
          {{-- Its own side padding: the stage's centres a 70rem column with calc((100% - 70rem) / 2),
               and here 100% is the frame, not this 64rem sheet, so a wide frame left the list a
               strip in the middle (EmbedEventJourneyTest, 290px of a 1886px frame). --}}
          .gk-stage.gk-p-embed { max-width: 64rem; margin-block: 0 1rem; padding-inline: clamp(1rem, 4vw, 2.5rem); }
          {{-- No accent light on a sheet that sits inside somebody else's page: there it read as a
               pale rectangle on the site around it. --}}
          .gk-stage.gk-p-embed::before { display: none; }
          {{-- The narrow month on the sheet's own raised colour (its neutral grey read brown on a
               dark sheet), and a row's picture, a rounded tile there, clear of the card's edge. --}}
          .gk-p-embed .gk-month { background: var(--gk-solid); }
          .gk-p-embed .gk-days + .gk-month-earlier { margin-block: 1.25rem 0; }
          @media (max-width: 767.98px) { .gk-p-embed .gk-days .gk-row:not(.gk-row-bare) { padding-inline-end: .875rem; } }
          .calendar-panel-border,
          .calendar-panel-border-transparent {
            background: transparent !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            border: none !important;
          }
        </style>

        {{-- data-embed-root: what partials/embed-frame measures to fit the frame to the calendar. --}}
        <div class="gk-p-embed-wrap" data-embed-root>
            <div class="gk-stage gk-p-embed">
                <div class="calendar-panel-border" id="gp-calendar">

                    @include('role/partials/calendar', ['route' => 'guest', 'tab' => '', 'calendarHeadingTag' => 'h1', 'category' => request('category'), 'schedule' => request('schedule'), 'eventLayout' => $role->activeEventLayout(), 'pastEvents' => $pastEvents ?? collect()])

                </div>
            </div>
        </div>

    @endif

</x-app-guest-layout>
