{{ $subject }}

{{ __('messages.hello') }},

{{ $event->name }}
{{ $event->localStartsAt(true, null, false, null, app()->getLocale()) }}
@if($schedulerName)
{{ $schedulerName }}
@endif

{{ __('messages.view_event') }}: {{ $event->getGuestUrl() }}

{{ __('messages.claim_email_line1') }}

@if ($venue->getClaimUrl())
{{ __('messages.view_schedule') }}: {{ $venue->getClaimUrl() }}
@else
{{ __('messages.sign_up') }}: {{ route('sign_up', ['email' => base64_encode($venue->email), 'lang' => app()->getLocale()]) }}
@endif

{{ strip_tags(__('messages.claim_email_line2', ['click_here' => __('messages.click_here')])) }}: {{ route('role.show_unsubscribe', ['email' => base64_encode($venue->email), 'lang' => app()->getLocale()]) }}

{{ __('messages.thanks') }},
{{ config('app.name') }}
