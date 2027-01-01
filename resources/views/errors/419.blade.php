@if (config('app.hosted'))
@include('errors.419-hosted')
@else
@include('errors.selfhost', ['status' => 419])
@endif
