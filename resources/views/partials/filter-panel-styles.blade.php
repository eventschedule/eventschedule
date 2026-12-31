{{-- The filter panel of a schedule (role/partials/filter-panel): the dialog from a tablet up
     (.flt-d) and the phone's sheet (.flt-m). Printed by the guest and the admin layout, only on a
     page that draws a calendar. Plain CSS on the app's surface tokens, so it needs no CSS build
     and follows the portal's palettes; on a guest page they are white and the dark grey.

     A panel is three parts, the title, the fields and the actions, and only the fields scroll:
     Done and the count were under the fold on a laptop and on a phone alike until 2026-12. --}}
<style {!! nonce_attr() !!}>
    .flt { position: fixed; inset: 0; }
    .flt-d { z-index: 100; display: none; }
    .flt-m { z-index: 50; }
    @media (min-width: 768px) { .flt-d { display: block; } .flt-m { display: none; } }
    .flt-shade { position: absolute; inset: 0; background: rgb(107 114 128 / .75); }
    .dark .flt-shade { background: rgb(17 24 39 / .75); }
    .flt-panel { position: absolute; display: flex; flex-direction: column; overflow: hidden; background: rgb(var(--ap-surface)); color: rgb(var(--ap-ink)); box-shadow: 0 20px 45px -12px rgb(0 0 0 / .35); }
    .flt-panel:focus { outline: none; }
    {{-- From the top and not centred: centred, the date buttons moved from under the pointer when
         the calendar opened under them. --}}
    .flt-d .flt-panel { top: 5vh; left: 0; right: 0; margin-inline: auto; width: min(50rem, calc(100% - 2rem)); max-height: min(90vh, 50rem); border-radius: 1rem; }
    .flt-d .flt-panel.is-few { width: min(28rem, calc(100% - 2rem)); }
    .flt-m .flt-panel { inset-inline: 0; bottom: 0; max-height: 85vh; max-height: 85dvh; border-radius: 1rem 1rem 0 0; }

    .flt-head { flex: none; display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 1rem .875rem 1.5rem; padding-inline: 1.5rem 1rem; border-bottom: 1px solid rgb(var(--ap-border)); }
    .flt-head-text { min-width: 0; }
    .flt-title { font-size: 1.125rem; font-weight: 600; line-height: 1.4; color: rgb(var(--ap-ink)); overflow-wrap: anywhere; }
    .flt-count { margin-top: .125rem; font-size: .8125rem; color: rgb(var(--ap-ink-3)); }
    .flt-x { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 2.75rem; height: 2.75rem; border-radius: .625rem; color: rgb(var(--ap-ink-3)); }
    .flt-x:hover { background: rgb(var(--ap-surface-hover)); color: rgb(var(--ap-ink)); }
    .flt-x svg { width: 1.375rem; height: 1.375rem; }

    .flt-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: 1.25rem; padding: 1.25rem 1.5rem; }
    .flt-body > * { min-width: 0; }
    .flt-d .flt-panel:not(.is-few) .flt-body { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 1.5rem; }
    .flt-d .flt-panel:not(.is-few) .flt-wide { grid-column: 1 / -1; }
    {{-- The calendar stands in the second column beside the fields, under its button. --}}
    .flt-d .flt-panel:not(.is-few) .flt-cal { grid-column: 2; grid-row: 3 / span 4; }

    .flt-label { display: block; margin-bottom: .5rem; font-size: .875rem; font-weight: 500; color: rgb(var(--ap-ink-2)); }
    .flt-note { margin-top: .5rem; font-size: .75rem; color: rgb(var(--ap-ink-3)); }
    {{-- !important because layouts/app gives every select its size and padding with it. 1rem at the
         least: a phone zooms the page into a field set smaller. --}}
    .flt-body .flt-field { box-sizing: border-box; width: 100%; height: 3rem; padding-block: 0 !important; padding-inline: .875rem 2.5rem !important; font-size: 1rem !important; border: 1px solid rgb(var(--ap-border-strong)); border-radius: .625rem; background-color: rgb(var(--ap-surface)); color: rgb(var(--ap-ink)); text-overflow: ellipsis; }
    .flt-body input.flt-field { padding-inline: 2.75rem .875rem !important; }
    .flt-body .flt-field::placeholder { color: rgb(var(--ap-ink-3)); }
    .flt-search { position: relative; }
    .flt-search svg { position: absolute; inset-inline-start: .875rem; top: 50%; width: 1.25rem; height: 1.25rem; margin-top: -.625rem; color: rgb(var(--ap-ink-3)); pointer-events: none; }
    .flt-dotted { position: relative; }
    .flt-dotted.has-dot select.flt-field { padding-inline-start: 2.125rem !important; }
    .flt-dot { position: absolute; z-index: 1; inset-inline-start: .875rem; top: 50%; width: .625rem; height: .625rem; margin-top: -.3125rem; border-radius: 999px; pointer-events: none; }

    .flt-switch { display: flex; align-items: center; justify-content: space-between; gap: 1rem; width: 100%; min-height: 3rem; padding: .5rem .875rem; border: 1px solid rgb(var(--ap-border-strong)); border-radius: .625rem; font-size: 1rem; text-align: start; color: rgb(var(--ap-ink)); align-self: end; }
    .flt-switch:hover { background: rgb(var(--ap-surface-hover)); }
    .flt-track { flex: none; position: relative; width: 2.75rem; height: 1.5rem; border-radius: 999px; background: rgb(var(--ap-ink-4)); transition: background-color .2s; }
    .flt-track::after { content: ""; position: absolute; top: .125rem; inset-inline-start: .125rem; width: 1.25rem; height: 1.25rem; border-radius: 999px; background: #fff; box-shadow: 0 1px 3px rgb(0 0 0 / .3); transition: inset-inline-start .2s; }
    .flt-switch[aria-checked="true"] .flt-track { background: var(--brand-button-bg); }
    .flt-switch[aria-checked="true"] .flt-track::after { inset-inline-start: 1.375rem; }

    .flt-foot { flex: none; display: flex; align-items: center; gap: .75rem; padding: .875rem 1.5rem; border-top: 1px solid rgb(var(--ap-border)); }
    .flt-foot .flt-done { margin-inline-start: auto; min-width: 10rem; }
    .flt-clear { min-height: 2.75rem; padding-inline: .5rem; margin-inline-start: -.5rem; border-radius: .5rem; font-size: .9375rem; font-weight: 600; text-align: start; color: var(--brand-blue); }
    .flt-clear:hover { color: var(--brand-blue-dark); text-decoration: underline; text-underline-offset: 3px; }
    .flt-copy { position: relative; display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 3.25rem; padding-inline: 1.125rem; border: 1px solid rgb(var(--ap-border-strong)); border-radius: .75rem; font-size: 1rem; font-weight: 600; color: rgb(var(--ap-ink)); }
    .flt-copy:hover { background: rgb(var(--ap-surface-hover)); }
    .flt-copy svg { width: 1.25rem; height: 1.25rem; }
    .flt-d .flt-copy { margin-inline-start: auto; }
    .flt-d .flt-copy + .flt-done { margin-inline-start: 0; }
    {{-- Three buttons of words do not fit a phone: Copy link is its icon there, named for a reader. --}}
    .flt-m .flt-foot { padding: .75rem 1.5rem max(.75rem, env(safe-area-inset-bottom)); }
    .flt-m .flt-done { flex: 1 1 auto; min-width: 0; }
    .flt-m .flt-copy { flex: none; width: 3.25rem; padding: 0; }
    .flt-m .flt-copy-text { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }

    .flt :is(.flt-x, .flt-field, .flt-switch, .flt-clear, .flt-copy, .flt-done):focus-visible { outline: 2px solid var(--brand-blue); outline-offset: 2px; }
    @media (prefers-reduced-motion: reduce) { .flt-track, .flt-track::after { transition: none; } }

    {{-- The date filter's calendar (role/partials/filter-when). Flatpickr lays its header out
         for left to right only (in a right-to-left panel the month's name ran into its arrows),
         so the calendar is set left to right and, on a page read from the right, its weekdays
         and days run from the right again, Sunday first, as a Hebrew or Arabic calendar does. --}}
    .gk-when-pick { overflow-x: auto; }
    {{-- Part of the panel, not a popup on it: no ground or shadow of its own (the box that lets a
         narrow phone scroll it sideways cut the shadow off in a straight line). --}}
    .gk-when-pick .flatpickr-calendar.inline, .dark .gk-when-pick .flatpickr-calendar.inline { margin-inline: auto; background: none; border: 0; box-shadow: none; }
    {{-- The year is an input of type number, which the forms plugin boxes like a field. --}}
    .gk-when-pick .flatpickr-current-month input.cur-year { min-height: 0; padding: 0 0 0 .5ch; border: 0; background: transparent; box-shadow: none; font-size: inherit; }
    :where([dir="rtl"], .rtl) .gk-when-pick .flatpickr-weekdaycontainer, :where([dir="rtl"], .rtl) .gk-when-pick .dayContainer { direction: rtl; }
    :where([dir="rtl"], .rtl) .gk-when-pick .flatpickr-day.startRange:not(.endRange) { border-radius: 0 50px 50px 0; box-shadow: none; }
    :where([dir="rtl"], .rtl) .gk-when-pick .flatpickr-day.endRange:not(.startRange) { border-radius: 50px 0 0 50px; box-shadow: none; }
    :where([dir="rtl"], .rtl) .gk-when-pick .dayContainer .flatpickr-day.selected.startRange + .endRange { box-shadow: none; }
    {{-- The arrows a finger can press, and the days of the next month as days that can be chosen:
         they were drawn as faint as the days already over. --}}
    .gk-when-pick .flatpickr-months :is(.flatpickr-prev-month, .flatpickr-next-month) { display: flex; align-items: center; justify-content: center; width: 2.75rem; height: 2.75rem; padding: 0; }
    .gk-when-pick .flatpickr-months .flatpickr-month { height: 2.75rem; }
    .gk-when-pick .flatpickr-current-month { padding-top: .75rem; }
    .gk-when-pick .flatpickr-day.nextMonthDay:not(.flatpickr-disabled):not(.selected):not(.inRange) { color: rgb(var(--ap-ink-3)); }
</style>
