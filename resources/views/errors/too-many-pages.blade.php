{{-- What App\Http\Middleware\LimitGuestPages answers. No layout, no session and no query: it is drawn while the server is busiest. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>429</title>
    <style {!! nonce_attr() !!}>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f6f7f9; color: #1f2430; font: 1.125rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        p { max-width: 28rem; margin: 0; padding: 2rem; text-align: center; }
        @media (prefers-color-scheme: dark) { body { background: #14161a; color: #e6e8ec; } }
    </style>
</head>
<body><p>{{ __('messages.too_many_attempts') }}</p></body>
</html>
