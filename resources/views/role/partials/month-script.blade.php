{{-- The month's script: how a day is written, what a card and a day's panel hold, and the hands
     (pointer, keyboard, touch) that open them. A mixin of the calendar's Vue app
     (role/partials/calendar: `mixins: [window.monthMixin]`), in a file of its own because that
     one is five thousand lines and several hands are in it.

     Vue draws the month from `monthWeeks` (role/partials/month) and the card and the panel
     from `monthPeek` and `monthDayPanel` (role/partials/month-peek). Everything a template
     prints is worked out here once, into plain values, so a redraw computes nothing.
     What Vue cannot know is done to the page after it has drawn (monthFit()): how many more
     events a day's row has room for, where a name has to be cut. Those touch only classes,
     attributes and text that no binding owns, so a redraw leaves them alone.

     Nothing here prints anybody's text as markup: a name reaches the page through v-clamp or
     v-text. --}}
@php
    // The month's own words. The ones an owner can rename go through $label().
    $monthLabels = [
        'today' => __('messages.today'), 'tomorrow' => __('messages.tomorrow'),
        'now' => __('messages.month_now'), 'happening_now' => __('messages.happening_now'),
        'sold_out' => __('messages.sold_out'), 'few_left' => __('messages.few_left'),
        'free' => $label('free_entry'), 'cancelled' => __('messages.cancelled'),
        'draft' => __('messages.draft'), 'internal' => __('messages.internal'),
        'more' => __('messages.month_more'), 'earlier' => __('messages.month_earlier'), 'drafts' => __('messages.month_drafts'),
        'events' => __('messages.events'), 'password' => __('messages.password_protected'),
        'view_event' => __('messages.view_event'), 'edit_event' => __('messages.edit_event'), 'details' => __('messages.details'),
        'register' => $label('register'), 'get_tickets' => $label('get_tickets'), 'buy_tickets' => $label('buy_tickets'),
        'share' => __('messages.share'), 'copied' => __('messages.link_copied'),
        'online' => __('messages.online'), 'coupon' => __('messages.coupon_code'),
        'n_of' => __('messages.month_n_of'),
        'add_event' => __('messages.add_event'), 'unavailable' => __('messages.unavailable'),
    ];
    // A plus on a day, for whoever may add an event: on the Schedule tab where the header's own
    // Add Event button shows (a verified schedule, not a viewer), on the dashboard to the first
    // schedule the dashboard's own Add Event offers. The date is put in by the script.
    $monthAdd = null;
    if ($route === 'admin' && ($tab ?? '') === 'schedule' && $role->email_verified_at && ! (auth()->check() && auth()->user()->isViewer($role->subdomain))) {
        $monthAdd = route('event.create', ['subdomain' => $role->subdomain, 'date' => 'MONTH-DATE']);
    } elseif ($route === 'home') {
        // The dashboard's own list of where Add Event may go (HomeDashboard::addTargets():
        // schedules this person EDITS that can take an event yet), so the plus never leads to
        // a refusal. The first schedule the person belongs to could be one they only view.
        $monthFirst = $dashboard['addTargets'][0]['add'] ?? null;
        $monthAdd = $monthFirst ? $monthFirst.(str_contains($monthFirst, '?') ? '&' : '?').'date=MONTH-DATE' : null;
    }
    // The days team members marked themselves away (the Schedule tab only), by name as written.
    $monthAway = [];
    if ($route === 'admin' && ($tab ?? '') === 'schedule') {
        // Only the days this page shows: a member's whole history of days away is not the month's.
        $monthFrom = isset($startOfMonth) ? $startOfMonth->format('Y-m-d') : '0000-00-00';
        $monthTo = isset($endOfMonth) ? $endOfMonth->format('Y-m-d') : '9999-99-99';
        foreach (($unavailableMembers ?? []) as $member) {
            $dates = array_values(array_filter((array) ($member['dates'] ?? []), fn ($date) => is_string($date) && $date >= $monthFrom && $date <= $monthTo));
            if ($dates) {
                $monthAway[] = ['name' => (string) ($member['name'] ?? ''), 'dates' => $dates];
            }
        }
    }
    // What each page's card may offer (the plan's "what differs by page"). An embed's card
    // has neither: the embed guide tells owners those live on the event page.
    $monthCan = [
        'calendar' => $route === 'guest' && ! $guestEmbed,
        'share' => ! $guestEmbed,
        'guest' => $route === 'guest',
    ]
        // The portal's month (the dashboard and the Schedule tab, the 2026-11 design review):
        // one rule for every day, whatever its week. The time above the name, at most two
        // events, then "+N more" with no hours beside it; no week written small, no picture,
        // no price or ticket state (Free entry, Sold out) and no spare events let in where a
        // row has room. What a member is told (Draft, Internal, Cancelled) is still said, and a
        // day that is over is drawn quieter by partials/month-kit-styles. Only said where true.
        + (in_array($route, ['home', 'admin'], true) ? ['portal' => true] : [])
        + ['add' => $monthAdd];
@endphp
{{-- The script is in resources/js/pages/schedule-calendar.js (the calendar's Vite module, F3),
     ahead of the calendar's app; what it reads from the server is this island. --}}
<script {!! nonce_attr() !!}>
window.ScheduleCalendarMonth = {
    labels: @json($monthLabels),
    can: @json($monthCan),
    away: @json($monthAway),
};
</script>
