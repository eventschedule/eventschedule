@props(['color' => 'white'])

@php
    $platform = \App\Services\Links\SocialPlatforms::detectPlatform(trim($slot));
    $svgPath = \App\Services\Links\SocialPlatforms::getSocialSvgPath($platform);
@endphp

<svg {{ $attributes->merge(['class' => '']) }} preserveAspectRatio="none"
    fill="none" viewBox="0 0 24 24" aria-hidden="true">
    <path fill="{{ $color }}" d="{{ $svgPath }}"/>
</svg>
