{{--
    Reviewing sign-ups before anybody is mailed (issue #144), on the Followers tab.

    The switch (AudienceSetting): with it on, a sign-up from the schedule page, the Follow dialog
    or the embedded form is held and nothing is mailed, so a flood of made-up addresses costs the
    schedule's mail server nothing. The list: the held sign-ups, each approved (its confirmation
    email goes out, the double opt-in is unchanged) or deleted, and all of them deleted at once.

    Expects $role, $reviewSignups, $heldSubscribers (a paginator, or null off this tab) and
    $canManageSubscribers. Owner-facing only, like the rest of the tab: these addresses never reach
    a guest surface.
--}}
@php
    $heldTotal = $heldSubscribers ? $heldSubscribers->total() : 0;
@endphp

@if ($canManageSubscribers)
<x-page-card id="subscriber-review" :title="__('messages.subscriber_review_title')">
    <form method="POST" action="{{ route('role.subscribers.review_settings', ['subdomain' => $role->subdomain]) }}">
        @csrf
        <x-toggle name="review_signups" id="review_signups" :checked="$reviewSignups"
            :label="__('messages.subscriber_review_label')"
            :help="e(__('messages.subscriber_review_help'))"
            data-auto-submit />
        <noscript>
            <div class="mt-3"><x-secondary-button type="submit">{{ __('messages.save') }}</x-secondary-button></div>
        </noscript>
    </form>
</x-page-card>
@endif

@if ($heldTotal)
<div class="page-subhead">
    <h2>{{ __('messages.subscriber_review_waiting') }} ({{ number_format($heldTotal) }})</h2>
</div>
<p class="event-hint">{{ __('messages.subscriber_review_waiting_help') }}</p>

<div class="ap-card rounded-xl overflow-hidden" data-held-subscribers>
    <table role="table" class="page-table">
        <colgroup><col><col class="col-date"><col class="col-act"></colgroup>
        <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">{{ __('messages.name') }}</th>
                <th scope="col" role="columnheader">{{ __('messages.date') }}</th>
                <th scope="col" role="columnheader"><span class="sr-only">{{ __('messages.actions') }}</span></th>
            </tr>
        </thead>
        <tbody role="rowgroup">
            @foreach ($heldSubscribers as $held)
            @php $heldHash = \App\Utils\UrlUtils::encodeId($held->id); @endphp
            <tr role="row">
                <td role="cell" class="c-main">
                    <div class="page-person">
                        <span class="event-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) ($held->name ?: $held->email)), 0, 1)) }}</span>
                        <div class="page-person-text">
                            <div class="event-list-name">
                                @if ($held->name)
                                    <x-user-text>{{ $held->name }}</x-user-text>
                                @else
                                    <span dir="ltr" v-pre>{{ $held->email }}</span>
                                @endif
                                @if ($held->source === 'embed')
                                <span class="event-chip">{{ __('messages.subscriber_source_website') }}</span>
                                @endif
                            </div>
                            @if ($held->name)
                            <div class="event-list-sub" dir="ltr" v-pre>{{ $held->email }}</div>
                            @endif
                        </div>
                    </div>
                </td>
                <td role="cell" class="c-date">{{ $held->created_at->translatedFormat('M j, Y') }}</td>
                <td role="cell" class="c-actions">@if ($canManageSubscribers)
                    <div class="flex items-center justify-end gap-4">
                        <form method="POST" action="{{ route('role.subscribers.approve', ['subdomain' => $role->subdomain, 'hash' => $heldHash]) }}">
                            @csrf
                            <button type="submit" class="event-link">{{ __('messages.approve') }}</button>
                        </form>
                        <form method="POST" action="{{ route('role.subscribers.remove', ['subdomain' => $role->subdomain, 'hash' => $heldHash]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" data-confirm="{{ __('messages.are_you_sure') }}" class="event-link is-danger">{{ __('messages.delete') }}</button>
                        </form>
                    </div>
                @endif</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if ($heldSubscribers->hasPages())
<div class="mt-4">
    {{ $heldSubscribers->links() }}
</div>
@endif

@if ($canManageSubscribers)
<form method="POST" action="{{ route('role.subscribers.delete_held', ['subdomain' => $role->subdomain]) }}" class="mt-3">
    @csrf
    @method('DELETE')
    <button type="submit" data-confirm="{{ __('messages.held_subscribers_delete_confirm') }}" class="page-tool is-danger">
        {{ trans_choice('messages.held_subscribers_delete_all', $heldTotal, ['count' => number_format($heldTotal)]) }}
    </button>
</form>
@endif
@endif
