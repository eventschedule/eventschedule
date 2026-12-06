{!! __('messages.app_update_mail_subject', ['version' => $version]) !!}

{!! __('messages.app_update_mail_intro', ['host' => $host, 'installed' => $installed]) !!}

{!! __('messages.app_update_card_action') !!}: {!! $updateUrl !!}

{!! __('messages.app_update_whats_new', ['version' => $version]) !!}: {!! $notesUrl !!}

{!! __('messages.app_update_mail_why', ['host' => $host]) !!}
{!! __('messages.app_update_mail_stop') !!}: {!! $settingsUrl !!}
