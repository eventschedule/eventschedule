{{-- The two ways that are always there. /new asks for a sign-in by itself. $both: neither leads, while ours may still come. --}}
<div class="{{ $class }}">
    <a class="btn quiet" href="{{ marketing_url('/#upload') }}">{{ __('messages.describe_other_flyer') }}</a>
    <a class="btn {{ empty($both) ? 'go' : 'quiet' }}" href="{{ app_url(route('new', ['type' => 'talent'], false)) }}">{{ __('messages.describe_other_start') }}</a>
</div>
