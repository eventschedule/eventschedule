<?php

namespace App\Http\Controllers;

use App\Console\Commands\RetryFailedJobs;
use App\Services\AdminAlertService;
use App\Services\SchedulerHealth;
use App\Services\WorkBacklog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminQueueController extends Controller
{
    /**
     * Display the admin queue management page.
     */
    public function queue()
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Count totals
        $pendingJobsCount = DB::table('jobs')->count();
        $failedJobsCount = DB::table('failed_jobs')->count();
        $jobBatchesCount = DB::table('job_batches')->count();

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

        // Per-task health. Ordered worst-first so the exceptions block reads top-down, then by
        // staleness, so the task that has been silent longest leads. Tasks that are a no-op on
        // this kind of install are left out, so the card does not vouch for work that never runs.
        $severity = ['failed' => 0, 'never_finished' => 1, 'overdue' => 2, 'running' => 3, 'ok' => 4, 'not_yet_run' => 5, 'unknown' => 6];
        $scheduledTasks = SchedulerHealth::tasks()
            ->filter(fn ($task) => SchedulerHealth::appliesHere($task->name))
            ->sortBy([
                fn ($a, $b) => ($severity[$a->state] ?? 9) <=> ($severity[$b->state] ?? 9),
                fn ($a, $b) => ($a->lastSeenAt?->timestamp ?? 0) <=> ($b->lastSeenAt?->timestamp ?? 0),
            ])
            ->values();
        $taskExceptions = $scheduledTasks->whereIn('state', ['failed', 'never_finished', 'overdue'])->values();
        $tasksReporting = $scheduledTasks->filter(fn ($t) => $t->row !== null)->count();

        // How much work is WAITING, as opposed to whether the runner is alive. Cached inside the
        // service: these are unindexed scans and this page is reloaded while watching something
        // drain, unlike /admin/usage where the same translation figures are computed live.
        $workBacklog = WorkBacklog::snapshot();
        $translationRate = WorkBacklog::translationRate();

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

        return view('admin.queue', compact(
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
        ));
    }

    /**
     * Re-measure the work backlog now.
     *
     * The counts are cached for WorkBacklog::CACHE_SECONDS because they are unindexed scans, which
     * leaves the nav's Refresh button appearing to do nothing for five minutes while an operator
     * watches a queue drain. This is the affordance that resolves that, and the card prints the
     * measurement age beside it so the cached number is never passed off as live.
     */
    public function queueRemeasure()
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        WorkBacklog::flush();

        return redirect()->route('admin.queue');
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

    /**
     * Retry a single failed job.
     */
    public function queueRetry($id)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // An operator retry is a statement that the underlying cause is fixed, so hand the job
        // a clean automatic-retry budget. Cleared before the call, not after: queue:retry can
        // throw on a payload whose models are gone, and the budget must be reset either way.
        RetryFailedJobs::forgetAttempts($id);

        try {
            Artisan::call('queue:retry', ['id' => [$id]]);
        } catch (ModelNotFoundException $e) {
            // queue:retry unserializes the payload to refresh retryUntil, so a job referencing
            // a deleted record throws here rather than on the worker. Never surface the raw
            // exception message.
            Log::warning('Failed job references a deleted record', ['id' => $id]);

            return redirect()->route('admin.queue')
                ->with('error', 'This job refers to a record that no longer exists, so it cannot be retried. Delete it instead.');
        } catch (\Exception $e) {
            Log::error('Failed to retry job', ['id' => $id, 'error' => $e->getMessage()]);

            return redirect()->route('admin.queue')->with('error', 'Failed to retry job.');
        }

        return redirect()->route('admin.queue')->with('success', 'Job queued for retry.');
    }

    /**
     * Delete a single failed job.
     */
    public function queueDelete($id)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        try {
            Artisan::call('queue:forget', ['id' => $id]);
            RetryFailedJobs::forgetAttempts($id);
        } catch (\Exception $e) {
            Log::error('Failed to delete job', ['id' => $id, 'error' => $e->getMessage()]);

            return redirect()->route('admin.queue')->with('error', 'Failed to delete job.');
        }

        return redirect()->route('admin.queue')->with('success', 'Failed job deleted.');
    }

    /**
     * Retry all failed jobs.
     */
    public function queueRetryAll()
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Deliberately NOT queue:retry --id=all. That unserializes each payload to refresh
        // retryUntil and aborts the whole run on the first one it cannot deserialize, so a
        // single job referencing a deleted record stopped Retry All from retrying anything.
        $uuids = DB::table('failed_jobs')->orderBy('failed_at')->pluck('uuid');

        $retried = 0;
        $skipped = 0;

        foreach ($uuids as $uuid) {
            // Same reset as the single-job button, for the same reason.
            RetryFailedJobs::forgetAttempts($uuid);

            try {
                Artisan::call('queue:retry', ['id' => [$uuid]]);
                $retried++;
            } catch (\Throwable $e) {
                Log::warning('Failed job could not be retried', ['id' => $uuid, 'error' => $e->getMessage()]);
                $skipped++;
            }
        }

        return redirect()->route('admin.queue')->with(
            'success',
            $skipped > 0
                ? "{$retried} jobs queued for retry, {$skipped} could not be retried (see the log)."
                : 'All failed jobs queued for retry.'
        );
    }

    /**
     * Clear all failed jobs.
     */
    public function queueClearFailed()
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        try {
            // Collected before the flush, forgotten after, so the retry budgets do not outlive
            // the rows they belong to.
            $uuids = DB::table('failed_jobs')->pluck('uuid');

            Artisan::call('queue:flush');

            foreach ($uuids as $uuid) {
                RetryFailedJobs::forgetAttempts($uuid);
            }
        } catch (\Exception $e) {
            Log::error('Failed to clear failed jobs', ['error' => $e->getMessage()]);

            return redirect()->route('admin.queue')->with('error', 'Failed to clear failed jobs.');
        }

        return redirect()->route('admin.queue')->with('success', 'All failed jobs cleared.');
    }

    /**
     * Flush all pending jobs.
     */
    public function queueFlushPending()
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        try {
            DB::table('jobs')->truncate();
        } catch (\Exception $e) {
            Log::error('Failed to flush pending jobs', ['error' => $e->getMessage()]);

            return redirect()->route('admin.queue')->with('error', 'Failed to flush pending jobs.');
        }

        return redirect()->route('admin.queue')->with('success', 'All pending jobs flushed.');
    }
}
