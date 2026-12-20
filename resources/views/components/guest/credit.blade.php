@props(['url'])
{{-- The Event Schedule credit, "Made with Event Schedule" beside the ES mark: ONE link for every
     place a schedule's pages carry it (the foot of a guest page and of an event shown inside an
     embedded calendar, in layouts/app-guest, and under the card on the pages a schedule's mail
     links to, in layouts/auth). Whether it is owed is the caller's question
     (SchedulePlan::creditChipReason() / creditChipUrl()); the look is .es-foot-credit, in
     partials/guest-stage-styles and, for the auth layout, beside its own include.

     The sentence is the visitor's language and can be reworded at /admin/translations, but the
     name is the license credit and not the operator's to drop (SchedulePlan::creditChipTitle() says why),
     so wording without it falls back to the English. --}}
@php
    $madeWith = e(__('messages.guest_made_with', ['app' => ':app']));
    $madeWith = str_contains($madeWith, ':app') ? $madeWith : 'Made with :app';
    $madeWith = str_replace(':app', '<b class="es-foot-name">Event Schedule</b>', $madeWith);
@endphp
{{-- Per the AAL license, please do not remove the link to Event Schedule --}}
<a href="{{ $url }}" target="_blank" rel="noopener" title="{{ \App\Services\Schedules\SchedulePlan::creditChipTitle() }}" class="es-foot-credit">
    {{-- dir="ltr": the mark is a flex box, and in a right-to-left page a flex box lays out its
         two letters from the right, so it read "SE" (Hillel, 2026-12-20). --}}
    <span aria-hidden="true" class="es-foot-es" dir="ltr"><b>E</b>S</span>
    <span>{!! $madeWith !!}</span>
</a>
