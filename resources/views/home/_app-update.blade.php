{{-- A release waiting for this selfhost install, for whoever may install it
     (App\View\Dashboard\DashboardPage::appUpdate()): where an admin lands, which is not /admin.
     Informational, not a problem: the update is one click away on the page it links. Versions are
     left-to-right tokens in any language. --}}
@php($ltrVersion = fn (string $version) => '<bdi dir="ltr">'.e($version).'</bdi>')
<x-page-notice tone="info">
    <p class="font-semibold">{!! __('messages.app_update_is_available', ['version' => $ltrVersion($appUpdate['version'])]) !!}</p>
    <p>
        {!! __('messages.app_update_card_body', ['installed' => $ltrVersion($appUpdate['installed'])]) !!}
        <x-link :href="$appUpdate['notes']" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($appUpdate['version'])]) !!}</x-link>
    </p>
    <x-slot name="action"><x-link :href="$appUpdate['url']">{{ __('messages.app_update_card_action') }}</x-link></x-slot>
</x-page-notice>
