{{-- A selfhosted site's own error page (403, 404, 419, 429, 503): its name, what happened, and one way on.
     The hosted pages lead to eventschedule.com's menu, which has nothing to do with somebody's own site.
     An address that matches no route gets here without a session or a language, and a site may be half down:
     so whatever is read from the database may fail, and the page still stands. It never names a schedule
     somebody asked for, only the one the site's own address opens (RendersGuestNotFound says why). --}}
@php
    $visitor = rescue(fn () => auth()->user(), null, false);
    $home = rescue(fn () => \App\Support\HomeSchedule::role(), null, false);
    $language = ! $visitor && app()->isLocale(config('app.locale'))
        ? str_replace('_', '-', request()->getPreferredLanguage(array_keys(config('app.supported_languages'))) ?? app()->getLocale())
        : app()->getLocale();
    $say = fn (string $key, array $with = []) => __('messages.'.$key, $with, $language);
    // Why a door stayed shut, where the app said so ("Invalid secret" to whoever sets up a cron URL).
    $why = $status === 403 && ! in_array(($exception ?? null)?->getMessage(), ['This action is unauthorized.', 'Invalid signature.'], true) ? (string) ($exception ?? null)?->getMessage() : '';
    [$title, $text] = match ($status) {
        403 => [$say('error_forbidden_title'), $why ?: ($visitor ? $say('error_forbidden_text') : null)],
        404 => [$say('error_not_found_title'), $say('error_not_found_text')],
        419 => [$say('error_expired_title'), $say('error_expired_text')],
        429 => [$say('error_too_many_title'), $say('error_too_many_text')],
        default => [$say('error_page_title'), $say('error_page_text')],
    };
    // Back to the page that was sent or asked too often, loaded again; only ever one of this site's.
    $from = (string) request()->headers->get('referer');
    $back = in_array($status, [419, 429], true) && str_starts_with($from, request()->getSchemeAndHttpHost().'/') ? $from : null;
    $name = $home?->translatedName() ?: config('app.name');
    $ways = match (true) {
        $status === 503 => [],
        $back !== null => [[$back, $say('back')]],
        $visitor !== null => [[route('home'), $say('dashboard')]],
        $home !== null => [[url('/'), $say('error_go_to', ['name' => $name])], [route('login'), $say('log_in')]],
        default => [[route('login'), $say('log_in')]],
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ in_array($language, ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} - {{ $name }}</title>
    <style {!! nonce_attr() !!}>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1.5rem; background: #f4f5f8; color: #14161a; font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; text-align: center; }
        main { width: 100%; max-width: 30rem; }
        .site { margin-bottom: 1.5rem; font-size: .9375rem; font-weight: 600; color: #4b5261; overflow-wrap: anywhere; }
        h1 { margin-bottom: .5rem; font-size: 1.5rem; line-height: 1.25; letter-spacing: -.01em; }
        .ways { display: flex; flex-wrap: wrap; justify-content: center; gap: .5rem; margin-top: 1.75rem; }
        .ways a { display: inline-flex; align-items: center; justify-content: center; min-height: 52px; max-width: 100%; padding: .5rem 1.5rem; border-radius: 10px; font-weight: 600; text-decoration: none; color: #1a3fb0; overflow-wrap: anywhere; }
        .ways a:first-child { background: #2456e6; color: #fff; }
        .ways a:focus-visible { outline: 3px solid #2456e6; outline-offset: 3px; }
        @media (prefers-color-scheme: dark) { body { background: #14161a; color: #f1f3f7; } .site { color: #b4bbc8; } .ways a { color: #9db7ff; } }
    </style>
</head>
<body>
    <main>
        <p class="site"><bdi>{{ $name }}</bdi></p>
        <h1>{{ $title }}</h1>
        @if ($text)
        <p>{{ $text }}</p>
        @endif
        @if ($ways)
        <p class="ways">@foreach ($ways as [$to, $word])<a href="{{ $to }}">{{ $word }}</a>@endforeach</p>
        @endif
    </main>
</body>
</html>
