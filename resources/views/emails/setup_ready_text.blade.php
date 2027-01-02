{!! $title !!}

{!! __('messages.describe_mail2_intro') !!}
@if ($rows)

{!! __('messages.upcoming_events') !!}
@foreach ($rows as $row)
- {!! $row !!}
@endforeach
@endif

{!! __('messages.describe_mail2_button') !!}: {!! $url !!}
@if ($check)

{!! __('messages.describe_check_title') !!}
@foreach ($check as $line)
- {!! $line !!}
@endforeach
@endif
@if ($leftOut !== '')

{!! __('messages.describe_mail2_left_out', ['list' => $leftOut]) !!}
@endif

{!! __('messages.describe_mail2_change') !!}

{!! __('messages.describe_mail2_why') !!}
