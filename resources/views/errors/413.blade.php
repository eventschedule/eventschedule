{{-- A form too big for this server: PHP cut it off (App\Http\Middleware\RefuseCutOffForm) or refused
     the whole of it (post_max_size, before there is a session or a language). Nothing was saved, and
     the page before this one usually still holds what was typed, so the way on is back to it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('messages.form_cut_off_title') }}</title>
    <style {!! nonce_attr() !!}>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f6f7f9; color: #1f2430; font: 1.0625rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 32rem; padding: 2rem; }
        h1 { margin: 0 0 .75rem; font-size: 1.5rem; line-height: 1.3; }
        p { margin: 0 0 1.5rem; }
        button { min-height: 52px; padding: 0 1.5rem; border: 0; border-radius: 10px; background: #2456e6; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:focus-visible { outline: 3px solid #2456e6; outline-offset: 3px; }
        @media (prefers-color-scheme: dark) { body { background: #14161a; color: #e6e8ec; } }
    </style>
</head>
<body>
    <main>
        <h1>{{ __('messages.form_cut_off_title') }}</h1>
        <p>{{ __('messages.form_cut_off') }}</p>
        <button type="button" id="back">{{ __('messages.back') }}</button>
    </main>
    <script {!! nonce_attr() !!}>
        document.getElementById('back').addEventListener('click', function () { history.back(); });
    </script>
</body>
</html>
