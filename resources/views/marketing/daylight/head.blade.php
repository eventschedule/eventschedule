{{-- The type, the stylesheet and the script of the header and footer, which every marketing page has,
     and of the daylight pages' own parts; the inner pages' house style (:hp="true") comes with them.
     The two faces of the first screen are preloaded, so the headline is not drawn twice. --}}
@foreach (['Red_Hat_Display/8vIQ7wUr0m80wwYf0QCXZzYzUoTg_T6hR4jNCA', 'Red_Hat_Text/red-hat-text-latin'] as $face)
    <link rel="preload" as="font" type="font/woff2" href="{{ url('vendor/fonts/'.$face.'.woff2') }}" crossorigin>
@endforeach
@php
    $daylightAssets = ['resources/css/daylight.css', 'resources/js/pages/daylight/common.js'];
    if ($hp) {
        $daylightAssets[] = 'resources/css/daylight-kit.css';
    }
    if ($page !== '' && is_file(resource_path("js/pages/daylight/{$page}.js"))) {
        $daylightAssets[] = "resources/js/pages/daylight/{$page}.js";
    }
@endphp
@vite($daylightAssets)
