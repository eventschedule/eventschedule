@php
    // RoleController::viewAdmin(), tab "participants": the list (ParticipantDirectory::page()),
    // the Today / Tomorrow strip (soon()) and the files beside each act on it (soonItems()).
    $pt = $participantsTab;
    $ptEditor = $pt['editor'];
    $ptList = $pt['list'];
    $ptRows = $ptList['rows'];
    $ptZone = $role->timezone ?: config('app.timezone');
    $ptQuery = array_filter([
        'q' => $pt['search'] !== '' ? $pt['search'] : null,
        'sort' => $pt['sort'] !== 'next' ? $pt['sort'] : null,
        'hidden' => $pt['showHidden'] ? 1 : null,
        'page' => $ptList['page'] > 1 ? $ptList['page'] : null,
    ]);
    $ptCardUrl = function (array $row) use ($role, $ptQuery) {
        return route('participant_booking.show', [
            'subdomain' => $role->subdomain,
            'by' => $row['participant_id'] ? 'p' : 'b',
            'ref' => \App\Utils\UrlUtils::encodeId($row['participant_id'] ?: $row['booking_id']),
        ] + $ptQuery);
    };
    $ptPageUrl = fn (int $page) => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'participants'] + array_merge($ptQuery, ['page' => $page > 1 ? $page : null]));
    // Across the whole list, so the column does not come and go as the pages turn.
    $ptAnyFiles = $ptList['anyFiles'];
    $ptTime = fn (\Carbon\Carbon $at) => $at->format($role->use_24_hour_time ? 'H:i' : 'g:i A');
    $ptDate = function (?\Carbon\Carbon $at) use ($ptZone) {
        if (! $at) {
            return null;
        }
        $local = $at->copy()->setTimezone($ptZone);

        return $local->translatedFormat($local->year === now($ptZone)->year ? 'D j M' : 'j M Y');
    };
@endphp

<div class="page-head">
    <p class="page-lead">{{ __('messages.participant_booking_tab_lead') }}</p>
    @if ($ptEditor)
    <div class="page-actions">
        <x-brand-button type="button" id="participant-add-open" aria-haspopup="dialog" aria-controls="participant-add-dialog">
            {{ __('messages.participant_booking_add') }}
        </x-brand-button>
    </div>
    @endif
</div>


@if (count($pt['soon']))
{{-- Today and tomorrow, with each act's files to hand: the person running the night opens the
     tab and is one press from the rider. One line an event. --}}
<x-page-card :title="__('messages.participant_booking_soon_title')" class="mb-4">
    <ul class="participant-soon" role="list">
        @foreach ($pt['soon'] as $line)
        <li class="participant-soon-line">
            <div class="participant-soon-when">
                <span class="event-chip">{{ $line['day'] === 'today' ? __('messages.today') : __('messages.tomorrow') }}</span>
                <bdi dir="ltr">{{ $ptTime($line['at']) }}</bdi>
            </div>
            <div class="participant-soon-what">
                <div class="c-strong"><bdi v-pre>{{ $line['event']->translatedName() }}</bdi></div>
                <div class="participant-soon-acts">
                    @foreach ($line['participants'] as $act)
                    @php $actFiles = $pt['soonItems'][$act->id] ?? null; @endphp
                    <span class="participant-soon-act">
                        <a class="event-link" href="{{ route('participant_booking.show', ['subdomain' => $role->subdomain, 'by' => 'p', 'ref' => \App\Utils\UrlUtils::encodeId($act->id)]) }}"><bdi v-pre>{{ $act->name }}</bdi></a>
                        @if ($actFiles)
                        @foreach ($actFiles['items'] as $actItem)
                        @php $actPayload = \App\Http\Controllers\ParticipantBookingController::itemPayload($role, $actFiles['booking'], $actItem, $ptEditor); @endphp
                        <a class="page-pill" href="{{ $actPayload['url'] }}" @if ($actItem->isLink()) target="_blank" rel="noopener noreferrer" @endif><bdi v-pre>{{ $actItem->label }}</bdi></a>
                        @endforeach
                        @endif
                    </span>
                    @endforeach
                </div>
            </div>
        </li>
        @endforeach
    </ul>
</x-page-card>
@endif

<form method="get" action="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'participants']) }}" class="page-filters" role="search">
    @if ($pt['sort'] !== 'next')
    <input type="hidden" name="sort" value="{{ $pt['sort'] }}">
    @endif
    @if ($pt['showHidden'])
    <input type="hidden" name="hidden" value="1">
    @endif
    <div class="page-filter is-grow">
        <label for="participants-q" class="sr-only">{{ __('messages.search') }}</label>
        <x-text-input id="participants-q" name="q" type="search" :value="$pt['search']" placeholder="{{ $ptEditor ? __('messages.participant_booking_search_placeholder') : __('messages.search') }}" />
    </div>
    <div class="page-filter is-end">
        <x-secondary-button type="submit">{{ __('messages.search') }}</x-secondary-button>
    </div>
    @if ($ptList['hidden'] > 0)
    <div class="page-filter is-end">
        <a class="event-link" href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'participants'] + array_filter(['q' => $pt['search'] ?: null, 'sort' => $pt['sort'] !== 'next' ? $pt['sort'] : null, 'hidden' => $pt['showHidden'] ? null : 1])) }}">
            {{ $pt['showHidden'] ? __('messages.participant_booking_hide_hidden') : __('messages.participant_booking_show_hidden', ['count' => number_format($ptList['hidden'])]) }}
        </a>
    </div>
    @endif
</form>

@if ($ptList['total'] === 0)
<div class="ap-card rounded-xl">
    @if ($pt['search'] !== '')
    <x-page-empty compact :title="__('messages.participant_booking_no_match')">
        <a class="event-link" href="{{ route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'participants']) }}">{{ __('messages.clear_filters') }}</a>
    </x-page-empty>
    @else
    <x-page-empty :title="__('messages.participant_booking_empty_title')" :text="__('messages.participant_booking_empty_text')" />
    @endif
</div>
@else
<div class="ap-card rounded-xl overflow-hidden">
    <table role="table" class="page-table" id="participants-table">
        <thead role="rowgroup">
            <tr role="row">
                {{-- Buttons carrying data-sort, as <x-page-sort> draws them, so the phone's
                     "Sort by" bar (partials/admin-page-script) can press them too; the
                     script below goes to the address each one names. --}}
                <x-page-sort column="name" :sort-by="$pt['sort']" role="columnheader">{{ __('messages.name') }}</x-page-sort>
                <x-page-sort :column="$pt['sort'] === 'name' ? 'next' : $pt['sort']" :sort-by="$pt['sort'] === 'name' ? '' : $pt['sort']" :sort-dir="$pt['sort'] === 'last' ? 'desc' : 'asc'" role="columnheader">{{ __('messages.date') }}</x-page-sort>
                @if ($ptAnyFiles)
                <th scope="col" role="columnheader" class="c-num">{{ __('messages.participant_booking_col_files') }}</th>
                @endif
                <th scope="col" role="columnheader" class="c-num">{{ __('messages.events') }}</th>
            </tr>
        </thead>
        <tbody role="rowgroup">
            @foreach ($ptRows as $row)
            @php
                // One date a row: the next one here, or the last when there is none to come (or
                // when the list is sorted by the last).
                $whenNext = $row['next'] ? __('messages.participant_booking_next', ['date' => $ptDate($row['next'])]) : null;
                $whenLast = $row['last'] ? __('messages.participant_booking_last', ['date' => $ptDate($row['last'])]) : null;
                $when = ($pt['sort'] === 'last' ? ($whenLast ?? $whenNext) : ($whenNext ?? $whenLast)) ?? __('messages.participant_booking_not_on_event');
                $initial = mb_strtoupper(mb_substr(trim($row['name']), 0, 1));
            @endphp
            <tr role="row">
                <td role="cell" class="c-main">
                    <div class="page-person">
                        @if ($row['picture'])
                        <img src="{{ $row['picture'] }}" alt="" class="event-avatar" loading="lazy">
                        @else
                        <span class="event-avatar" aria-hidden="true">{{ $initial }}</span>
                        @endif
                        <div class="page-person-text">
                            <div class="event-list-name">
                                <a class="event-link" href="{{ $ptCardUrl($row) }}"><bdi v-pre>{{ $row['name'] }}</bdi></a>
                                @if ($row['hidden'])
                                <span class="event-chip">{{ __('messages.participant_booking_hidden_chip') }}</span>
                                @endif
                                @if ($row['taken_down'])
                                <span class="event-chip">{{ __('messages.participant_booking_taken_down_chip') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </td>
                <td role="cell" class="c-quiet">{{ $when }}</td>
                @if ($ptAnyFiles)
                <td role="cell" class="c-num" data-label="{{ __('messages.participant_booking_col_files') }}">{{ $row['files'] ? number_format($row['files']) : '' }}</td>
                @endif
                <td role="cell" class="c-num" data-label="{{ __('messages.events') }}">{{ number_format($row['events']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if ($ptList['pages'] > 1)
<nav class="page-pager participant-pager" aria-label="{{ __('messages.participant_booking_pages') }}">
    @if ($ptList['page'] > 1)
    <a class="event-link" href="{{ $ptPageUrl($ptList['page'] - 1) }}" rel="prev">{{ __('messages.previous') }}</a>
    @endif
    <span>{{ __('messages.participant_booking_page_of', ['page' => number_format($ptList['page']), 'pages' => number_format($ptList['pages'])]) }}</span>
    @if ($ptList['page'] < $ptList['pages'])
    <a class="event-link" href="{{ $ptPageUrl($ptList['page'] + 1) }}" rel="next">{{ __('messages.next') }}</a>
    @endif
</nav>
@endif
@endif

@if ($ptEditor)
{{-- Add participant: one of the people this person may already put on an event, or a name. A
     name makes booking details and no public page, so somebody still being asked is not
     published. Plain DOM script: nothing here is a Vue mount. --}}
<dialog id="participant-add-dialog" class="participant-dialog ap-card rounded-xl" aria-labelledby="participant-add-title">
    <form method="POST" action="{{ route('participant_booking.add', ['subdomain' => $role->subdomain]) }}" class="page-form-fields">
        @csrf
        <h2 id="participant-add-title" class="text-lg font-semibold">{{ __('messages.participant_booking_add') }}</h2>
        @php
            $ptPickable = auth()->user()->roles()->where('roles.type', 'talent')->where('roles.is_deleted', false)
                ->where('roles.id', '!=', $role->id)->orderBy('roles.name')->get(['roles.id', 'roles.name']);
        @endphp
        @if ($ptPickable->isNotEmpty())
        <div>
            <x-input-label for="participant-add-pick" :value="__('messages.participant_booking_add_pick')" />
            @if ($ptPickable->count() > 15)
            <label for="participant-add-filter" class="sr-only">{{ __('messages.search') }}</label>
            <x-text-input id="participant-add-filter" type="search" class="mt-1 block w-full" :placeholder="__('messages.search')" autocomplete="off" />
            @endif
            <select id="participant-add-pick" name="participant" class="mt-1 block w-full">
                <option value="">{{ __('messages.participant_booking_add_pick_none') }}</option>
                @foreach ($ptPickable as $pickable)
                <option value="{{ \App\Utils\UrlUtils::encodeId($pickable->id) }}" v-pre>{{ $pickable->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        <div>
            <x-input-label for="participant-add-name" :value="__('messages.participant_booking_add_name')" />
            <x-text-input id="participant-add-name" name="name" type="text" class="mt-1 block w-full" maxlength="255" autocomplete="off" />
            <p class="participant-sub mt-1">{{ __('messages.participant_booking_add_name_help') }}</p>
        </div>
        <div class="page-form-actions">
            <x-secondary-button type="button" id="participant-add-cancel">{{ __('messages.cancel') }}</x-secondary-button>
            <x-brand-button type="submit">{{ __('messages.participant_booking_add_submit') }}</x-brand-button>
        </div>
    </form>
</dialog>

<script {!! nonce_attr() !!}>
document.addEventListener('DOMContentLoaded', function () {
    var dialog = document.getElementById('participant-add-dialog');
    var open = document.getElementById('participant-add-open');
    var cancel = document.getElementById('participant-add-cancel');
    if (! dialog || ! open || typeof dialog.showModal !== 'function') {
        return;
    }
    open.addEventListener('click', function () {
        dialog.showModal();
        var first = dialog.querySelector('#participant-add-filter, select, input[name="name"]');
        if (first) {
            first.focus();
        }
    });
    cancel.addEventListener('click', function () {
        dialog.close();
        open.focus();
    });
    // A participant picked makes the name box unnecessary; with none picked, a name is needed.
    var pick = document.getElementById('participant-add-pick');
    var name = document.getElementById('participant-add-name');
    var syncName = function () {
        var picked = pick && pick.value !== '';
        name.disabled = picked;
        name.required = ! picked;
    };
    if (name) {
        syncName();
        if (pick) {
            pick.addEventListener('change', syncName);
            // A page brought back from the browser's cache keeps the choice, not the state.
            window.addEventListener('pageshow', syncName);
        }
    }
    // A long list gets a filter above it, over the same options.
    var filter = document.getElementById('participant-add-filter');
    if (filter && pick) {
        // Options are taken out and put back, not hidden: iOS Safari shows a hidden option.
        var options = Array.prototype.slice.call(pick.options).slice(1);
        filter.addEventListener('input', function () {
            var query = filter.value.trim().toLocaleLowerCase();
            var chosen = pick.value;
            options.forEach(function (option) {
                var shown = query === '' || option.textContent.toLocaleLowerCase().indexOf(query) !== -1 || option.value === chosen;
                if (shown && ! option.parentNode) {
                    pick.appendChild(option);
                } else if (! shown && option.parentNode) {
                    option.remove();
                }
            });
            // Back in their first order.
            options.forEach(function (option) {
                if (option.parentNode) {
                    pick.appendChild(option);
                }
            });
        });
    }
});
</script>
@endif

<script {!! nonce_attr() !!}>
// The list's sort buttons (and the phone bar that presses them) go to the address of that order.
document.addEventListener('click', function (e) {
    var button = e.target.closest('#participants-table button.page-sort[data-sort]');
    if (! button) {
        return;
    }
    var url = new URL(window.location.href);
    var current = url.searchParams.get('sort') || 'next';
    var sort = button.getAttribute('data-sort');
    // The date column turns between the next date and the last one.
    if (sort !== 'name') {
        sort = current === 'next' ? 'last' : 'next';
    }
    if (sort === 'next') {
        url.searchParams.delete('sort');
    } else {
        url.searchParams.set('sort', sort);
    }
    url.searchParams.delete('page');
    window.location.href = url.toString();
});
</script>

<style {!! nonce_attr() !!}>
    .participant-sub { font-size: 0.8125rem; color: rgb(var(--ap-ink-3)); }
    .participant-soon { display: flex; flex-direction: column; gap: 0.75rem; }
    .participant-soon-line { display: flex; gap: 1rem; align-items: flex-start; }
    .participant-soon-when { display: flex; flex-direction: column; gap: 0.25rem; min-width: 6rem; color: rgb(var(--ap-ink-2)); }
    .participant-soon-what { min-width: 0; flex: 1; }
    .participant-soon-acts { display: flex; flex-wrap: wrap; gap: 0.5rem 1rem; margin-top: 0.25rem; }
    .participant-soon-act { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 0.375rem; }
    .participant-pager { display: flex; gap: 1rem; align-items: center; justify-content: center; margin-top: 1rem; color: rgb(var(--ap-ink-2)); }
    .participant-dialog { width: min(32rem, calc(100vw - 2rem)); padding: 1.5rem; border: 0; color: rgb(var(--ap-ink)); background: rgb(var(--ap-surface)); }
    .participant-dialog::backdrop { background: rgba(0, 0, 0, 0.45); }
    @media (max-width: 640px) {
        .participant-soon-line { flex-direction: column; gap: 0.25rem; }
        .participant-soon-when { flex-direction: row; min-width: 0; }
    }
</style>
