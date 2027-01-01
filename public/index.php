<?php

use App\Support\FolderInstall;
use App\Support\SetupPaths;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Check if .env file exists (selfhosted setup)...
// Skip this check in production where IS_HOSTED is set via environment variables
$isHosted = filter_var(getenv('IS_HOSTED') ?: ($_ENV['IS_HOSTED'] ?? ''), FILTER_VALIDATE_BOOLEAN);
if (! $isHosted && ! file_exists(__DIR__.'/../.env')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    // The page App\Support\SetupPaths draws for closed folders, by hand: nothing of the app is loaded yet.
    echo <<<'HTML'
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex">
            <title>One file is missing</title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1.5rem; background: #f4f5f8; color: #14161a; font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
                main { width: 100%; max-width: 32rem; padding: 2rem; border-radius: 1rem; background: #fff; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
                h1 { margin-bottom: .75rem; font-size: 1.5rem; line-height: 1.25; }
                p + p, pre + p { margin-top: 1rem; }
                pre { margin-top: .5rem; padding: .625rem .75rem; border-radius: .5rem; background: #f4f5f8; font: .875rem/1.5 ui-monospace, Menlo, Consolas, monospace; white-space: pre-wrap; overflow-wrap: anywhere; user-select: all; }
                .name { margin-bottom: 1rem; font-size: .9375rem; font-weight: 600; }
                .go { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1.25rem; margin-top: 1.25rem; }
                a { display: inline-flex; align-items: center; min-height: 2.75rem; color: #1a44c2; }
                a.reload { padding: 0 1.25rem; border-radius: .625rem; background: #2456e6; color: #fff; font-weight: 600; text-decoration: none; }
                a:focus-visible { outline: 3px solid #7fa2f7; outline-offset: 2px; }
                @media (prefers-color-scheme: dark) { body { background: #14161a; color: #f1f3f7; } main { background: #1e2128; } pre { background: #14161a; } a { color: #8fb0ff; } }
            </style>
        </head>
        <body>
            <main>
                <p class="name">Event Schedule</p>
                <h1>One file is missing</h1>
                <p>The site keeps its settings in a file named .env, and there is none yet. Setup fills it in for you once it is there.</p>
                <p>In your hosting panel's file manager, show hidden files, copy .env.example and name the copy .env.</p>
                <p>On your own server, run this in the site's folder:</p>
                <pre>cp .env.example .env</pre>
                <p>Then reload this page.</p>
                <p class="go">
                    <a class="reload" href="">Reload</a>
                    <a href="https://eventschedule.com/docs/selfhost/installation">Installation guide</a>
                </p>
            </main>
        </body>
        </html>
        HTML;
    exit;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// An install in a folder of its site (example.com/events) answers without "/public" when its
// requests arrive through the root .htaccess (App\Support\FolderInstall). Guarded both ways: an
// update copies files one by one, so this line can run before the class exists, and nothing in it
// may ever stop the request from being handled as it was.
if (class_exists(FolderInstall::class)) {
    try {
        $_SERVER = FolderInstall::fix($_SERVER, dirname(__DIR__));
    } catch (Throwable) {
    }
}

// A new install whose folders are closed to the web server cannot start Laravel, which answered with a
// blank error 500: say which ones instead (App\Support\SetupPaths). Guarded as above.
if (! $isHosted && class_exists(SetupPaths::class)) {
    try {
        $closedPaths = SetupPaths::page(dirname(__DIR__), is_string($_GET['lang'] ?? null) ? $_GET['lang'] : 'en');
    } catch (Throwable) {
        $closedPaths = null;
    }

    if ($closedPaths !== null) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        echo $closedPaths;
        exit;
    }
}

// Bootstrap Laravel and handle the request...
(require_once __DIR__.'/../bootstrap/app.php')
    ->handleRequest(Request::capture());
