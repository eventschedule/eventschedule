@php($theme = \App\Services\Mail\EmailTheme::account())
<x-email.layout :theme="$theme" :title="$heading" :preheader="$intro">
<x-email.heading :tone="$updated ? 'success' : 'warning'">{{ $heading }}</x-email.heading>

<x-email.text>{{ $intro }}</x-email.text>

@if ($updated && $unfinished)
<x-email.callout tone="warning">{{ __('messages.app_update_auto_mail_unfinished') }}</x-email.callout>
@elseif (! $updated)
<x-email.callout tone="warning" :title="__('messages.app_update_auto_mail_reason')">{{ $why }}</x-email.callout>
@if ($retry !== '')
<x-email.text>{{ $retry }}</x-email.text>
@endif
@endif

<x-email.button :href="$updateUrl">{{ __('messages.app_update') }}</x-email.button>

<x-slot:footer>
<x-email.footer :links="[[__('messages.app_update_auto_mail_stop'), $updateUrl]]">{{ __('messages.app_update_auto_mail_why', ['host' => $host]) }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
