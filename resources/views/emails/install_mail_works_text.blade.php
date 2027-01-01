{!! __('messages.site_email_test_subject', ['host' => $host]) !!}

{!! __('messages.site_email_test_body', ['server' => $server]) !!}

{!! __('messages.site_email_test_why', ['host' => $host]) !!}
@if ($settingsUrl)
{!! __('messages.email_settings') !!}: {!! $settingsUrl !!}
@endif
