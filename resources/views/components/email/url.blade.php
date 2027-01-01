{{--
    The button's address written out, for a client that strips or fails to render the button.
    Always left to right, and allowed to break anywhere so a long signed URL never widens the card.
    The address alone: the sentence before it breaks between its words ("verwalt / en").
--}}
@aware(['theme' => null])
@props(['href', 'intro' => null])
@php($theme ??= \App\Services\Mail\EmailTheme::account())
<p class="es-ink-3" style="margin: 0 0 16px; font-size: 13px; line-height: 20px; color: #6a7183;">@if (filled($intro)){{ $intro }}<br>@endif<a href="{{ $href }}" target="_blank" rel="noopener" dir="ltr" class="es-link" style="color: {{ $theme->accentInk }}; text-decoration: underline; word-break: break-all;">{{ $href }}</a></p>
