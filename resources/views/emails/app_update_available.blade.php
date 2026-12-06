@php
    $theme = \App\Services\Mail\EmailTheme::account();
    $subject = __('messages.app_update_mail_subject', ['version' => $version]);
    $intro = __('messages.app_update_mail_intro', ['host' => $host, 'installed' => $installed]);
@endphp
<x-email.layout :theme="$theme" :title="$subject" :preheader="$intro">
<x-email.heading>{{ $subject }}</x-email.heading>

<x-email.text>{{ $intro }}</x-email.text>

<x-email.button :href="$updateUrl">{{ __('messages.app_update_card_action') }}</x-email.button>

@if ($notesHtml !== '')
<x-email.section :label="__('messages.app_update_whats_new', ['version' => $version])" />
<x-email.prose>{!! $notesHtml !!}</x-email.prose>
@else
<x-email.text variant="small"><x-email.link :href="$notesUrl">{{ __('messages.app_update_whats_new', ['version' => $version]) }}</x-email.link></x-email.text>
@endif

<x-slot:footer>
<x-email.footer :links="[[__('messages.app_update_mail_stop'), $settingsUrl]]">{{ __('messages.app_update_mail_why', ['host' => $host]) }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
