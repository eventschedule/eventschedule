<?php

namespace App\Queue;

use App\Support\LostTransaction;
use Illuminate\Support\Facades\Cache;

/**
 * The queue that is read before the default one, so that work somebody waits for (a ticket) does not
 * stand behind work nobody does (a newsletter, a backup). This class is the one place that names it.
 *
 * App\Queue\Worker asks ahead() for every job it takes, so whatever drains the default queue drains this
 * one first: both cron rails, app:retry-failed-jobs, and a `queue:work` an owner keeps running that names
 * no queue. Never leave that to the callers: one drain that did not know of this queue would leave its
 * mail unsent on every install that has only that drain.
 *
 * What goes on it is said where it is dispatched, `->onQueue(UrgentQueue::open())`: one mail somebody is
 * looking at their inbox for because of what they just did (a ticket, a booking, a password link). Never
 * many at once, or the next buyer stands behind those instead.
 */
final class UrgentQueue
{
    /**
     * Where a queue is there as soon as it is named. On SQS one has to be created first, and asking for one
     * that was not throws before the worker gets to the default queue, so nothing would ever be drained.
     */
    private const DRIVERS = ['database', 'redis', 'beanstalkd'];

    /** Longer than any job runs, since a worker says nothing while it is in one. */
    private const SEEN_MINUTES = 15;

    /**
     * Its name on a connection, or null where there is none. An install that renamed its default queue
     * (DB_QUEUE, REDIS_QUEUE) may share the table or the server with another one, whose worker would take
     * a mail of ours, not find its sale and drop it. So the name follows the default queue's.
     */
    public static function name(string $connection): ?string
    {
        if (! in_array(config("queue.connections.{$connection}.driver"), self::DRIVERS, true)) {
            return null;
        }

        $default = self::defaultOf($connection);

        return in_array($default, ['', 'default'], true) ? 'urgent' : $default.'-urgent';
    }

    /**
     * The queues a worker was told to read, this one first when the default queue is among them. A worker
     * given other queues only, or this one in a place of its own, is left as it was told.
     */
    public static function ahead(string $connection, string $queues): string
    {
        $told = explode(',', $queues);
        $urgent = self::name($connection);

        if ($urgent === null || in_array($urgent, $told, true) || ! in_array(self::defaultOf($connection), $told, true)) {
            return $queues;
        }

        return $urgent.','.$queues;
    }

    /**
     * The queue to put a job on, or null, which is the default queue, unless a worker was seen reading
     * this one a moment ago. A worker started before an update and never restarted, or one still running
     * the release before during a deploy, reads the default queue only, and it may be all an install has;
     * so does whatever reads SQS. There a mail waits its turn, as it always did, and is sent.
     */
    public static function open(): ?string
    {
        $connection = (string) config('queue.default');

        try {
            $seen = (int) Cache::get(self::seenKey($connection));
        } catch (\Throwable $e) {
            LostTransaction::rethrow($e);

            return null;
        }

        return $seen > now()->subMinutes(self::SEEN_MINUTES)->timestamp ? self::name($connection) : null;
    }

    /**
     * A worker is about to read these queues. Kept with the time in it and no expiry: a payment asks
     * open() inside its own transaction, where the database cache would delete an expired row.
     */
    public static function reading(string $connection, string $queues): void
    {
        if (in_array(self::name($connection), explode(',', $queues), true)) {
            rescue(fn () => Cache::forever(self::seenKey($connection), now()->timestamp), report: false);
        }
    }

    private static function seenKey(string $connection): string
    {
        return "queue_urgent_seen:{$connection}";
    }

    private static function defaultOf(string $connection): string
    {
        return (string) config("queue.connections.{$connection}.queue", 'default');
    }
}
