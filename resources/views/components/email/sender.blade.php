{{--
    Who the mail is from, above the card: the schedule's picture and name, or the app's name as a
    wordmark. Rendered by <x-email.layout> only.

    The picture sits on a white tile so a transparent dark logo stays visible in dark mode, a wide
    logo included. Outlook for Windows gets the initial instead: it cannot show the WebP derivative
    or round an image, so the [if mso] branch is the only one it reads. A wide logo usually carries
    the name already, so it stands alone, with the name as its alt text for clients that block
    images. A picture with no recorded size keeps its own shape inside the tile.
--}}
@props(['theme'])
@php($t = $theme)
@php($nameStyle = 'font-size: 15px; line-height: 20px; font-weight: 600; color: #14161a; font-family: '.\App\Services\Mail\EmailTheme::FONT.';')
@if ($t->voice === 'account' && $t->senderName === 'Event Schedule')
{{-- Our own wordmark, as the 2026-11 design draws it: the round ES mark (a white disc, so it
     stands on a dark ground too, and transparent at its corners, so Outlook needs no rounding)
     and the name in two inks. Only for our own name: an install that renamed itself gets its
     name as plain text below, never our mark beside it. --}}
<table role="presentation" dir="{{ $t->dir }}" cellpadding="0" cellspacing="0" border="0">
<tr>
<td width="36" valign="middle" style="width: 36px;">
<img src="{{ asset('images/favicon-96.png') }}" width="36" height="36" alt="" style="display: block; width: 36px; height: 36px; border: 0;">
</td>
<td valign="middle" style="padding-{{ $t->start }}: 10px; text-align: {{ $t->start }}; font-size: 19px; line-height: 24px; letter-spacing: -0.01em; font-family: {{ \App\Services\Mail\EmailTheme::FONT }};"><span class="es-ink" style="font-weight: 600; color: #14161a;">Event</span><span class="es-ink-2" style="font-weight: 400; color: #4b5263;">Schedule</span></td>
</tr>
</table>
@elseif ($t->voice === 'account')
<span class="es-ink" style="font-size: 19px; line-height: 24px; font-weight: 600; letter-spacing: -0.01em; color: #14161a; font-family: {{ \App\Services\Mail\EmailTheme::FONT }};">{{ $t->senderName }}</span>
@elseif ($t->avatarUrl && $t->avatarWide)
<!--[if !mso]><!-->
<table role="presentation" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="es-tile" bgcolor="#ffffff" style="padding: 6px 10px; background-color: #ffffff; border: 1px solid #e3e6ec; border-radius: 12px;">
<img src="{{ $t->avatarUrl }}" width="{{ $t->avatarWidth }}" height="{{ $t->avatarHeight }}" alt="{{ $t->senderName }}" style="display: block; width: {{ $t->avatarWidth }}px; height: {{ $t->avatarHeight }}px; max-width: 100%; border: 0;">
</td>
</tr>
</table>
<!--<![endif]-->
<!--[if mso]><span style="{{ $nameStyle }}">{{ $t->senderName }}</span><![endif]-->
@else
<table role="presentation" dir="{{ $t->dir }}" cellpadding="0" cellspacing="0" border="0">
<tr>
<td width="44" valign="middle" style="width: 44px;">
@if ($t->avatarUrl)
<!--[if !mso]><!-->
<table role="presentation" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="es-tile" width="44" height="44" align="center" valign="middle" style="width: 44px; height: 44px; background-color: #ffffff; border: 1px solid #e3e6ec; border-radius: 12px;">
@if ($t->avatarWidth > 0)
<img src="{{ $t->avatarUrl }}" width="{{ $t->avatarWidth }}" height="{{ $t->avatarHeight }}" alt="" style="display: block; margin: 0 auto; width: {{ $t->avatarWidth }}px; height: {{ $t->avatarHeight }}px; border: 0; border-radius: 11px;">
@else
<img src="{{ $t->avatarUrl }}" alt="" style="display: block; margin: 0 auto; width: auto; height: auto; max-width: 42px; max-height: 42px; border: 0; border-radius: 11px;">
@endif
</td>
</tr>
</table>
<!--<![endif]-->
<!--[if mso]>
@endif
<table role="presentation" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="es-tint" width="44" height="44" align="center" valign="middle" bgcolor="{{ $t->accentTint }}" style="width: 44px; height: 44px; background-color: {{ $t->accentTint }}; border-radius: 12px; text-align: center;">
<span class="es-accent-ink" aria-hidden="true" style="font-size: 18px; line-height: 44px; font-weight: 700; color: {{ $t->accentInk }}; font-family: {{ \App\Services\Mail\EmailTheme::FONT }};">{{ $t->initial }}</span>
</td>
</tr>
</table>
@if ($t->avatarUrl)
<![endif]-->
@endif
</td>
<td valign="middle" style="padding-{{ $t->start }}: 12px; text-align: {{ $t->start }};">
<span class="es-ink" dir="auto" style="{{ $nameStyle }}">{{ $t->senderName }}</span>
</td>
</tr>
</table>
@endif
