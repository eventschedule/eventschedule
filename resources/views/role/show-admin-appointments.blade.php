@php
    use App\Utils\UrlUtils;

    // Data comes from RoleAdminController::appointmentsTabData(). Only presentation lives here.
    //
    // Appointments are on every plan. The free plan carries one appointment type, so the count is
    // shown as an allowance rather than a paywall: the editor always renders and only "add another"
    // is gated. Two further rules are the plan's, not the count's: a type may not carry a PRICE
    // below Pro (enforced at booking time, so a lapsed schedule keeps its config), and advanced
    // scheduling may not be turned on (enforced on save, clamped not wiped).
    $typeLimit = (new \App\Services\Schedules\ScheduleLimits($role))->appointmentTypeLimit();
    $atTypeLimit = ! (new \App\Services\Schedules\ScheduleLimits($role))->canCreateAppointmentType();
    $view = request('view', 'types');
    $types = $appointmentTypes;
    // Priced types this schedule may not currently charge for: kept, but not taking bookings.
    $blockedPaid = $types->filter(fn ($t) => $t->is_active && ! $t->is_deleted && ! $t->isFree() && ! $t->canTakePayment());
    $editing = $appointmentEditing;
    $showForm = request()->has('new') || $editing;
    $bookings = $appointmentBookings;

    // The editor owns the whole pane while it is open: it carries its own sticky title/save bar, and
    // "Bookings" is not a place you can be while editing a type.
    $editorOpen = $showForm && ! $isViewer;

    // 15-minute time options for the weekly-hours selects. The stored value is always 24h ('HH:MM');
    // only the label follows the schedule's clock preference.
    $use24 = get_use_24_hour_time($role);
    $timeLabel = fn ($value) => $use24 ? $value : \Carbon\Carbon::createFromFormat('H:i', $value)->format('g:i A');

    $timeOptions = [];
    for ($m = 0; $m < 24 * 60; $m += 15) {
        $value = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        $timeOptions[] = ['value' => $value, 'label' => $timeLabel($value)];
    }

    // One letter a day. A Hebrew or Arabic week is lettered (א ב ג ד), not initialled: by the first
    // letter of its name, four days of the Hebrew week were the same ש and ר over again.
    $dayLetter = fn (int $day, string $label) => in_array(app()->getLocale(), ['he', 'ar'], true)
        ? mb_substr(\Carbon\Carbon::create(2027, 1, 3 + $day)->locale(app()->getLocale())->minDayName, 0, 1)
        : mb_substr($label, 0, 1);
    $days = [
        '1' => __('messages.monday'), '2' => __('messages.tuesday'),
        '3' => __('messages.wednesday'), '4' => __('messages.thursday'),
        '5' => __('messages.friday'), '6' => __('messages.saturday'),
        '0' => __('messages.sunday'),
    ];

    $defaultWindows = ['0' => [], '1' => [['start' => '09:00', 'end' => '17:00']], '2' => [['start' => '09:00', 'end' => '17:00']],
        '3' => [['start' => '09:00', 'end' => '17:00']], '4' => [['start' => '09:00', 'end' => '17:00']],
        '5' => [['start' => '09:00', 'end' => '17:00']], '6' => []];
    // A failed submit must not throw away the owner's work: the posted JSON wins over the stored
    // value, so tripping a validation error no longer resets the whole week to Mon-Fri 9-5.
    $postedWindows = old('weekly_windows') ? json_decode(old('weekly_windows'), true) : null;
    $windows = is_array($postedWindows)
        ? $postedWindows
        : ($editing ? ($editing->weekly_windows ?? $defaultWindows) : $defaultWindows);

    // Per-date overrides, same old()-first rule. An empty range list means "closed that day".
    // Past dates are rendered too, so stale entries can still be removed.
    $postedOverrides = old('date_overrides') ? json_decode(old('date_overrides'), true) : null;
    $overrides = is_array($postedOverrides)
        ? $postedOverrides
        : ($editing ? ($editing->date_overrides ?? []) : []);
    ksort($overrides);

    // Which days a type is open, and the outer bounds of its week, for the at-a-glance column on each
    // row. Answers "is this bookable at all, and when?" without opening the editor - a question the
    // row used to leave entirely to a warning banner.
    $weekSummary = function ($type) use ($days) {
        $stored = $type->weekly_windows ?? [];
        $open = [];
        $starts = [];
        $ends = [];
        foreach ($days as $num => $label) {
            $ranges = $stored[$num] ?? [];
            $ranges = is_array($ranges) ? $ranges : [];
            $open[$num] = count($ranges) > 0;
            foreach ($ranges as $r) {
                if (! empty($r['start'])) { $starts[] = $r['start']; }
                if (! empty($r['end'])) { $ends[] = $r['end']; }
            }
        }
        sort($starts);
        sort($ends);

        return [
            'open' => $open,
            'start' => $starts[0] ?? null,
            'end' => $ends ? $ends[count($ends) - 1] : null,
        ];
    };

    $locationLabel = fn ($type) => match ($type->location_type) {
        'online' => __('messages.online'),
        'phone' => __('messages.phone'),
        default => __('messages.appointments_in_person'),
    };

    $chipClass = 'inline-flex items-center rounded-full bg-gray-100 dark:bg-gray-700 px-2 py-0.5 text-xs text-gray-600 dark:text-gray-300';
    $menuItemClass = 'flex w-full items-center gap-2 px-4 py-2.5 text-start text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors';
    $warnClass = 'flex items-start gap-2 rounded-lg border border-amber-200 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-2 text-xs text-amber-800 dark:text-amber-200';
    $secondaryBtnClass = 'ap-secondary-btn inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]';
@endphp

{{-- The days a type can be booked (2026-11-24 design): every day a 26px key, the open ones blue
     on a blue tint, the closed ones grey on grey, so a closed day still reads as a day. --}}
<style {!! nonce_attr() !!}>
    .appt-day {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 1.625rem;
      height: 1.625rem;
      border-radius: 0.4375rem;
      font-size: 0.75rem;
      font-weight: 600;
      background: rgb(var(--ap-surface-active));
      color: rgb(var(--ap-ink-3));
    }
    .appt-day.is-open {
      background: var(--brand-blue-a20);
      color: var(--brand-blue);
    }
</style>

<div class="space-y-4">

        {{-- Warnings --}}
        @if (! $role->timezone)
            <x-page-notice>
                {{ __('messages.appointments_set_timezone_warning', ['tz' => config('app.timezone')]) }}
                <x-slot:action><a href="{{ route('role.edit', ['subdomain' => $role->subdomain]) }}#section-details" class="hover:underline">{{ __('messages.edit') }} <span aria-hidden="true">&rarr;</span></a></x-slot:action>
            </x-page-notice>
        @endif
        @if (config('app.hosted') && ! $role->hasEmailSettings())
            <x-page-notice>
                {{ __('messages.appointments_no_email_warning') }}
                {{-- Where to fix it: the notice named a problem and left the reader to find the page. --}}
                @if (! $isViewer)
                <x-slot:action><a href="{{ route('role.edit', ['subdomain' => $role->subdomain]) }}#integration-tab-email" class="hover:underline">{{ __('messages.set_up_email') }} <span aria-hidden="true">&rarr;</span></a></x-slot:action>
                @endif
            </x-page-notice>
        @endif

        {{-- One header row instead of three stacked ones. The sub-view switcher is the same segmented
             control as the admin federation filter (grouped container, inset shadow on the active
             item, red count badge for things awaiting a decision); the allowance meter now sits
             beside the button it gates rather than below the list. --}}
        @if (! $editorOpen)
            @if ($types->where('is_active', true)->count() && (new \App\Services\Schedules\ScheduleSelling($role))->hasBookableAppointments())
                @php $bookUrl = route('appointments.book', ['subdomain' => $role->subdomain]); @endphp
                {{-- 2026-11 redesign: the booking page's address as a card of its own, a small
                     capitals label over the address, with Copy and Preview at its end. The input
                     is kept (read only, out of sight) for the copy script and a screen reader. --}}
                <div class="ap-card rounded-xl px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <label for="appt-book-url" class="block text-[11px] font-semibold uppercase tracking-[0.06em] text-gray-500 dark:text-gray-400">{{ __('messages.appointments_share_link') }}</label>
                        <p class="mt-0.5 truncate text-[15px] font-semibold text-gray-900 dark:text-gray-100" dir="ltr">{{ preg_replace('#^https?://#', '', $bookUrl) }}</p>
                        <input type="text" id="appt-book-url" readonly dir="ltr" value="{{ $bookUrl }}" class="sr-only" tabindex="-1">
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" data-appt-copy="{{ $bookUrl }}" title="{{ __('messages.copy_link') }}"
                                class="{{ $secondaryBtnClass }} min-h-[44px] gap-1.5 px-3.5 text-sm font-semibold text-gray-900 dark:text-gray-100">
                            <span>{{ __('messages.copy_link') }}</span>
                        </button>
                        <a href="{{ $bookUrl }}" target="_blank" rel="noopener"
                           class="{{ $secondaryBtnClass }} min-h-[44px] gap-1.5 px-3.5 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.preview') }} <span aria-hidden="true">&nearr;</span></a>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                {{-- 2026-11-24 design: a grey track with 3px round its keys, the one you are on
                     white, and the count in the label's own ink and weight. --}}
                <div class="appt-switch inline-flex items-center gap-0.5 rounded-xl bg-[rgb(var(--ap-surface-active))] p-[3px]">
                    @foreach ([['types', __('messages.appointment_types'), 0, $types->count()], ['bookings', __('messages.bookings'), $pendingBookingCount, array_sum($appointmentBookingCounts ?? [])]] as [$key, $label, $badge, $count])
                        <a href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments'] + ($key === 'bookings' ? ['view' => 'bookings'] : [])) }}"
                           @if ($view === $key) aria-current="page" @endif
                           class="inline-flex min-h-[38px] items-center whitespace-nowrap rounded-[9px] px-3.5 text-sm font-semibold transition-all duration-200 {{ $view === $key ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200' }}">
                            {{ $label }}&nbsp;&middot;&nbsp;{{ $count }}
                            @if ($badge > 0)
                                <span class="ms-1 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1 text-xs font-bold text-white bg-red-500 rounded-full">{{ $badge }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                @if ($view !== 'bookings' && $types->isNotEmpty() && ! $isViewer)
                    <div class="ms-auto flex items-center gap-4">
                        @if ($typeLimit)
                            {{-- Quiet and factual, and only where there is an allowance to report. No
                                 noteText at this width: it wraps badly, and the same sentence already
                                 appears in the empty state and in the upgrade modal. --}}
                            <x-usage-meter class="hidden sm:block w-44"
                                variant="inline"
                                :label="__('messages.appointment_type_usage')"
                                :used="$role->appointmentTypeCount()"
                                :limit="$typeLimit"
                                :usedText="__('messages.appointment_types_used', ['used' => $role->appointmentTypeCount(), 'limit' => $typeLimit])" />
                        @endif
                        @if ($atTypeLimit)
                            {{-- Never hidden and never allowed to navigate to a form the server would
                                 refuse: it opens the allowance modal instead, so the click explains
                                 itself rather than reading as broken. --}}
                            <button type="button" data-modal-open="upgrade-appointment-types"
                                class="inline-flex items-center gap-2 px-4 py-3 text-base font-semibold rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-900 dark:text-gray-100 shadow-sm transition-all duration-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                                {{ __('messages.appointments_new_type') }}
                                <x-lock-badge tier="pro" />
                            </button>
                        @else
                            <x-brand-link href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments']) }}?new=1" class="gap-2"><span aria-hidden="true">+</span> {{ __('messages.appointments_new_type') }}</x-brand-link>
                        @endif
                    </div>
                @endif
            </div>
        @endif

        @if ($view === 'bookings')
            @include('role.partials.appointment-bookings', ['bookings' => $bookings])
        @elseif ($editorOpen)
            @include('role.partials.appointment-editor', ['editing' => $editing, 'windows' => $windows, 'overrides' => $overrides, 'timeOptions' => $timeOptions, 'days' => $days, 'hosts' => $appointmentHosts ?? null])
        @else
            {{-- Share toolbar. Sharing the link is the whole point of the page, so it stays visible -
                 but as one row rather than a titled panel of its own. --}}
            @if ($types->where('is_active', true)->count() && ! (new \App\Services\Schedules\ScheduleSelling($role))->hasBookableAppointments() && ! $isViewer)
                {{-- The share link is gone and the owner's /book URL 404s. Say why, and offer the
                     free way out as well as the paid one - a gate that only sells reads as a
                     shakedown. Also covers the pre-existing "every type is paid and Stripe is
                     disconnected" case, which was equally silent. --}}
                <x-plan-gate variant="banner" tier="pro" :role="$role" :subdomain="$role->subdomain"
                    :learnMoreUrl="marketing_url('/features/appointments')"
                    :title="__('messages.appointments_nothing_bookable_title')">
                    {{ __('messages.appointments_nothing_bookable_body') }}
                </x-plan-gate>
            @endif

            {{-- Types list --}}
            @if ($types->isEmpty())
                <div class="ap-card rounded-xl p-8 text-center">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.appointments_empty_title') }}</h3>
                    <p class="mx-auto max-w-md text-sm text-gray-600 dark:text-gray-400 mt-1 mb-4">{{ __('messages.appointments_empty_body') }}</p>
                    @if ($typeLimit)
                        {{-- The one place a new owner definitely reads: the allowance, and that
                             charging is the Pro line. Gated on $typeLimit, not on hosted - it is
                             null for Pro and on selfhost, and a paying schedule being told what its
                             free plan includes reads as a downgrade notice. --}}
                        <p class="mx-auto max-w-md text-sm text-gray-500 dark:text-gray-400 -mt-2 mb-4">{{ __('messages.appointment_type_included_note') }}</p>
                    @endif
                    @if (! $isViewer)
                        <x-brand-link href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments']) }}?new=1">{{ __('messages.appointments_new_type') }}</x-brand-link>
                    @endif
                </div>
            @else
                @if ($typeLimit)
                    @php $bookableType = $role->bookableAppointmentTypes()->first(); @endphp
                    {{-- Counted with appointmentTypeCount(), the same ACTIVE-only predicate the
                         allowance itself uses - not $types, which is every non-deleted type and so
                         includes ones the owner paused. With one active type and one paused, this
                         used to announce that the plan was clamping something and that "the others
                         become bookable again when you upgrade", when nothing was clamped and only
                         un-pausing would bring the other one back. --}}
                    @if ($role->appointmentTypeCount() > $typeLimit && $bookableType)
                        {{-- A lapsed Pro schedule keeps its extra types; say which one is live so the
                             owner is never guessing why a booking link 404s. --}}
                        <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2">
                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                            <div class="text-sm text-amber-800 dark:text-amber-200">
                                <x-user-text>{{ __('messages.appointment_types_clamped', ['limit' => $typeLimit, 'name' => $bookableType->name]) }}</x-user-text>
                            </div>
                        </div>
                    @endif
                @endif

                @if ($blockedPaid->isNotEmpty() && ! $isViewer)
                    {{-- A lapsed Pro schedule keeps its priced types. Lead with what is kept: the
                         configuration is untouched and books again the moment they upgrade. --}}
                    <x-plan-gate variant="banner" tier="pro" :role="$role" :subdomain="$role->subdomain"
                        :learnMoreUrl="marketing_url('/features/appointments')"
                        :title="__('messages.appointments_paid_blocked_title')">
                        {{ trans_choice('messages.appointments_paid_blocked_body', $blockedPaid->count(), ['count' => $blockedPaid->count()]) }}
                    </x-plan-gate>
                @endif

                <div class="space-y-3">
                    @foreach ($types as $type)
                        @php
                            $typeUrl = route('appointments.book_type', ['subdomain' => $role->subdomain, 'typeSlug' => $type->slug]);
                            $bookingCount = $appointmentBookingCounts[$type->id] ?? 0;
                            // isBookable() checks active + payable but never the hours, so a type with an
                            // empty week still lights up the guest "Book a Time" button and then dead-ends
                            // on "No available times".
                            $week = $weekSummary($type);
                            $hasHours = collect($week['open'])->contains(true);
                            $openDayNames = collect($days)->filter(fn ($l, $n) => $week['open'][$n])->values()->implode(', ');
                            // The open days said short, a run of them as its two ends: "Tue-Sat".
                            $shortDay = fn ($n) => \Carbon\Carbon::now()->startOfWeek(\Carbon\Carbon::SUNDAY)->addDays((int) $n)->translatedFormat('D');
                            $openNums = collect(array_keys($days))->filter(fn ($n) => $week['open'][$n])->values();
                            $orderNums = array_keys($days);
                            $runs = (function () use ($openNums, $orderNums) {
                                $at = $openNums->map(fn ($n) => array_search($n, $orderNums, true))->all();
                                return $at === [] ? false : (max($at) - min($at) + 1 === count($at));
                            })();
                            $openDaysShort = $openNums->isEmpty() ? '' : ($runs && $openNums->count() > 2
                                ? $shortDay($openNums->first()).'–'.$shortDay($openNums->last())
                                : $openNums->map($shortDay)->implode(', '));
                            // The team member it is booked with, and whether they have since left (the
                            // type was switched off by AppointmentHostService::releaseHost()).
                            $typeHostName = $type->host_user_id ? ($type->host?->name ?: __('messages.appointments_host_former')) : null;
                            $hostLeft = $type->host_user_id && $type->host_released_at && ! $type->is_active;
                        @endphp
                        {{-- Three zones once there is room: identity, availability at a glance, actions;
                             below lg they stack. No opacity dimming for an inactive type - it pushed the
                             muted text under the contrast floor and faded the very pill that explains
                             the state. A muted name plus that pill carries it instead. --}}
                        {{-- items-start, not items-center: a row carrying two warning panels is much
                             taller than the other two zones, and centring left the name floating in
                             the middle of an otherwise empty column. --}}
                        {{-- 2026-11 redesign: the type's name and one line of what it is, its switch at
                             the end; then what can be booked and what has been, side by side in one
                             box; then Edit and More. No opacity dimming for an inactive type: a muted
                             name plus its pill carries it. --}}
                        <div class="ap-card ap-hero rounded-2xl p-5 sm:p-6">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xl font-bold tracking-tight {{ $type->is_active ? 'text-gray-900 dark:text-gray-100' : 'text-gray-500 dark:text-gray-400' }}" v-pre>{{ $type->name }}</span>
                                        @if ($hostLeft)
                                            {{-- Says why it is off, which "Inactive" would not: the owner did not switch it off. --}}
                                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300">{{ __('messages.appointments_host_left') }}</span>
                                        @elseif (! $type->is_active)
                                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">{{ __('messages.inactive') }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-[15px] text-gray-600 dark:text-gray-300">
                                        @if ($typeHostName && ! $hostLeft)
                                            <bdi v-pre>{{ __('messages.appointments_with_host', ['name' => $typeHostName]) }}</bdi> &middot;
                                        @endif
                                        {{ $type->duration_minutes }} {{ __('messages.minutes') }}
                                        &middot; {{ $type->isFree() ? __('messages.free') : \App\Utils\MoneyUtils::format((float) $type->price, $type->currency_code) }}
                                        &middot; <bdi v-pre>{{ $locationLabel($type) }}</bdi>
                                        @if ($type->requires_approval)
                                            &middot; {{ __('messages.appointments_requires_confirmation') }}
                                        @endif
                                    </p>
                                    @if ($hostLeft && ! $isViewer)
                                        @php
                                            // Two counts, each the length of the list its link opens: Upcoming
                                            // leaves out what still waits for approval, which is under Pending.
                                            $hostBookings = \App\Services\Appointments\AppointmentHostService::futureBookingCount($role, (int) $type->host_user_id);
                                            $hostPending = \App\Services\Appointments\AppointmentHostService::futureBookingCount($role, (int) $type->host_user_id, pending: true);
                                        @endphp
                                        <div class="{{ $warnClass }} mt-2">
                                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.5 0L3.16 16.25A2 2 0 005 19z" /></svg>
                                            <span>
                                                <bdi v-pre>{{ __('messages.appointments_host_left_notice', ['name' => $typeHostName]) }}</bdi>
                                                <x-link href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'edit' => $type->hashedId()]) }}">{{ __('messages.appointments_choose_host') }}</x-link>
                                                @if ($hostBookings > 0)
                                                    &middot;
                                                    <x-link href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'view' => 'bookings', 'host' => \App\Utils\UrlUtils::encodeId($type->host_user_id)]) }}">{{ trans_choice('messages.appointments_booking_count', $hostBookings, ['count' => $hostBookings]) }}</x-link>
                                                @endif
                                                @if ($hostPending > 0)
                                                    &middot;
                                                    <x-link href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'view' => 'bookings', 'filter' => 'pending', 'host' => \App\Utils\UrlUtils::encodeId($type->host_user_id)]) }}">{{ __('messages.appointments_filter_pending') }} ({{ $hostPending }})</x-link>
                                                @endif
                                            </span>
                                        </div>
                                    @endif
                                    @if (! $hasHours)
                                        <div class="{{ $warnClass }} mt-2">
                                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.5 0L3.16 16.25A2 2 0 005 19z" /></svg>
                                            <span>{{ __('messages.appointments_no_hours_warning') }}</span>
                                        </div>
                                    @endif
                                    @if (! $type->isFree() && ! $type->paymentMethodAvailable())
                                        <div class="{{ $warnClass }} mt-2">
                                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.5 0L3.16 16.25A2 2 0 005 19z" /></svg>
                                            <span>{{ __('messages.appointments_payment_not_set') }}@if (auth()->id() === $role->user_id) <x-link href="{{ route('profile.edit') }}#section-payment-methods" target="_blank">{{ __('messages.manage_payment_methods') }}</x-link>@endif</span>
                                        </div>
                                    @endif
                                    {{-- Independent of the one above: a type can be both unpayable by
                                         plan and missing its method, and each is fixed differently. --}}
                                    @if (! $type->isFree() && ! $type->canTakePayment())
                                        <div class="{{ $warnClass }} mt-2">
                                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.5 0L3.16 16.25A2 2 0 005 19z" /></svg>
                                            <span>{{ __('messages.appointments_paid_needs_pro_row') }}</span>
                                        </div>
                                    @endif
                                </div>
                                @if (! $isViewer)
                                    <form method="POST" action="{{ route('appointments.toggle', ['subdomain' => $role->subdomain, 'hash' => $type->hashedId()]) }}">
                                        @csrf
                                        {{-- A standalone boolean, so a switch rather than a button that
                                             names the opposite state. data-auto-submit is app-wide. The
                                             id is per-type: several of these render on one page. --}}
                                        <x-toggle name="is_active" :label="__('messages.active')" :checked="$type->is_active" :id="'active-'.$type->hashedId()" data-auto-submit />
                                    </form>
                                @endif
                            </div>

                            <div class="mt-4 grid rounded-xl border border-gray-200 dark:border-gray-700 sm:grid-cols-2">
                                <div class="min-w-0 p-4">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.06em] text-gray-500 dark:text-gray-400">{{ __('messages.appointments_available') }}</p>
                                    {{-- Open and closed differ by fill and weight, not by colour alone. The
                                         strip is colour-only, so the open days are also spelled out. --}}
                                    <div class="mt-2 flex items-center gap-1" aria-hidden="true">
                                        @foreach ($days as $dayNum => $dayLabel)
                                            <span title="{{ $dayLabel }}"
                                                  class="appt-day {{ $week['open'][$dayNum] ? 'is-open' : '' }}">{{ $dayLetter($dayNum, $dayLabel) }}</span>
                                        @endforeach
                                    </div>
                                    <span class="sr-only">{{ $hasHours ? $openDayNames : __('messages.appointments_no_hours_warning') }}</span>
                                    @if ($week['start'] && $week['end'])
                                        <p class="mt-2 text-[15px] font-medium text-gray-900 dark:text-gray-100">@if ($openDaysShort){{ $openDaysShort }}, @endif<span dir="ltr">{{ $timeLabel($week['start']) }} – {{ $timeLabel($week['end']) }}</span></p>
                                    @endif
                                </div>
                                <div class="min-w-0 p-4 border-t sm:border-t-0 sm:border-s border-gray-200 dark:border-gray-700">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.06em] text-gray-500 dark:text-gray-400">{{ __('messages.bookings') }}</p>
                                    <p class="mt-2 text-[15px] font-medium text-gray-900 dark:text-gray-100">
                                        @if ($bookingCount > 0)
                                            <x-link href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'view' => 'bookings']) }}">{{ trans_choice('messages.appointments_booking_count', $bookingCount, ['count' => $bookingCount]) }}</x-link>
                                        @else
                                            {{ trans_choice('messages.appointments_booking_count', 0, ['count' => 0]) }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if (! $isViewer)
                                <div class="mt-4 flex flex-wrap items-center gap-2">
                                    <a href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'edit' => $type->hashedId()]) }}"
                                       class="{{ $secondaryBtnClass }} px-4 py-2.5 text-[15px] font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.edit') }}</a>
                                    <details class="appt-menu relative">
                                        {{-- px-3 py-3 with a 24px icon is 50px tall, the same as the
                                             px-4 py-3 text-base Edit link beside it. --}}
                                        <summary class="list-none cursor-pointer rounded-lg px-3 py-2.5 text-[15px] font-semibold text-gray-700 dark:text-gray-200 hover:text-gray-900 dark:hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]"
                                                 title="{{ __('messages.actions') }}">{{ __('messages.more_actions') }}</summary>
                                        <div class="absolute z-20 mt-2 start-0 w-52 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg">
                                            @if ($type->isBookable())
                                                <a href="{{ $typeUrl }}" target="_blank" rel="noopener" class="{{ $menuItemClass }}">
                                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                                                    {{ __('messages.preview') }}
                                                </a>
                                                <button type="button" data-appt-copy="{{ $typeUrl }}" class="{{ $menuItemClass }}">
                                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
                                                    <span>{{ __('messages.copy_link') }}</span>
                                                </button>
                                            @endif
                                            <form method="POST" action="{{ route('appointments.duplicate', ['subdomain' => $role->subdomain, 'hash' => $type->hashedId()]) }}">
                                                @csrf
                                                <button type="submit" class="{{ $menuItemClass }}">
                                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h6a2 2 0 002-2v-2" /></svg>
                                                    {{ __('messages.clone') }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('appointments.destroy', ['subdomain' => $role->subdomain, 'hash' => $type->hashedId()]) }}"
                                                  data-confirm="{{ __('messages.appointments_delete_warning') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="{{ $menuItemClass }} text-red-600 dark:text-red-400">
                                                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                    {{ __('messages.delete') }}
                                                </button>
                                            </form>
                                        </div>
                                    </details>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- Every page in this app rolls its own clipboard handler; there is no global one. --}}
                <script {!! nonce_attr() !!}>
                    document.addEventListener('click', function (e) {
                        var btn = e.target.closest('[data-appt-copy]');
                        if (!btn || !navigator.clipboard) return;
                        navigator.clipboard.writeText(btn.dataset.apptCopy).then(function () {
                            var label = btn.querySelector('span');
                            var icon = btn.querySelector('svg');
                            var originalLabel = label ? label.textContent : null;
                            if (icon) icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />';
                            if (label && !label.classList.contains('sr-only')) label.textContent = @json(__('messages.copied'));
                            setTimeout(function () {
                                if (icon) icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />';
                                if (label && originalLabel !== null) label.textContent = originalLabel;
                                // Close after the feedback has been seen, not before it.
                                var menu = btn.closest('details.appt-menu');
                                if (menu) menu.open = false;
                            }, 1500);
                        }).catch(function () {});
                    });

                    // <details> closes on neither Escape nor an outside click by itself, which for a
                    // row-action menu means a stray open panel follows you around the page.
                    function closeApptMenus(except) {
                        document.querySelectorAll('details.appt-menu[open]').forEach(function (d) {
                            if (d !== except) d.open = false;
                        });
                    }
                    document.addEventListener('click', function (e) {
                        closeApptMenus(e.target.closest('details.appt-menu'));
                    });
                    document.addEventListener('keydown', function (e) {
                        if (e.key !== 'Escape') return;
                        var open = document.querySelector('details.appt-menu[open]');
                        if (!open) return;
                        closeApptMenus();
                        var summary = open.querySelector('summary');
                        if (summary) summary.focus();
                    });
                </script>
            @endif
        @endif

        {{-- The free-plan allowance modal, opened by the gated "add type" buttons above. --}}
        @if ($atTypeLimit && ! $isViewer)
            <x-upgrade-modal name="upgrade-appointment-types" tier="pro" :subdomain="$role->subdomain"
                :learnMoreUrl="marketing_url('/features/appointments')"
                :title="__('messages.appointment_type_limit_title')"
                :bullets="[
                    __('messages.appointment_type_pro_bullet_unlimited'),
                    __('messages.appointments_date_overrides'),
                    __('messages.appointments_scheduling_rules'),
                    __('messages.appointments_share_link'),
                ]">
                {{ __('messages.appointment_type_limit_body') }}
            </x-upgrade-modal>
        @endif
</div>
