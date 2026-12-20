<?php

namespace App\Services\ErrorReporting;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\EventType;

/**
 * Keeps one selfhost install from using up the selfhost Sentry project.
 *
 * Every install that turns on REPORT_ERRORS reports to the same project (config/sentry.php), on a
 * plan of 5,000 errors a month. One v1.0.119 install whose host disabled pcntl_signal() sent the
 * same error once a minute from the scheduler, some 1,440 a day, and used the month up in three
 * days. So, on that project only:
 *
 * - the same error is sent once an hour at most: a minute's error costs 24 reports a day. "The
 *   same" is the exception's class, the line that threw it and the first line outside vendor/ that
 *   led there (every query error is thrown from one line of Connection.php, so the caller is what
 *   tells two apart); an event with no exception is known by its message.
 * - a database that is not up yet (SQLSTATE[HY000] [2002]: refused, or no socket) is not sent at
 *   all: a selfhost container's app starts before its MySQL, and nothing in the code can fix that.
 *
 * Hosted reports to its own project (SENTRY_LARAVEL_DSN) and is never filtered here. Called from
 * SentryScrubber::beforeSend(), the callable config/sentry.php names, and it must never cost a
 * report: anything that fails in here lets the event through.
 */
class SentryFloodGuard
{
    /** The selfhost project's DSN, as config/sentry.php ships it (SentryFloodGuardTest holds the two equal). */
    public const SELFHOST_DSN = 'https://c6f339257da6ad750784f9e918e824b6@o4509513336291328.ingest.us.sentry.io/4509513337012224';

    private const WINDOW_SECONDS = 3600;

    private const NOT_UP_YET = 'SQLSTATE[HY000] [2002]';

    public static function drops(Event $event, ?EventHint $hint = null): bool
    {
        try {
            if (config('sentry.dsn') !== self::SELFHOST_DSN || $event->getType() !== EventType::event()) {
                return false;
            }

            if (self::databaseNotUpYet($event, $hint)) {
                return true;
            }

            $fingerprint = self::fingerprint($event, $hint);

            if ($fingerprint === null) {
                return false;
            }

            // add() answers false when the key is already there: sent within the hour.
            return ! Cache::add('sentry-sent:'.sha1($fingerprint), 1, self::WINDOW_SECONDS);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function databaseNotUpYet(Event $event, ?EventHint $hint): bool
    {
        for ($error = $hint?->exception, $depth = 0; $error !== null && $depth < 10; $error = $error->getPrevious(), $depth++) {
            // QueryException is a PDOException, so this one test holds both.
            if ($error instanceof \PDOException && str_contains($error->getMessage(), self::NOT_UP_YET)) {
                return true;
            }
        }

        foreach ($event->getExceptions() as $exception) {
            if (in_array(ltrim($exception->getType(), '\\'), [\PDOException::class, QueryException::class], true)
                && str_contains($exception->getValue(), self::NOT_UP_YET)) {
                return true;
            }
        }

        return false;
    }

    private static function fingerprint(Event $event, ?EventHint $hint): ?string
    {
        $error = $hint?->exception;

        if ($error instanceof \Throwable) {
            return implode('|', [get_class($error), $error->getFile().':'.$error->getLine(), self::firstOwnFrame($error)]);
        }

        $exceptions = $event->getExceptions();

        if ($exceptions !== []) {
            $exception = $exceptions[array_key_last($exceptions)];
            $frames = $exception->getStacktrace()?->getFrames() ?? [];
            $top = $frames === [] ? null : $frames[array_key_last($frames)];

            return implode('|', [$exception->getType(), $top ? $top->getFile().':'.$top->getLine() : $exception->getValue()]);
        }

        $message = $event->getMessageFormatted() ?? $event->getMessage();

        return $message === null || $message === '' ? null : 'message|'.$message;
    }

    /** The first line of the trace outside vendor/: the app's code that ended up where it threw. */
    private static function firstOwnFrame(\Throwable $error): string
    {
        $vendor = DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR;

        foreach ($error->getTrace() as $frame) {
            if (isset($frame['file']) && ! str_contains($frame['file'], $vendor)) {
                return $frame['file'].':'.($frame['line'] ?? 0);
            }
        }

        return '';
    }
}
