<?php

namespace App\Support;

/**
 * The names the classes of app/Services and app/Utils had until v1.0.154 filed them by domain
 * (App\Utils\EdgeAddress is App\Services\Accounts\EdgeAddress now), for the few things that still
 * say one. The app's own code never does (ClassReferencesExistTest).
 *
 * - Past migrations, which are never edited and which a fresh install runs.
 * - A job queued before an update and run after it: a queued closure carries the name of the class
 *   it was written in (Promotions\BoostPartnerAdminNotifier queues one).
 * - A Blade view compiled before an update. Laravel compiles a view again when its file is newer
 *   than the compiled copy, which an install whose storage outlives its code can miss (Docker's
 *   volume, or a release copied in with the dates of its files kept): that page would answer 500
 *   until somebody cleared the compiled views.
 *
 * PHP asks here only for a class that Composer could not find. A class kept its short name when it
 * moved, and no two folders hold the same one, so that is enough to find it by.
 */
final class OldClassNames
{
    public static function register(): void
    {
        // The same callable every time, which PHP registers once however many apps a test run boots.
        spl_autoload_register([self::class, 'load']);
    }

    public static function load(string $class): void
    {
        if (! preg_match('/^App\\\\(?:Services|Utils)\\\\(\w+)$/', $class, $match)) {
            return;
        }

        $files = glob(dirname(__DIR__).'/Services/*/'.$match[1].'.php') ?: [];

        if (count($files) === 1) {
            class_alias('App\\Services\\'.basename(dirname($files[0])).'\\'.$match[1], $class);
        }
    }
}
