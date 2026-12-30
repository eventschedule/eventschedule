<?php

namespace App\Queue;

/**
 * The queue that is read before the default one, so that work somebody waits for (a ticket) does not
 * stand behind work nobody does (a newsletter, a backup). This class is the one place that names it.
 *
 * App\Queue\Worker asks ahead() for every job it takes, so whatever drains the default queue drains this
 * one first: both cron rails, app:retry-failed-jobs, and a `queue:work` an owner keeps running that names
 * no queue. Never leave that to the callers: one drain that did not know of this queue would leave its
 * mail unsent on every install that has only that drain.
 */
final class UrgentQueue
{
    /**
     * Where a queue is there as soon as it is named. On SQS one has to be created first, and asking for one
     * that was not throws before the worker gets to the default queue, so nothing would ever be drained.
     */
    private const DRIVERS = ['database', 'redis', 'beanstalkd'];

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

    private static function defaultOf(string $connection): string
    {
        return (string) config("queue.connections.{$connection}.queue", 'default');
    }
}
