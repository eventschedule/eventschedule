@php
    $theme = \App\Services\Mail\EmailTheme::account();
    $subject = __('messages.site_email_test_subject', ['host' => $host]);
    $intro = __('messages.site_email_test_body', ['server' => $server]);
@endphp
<x-email.layout :theme="$theme" :title="$subject" :preheader="$intro">
<x-email.heading>{{ $subject }}</x-email.heading>

<x-email.text>{{ $intro }}</x-email.text>

<x-slot:footer>
<x-email.footer :links="$settingsUrl ? [[__('messages.email_settings'), $settingsUrl]] : []">{{ __('messages.site_email_test_why', ['host' => $host]) }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
