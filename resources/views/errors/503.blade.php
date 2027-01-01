@if (config('app.hosted'))
@include('errors.503-hosted')
@else
@include('errors.selfhost', ['status' => 503])
@endif
