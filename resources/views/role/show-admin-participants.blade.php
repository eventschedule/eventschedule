@php
    // App\View\ScheduleAdmin\ParticipantsTab: the list (ParticipantDirectory::page()),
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
    $ptTime = fn (\Carbon\Carbon $at) => $at->format(get_use_24_hour_time($role) ? 'H:i' : 'g:i A');
    $ptDate = function (?\Carbon\Carbon $at) use ($ptZone) {
        if (! $at) {
            return null;
        }
        $local = $at->copy()->setTimezone($ptZone);

        return $local->translatedFormat($local->year === now($ptZone)->year ? 'D j M' : 'j M Y');
    };
    // Remove from past events: owners and admins tick the rows that have a participant (a booking
    // made by name is on no event, so it has nothing to take off).
    $ptTicks = $ptEditor && $ptList['selectable'] > 0;
    $ptPageSelectable = count(array_filter($ptRows, fn ($row) => (bool) $row['participant_id']));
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
@if ($ptTicks)
{{-- Shown once a row is ticked. With every row of this page ticked and more on other pages, the
     first line offers them all ("Select all"); taken up, the server works from the search (and
     the hidden ones when they are shown), minus the rows unticked since. --}}
<div class="participant-bulk" id="participant-bulk" hidden data-q="{{ $pt['search'] }}" data-hidden="{{ $pt['showHidden'] ? '1' : '' }}">
    <p class="participant-bulk-line" id="participant-bulk-page" hidden>
        <span>{{ trans_choice('messages.participant_past_page_selected', $ptPageSelectable, ['count' => number_format($ptPageSelectable)]) }}</span>
        @if ($ptList['selectable'] > $ptPageSelectable)
        <button type="button" class="event-link" id="participant-bulk-all">{{ trans_choice('messages.participant_past_select_all', $ptList['selectable'], ['count' => number_format($ptList['selectable'])]) }}</button>
        @endif
    </p>
    <p class="participant-bulk-line" id="participant-bulk-every" hidden>
        <span>{{ trans_choice('messages.participant_past_all_selected', $ptList['selectable'], ['count' => number_format($ptList['selectable'])]) }}</span>
        <button type="button" class="event-link" id="participant-bulk-clear">{{ __('messages.participant_past_clear_selection') }}</button>
    </p>
    <div class="participant-bulk-actions">
        <x-secondary-button type="button" id="participant-past-open" aria-haspopup="dialog" aria-controls="participant-past-dialog">
            {{ __('messages.participant_past_remove') }}
        </x-secondary-button>
    </div>
</div>
@endif
<div class="ap-card rounded-xl overflow-hidden">
    <table role="table" class="page-table{{ $ptTicks ? ' participant-ticks' : '' }}" id="participants-table">
        <thead role="rowgroup">
            <tr role="row">
                @if ($ptTicks)
                <th scope="col" role="columnheader" class="c-check">
                    <input type="checkbox" id="participant-select-all" aria-label="{{ __('messages.select_all') }}"
                        class="h-4 w-4 rounded border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                </th>
                @endif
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
                @if ($ptTicks)
                {{-- No space inside an empty cell: a phone's row drops a cell only when it is truly empty. --}}
                <td role="cell" class="c-check">@if ($row['participant_id'])<input type="checkbox" class="participant-tick h-4 w-4 rounded border-gray-300 dark:border-gray-700 dark:bg-gray-900 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]" value="{{ \App\Utils\UrlUtils::encodeId($row['participant_id']) }}" aria-label="{{ $row['name'] }}">@endif</td>
                @endif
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

@if ($ptTicks)
{{-- The confirm for Remove from past events: its counts come from the server, for exactly what
     the ticks name (participant_booking.remove_past_count), before anything is removed. --}}
<dialog id="participant-past-dialog" class="participant-dialog ap-card rounded-xl" aria-labelledby="participant-past-title"
    data-count-url="{{ route('participant_booking.remove_past_count', ['subdomain' => $role->subdomain]) }}">
    <form method="POST" id="participant-past-form" action="{{ route('participant_booking.remove_past', ['subdomain' => $role->subdomain] + $ptQuery) }}" class="page-form-fields">
        @csrf
        <h2 id="participant-past-title" class="text-lg font-semibold">{{ __('messages.participant_past_confirm_title') }}</h2>
        <p class="participant-sub" id="participant-past-loading">{{ __('messages.loading') }}</p>
        <p class="participant-sub" id="participant-past-failed" hidden>{{ __('messages.an_error_occurred') }}</p>
        <dl class="page-kv" id="participant-past-counts" hidden>
            <div>
                <dt>{{ __('messages.participant_past_count_performers') }}</dt>
                <dd id="participant-past-performers"></dd>
            </div>
            <div>
                <dt>{{ __('messages.participant_past_count_events') }}</dt>
                <dd id="participant-past-events"></dd>
            </div>
        </dl>
        <p id="participant-past-text" hidden>{{ __('messages.participant_past_confirm_text') }}</p>
        <p id="participant-past-none" hidden>{{ __('messages.participant_past_none') }}</p>
        <div id="participant-past-fields"></div>
        <div class="page-form-actions">
            <x-secondary-button type="button" id="participant-past-cancel">{{ __('messages.cancel') }}</x-secondary-button>
            <x-danger-button type="submit" id="participant-past-submit" disabled>{{ __('messages.remove') }}</x-danger-button>
        </div>
    </form>
</dialog>

<script {!! nonce_attr() !!}>
document.addEventListener('DOMContentLoaded', function () {
    var table = document.getElementById('participants-table');
    var bulk = document.getElementById('participant-bulk');
    var all = document.getElementById('participant-select-all');
    var dialog = document.getElementById('participant-past-dialog');
    if (! table || ! bulk || ! all || ! dialog || typeof dialog.showModal !== 'function') {
        return;
    }
    var boxes = Array.prototype.slice.call(table.querySelectorAll('input.participant-tick'));
    var pageLine = document.getElementById('participant-bulk-page');
    var everyLine = document.getElementById('participant-bulk-every');
    var selectEvery = document.getElementById('participant-bulk-all');
    // "Select all" on every page taken up: the server works from the search then.
    var every = false;

    var sync = function () {
        var ticked = boxes.filter(function (box) { return box.checked; }).length;
        if (ticked === 0) {
            every = false;
        }
        all.checked = ticked > 0 && ticked === boxes.length;
        all.indeterminate = ticked > 0 && ticked < boxes.length;
        bulk.hidden = ticked === 0;
        pageLine.hidden = every || ! selectEvery || ticked !== boxes.length;
        everyLine.hidden = ! every;
    };

    table.addEventListener('change', function (e) {
        if (e.target === all) {
            boxes.forEach(function (box) { box.checked = all.checked; });
        } else if (! e.target.classList.contains('participant-tick')) {
            return;
        }
        sync();
    });
    if (selectEvery) {
        selectEvery.addEventListener('click', function () {
            every = true;
            sync();
        });
    }
    document.getElementById('participant-bulk-clear').addEventListener('click', function () {
        boxes.forEach(function (box) { box.checked = false; });
        sync();
        all.focus();
    });
    // A page brought back from the browser's cache keeps the ticks, not what they showed.
    window.addEventListener('pageshow', sync);

    // What the ticks name, as the form's fields: the rows ticked, or the search and the rows
    // unticked since "Select all" was taken up.
    var fields = function () {
        var out = [];
        if (every) {
            out.push(['scope', 'all']);
            out.push(['q', bulk.dataset.q || '']);
            if (bulk.dataset.hidden) {
                out.push(['hidden', '1']);
            }
            boxes.forEach(function (box) {
                if (! box.checked) {
                    out.push(['except[]', box.value]);
                }
            });
        } else {
            out.push(['scope', 'page']);
            boxes.forEach(function (box) {
                if (box.checked) {
                    out.push(['participants[]', box.value]);
                }
            });
        }
        return out;
    };

    var open = document.getElementById('participant-past-open');
    var form = document.getElementById('participant-past-form');
    var holder = document.getElementById('participant-past-fields');
    var submit = document.getElementById('participant-past-submit');
    var show = function (id, shown) { document.getElementById(id).hidden = ! shown; };

    open.addEventListener('click', function () {
        holder.textContent = '';
        var body = new FormData();
        body.append('_token', form.querySelector('input[name="_token"]').value);
        fields().forEach(function (pair) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = pair[0];
            input.value = pair[1];
            holder.appendChild(input);
            body.append(pair[0], pair[1]);
        });
        ['participant-past-counts', 'participant-past-text', 'participant-past-none', 'participant-past-failed'].forEach(function (id) { show(id, false); });
        show('participant-past-loading', true);
        submit.disabled = true;
        dialog.showModal();

        fetch(dialog.dataset.countUrl, { method: 'POST', body: body, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                if (! response.ok) {
                    throw new Error(String(response.status));
                }
                return response.json();
            })
            .then(function (counts) {
                show('participant-past-loading', false);
                document.getElementById('participant-past-performers').textContent = Number(counts.participants).toLocaleString();
                document.getElementById('participant-past-events').textContent = Number(counts.events).toLocaleString();
                show('participant-past-counts', true);
                show(counts.events > 0 ? 'participant-past-text' : 'participant-past-none', true);
                submit.disabled = ! (counts.events > 0);
            })
            .catch(function () {
                show('participant-past-loading', false);
                show('participant-past-failed', true);
            });
    });
    document.getElementById('participant-past-cancel').addEventListener('click', function () {
        dialog.close();
        open.focus();
    });
    form.addEventListener('submit', function () {
        submit.disabled = true;
    });
    sync();
});
</script>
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
    .participant-ticks .c-check { width: 1%; padding-inline-end: 0; }
    .participant-ticks .c-check input { display: block; }
    .participant-bulk { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem 1rem; margin-bottom: 1rem; }
    .participant-bulk[hidden], .participant-bulk-line[hidden] { display: none; }
    .participant-bulk-line { display: flex; flex-wrap: wrap; align-items: center; gap: 0.25rem 0.75rem; color: rgb(var(--ap-ink-2)); }
    .participant-bulk-actions { margin-inline-start: auto; }
    @media (max-width: 640px) {
        .participant-ticks .c-check { flex: none; width: auto; }
        .participant-ticks .c-main { flex: 1 1 0; }
        .participant-soon-line { flex-direction: column; gap: 0.25rem; }
        .participant-soon-when { flex-direction: row; min-width: 0; }
    }
</style>
