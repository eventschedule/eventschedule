@if (config('app.hosted'))
@include('errors.500-hosted')
@else
{{-- A selfhost install's. It is often drawn BECAUSE the database has stopped, so it asks the database, the
     settings and the session for nothing: the words come from files, and nothing is included. What is meant
     for the owner stands under what is meant for a visitor, who only needs to know that it is not them. --}}
@php
    // The page that failed may not have got as far as choosing a language: then the browser's own.
    $language = app()->isLocale(config('app.locale'))
        ? str_replace('_', '-', request()->getPreferredLanguage(array_keys(config('app.supported_languages'))) ?? app()->getLocale())
        : app()->getLocale();
    $container = \App\Services\Install\ServerCommands::inContainer();
    $code = fn (string $text) => '<bdi dir="ltr"><code>'.e($text).'</code></bdi>';
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ in_array($language, ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('messages.error_page_title', [], $language) }}</title>
    <style {!! nonce_attr() !!}>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1.5rem; background: #f4f5f8; color: #14161a; font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; text-align: center; }
        main { width: 100%; max-width: 30rem; }
        h1 { margin-bottom: .5rem; font-size: 1.5rem; line-height: 1.25; letter-spacing: -.01em; }
        .owner { margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid #d9dee7; color: #4b5261; font-size: .875rem; }
        code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .8125rem; overflow-wrap: anywhere; }
        @media (prefers-color-scheme: dark) { body { background: #14161a; color: #f1f3f7; } .owner { border-color: #3a404c; color: #b4bbc8; } }
    </style>
</head>
<body>
    <main>
        <h1>{{ __('messages.error_page_title', [], $language) }}</h1>
        <p>{{ __('messages.error_page_text', [], $language) }}</p>
        <p class="owner">{!! $container
            ? __('messages.error_page_owner_container', ['command' => $code(\App\Services\Install\ServerCommands::containerLog())], $language)
            : __('messages.error_page_owner_file', ['file' => $code('storage/logs/laravel.log')], $language) !!}</p>
    </main>
</body>
</html>
@endif
