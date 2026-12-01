<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Request;

/**
 * A selfhost install that lives in a folder of its site (example.com/events) answering without
 * "/public".
 *
 * The release ships a root .htaccess that forwards every request into public/. At a site's root
 * that is all it takes. In a folder it is not: the request reaches public/index.php with
 * SCRIPT_NAME "/events/public/index.php" and REQUEST_URI "/events/laura", Symfony finds no common
 * prefix and computes an empty base path, and "/events/laura" is routed as a schedule called
 * "events". Only "/events/public/laura" worked, so setup saved that address and every link of the
 * install carried "/public".
 *
 * fix() runs in public/index.php before Request::capture(), and presents such a request as if
 * the front controller sat in the folder itself ("/events/index.php"), which gives Symfony the base
 * path "/events". It is deliberately narrow, and proves itself before keeping anything:
 * - it acts only when Symfony's own base path for the request comes out empty, so a request that
 *   has a base path today (anything arriving at "/events/public/...", a root install, nginx with
 *   its root on public/) is returned untouched;
 * - it acts only when the request path really starts with the folder, at a segment boundary;
 * - it asks Symfony again after the change, and keeps it only if the base path is now the folder.
 * The server variables are rewritten, not a property of the Request, because ServeHomeSchedule
 * rebuilds the request from them.
 *
 * It can be switched off before the app boots, for an install where it misbehaves: the file
 * storage/framework/no-folder-fix, or the line ES_FOLDER_FIX=false in .env. enabled() is the one
 * predicate, and SiteAddress asks it too, so nothing hands out an address the fix no longer serves.
 */
final class FolderInstall
{
    /** Set on a request whose server variables this class rewrote. */
    public const MARKER = 'ES_FOLDER_REWRITTEN';

    /** The kill switch file, relative to the app's base path. Updates never replace storage/. */
    public const OFF_FILE = 'storage/framework/no-folder-fix';

    private const FRONT = '/public/index.php';

    /**
     * The server variables to capture the request from: the given ones, or a copy presenting a
     * folder install's request with the folder as its base path.
     *
     * @param  array<string, mixed>  $server
     * @return array<string, mixed>
     */
    public static function fix(array $server, string $basePath): array
    {
        $folder = self::folderOf($server);
        if ($folder === null) {
            return $server;
        }

        // IIS hands Symfony the address in its own headers, and never reads the root .htaccess.
        if (isset($server['UNENCODED_URL']) || isset($server['HTTP_X_ORIGINAL_URL']) || isset($server['IIS_WasUrlRewritten'])) {
            return $server;
        }

        $probe = new Request([], [], [], [], [], $server);
        if ($probe->getBaseUrl() !== '') {
            return $server;
        }

        $requestUri = $probe->getRequestUri();
        $path = rawurldecode(strtok($requestUri, '?') ?: '/');
        $query = str_contains($requestUri, '?') ? substr($requestUri, strpos($requestUri, '?')) : '';

        if ($path !== $folder && ! str_starts_with($path, $folder.'/')) {
            return $server;
        }

        if (! self::enabled($basePath)) {
            return $server;
        }

        // "/events/public" with no slash is the old front page: present it as "/events/public/",
        // which has the base path it always had there, and SiteAddress's redirect takes it on.
        if ($path === $folder.'/public') {
            $fixed = $server;
            $fixed['REQUEST_URI'] = rtrim(strtok($requestUri, '?') ?: '', '/').'/'.$query;

            return rawurldecode((new Request([], [], [], [], [], $fixed))->getBaseUrl()) === $folder.'/public' ? $fixed : $server;
        }

        $fixed = $server;
        $fixed['SCRIPT_NAME'] = $folder.'/index.php';
        $fixed['PHP_SELF'] = $folder.'/index.php';
        unset($fixed['ORIG_SCRIPT_NAME']);

        // "/events" with no slash: Symfony would find no prefix again ("/events/" is the folder's
        // prefix), and every home link, the logo and the redirect after signing out are this form.
        if ($path === $folder) {
            $fixed['REQUEST_URI'] = rtrim(strtok($requestUri, '?') ?: '', '/').'/'.$query;
        }

        $check = new Request([], [], [], [], [], $fixed);
        if (rawurldecode($check->getBaseUrl()) !== $folder) {
            return $server;
        }

        $fixed[self::MARKER] = '1';

        return $fixed;
    }

    /**
     * Whether the fix may run: no kill switch file, and no ES_FOLDER_FIX=false in the environment
     * or in .env. Read without Laravel, because public/index.php asks before the app boots.
     */
    public static function enabled(string $basePath): bool
    {
        if (is_file($basePath.'/'.self::OFF_FILE)) {
            return false;
        }

        $env = getenv('ES_FOLDER_FIX');
        if ($env === false && is_readable($basePath.'/.env')) {
            $contents = (string) @file_get_contents($basePath.'/.env');
            if (preg_match('/^[ \t]*ES_FOLDER_FIX[ \t]*=[ \t]*["\']?([^"\'\r\n#]*)/m', $contents, $m)) {
                $env = trim($m[1]);
            }
        }

        return $env === false || filter_var($env, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;
    }

    /**
     * The folder in front of "/public/index.php" in SCRIPT_NAME, or null when there is none (a
     * site-root install, or a server whose document root is public/ itself).
     *
     * @param  array<string, mixed>  $server
     */
    private static function folderOf(array $server): ?string
    {
        $script = (string) ($server['SCRIPT_NAME'] ?? '');
        if (! str_ends_with($script, self::FRONT)) {
            return null;
        }

        $folder = substr($script, 0, -strlen(self::FRONT));

        return ($folder === '' || ! str_starts_with($folder, '/')) ? null : $folder;
    }
}
