@if (config('app.hosted'))
@include('errors.403-hosted')
@else
@include('errors.selfhost', ['status' => 403])
@endif
