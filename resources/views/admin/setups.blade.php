<x-app-admin-layout>
    @include('admin.partials._navigation', ['active' => 'setups'])

    {{-- "Describe it" (App\View\Admin\SetupRequestsPage): what people asked us to set up. Their own words
         are behind a press and always plain text: a stranger wrote every one of them. --}}
    @php
        $zone = auth()->user()->timezone ?: config('app.timezone');
        $day = fn ($moment) => $moment?->copy()->setTimezone($zone)->translatedFormat('M j, Y');
        $tones = ['ready' => 'is-on', 'live' => 'is-on', 'held' => 'is-warn', 'failed' => 'is-bad', 'planned' => 'is-info', 'built' => 'is-on'];
        $status = fn (string $key) => '<span class="event-status '.($tones[$key] ?? '').'">'.e(__('messages.describe_status_'.$key)).'</span>';
        $state = fn (string $key) => '<span class="event-status '.($tones[$key] ?? '').'">'.e(__('messages.describe_topic_state_'.$key)).'</span>';
    @endphp

    <div class="page-head">
        <p class="page-lead">@lang('messages.describe_admin_lead')</p>
        @if (\App\Services\Setups\DescribeIt::available())
        <div class="page-actions"><a class="page-tool" href="{{ route('admin.settings') }}#describe-it">@lang('messages.settings')</a></div>
        @endif
    </div>

    <div class="page-shell page-stack">
        @if (! $topic)
        <div class="page-subhead"><h2>@lang('messages.last_7_days')</h2></div>
        <div class="ap-card rounded-xl page-stats is-auto">
            @foreach ($week as $key => $count)
            <div class="page-stat">
                <div class="page-stat-value">{{ number_format($count) }}</div>
                <div class="page-stat-label">@lang('messages.describe_admin_'.$key)</div>
            </div>
            @endforeach
        </div>

        @endif

        {{-- ===================== Waiting ===================== --}}
        @if ($held->isNotEmpty() && ! $topic)
        <div class="page-subhead" id="waiting">
            <h2>@lang('messages.describe_status_held')</h2>
            <p>@lang('messages.describe_admin_held_lead', ['days' => \App\Actions\Setups\EndSetup::HELD_DAYS])</p>
        </div>
        <div class="ap-card rounded-xl overflow-hidden">
            <div class="page-scroll">
                <table class="page-table">
                    <thead>
                        <tr>
                            <th scope="col">@lang('messages.describe_admin_col_request')</th>
                            <th scope="col">@lang('messages.describe_admin_why')</th>
                            <th scope="col">@lang('messages.date')</th>
                            <th scope="col"><span class="sr-only">@lang('messages.actions')</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($held as $row)
                        @php $hash = \App\Utils\UrlUtils::encodeId($row->id); @endphp
                        <tr>
                            <td class="c-main c-wrap">@include('admin.partials._setup-words', ['row' => $row, 'pictures' => true])</td>
                            <td data-label="{{ __('messages.describe_admin_why') }}">@lang('messages.describe_admin_undecided')@if ($why = implode(' / ', array_filter([$row->screen['step'] ?? null, $row->screen['rule'] ?? null])))<span class="c-sub" dir="ltr">{{ $why }}</span>@endif</td>
                            <td class="c-date" data-label="{{ __('messages.date') }}">{{ $day($row->created_at) }}</td>
                            <td class="c-actions">
                                @foreach (['refuse', 'release'] as $action)
                                <form method="POST" action="{{ route('admin.setups.decide', ['hash' => $hash]) }}">
                                    @csrf
                                    <input type="hidden" name="action" value="{{ $action }}">
                                    <button type="submit" class="event-link">@lang('messages.describe_admin_'.$action)</button>
                                </form>
                                @endforeach
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        {{-- ===================== What the app does not do ===================== --}}
        @if (! $topic)
        <div class="page-subhead" id="asked">
            <h2>@lang('messages.describe_admin_asked')</h2>
            <p>@lang('messages.describe_admin_asked_lead')</p>
        </div>
        <div class="ap-card rounded-xl overflow-hidden">
            @if ($topics)
            <div class="page-scroll">
                <table class="page-table">
                    <thead>
                        <tr>
                            <th scope="col">@lang('messages.topic')</th>
                            <th scope="col" class="c-num">@lang('messages.last_7_days')</th>
                            <th scope="col" class="c-num">@lang('messages.last_30_days')</th>
                            <th scope="col" class="c-num">@lang('messages.all_time')</th>
                            <th scope="col" class="c-num">@lang('messages.describe_admin_mail')</th>
                            <th scope="col">@lang('messages.status')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($topics as $row)
                        <tr>
                            <td class="c-main c-wrap"><a class="c-strong" href="{{ route('admin.setups', ['topic' => $row['topic']]) }}">@lang('messages.describe_topic_'.$row['topic'])</a></td>
                            <td class="c-num" data-label="{{ __('messages.last_7_days') }}">{{ number_format($row['week']) }}</td>
                            <td class="c-num" data-label="{{ __('messages.last_30_days') }}">{{ number_format($row['month']) }}</td>
                            <td class="c-num" data-label="{{ __('messages.all_time') }}">{{ number_format($row['all']) }}</td>
                            <td class="c-num" data-label="{{ __('messages.describe_admin_mail') }}">{{ number_format($row['mail']) }}</td>
                            <td data-label="{{ __('messages.status') }}">{!! $state($row['state']) !!}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <x-page-empty compact :title="__('messages.describe_admin_asked_none')" />
            @endif
        </div>
        @else
        @php $chosen = old('state', $decided['state']); @endphp
        <p><a class="event-link" href="{{ route('admin.setups') }}#asked">@lang('messages.describe_admin_asked')</a></p>
        <x-page-card id="topic" :title="__('messages.describe_topic_'.$topic)">
            <form method="POST" action="{{ route('admin.setups.topic', ['topic' => $topic]) }}" class="page-form">
                @csrf
                <div class="page-form-fields">
                    <div>
                        <x-input-label for="topic_state" :value="__('messages.status')" />
                        <select id="topic_state" name="state" class="mt-1 block w-full sm:max-w-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                            @foreach (\App\Services\Setups\SetupTopics::STATES as $option)
                            <option value="{{ $option }}" @selected($chosen === $option)>@lang('messages.describe_topic_state_'.$option)</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="topic_link" :value="__('messages.describe_admin_link')" optional />
                        <x-text-input id="topic_link" name="link" type="url" dir="ltr" class="mt-1 block w-full" :value="old('link', $decided['link'])" placeholder="https://" />
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">@lang('messages.describe_admin_link_help')</p>
                    </div>
                </div>
                <div class="page-form-actions">
                    <x-brand-button type="submit">@lang('messages.save')</x-brand-button>
                </div>
            </form>
            @if ($decided['state'] === 'built' && $waiting > 0)
            <form method="POST" action="{{ route('admin.setups.tell', ['topic' => $topic]) }}" class="mt-4">
                @csrf
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">@lang('messages.describe_admin_tell_help')</p>
                <button type="submit" class="page-tool mt-2">{{ trans_choice('messages.describe_admin_tell', $waiting, ['count' => $waiting]) }}</button>
            </form>
            @endif
        </x-page-card>
        @endif

        {{-- ===================== The requests ===================== --}}
        <div class="page-subhead" id="requests">
            <h2>@lang('messages.requests')</h2>
        </div>
        <div class="ap-card rounded-xl overflow-hidden">
            @if ($requests->total() > 0)
            <div class="page-scroll">
                <table class="page-table">
                    <thead>
                        <tr>
                            <th scope="col">@lang('messages.describe_admin_col_request')</th>
                            <th scope="col">@lang('messages.schedule')</th>
                            <th scope="col">@lang('messages.status')</th>
                            <th scope="col">@lang('messages.date')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requests as $row)
                        <tr>
                            <td class="c-main c-wrap">@include('admin.partials._setup-words', ['row' => $row, 'pictures' => false])</td>
                            <td class="c-wrap" data-label="{{ __('messages.schedule') }}">@if ($row->role && ! $row->role->is_deleted)<a class="event-link" href="{{ route('role.view_guest', ['subdomain' => $row->role->subdomain]) }}"><bdi>{{ $row->role->name }}</bdi></a>@endif</td>
                            <td data-label="{{ __('messages.status') }}">{!! $status($row->status) !!}</td>
                            <td class="c-date" data-label="{{ __('messages.date') }}">{{ $day($row->created_at) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <x-page-empty compact :title="__('messages.describe_admin_none')" />
            @endif
        </div>
        {{ $requests->fragment('requests')->links() }}
    </div>
</x-app-admin-layout>
