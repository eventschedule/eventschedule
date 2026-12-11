{!! $heading !!}

{!! $intro !!}
@if ($updated && $unfinished)

{!! __('messages.app_update_auto_mail_unfinished') !!}
@elseif (! $updated)

{!! __('messages.app_update_auto_mail_reason') !!}: {!! $why !!}
@if ($retry !== '')

{!! $retry !!}
@endif
@endif

{!! __('messages.app_update') !!}: {!! $updateUrl !!}

{!! __('messages.app_update_auto_mail_why', ['host' => $host]) !!}
{!! __('messages.app_update_auto_mail_stop') !!}: {!! $updateUrl !!}
