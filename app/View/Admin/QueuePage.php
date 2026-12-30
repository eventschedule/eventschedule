<?php

namespace App\View\Admin;

use App\Services\Admin\AdminAlertService;
use App\Services\Admin\SalesBooksWatch;
use App\Services\Scheduler\SchedulerHealth;
use App\Services\Scheduler\WorkBacklog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The platform admin's queue page (/admin/queue): the jobs waiting, failed and batched, the oldest
 * job that is due, whether the scheduler is ticking (per rail, and what this container's cache can
 * see of it), every scheduled task with its state, worst first, and the work still waiting. A page
 * view-model of AdminQueueController::queue(), its body moved unchanged (docs/REFACTOR_PLAN.md,
 * lane 14h).
 */
final class QueuePage
{
    public function load(): array
    {
        [$pendingJobsCount, $failedJobsCount, $jobBatchesCount] = $this->jobCounts();

        $oldestJobAge = $this->oldestDueJob();

        // Scheduler liveness. Both cron rails stamp this key every tick, even on the minutes when
        // nothing was due, so a stale value means the scheduler stopped rather than that the queue
        // is quiet - a distinction the job counts above cannot make. Same key and threshold as
        // AdminAlertService's scheduler_stalled row, so the card and the alert cannot disagree.
        $schedulerLastRunAt = SchedulerHealth::lastRunAt();
        $schedulerStaleMinutes = SchedulerHealth::staleMinutes();
        $schedulerStalled = SchedulerHealth::isStalled();
        $schedulerRails = SchedulerHealth::rails();
        // What is actually running this scheduler, and whether this container can see it.
        $cacheStore = SchedulerHealth::cacheStore();
        $cacheStoreIsShared = SchedulerHealth::cacheStoreIsShared();
        $cacheHidesScheduler = SchedulerHealth::cacheIsHidingAHealthyScheduler();
        $lastTaskActivityAt = SchedulerHealth::lastTaskActivityAt();
        // The container and rail actually completing work, from the database rather than the
        // cache - the evidence behind the note above, and otherwise only visible as a tooltip.
        // Through SchedulerHealth, which guards on Schema::hasTable() like every other reader of
        // this table. Querying the model directly here meant /admin/queue - the one page written
        // to keep working on an install that has the code but not the migration - was the page
        // that 42S02'd on it.
        $lastTaskRunner = SchedulerHealth::lastTaskRunner();
        $lastTaskHost = $lastTaskRunner?->host;
        $lastTaskRail = $lastTaskRunner?->via;
        $schedulerHttpRailOnly = SchedulerHealth::isHttpRailOnly();

        [$scheduledTasks, $taskExceptions, $tasksReporting] = $this->taskHealth();

        // How much work is WAITING, as opposed to whether the runner is alive. Cached inside the
        // service: these are unindexed scans and this page is reloaded while watching something
        // drain, unlike /admin/usage where the same translation figures are computed live.
        $workBacklog = WorkBacklog::snapshot();
        $translationRate = WorkBacklog::translationRate();

        [$pendingByQueue, $pendingByClass, $pendingJobsTable] = $this->pendingJobs();

        $failedJobs = $this->failedJobs();

        $jobBatches = $this->jobBatches();

        // What the nightly look at the counts beside each event's sales found, if anything.
        $salesBooks = SalesBooksWatch::found();

        return compact(
            'salesBooks',
            'pendingJobsCount',
            'failedJobsCount',
            'jobBatchesCount',
            'oldestJobAge',
            'pendingByQueue',
            'pendingByClass',
            'pendingJobsTable',
            'failedJobs',
            'jobBatches',
            'schedulerLastRunAt',
            'schedulerStalled',
            'schedulerStaleMinutes',
            'schedulerRails',
            'cacheStore',
            'cacheStoreIsShared',
            'cacheHidesScheduler',
            'lastTaskActivityAt',
            'lastTaskHost',
            'lastTaskRail',
            'schedulerHttpRailOnly',
            'scheduledTasks',
            'taskExceptions',
            'tasksReporting',
            'workBacklog',
            'translationRate'
        );
    }

    private function jobCounts(): array
    {
        // Count totals
        $pendingJobsCount = DB::table('jobs')->count();
        $failedJobsCount = DB::table('failed_jobs')->count();
        $jobBatchesCount = DB::table('job_batches')->count();

        return [$pendingJobsCount, $failedJobsCount, $jobBatchesCount];
    }

    private function oldestDueJob()
    {
        // Oldest job that is actually DUE.
        //
        // available_at, not created_at, on BOTH the filter and the ordering. A delayed dispatch
        // (ReconcileBoostCampaign is +24h, the newsletter A/B winner is +winner_wait_hours) is
        // written with created_at = now, so filtering on created_at would report an hour-old
        // "stuck" job on a perfectly healthy queue. And ordering by id is not ordering by age once
        // any delay exists: a job queued an hour ago with delay(59m) becomes due AFTER one queued
        // fifty minutes ago with none, so id order would return the younger row and the banner
        // would under-report exactly the backlog it exists to detect.
        //
        // This runs once, on this page. AdminAlertService's jobs_stalled row asks the same question
        // with exists() rather than reusing this query, because it runs on every admin page render
        // and only needs a yes/no.
        $oldestPendingJob = DB::table('jobs')
            ->where('available_at', '<=', now()->timestamp)
            ->orderBy('available_at')
            ->first(['available_at']);
        $oldestJobAge = $oldestPendingJob ? Carbon::createFromTimestamp($oldestPendingJob->available_at) : null;

        return $oldestJobAge;
    }

    private function taskHealth(): array
    {
        // Per-task health. Ordered worst-first so the exceptions block reads top-down, then by
        // staleness, so the task that has been silent longest leads. Tasks that are a no-op on
        // this kind of install are left out, so the card does not vouch for work that never runs.
        $severity = ['failed' => 0, 'never_finished' => 1, 'overdue' => 2, 'running' => 3, 'ok' => 4, 'not_yet_run' => 5, 'unknown' => 6];
        $scheduledTasks = SchedulerHealth::tasks()
            ->filter(fn ($task) => SchedulerHealth::appliesHere($task->name))
            ->sortBy([
                fn ($a, $b) => ($severity[$a->state] ?? 9) <=> ($severity[$b->state] ?? 9), // @phpstan-ignore property.nonObject (sortBy() with a list of comparisons passes two rows)
                fn ($a, $b) => ($a->lastSeenAt->timestamp ?? 0) <=> ($b->lastSeenAt->timestamp ?? 0),
            ])
            ->values();
        $taskExceptions = $scheduledTasks->whereIn('state', ['failed', 'never_finished', 'overdue'])->values();
        $tasksReporting = $scheduledTasks->filter(fn ($t) => $t->row !== null)->count();

        return [$scheduledTasks, $taskExceptions, $tasksReporting];
    }

    /**
     * The jobs waiting, by queue, and the newest hundred by class and as the table prints them.
     */
    private function pendingJobs(): array
    {
        // Group pending jobs by queue
        $pendingByQueue = DB::table('jobs')
            ->select('queue', DB::raw('COUNT(*) as count'))
            ->groupBy('queue')
            ->orderByDesc('count')
            ->get();

        // Group pending jobs by class name
        $pendingJobs = DB::table('jobs')->orderByDesc('id')->limit(100)->get();
        $pendingByClass = $pendingJobs->groupBy(function ($job) {
            return $this->extractJobClassName($job->payload);
        })->map->count()->sortDesc();

        // Parse pending jobs for table
        $pendingJobsTable = $pendingJobs->map(function ($job) {
            return (object) [
                'id' => $job->id,
                'class_name' => $this->extractJobClassName($job->payload),
                'queue' => $job->queue,
                'attempts' => $job->attempts,
                'created_at' => Carbon::createFromTimestamp($job->created_at),
                'available_at' => Carbon::createFromTimestamp($job->available_at),
            ];
        });

        return [$pendingByQueue, $pendingByClass, $pendingJobsTable];
    }

    private function failedJobs()
    {
        // Failed jobs for table
        $failedJobs = DB::table('failed_jobs')->orderByDesc('failed_at')->limit(100)->get()->map(function ($job) {
            return (object) [
                'id' => $job->id,
                'uuid' => $job->uuid,
                'class_name' => $this->extractJobClassName($job->payload),
                'queue' => $job->queue,
                'exception' => $job->exception,
                'exception_excerpt' => Str::limit($job->exception, 200),
                'failed_at' => Carbon::parse($job->failed_at),
            ];
        });

        return $failedJobs;
    }

    private function jobBatches()
    {
        // Job batches
        $jobBatches = DB::table('job_batches')->orderByDesc('created_at')->limit(50)->get()->map(function ($batch) {
            $progress = $batch->total_jobs > 0
                ? round((($batch->total_jobs - $batch->pending_jobs) / $batch->total_jobs) * 100, 1)
                : 0;

            return (object) [
                'id' => $batch->id,
                'name' => $batch->name,
                'total_jobs' => $batch->total_jobs,
                'pending_jobs' => $batch->pending_jobs,
                'failed_jobs' => $batch->failed_jobs,
                'progress' => $progress,
                'created_at' => Carbon::createFromTimestamp($batch->created_at),
                'finished_at' => $batch->finished_at ? Carbon::createFromTimestamp($batch->finished_at) : null,
            ];
        });

        return $jobBatches;
    }

    /**
     * Extract the short class name from a job payload.
     */
    private function extractJobClassName(string $payload): string
    {
        $data = json_decode($payload, true);

        $className = $data['displayName'] ?? $data['data']['commandName'] ?? 'Unknown';

        return class_basename($className);
    }
}
