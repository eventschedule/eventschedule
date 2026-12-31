<?php

namespace App\Services\ErrorReporting;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * "Report errors to the developers", the box on a selfhost install's first sign-up.
 *
 * The setup wizard writes the answer to .env as REPORT_ERRORS. An install configured before its
 * first page (the Docker image, which writes its .env anew on every start) never runs the wizard,
 * and the ticked box did nothing there. Its answer is a file in storage/, which a container keeps.
 *
 * REPORT_ERRORS, once it says anything, has the last word: "false" switches the reports off again.
 */
final class ErrorReportConsent
{
    private const FILE = 'app/report_errors';

    /** For config/app.php and config/sentry.php, so nothing here needs an app that has started. */
    public static function given(mixed $env): bool
    {
        return self::isSaid($env) ? filter_var($env, FILTER_VALIDATE_BOOLEAN) : is_file(storage_path(self::FILE));
    }

    /** A form of a Docker catalog posts every setting, filled or not, so empty is not an answer. */
    public static function isSaid(mixed $env): bool
    {
        return trim(is_bool($env) ? ($env ? 'true' : 'false') : (string) $env) !== '';
    }

    /** Whether sign-up asks: in the wizard, or for the first account where nothing is said yet. */
    public static function isAsked(): bool
    {
        if (config('app.hosted')) {
            return false;
        }

        return selfhost_needs_setup() || (! config('app.report_errors_said') && ! User::exists());
    }

    public static function give(): void
    {
        if (config('app.report_errors_said')) {
            return;
        }

        if (@file_put_contents(storage_path(self::FILE), "Ticked at sign-up. Delete this file, or set REPORT_ERRORS=false, to stop.\n") === false) {
            Log::warning('Error reports stay off: '.storage_path(self::FILE).' could not be written. Set REPORT_ERRORS=true instead.');
        }
    }
}
