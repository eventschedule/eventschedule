{{-- The daylight look's type, stylesheet and scripts (layouts/marketing, look="daylight"). The two
     faces of the first screen are preloaded, so the headline is not drawn twice. --}}
@foreach (['Red_Hat_Display/8vIQ7wUr0m80wwYf0QCXZzYzUoTg_T6hR4jNCA', 'Red_Hat_Text/red-hat-text-latin'] as $face)
    <link rel="preload" as="font" type="font/woff2" href="{{ url('vendor/fonts/'.$face.'.woff2') }}" crossorigin>
@endforeach
@php
    $daylightAssets = ['resources/css/daylight.css', 'resources/js/pages/daylight/common.js'];
    if ($page !== '' && is_file(resource_path("js/pages/daylight/{$page}.js"))) {
        $daylightAssets[] = "resources/js/pages/daylight/{$page}.js";
    }
@endphp
@vite($daylightAssets)
