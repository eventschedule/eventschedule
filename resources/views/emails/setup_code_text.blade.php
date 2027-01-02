{{ __('messages.describe_mail1_title') }}

{{ $code ? __('messages.describe_mail1_intro') : __('messages.describe_mail1_intro_sign_in') }}
@if ($code)

{{ $code }}
{{ __('messages.signup_code_expires_short') }}
@endif

{{ $code ? __('messages.describe_mail1_button') : __('messages.describe_mail1_button_sign_in') }}: {!! $url !!}

{{ __('messages.describe_mail1_then') }}

{{ __('messages.describe_mail1_not_you') }}
