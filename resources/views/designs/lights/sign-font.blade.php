{{-- "Sign": the typeface of a name lit up as a sign (resources/js/lit-sign.js), on the homepage and
     on a schedule's page in the Lights design. The letters are drawn twice, by the browser and by a
     canvas behind them that shines through them, so both must use one font at one weight: this is
     Red Hat Display's own file declared with its whole range, because the bundled stylesheet names
     400 and 700 only and a canvas cannot ask for an axis. Included inside a style block. --}}
@php
    $signFontDir = 'vendor/fonts/Red_Hat_Display/';
    preg_match_all('~/\* (latin(?:-ext)?) \*/.*?url\(([^)]+\.woff2)\).*?unicode-range: ([^;]+);~s', (string) @file_get_contents(public_path($signFontDir.'font.css')), $signFaces, PREG_SET_ORDER);
    $signFaces = array_column($signFaces, null, 1);
@endphp
    @foreach ($signFaces as $signFace)
        @@font-face { font-family: "Sign"; font-weight: 300 900; font-display: swap; src: url({{ css_url(asset($signFontDir.$signFace[2])) }}) format("woff2"); unicode-range: {{ $signFace[3] }}; }
    @endforeach
