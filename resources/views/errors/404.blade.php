@if (config('app.hosted'))
@include('errors.404-hosted')
@else
@include('errors.selfhost', ['status' => 404])
@endif
