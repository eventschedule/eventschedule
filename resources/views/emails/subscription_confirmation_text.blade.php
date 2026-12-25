{{ __('messages.subscription_confirm_heading') }}

{{ __($reminder ? 'messages.subscription_reminder_body' : 'messages.subscription_confirm_body', ['schedule' => $role->name]) }}

{{ __('messages.subscription_confirm_cadence') }}
@if ((new \App\Services\Schedules\ScheduleAccess($role))->willCreateAccountOnConfirm())

{{ __('messages.subscribe_account_note') }}
@endif

{{ __('messages.subscription_confirm_button') }}: {{ $confirmUrl }}

{{ __($reminder ? 'messages.subscription_confirm_ignore' : 'messages.subscription_confirm_ignore_first') }}

{{ __('messages.unsubscribe') }}: {{ $unsubscribeUrl }}
