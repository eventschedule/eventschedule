@if (config('app.hosted'))
@include('errors.429-hosted')
@else
@include('errors.selfhost', ['status' => 429])
@endif
