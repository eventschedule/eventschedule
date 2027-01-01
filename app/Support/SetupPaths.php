<?php

namespace App\Support;

/**
 * The folders and the .env a first visit cannot do without, looked at before Laravel starts.
 *
 * With one of them closed to the web server the app dies on its way up (the log, the views and the
 * .env's APP_KEY are all written by the first request), and the browser was given a blank error 500.
 * Asked by public/index.php of an install that is not set up yet, and of no other: one that runs has
 * an APP_URL, and a page that names its folders is nobody else's business.
 *
 * Plain PHP, without the framework: that is what cannot start.
 */
final class SetupPaths
{
    private const FOLDERS = ['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];

    /**
     * The page to answer with, or null where nothing stands in the way.
     *
     * @param  array<string, mixed>|null  $environment  what the server gives the app beside the .env
     */
    public static function page(string $base, string $language = 'en', ?array $environment = null): ?string
    {
        $environment ??= $_SERVER + getenv();
        $env = @file_get_contents($base.'/.env');

        if (self::isSetUp($base, $env, $environment)) {
            return null;
        }

        $closed = self::closed($base, self::names($env, 'APP_KEY', $environment));

        return $closed === [] ? null : self::draw($closed, $base, $language);
    }

    private static function isSetUp(string $base, string|false $env, array $environment): bool
    {
        // A cached configuration is of an install that runs.
        return is_file($base.'/bootstrap/cache/config.php') || self::names($env, 'APP_URL', $environment);
    }

    private static function names(string|false $env, string $key, array $environment): bool
    {
        // What cannot be read is not judged here.
        return trim((string) ($environment[$key] ?? '')) !== ''
            || $env === false
            || preg_match('/^\s*'.$key.'[ \t]*=[ \t]*["\']?[^\s"\'#]/m', $env) === 1;
    }

    /** @return list<string> as they are named in the guide: from the app's own folder */
    private static function closed(string $base, bool $hasKey): array
    {
        $closed = array_values(array_filter(self::FOLDERS, fn (string $folder) => ! self::takesFiles($base.'/'.$folder)));

        // With a key the wizard's page can be drawn, and says this itself.
        if (! $hasKey && ! is_writable($base.'/.env')) {
            $closed[] = '.env';
        }

        return $closed;
    }

    private static function takesFiles(string $folder): bool
    {
        if (! is_dir($folder)) {
            return false;
        }

        if (is_writable($folder)) {
            return true;
        }

        // Some network drives and Windows servers say no and take the file all the same.
        $try = $folder.'/.setup-'.bin2hex(random_bytes(4));
        set_error_handler(fn () => true);
        $taken = file_put_contents($try, '') !== false;
        unlink($try);
        restore_error_handler();

        return $taken;
    }

    /** @param  list<string>  $closed */
    private static function draw(array $closed, string $base, string $language): string
    {
        $file = $base.'/resources/lang/'.$language.'/messages.php';
        $words = preg_match('/^[a-z]{2}(-[A-Z]{2})?$/', $language) && is_file($file) ? require $file : [];
        $words += require $base.'/resources/lang/en/messages.php';

        $e = fn (string $text) => htmlspecialchars($text, ENT_QUOTES);
        $paths = implode('', array_map(fn (string $path) => '<li><code dir="ltr">'.$e($path).'</code></li>', $closed));
        $direction = in_array($language, ['ar', 'he'], true) ? 'rtl' : 'ltr';

        return <<<HTML
            <!DOCTYPE html>
            <html lang="{$e($language)}" dir="{$direction}">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <meta name="robots" content="noindex">
                <title>{$e($words['setup_paths_title'])}</title>
                <style>
                    * { box-sizing: border-box; margin: 0; padding: 0; }
                    body { display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1.5rem; background: #f4f5f8; color: #14161a; font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
                    main { width: 100%; max-width: 32rem; padding: 2rem; border-radius: 1rem; background: #fff; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
                    h1 { margin-bottom: .75rem; font-size: 1.5rem; line-height: 1.25; }
                    ul { margin: .75rem 0 1rem; list-style: none; }
                    li { padding: .5rem .75rem; border: 1px solid #d9dee7; border-radius: .5rem; overflow-wrap: anywhere; }
                    li + li { margin-top: .375rem; }
                    code { font-family: ui-monospace, Menlo, Consolas, monospace; font-weight: 600; }
                    a { display: inline-block; margin-top: 1rem; color: #1a44c2; }
                    @media (prefers-color-scheme: dark) { body { background: #14161a; color: #f1f3f7; } main { background: #1e2128; } li { border-color: #3a404c; } a { color: #8fb0ff; } }
                </style>
            </head>
            <body>
                <main>
                    <h1>{$e($words['setup_paths_title'])}</h1>
                    <p>{$e($words['setup_paths_text'])}</p>
                    <ul>{$paths}</ul>
                    <p>{$e($words['setup_paths_fix'])}</p>
                    <a href="https://eventschedule.com/docs/selfhost/installation#permissions">{$e($words['setup_guide_link'])}</a>
                </main>
            </body>
            </html>
            HTML;
    }
}
