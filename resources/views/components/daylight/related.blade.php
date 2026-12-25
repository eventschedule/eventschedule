{{-- The pages config/marketing_related.php names beside this one, in one line ahead of the last card. --}}
@props(['path', 'top' => '64px'])
@php
    $related = array_filter(
        config('marketing_related.'.$path, []),
        fn (array $page) => outlook_sync_enabled() || $page['path'] !== '/outlook-calendar'
    );
@endphp
@if ($related)
    <nav class="wrap keep-on" aria-label="Keep exploring" style="padding-top: {{ $top }}">
        <b>Keep exploring</b>
        @foreach ($related as $page)
            <a href="{{ marketing_url($page['path']) }}">{{ $page['title'] }}</a>
        @endforeach
    </nav>
@endif
