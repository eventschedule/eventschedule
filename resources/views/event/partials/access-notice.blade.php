{{-- A schedule this event was put on before anybody ran it, and that somebody runs now: they have
     the event on their page and nothing else until the event's own people say so here
     (App\Services\Events\LinkRights). Its own form, ahead of the event's: never one inside it. --}}
@foreach ($withheldSchedules as $withheld)
<x-page-notice tone="warn" class="mb-4 js-event-access-notice">
    <span v-pre>{{ __('messages.event_access_notice', ['name' => $withheld->getDisplayName(false)]) }}</span>
    <x-slot name="action">
        <form method="POST" action="{{ route('event.give_access', ['subdomain' => $subdomain, 'hash' => \App\Utils\UrlUtils::encodeId($event->id), 'schedule_hash' => \App\Utils\UrlUtils::encodeId($withheld->id)]) }}">
            @csrf
            <x-secondary-button type="submit">{{ __('messages.event_access_give') }}</x-secondary-button>
        </form>
    </x-slot>
</x-page-notice>
@endforeach
