<?php

namespace App\Http\Controllers;

use App\Console\Commands\RetryFailedJobs;
use App\Services\Scheduler\WorkBacklog;
use App\View\Admin\QueuePage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

        return view('admin.queue', (new QueuePage)->load());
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
        } catch (ModelNotFoundException $e) { // @phpstan-ignore catch.neverThrown (queue:retry throws it when a job's model is gone)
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
