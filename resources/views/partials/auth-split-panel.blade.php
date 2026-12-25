{{--
    The blue half of the sign-in pages (partials/auth-split-styles): quiet squares, like the days of
    a calendar with something on two of them, and no words. Ten by nine squares that grow with the
    window and are cut on the form's side, where they also fade out; right to left mirrors it. Each
    digit is a square's lightness, in hundredths of white. Nothing is downloaded.
--}}
@php
    $squares = ['6346359436', '3864385634', '4635946383', '6483653469', '3549463846', '9364583653', '4638346594', '5394663485', '6843594636'];
@endphp
<div class="auth-split-panel" aria-hidden="true">
    <svg viewBox="0 0 1160 980" preserveAspectRatio="xMaxYMin slice" xmlns="http://www.w3.org/2000/svg" focusable="false">
        @foreach ($squares as $row => $shades)
        @foreach (str_split($shades) as $column => $shade)
        <rect x="{{ $column * 116 + 40 }}" y="{{ $row * 116 - 24 }}" width="106" height="106" rx="16" fill="#fff" opacity=".0{{ $shade }}"/>
        @endforeach
        @endforeach
        <rect x="968" y="208" width="106" height="106" rx="16" fill="#dbe7ff" opacity=".38"/>
        <rect x="736" y="556" width="106" height="106" rx="16" fill="#7fd0ff" opacity=".3"/>
    </svg>
</div>
