<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Services\Updates\BackgroundUpdate;
use App\Services\Updates\FetchedRelease;
use App\Services\Updates\OwnersFiles;
use App\Services\Updates\PublishedRelease;
use App\Services\Updates\ReleaseDownload;
use App\Services\Updates\ReleaseInstaller;
use App\Services\Updates\UpdateObstacle;
use App\Services\Updates\UpdatePreflight;
use App\Services\Updates\UpdateProgress;
use App\Services\Updates\UpdateStopped;
use Codedge\Updater\Models\Release;
use Codedge\Updater\UpdaterManager;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Single owner of everything the selfhost self-updater needs to know: which version is
 * installed, which one GitHub has, whether that means an update is available, and how to
 * apply one.
 *
 * It exists because those four questions used to be answered in four places
 * (ProfileController, AppController, the app:update command and a Blade partial), each with
 * its own cache TTL and its own idea of what a failed lookup means.
 */
class AppUpdateService
{
    /**
     * Where the latest released version is cached. Deliberately the same key the older code
     * used, so an install that upgrades mid-TTL keeps its warm value.
     */
    public const CACHE_KEY = 'version_available';

    /**
     * When the cached value was last refreshed from GitHub.
     */
    public const CHECKED_AT_KEY = 'version_available_checked_at';

    /** What GitHub said of that release: its zip's name, size and checksum (cachedRelease()). */
    public const RELEASE_KEY = 'app_update.release';

    /**
     * Longer than the daily app:check-version cadence on purpose. At the old one hour the
     * admin badge would have been absent for twenty-three hours out of every twenty-four,
     * because nothing but a page view ever warmed the key.
     */
    public const CACHE_SECONDS = 90000; // 25 hours

    /**
     * How long a failed lookup is remembered. Unauthenticated GitHub allows 60 calls an
     * hour, so once it starts rejecting, not caching the failure means every render pays a
     * blocking request that is guaranteed to fail. Same reasoning as GitHubUtils::getStars().
     */
    public const FAILURE_CACHE_SECONDS = 300;

    /**
     * The PHP version each process that runs this install was last seen on, beyond the one
     * applying an update: the cron scheduler (usually the command-line PHP), the HTTP cron and
     * the website (the web server's). A server's two PHPs are often not the same version, and a
     * release that needs a newer one than either stops that side on boot.
     */
    public const PHP_SEEN_KEY = 'app_update.php_seen.';

    /**
     * How long an update may say nothing while it backs up or copies before app:update takes it for
     * killed (takeOverKilled()). Copying a whole release takes seconds; the page says it has not been
     * heard from after as long (progressForPage()).
     */
    public const TAKE_OVER_AFTER_SECONDS = 600;

    /** The version putBackOwnersFiles() last looked at. */
    public const OWNERS_FILES_KEY = 'app_update.owners_files_checked';

    /** The installed state finishUpdate() last saw through, and one it failed on (see there). */
    public const FINISHED_KEY = 'app_update.finished_version';

    public const FAILED_KEY = 'app_update.finish_failed';

    /** Held by whatever copies a release in or finishes one, so two never migrate at once. */
    public const LOCK_KEY = 'app_update.finished_version.lock';

    /**
     * Held for the whole of one update, from asking GitHub to the migrations, whatever started it
     * (either page, app:update): a second click finds it taken and is answered at once.
     */
    public const RUNNING_KEY = 'app_update.running';

    /** When the update holding RUNNING_KEY started, for the pages (updateRunningSince()). */
    public const RUNNING_SINCE_KEY = 'app_update.running_since';

    /**
     * Longer than a slow download of the release, the copy and the migrations take together. An
     * update killed outright (a SIGKILL, a restart) skips its `finally`, and this is how long its
     * locks then stand in the way of the next one.
     */
    public const UPDATE_LOCK_SECONDS = 3600;

    /** The version an update just copied in, while this server catches up with it (justInstalled()). */
    public const JUST_INSTALLED_KEY = 'app_update.just_installed';

    public const JUST_INSTALLED_SECONDS = 3600;

    /** The session key an update refused for unwritable files is flashed under (blockedForPage()). */
    public const BLOCKED_FLASH = 'app_update_blocked';

    /**
     * What the pages' walk of every file found (pageFilesCheck()), kept for FILES_CHECK_SECONDS:
     * a fix on the server shows when it runs out, or at once with Check again (forgetFilesCheck()).
     * The installed version is part of the key, so an update starts a new one.
     */
    public const FILES_CHECK_KEY = 'app_update.files_check.';

    public const FILES_CHECK_SECONDS = 300;

    /**
     * Who hid the dashboard's update card, and for which version: a Setting holding a JSON object
     * of user id to version (hideCardFor()). A row of the settings table, not a column of users,
     * and not the cache, which `cache:clear` empties.
     */
    public const CARD_HIDDEN_SETTING = 'app_update_card_hidden';

    /** Set when an in-place update could not clear its caches: the next finish clears them. */
    public const CLEAR_KEY = 'app_update.caches_stale';

    /**
     * Where the updater package remembers the newest version it found (its UseVersionFile trait,
     * on the default disk). See forgetPackageVersionFile().
     */
    public const PACKAGE_VERSION_FILE = 'self-updater-new-version';

    /**
     * Seconds each runner's PHP is kept: the two crons tick every minute, so two days, and a rail
     * that was retired cannot hold an update back for good; the website is seen when somebody opens
     * the update pages or updates from the browser, so a month.
     */
    public const PHP_RUNNERS = ['scheduler' => 172800, 'http_cron' => 172800, 'web' => 2592000];

    /** How long an update waits for a finish in progress (finishUpdate()) before giving up. */
    protected int $lockWaitSeconds = 120;

    /**
     * Seconds a page's walk of the files may take before it stops (pageFilesCheck()): a server
     * with a slow disk, or an install that has grown a large storage folder, must not hold the page
     * up. The click walks every file whatever it takes.
     */
    protected float $filesCheckBudget = 8.0;

    /** The locks an update of this process holds (diedUnderWay()). */
    private ?Lock $runningLock = null;

    private ?Lock $finishLock = null;

    private ?UpdateProgress $progress = null;

    /** Set by firstUnwritablePath() when it ran out of time before it had seen every file. */
    protected bool $walkCutShort = false;

    /**
     * The version this install is running, per the config file the release zip ships.
     */
    public function versionInstalled(): string
    {
        return (string) config('self-update.version_installed');
    }

    /**
     * The latest released version, read from cache only. Never makes an outbound request, so
     * it is safe on paths that run for every page render (the admin nav badge composer).
     *
     * Returns null for "unknown", which covers both a cache miss and a cached failure.
     */
    public function cachedVersionAvailable(): ?string
    {
        $cached = cache()->get(self::CACHE_KEY);

        // false is the failure marker written below. Legacy installs may also hold the
        // 'Error: failed to check version' string the old ProfileController wrote straight
        // into the view, which must never be treated as a version number.
        if (! is_string($cached) || $cached === '' || str_starts_with($cached, 'Error')) {
            return null;
        }

        return $cached;
    }

    /**
     * The latest released version, hitting GitHub when the cache is cold or $refresh is set.
     * Returns null when the lookup fails.
     */
    public function versionAvailable(UpdaterManager $updater, bool $refresh = false): ?string
    {
        if (! $refresh) {
            if ($cached = $this->cachedVersionAvailable()) {
                return $cached;
            }

            // A cached failure is honoured for its full window, so a rate-limited GitHub is
            // asked once per FAILURE_CACHE_SECONDS rather than once per page load.
            if (cache()->get(self::CACHE_KEY) === false) {
                return null;
            }
        }

        // GitHub's answer, never the package's own memory of an earlier one.
        $this->forgetPackageVersionFile();

        try {
            $release = $this->latestRelease($updater);
            $version = $release->version;
        } catch (\Exception $e) {
            report($e);
            cache()->put(self::CACHE_KEY, false, self::FAILURE_CACHE_SECONDS);

            return null;
        }

        if ($version === '') {
            cache()->put(self::CACHE_KEY, false, self::FAILURE_CACHE_SECONDS);

            return null;
        }

        cache()->put(self::CACHE_KEY, $version, self::CACHE_SECONDS);
        cache()->put(self::CHECKED_AT_KEY, now()->timestamp, self::CACHE_SECONDS);
        cache()->put(self::RELEASE_KEY, $release->toArray(), self::CACHE_SECONDS);

        return $version;
    }

    /** The release the cached version is, with what GitHub said of its zip when it did; from cache alone. */
    public function cachedRelease(): ?PublishedRelease
    {
        $version = $this->cachedVersionAvailable();
        $release = cache()->get(self::RELEASE_KEY);

        if ($version === null) {
            return null;
        }

        return is_array($release) && ($release['version'] ?? null) === $version ? PublishedRelease::fromArray($release) : new PublishedRelease($version);
    }

    /**
     * What stands in the way of the update the pages offer, before the click (UpdatePreflight): null
     * when nothing does, none is waiting or one is running.
     */
    public function obstacleForPage(): ?UpdateObstacle
    {
        return ! $this->isUpdateAvailable() || $this->updateRunningSince() !== null ? null : $this->obstacleTo($this->cachedRelease());
    }

    /** Whether the update waiting is a click away, as far as can be told at a glance: for the dashboard. */
    public function isOneClick(): bool
    {
        return $this->obstacleForPage() === null && (app(BackgroundUpdate::class)->available() || $this->filesBlocked(thorough: false) === null);
    }

    private function obstacleTo(PublishedRelease $release): ?UpdateObstacle
    {
        return app(UpdatePreflight::class)->obstacle($release, $this->oldestOf($this->phpRuntimes()), $this->downloadFolders());
    }

    /** Where a release may be downloaded to. @return list<string> */
    private function downloadFolders(): array
    {
        return array_values(array_filter([(string) config('self-update.repository_types.'.config('self-update.default').'.download_path'), storage_path('app/update-download')]));
    }

    /**
     * When the cached version was last refreshed, or null if it never has been.
     */
    public function lastCheckedAt(): ?Carbon
    {
        $timestamp = cache()->get(self::CHECKED_AT_KEY);

        return is_int($timestamp) ? Carbon::createFromTimestamp($timestamp) : null;
    }

    /**
     * Whether a newer release exists, from cache alone.
     *
     * An unknown available version is NOT an update. The old code compared the two strings
     * with !=, so a failed lookup (which wrote the literal 'Error: failed to check version'
     * into the value) rendered an Update button during any GitHub outage.
     *
     * version_compare rather than !=, so an install running ahead of the latest release - a
     * developer on main - is not told to downgrade.
     */
    public function isUpdateAvailable(): bool
    {
        $available = $this->cachedVersionAvailable();

        if ($available === null) {
            return false;
        }

        return version_compare(
            $this->normalize($this->justInstalled() ?? $this->versionInstalled()),
            $this->normalize($available),
            '<'
        );
    }

    /**
     * The version an update copied in within the last hour, while this server still reports an
     * older one, or null. Right after the copy a cached config the clear could not remove, or PHP's
     * opcache holding the old config file, keeps the old version for a while, and the pages offered
     * the same update again.
     */
    public function justInstalled(): ?string
    {
        $version = Cache::get(self::JUST_INSTALLED_KEY);

        if (! is_string($version) || $version === '') {
            return null;
        }

        return version_compare($this->normalize($version), $this->normalize($this->versionInstalled()), '>') ? $version : null;
    }

    /**
     * A website whose PHP never looks at its files again (opcache.validate_timestamps=0) goes on
     * running the version before an update the scheduler installed, which cannot tell it: the first
     * page to notice does, once a minute while there is something to notice (justInstalled()).
     */
    public function readNewFiles(): void
    {
        if ($this->justInstalled() !== null && Cache::add(self::JUST_INSTALLED_KEY.'.read', 1, 60)) {
            $this->resetCompiled();
        }
    }

    protected function resetCompiled(): void
    {
        if (! app()->runningInConsole() && function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /**
     * The release notes on GitHub, where every release is published: one version's, or the list.
     * From the repository the updater downloads from, so a fork's install links its own.
     */
    public function releaseNotesUrl(?string $version = null): string
    {
        $github = config('self-update.repository_types.github');
        $url = 'https://github.com/'.rawurlencode((string) ($github['repository_vendor'] ?? 'eventschedule')).'/'.rawurlencode((string) ($github['repository_name'] ?? 'eventschedule')).'/releases';

        return $version === null || $version === '' ? $url : $url.'/tag/'.rawurlencode($version);
    }

    /** When the update that is running now started, or null when none is. */
    public function updateRunningSince(): ?Carbon
    {
        $timestamp = Cache::get(self::RUNNING_SINCE_KEY);

        return is_int($timestamp) ? Carbon::createFromTimestamp($timestamp) : null;
    }

    /**
     * Update, pressed on a page: handed to the scheduler where it runs (BackgroundUpdate), which
     * answers ['status' => 'queued', ...] at once, and otherwise run here and now (performUpdate()).
     */
    public function startUpdate(UpdaterManager $updater): array
    {
        $background = app(BackgroundUpdate::class);
        $available = $this->cachedVersionAvailable();

        // Anything in the way is said by the update itself, now, and not by one a minute from now.
        $handedOver = $this->updateRunningSince() === null && ($background->pending()
            || ($this->isUpdateAvailable() && $available !== null && $background->available() && $this->obstacleForPage() === null
                && $background->ask($this->versionInstalled(), $available)));

        return $handedOver ? ['status' => 'queued', 'message' => __('messages.app_update_queued')] : $this->performUpdate($updater);
    }

    /**
     * Download and apply the latest release, run migrations, then clear the caches the
     * updater cannot reach.
     *
     * Returns ['status' => 'updated'|'up_to_date'|'error', 'message' => string], and on an
     * error a 'detail' for the console. Each step is recorded as it starts (UpdateProgress), for
     * the page that is watching and for $onStep.
     *
     * @param  \Closure(string, array): void|null  $onStep
     */
    public function performUpdate(UpdaterManager $updater, bool $forConsole = false, ?\Closure $onStep = null): array
    {
        // One update at a time. A second click while one ran (or app:update beside the page) used
        // to start a second download, wait on the finish lock and copy the same release over the
        // first; it is answered at once instead, before anything is asked of GitHub.
        $running = Cache::lock(self::RUNNING_KEY, self::UPDATE_LOCK_SECONDS);

        try {
            if (! $running->get()) {
                return ['status' => 'error', 'message' => __('messages.app_update_already_running'), 'detail' => 'Another update is already running. Nothing was changed; wait for it to finish.'];
            }

            Cache::put(self::RUNNING_SINCE_KEY, now()->timestamp, self::UPDATE_LOCK_SECONDS);
        } catch (\Exception $e) {
            report($e);

            return ['status' => 'error', 'message' => __('messages.error'), 'detail' => $e->getMessage()];
        }

        // After the installer has put the files back, which a fatal error leaves to a shutdown
        // function too: one registered while those run goes after them all.
        $this->runningLock = $running;
        register_shutdown_function(fn () => register_shutdown_function(fn () => $this->diedUnderWay()));

        try {
            if (! $forConsole) {
                $this->outliveTheRequest();
            }

            // A file left by an earlier attempt would answer for GitHub (forgetPackageVersionFile()).
            $this->forgetPackageVersionFile();

            $this->progress()->start('checking', ['from' => $this->versionInstalled()], $onStep);
            app(BackgroundUpdate::class)->forget();
            $result = $this->applyUpdate($updater, $forConsole);
            $this->recordEnd($result);

            return $result;
        } finally {
            // A copy that went through deleted it already; any other exit must not leave it.
            $this->forgetPackageVersionFile();

            try {
                Cache::forget(self::RUNNING_SINCE_KEY);
                $running->release();
                $this->runningLock = null;
            } catch (\Throwable $e) {
                // The lock expires on its own (UPDATE_LOCK_SECONDS); the result still goes back.
            }
        }
    }

    /**
     * An update killed while it backed up or copied (a server restarted, a `kill -9`), taken over by
     * the command that is about to run another: its locks are let go, and the version it was
     * installing is returned; null when no update holds them, or the one that does may still be
     * working. Killed from outside, an update never lets go of its locks and they stand for an hour
     * (UPDATE_LOCK_SECONDS), while half its files may be in and every page a 500; running it again
     * completes it from what it kept (ReleaseInstaller::backUp()). Only for the command line, which
     * somebody runs on purpose: a page that loads cannot tell a dead copy from a slow one any better.
     */
    public function takeOverKilled(): ?string
    {
        $running = Cache::lock(self::RUNNING_KEY, self::UPDATE_LOCK_SECONDS);

        if ($running->get()) {
            $running->release();

            return null;
        }

        $progress = $this->progress()->current();

        if ($progress === null || ! in_array($progress['step'], ['backing_up', 'copying'], true)
            || time() - $progress['at'] < self::TAKE_OVER_AFTER_SECONDS
            || ($progress['from'] ?? null) !== $this->versionInstalled()) {
            return null;
        }

        $running->forceRelease();
        Cache::lock(self::LOCK_KEY, 1)->forceRelease();
        Cache::forget(self::RUNNING_SINCE_KEY);

        return (string) ($progress['to'] ?? '');
    }

    /**
     * From a browser the download (about half a gigabyte), the copy and the migrations outlast
     * max_execution_time, and a browser that gives up, or a proxy that answers 504, must not stop
     * PHP half way through the copy. The command line has no time limit and no browser.
     */
    protected function outliveTheRequest(): void
    {
        // A host that disables a function leaves it undefined, which @ does not cover.
        foreach (['set_time_limit' => 0, 'ignore_user_abort' => true] as $function => $argument) {
            if (function_exists($function)) {
                @$function($argument);
            }
        }
    }

    /**
     * PHP itself stopped an update (a fatal error, which skips every finally): its locks are let go,
     * or nothing could finish the migrations of files that are already in. An update killed from
     * outside never gets here, and its locks stand for their hour (UPDATE_LOCK_SECONDS).
     */
    protected function diedUnderWay(): void
    {
        try {
            $this->finishLock?->release();
            Cache::forget(self::RUNNING_SINCE_KEY);
            $this->runningLock?->release();
        } catch (\Throwable $e) {
        }

        $this->finishLock = $this->runningLock = null;
    }

    protected function progress(): UpdateProgress
    {
        return $this->progress ??= app(UpdateProgress::class);
    }

    /** How an update ended, for the page that is watching it. */
    private function recordEnd(array $result): void
    {
        match (true) {
            $result['status'] === 'up_to_date' => $this->progress()->clear(),
            $result['status'] === 'error' => $this->progress()->end('failed', $result['key'] ?? 'messages.app_update_failed', $result['with'] ?? []),
            ! empty($result['unfinished']) => $this->progress()->step('finishing'),
            default => $this->progress()->end('done'),
        };
    }

    /**
     * How far the update that is running has got, or how the last one ended, as the pages show it;
     * null when there is nothing to say. `step` is one of UpdateProgress::STEPS while it is
     * `active`, then 'done' or 'failed' with the `message`.
     *
     * @return array{active: bool, step: string, label: string, detail: string, percent: int|null, message: string, from: string, to: string}|null
     */
    public function progressForPage(): ?array
    {
        $progress = config('app.is_nexus') ? null : $this->progress()->current();

        if ($progress === null) {
            // Running all the same: begun by the version before this one, which says no more.
            return config('app.is_nexus') || $this->updateRunningSince() === null ? null : [
                'active' => true, 'step' => 'checking', 'label' => __('messages.app_update_in_progress'), 'detail' => '', 'percent' => null, 'message' => '', 'from' => '', 'to' => '',
            ];
        }

        $step = $progress['step'];
        $from = (string) ($progress['from'] ?? '');
        $to = (string) ($progress['to'] ?? '');
        $key = (string) ($progress['key'] ?? '');
        $with = (array) ($progress['with'] ?? []);
        $quiet = time() - $progress['at'];
        $installed = $this->versionInstalled();

        if ($step === 'finishing') {
            // The next process runs the migrations (finishUpdate()); this is how they stand.
            $unfinished = $this->unfinishedUpdate();

            if ($unfinished === null) {
                $step = 'done';
            } elseif ($unfinished['state'] === 'failed') {
                [$step, $key, $with] = ['failed', 'messages.app_update_unfinished_failed', ['version' => $to]];
                $from = $installed;
            } elseif ($quiet > 600) {
                return null;
            }
        } elseif ($step === 'queued') {
            if (! app(BackgroundUpdate::class)->pending()) {
                [$step, $key] = ['failed', 'messages.app_update_not_picked_up'];
            }
        } elseif (in_array($step, UpdateProgress::STEPS, true) && $this->updateRunningSince() === null && $quiet > 30) {
            // Killed: nothing holds the lock an update holds, and nobody said how it ended.
            [$step, $key] = ['failed', 'messages.app_update_interrupted'];
        }

        // Of a version that is not the one here (updated since by hand), there is nothing to say.
        if (($step === 'done' && $this->normalize($to) !== $this->normalize($installed)) || ($step === 'failed' && $from !== $installed)) {
            return null;
        }

        $active = in_array($step, UpdateProgress::STEPS, true);
        $total = (int) ($progress['total'] ?? 0);
        $done = (int) ($progress['done'] ?? 0);
        $downloading = $step === 'downloading' && $total > 0;
        // "112 MB" reads left to right in a right-to-left sentence too (isolate marks: it is text).
        $ltr = fn (string $size) => "\u{2066}".$size."\u{2069}";

        return [
            'active' => $active,
            'step' => $step,
            'label' => $active ? __('messages.app_update_step_'.$step) : '',
            'detail' => match (true) {
                $active && $quiet > 600 => __('messages.app_update_quiet', ['time' => Carbon::createFromTimestamp($progress['at'])->diffForHumans()]),
                $downloading => __('messages.app_update_downloaded_of', ['done' => $ltr(UpdatePreflight::megabytes($done)), 'total' => $ltr(UpdatePreflight::megabytes($total))]),
                default => '',
            },
            'percent' => $downloading ? min(100, intdiv($done * 100, $total)) : null,
            'message' => $step === 'failed' ? __($key ?: 'messages.app_update_failed', $with) : '',
            'from' => $from,
            'to' => $to,
        ];
    }

    /** performUpdate()'s work, from asking GitHub to the migrations. */
    protected function applyUpdate(UpdaterManager $updater, bool $forConsole): array
    {
        $fetched = null;

        try {
            $published = $this->newerRelease($updater);

            if ($published === null) {
                return ['status' => 'up_to_date', 'message' => __('messages.no_new_version_available')];
            }

            $versionAvailable = $published->version;
            $this->progress()->step('checking', ['to' => $versionAvailable]);

            if (! app()->runningInConsole()) {
                self::recordPhp('web');
            }

            // From the download to the last migration, a scheduler tick must not finish an update at
            // the same time (finishUpdate() takes the same lock): it would run the migrations beside
            // these, or see the new version beside half its migration files. Taken before the
            // download, so an update that has to wait downloads nothing it then throws away.
            $lock = Cache::lock(self::LOCK_KEY, self::UPDATE_LOCK_SECONDS);

            try {
                $lock->block($this->lockWaitSeconds);
                $this->finishLock = $lock;
            } catch (LockTimeoutException $e) {
                unset($lock);

                return ['status' => 'error', 'key' => 'messages.app_update_already_running', 'message' => __('messages.app_update_already_running'), 'detail' => 'An earlier update is still being finished. Nothing was changed; try again in a few minutes.'];
            }

            // Before anything is downloaded: an install that is not updated from here, a PHP too old
            // for the release, a disk without room; and a copy this process could not make.
            if ($obstacle = $this->obstacleTo($published)) {
                throw new UpdateStopped($obstacle->key, $obstacle->detail, $obstacle->with);
            }

            if ($refused = $this->refusedUnwritable($forConsole)) {
                return $refused;
            }

            // Downloaded, checked and unpacked; nothing of the install is touched yet.
            $fetched = $this->fetchRelease($updater, $published);

            if ($refused = $this->refusedForPhp($fetched->folder, $versionAvailable)) {
                return $refused;
            }

            if ($refused = $this->installRelease($fetched->folder, $versionAvailable, $forConsole, $fetched->discard(...))) {
                return $refused;
            }

            // The owner's edited files it did not write (OwnersFiles), to tell them.
            $kept = $this->keptFiles;

            // The files are in, whatever the migrations below do (justInstalled()).
            Cache::put(self::JUST_INSTALLED_KEY, $versionAvailable, self::JUST_INSTALLED_SECONDS);

            $unfinished = $this->finishInPlace($versionAvailable);

            // The installed version this process is holding is the pre-update one, so the
            // comparison would keep reporting an update until the next request re-reads the
            // config the release just replaced. Drop the key instead of leaving it to lie.
            cache()->forget(self::CACHE_KEY);
            cache()->forget(self::CHECKED_AT_KEY);

            // The message says only which version is in: the page an update lands on finishes the
            // rest before it draws, and says how it stands (unfinishedUpdate()). Flashed in green
            // with words saying it had not finished, it was usually wrong by the time it showed.
            if ($unfinished !== null) {
                return [
                    'status' => 'updated',
                    'kept' => $kept, 'to' => $versionAvailable,
                    'unfinished' => true,
                    'message' => __('messages.app_updated_to', ['version' => $versionAvailable]),
                    'detail' => 'The files of '.$versionAvailable.' are in, but its migrations and cache clears failed here ('
                        .get_class($unfinished).': '.substr($unfinished->getMessage(), 0, 500).'). '
                        .(self::finishes() ? 'The next scheduler run finishes them, as does opening App Update; to finish now, run' : 'This install does not finish its own updates (a git checkout), so run')
                        .' php artisan migrate --force, then php artisan config:clear.',
                ];
            }

            return ['status' => 'updated', 'kept' => $kept, 'to' => $versionAvailable, 'message' => __('messages.app_updated_to', ['version' => $versionAvailable])];
        } catch (UpdateStopped $e) {
            Log::warning('App update: '.$e->getMessage());

            return ['status' => 'error', 'key' => $e->key, 'with' => $e->with, 'message' => __($e->key, $e->with), 'detail' => $e->getMessage()];
        } catch (\Throwable $e) {
            report($e);

            // 'message' is user-facing and stays generic per the repo's rule on never
            // surfacing raw exception text; 'detail' is for the console only.
            return ['status' => 'error', 'message' => __('messages.app_update_failed'), 'detail' => $e->getMessage()];
        } finally {
            $fetched?->discard();

            if (isset($lock)) {
                $lock->release();
                $this->finishLock = null;
            }
        }
    }

    /**
     * What the last installRelease() left of the owner's edited files (OwnersFiles::record()).
     *
     * @var list<array{path: string, changed: bool, copy: string}>
     */
    protected array $keptFiles = [];

    /**
     * The unpacked release in place of the version that is installed (ReleaseInstaller), every file
     * it replaces kept first and put back if it stops part way. Null when it is in, with the owner's
     * edited files it left alone in $keptFiles; the refusal when a file it has to write cannot be,
     * with nothing replaced.
     */
    protected function installRelease(string $folder, string $version, bool $forConsole, \Closure $makeRoom): ?array
    {
        $this->keptFiles = [];
        $installer = new ReleaseInstaller(base_path(), $folder, array_values((array) config('self-update.exclude_folders', [])), storage_path('app/update-backup'));

        // The walk before the download asked every file of the install; this asks exactly what will
        // be written, and is the last moment nothing has been. The cached version is kept: the
        // update is still waiting.
        if (($path = $installer->firstBlocked()) !== null) {
            return $this->refusedAt($path, $forConsole);
        }

        $room = app(UpdatePreflight::class)->freeSpace(base_path());

        if ($room !== null && $room < $installer->bytesNeeded()) {
            $sizes = ['needed' => UpdatePreflight::megabytes($installer->bytesNeeded()), 'free' => UpdatePreflight::megabytes($room)];

            throw new UpdateStopped('messages.app_update_no_room', 'Installing it needs '.$sizes['needed'].' free in '.base_path().', which has '.$sizes['free'].'.', $sizes);
        }

        $this->progress()->step('backing_up');

        try {
            // Unless every file is already in (a server that still reads the old version ran it
            // again): what the first time kept is the version before, and stays.
            if ($installer->plan() !== []) {
                $installer->backUp($this->versionInstalled(), $version);
            }
        } catch (\Throwable $e) {
            throw new UpdateStopped('messages.app_update_backup_failed', 'The installed version could not be kept in '.storage_path('app/update-backup').' first: '.$e->getMessage());
        }

        // The old version's, which a release never replaces (bootstrap/cache is the install's). Left
        // for clearStaleCaches() alone, a package the release dropped was still in the package list
        // of the next process to start, which could then not start at all.
        $caches = [app()->getCachedConfigPath(), app()->getCachedRoutesPath(), app()->getCachedEventsPath(), app()->getCachedPackagesPath(), app()->getCachedServicesPath()];

        $this->progress()->step('copying');

        if ($installer->plan() !== []) {
            $installer->copyIn($makeRoom);
        }

        foreach ($caches as $cache) {
            @unlink($cache);
        }

        $this->keptFiles = OwnersFiles::in($folder)->record($installer->kept(), $folder, storage_path('app/update-backup'), $this->versionInstalled(), $version);

        return null;
    }

    /**
     * The new version's migrations and the cache clears, right after its files went in; what stopped
     * them, or null.
     *
     * The files are in, but this process still holds the classes it had loaded from the old vendor/,
     * and the new ones it loads from here on expect their own neighbours. Moving from Laravel 11 to
     * 12 that broke the first migration (12's Blueprint asked 11's MySqlBuilder for a property it
     * never had), after every file had been replaced. So a failure here is caught, not reported
     * (reporting loads new classes too, and Sentry failed the same way), and finishUpdate()
     * completes it from the next process: the scheduler's next tick, or the App Update page.
     */
    private function finishInPlace(string $version): ?\Throwable
    {
        $this->progress()->step('migrating');

        try {
            Artisan::call('migrate', ['--force' => true]);

            $this->clearStaleCaches();

            // Done here, so the next tick does not clear the caches again (and with them an
            // `optimize` the admin runs straight after the update).
            Cache::forever(self::FINISHED_KEY, self::marker($version));

            return null;
        } catch (\Throwable $stopped) {
            // Left to finishUpdate(), which runs in a process that loaded one framework. Told to
            // PHP's own log, which loads nothing, and to whoever pressed Update.
            @error_log('Event Schedule '.$version.': the update was installed but did not finish ('.get_class($stopped).': '.$stopped->getMessage().'). The scheduler finishes it.');

            // The marker this process may hold is the old version's, which a stale cached config
            // would read again in the next process: forget it, and say the caches are dirty. The
            // cache store is safe to use here (its classes are loaded).
            try {
                Cache::forget(self::FINISHED_KEY);
                Cache::forever(self::CLEAR_KEY, 1);
            } catch (\Throwable $e) {
            }

            return $stopped;
        }
    }

    /** Whether releases come from GitHub's list of them, which is every install that did not say otherwise. */
    protected static function usesGithubReleases(): bool
    {
        return config('self-update.default') === 'github' && blank(config('self-update.repository_types.github.use_branch'));
    }

    /** The newest release, when it is newer than what is installed; null when there is nothing to do. */
    protected function newerRelease(UpdaterManager $updater): ?PublishedRelease
    {
        if (! self::usesGithubReleases()) {
            return $updater->source()->isNewVersionAvailable() ? new PublishedRelease((string) $updater->source()->getVersionAvailable()) : null;
        }

        $release = $this->latestRelease($updater);

        return version_compare($this->normalize($this->versionInstalled()), $this->normalize($release->version), '<') ? $release : null;
    }

    /** The newest release there is, newer than this install or not. Asks GitHub. */
    private function latestRelease(UpdaterManager $updater): PublishedRelease
    {
        if (! self::usesGithubReleases()) {
            return new PublishedRelease((string) $updater->source()->getVersionAvailable());
        }

        $response = $updater->source()->getReleases();

        return PublishedRelease::newest($response->json(), (string) config('self-update.repository_types.github.package_file_name'))
            ?? throw new UpdateStopped('messages.version_check_failed', 'GitHub answered '.$response->status().' and no list of releases.');
    }

    /** The release, downloaded, checked (ReleaseDownload) and unpacked. */
    protected function fetchRelease(UpdaterManager $updater, PublishedRelease $published): FetchedRelease
    {
        if (self::usesGithubReleases()) {
            $token = (string) config('self-update.repository_types.github.private_access_token');

            return ReleaseDownload::in(app(UpdatePreflight::class)->withRoom($this->downloadFolders(), $published->size))
                ->fetch($published, $token === '' ? [] : ['Authorization' => 'Bearer '.$token], $this->progress());
        }

        // GitLab, Gitea, a server of somebody's own, a branch: the package downloads those.
        $this->progress()->step('downloading');
        $release = $updater->source()->fetch($published->version);
        $fetched = new FetchedRelease(createFolderFromFile((string) $release->getStoragePath()), function () use ($release) {
            try {
                $this->forgetFetchedRelease($release);
            } catch (\Exception $e) {
                report($e);
            }
        });

        try {
            ReleaseDownload::assertHolds($fetched->folder, $published->version);
        } catch (UpdateStopped $e) {
            $fetched->discard();

            throw $e;
        }

        return $fetched;
    }

    /**
     * A release (unpacked in $folder) built for a newer PHP than this server runs, refused, or null.
     * Nothing of the install is replaced yet. Copied in, it would stop the app on its next boot
     * (Composer's platform check).
     */
    protected function refusedForPhp(string $folder, string $versionAvailable): ?array
    {
        $required = $this->phpRequiredBy($folder);
        $runtimes = $this->phpRuntimes();
        $oldest = $this->oldestOf($runtimes);

        if ($required !== null && version_compare($oldest, $required, '<')) {
            $seen = collect($runtimes)->map(fn ($version, $where) => str_replace('_', ' ', $where).' '.$version)->implode(', ');

            return [
                'status' => 'error',
                'key' => 'messages.app_update_needs_newer_php',
                'with' => $with = ['version' => $versionAvailable, 'required' => $required, 'current' => $oldest],
                'message' => __('messages.app_update_needs_newer_php', $with),
                'detail' => $versionAvailable.' needs PHP '.$required.' or newer, and this install runs on PHP '.$seen
                    .'. Nothing was changed. Upgrade PHP for both the web server and the cron job, then run the update again.'
                    .(isset($runtimes['web_assumed'])
                        ? ' The web server\'s PHP has not been seen in the last month, so it is taken to be the oldest this version allows: open Settings > App Update in a browser first if it is newer.'
                        : ''),
            ];
        }

        return null;
    }

    /**
     * An install this process cannot write, refused before anything is downloaded, or null. The
     * guide's permissions step makes only storage, bootstrap and public writable for the web
     * server, so every install that followed it was refused, and only after the release (about
     * half a gigabyte) had been downloaded and extracted, with a message that named neither the
     * files nor the user. The cached version is kept: the update is still waiting.
     */
    protected function refusedUnwritable(bool $forConsole): ?array
    {
        $blocked = $this->filesBlocked();

        return $blocked === null ? null : $this->refusedAt($blocked['path'], $forConsole);
    }

    /** The refusal for a file or folder this process may not write. */
    protected function refusedAt(string $path, bool $forConsole): array
    {
        $blocked = $this->blockedAt($path);

        // What the pages say stands in the way, with the commands, until they look again. Not when
        // it was the command line that could not: that is another user.
        if (! $forConsole) {
            Cache::put(self::FILES_CHECK_KEY.$this->versionInstalled(), ['blocked' => $blocked, 'complete' => true, 'checked_at' => now()->timestamp], self::FILES_CHECK_SECONDS);
        }

        return [
            'status' => 'error',
            // Anybody signed in may be watching on an install with no admin: no path.
            'key' => 'messages.app_update_files_not_writable',
            'message' => __('messages.app_update_cannot_write', ['user' => $blocked['user'], 'path' => $blocked['path']]),
            'blocked' => $blocked,
            'detail' => ($forConsole ? 'This command runs as ' : 'The website runs as ').$blocked['user'].', which cannot write to '.$blocked['path']
                .'. Nothing was changed. The update replaces every file under '.base_path()
                .($forConsole
                    ? ', so run it as root (sudo php artisan app:update), then give the web server its folders back with the chown from the installation guide\'s file permissions step.'
                    : ': give that user the app\'s files ('.$blocked['own'].'), or update on the server as root ('.$blocked['root'].').'),
        ];
    }

    /**
     * What stops this process from replacing the app's files, or null when nothing does: the first
     * path it cannot write, the user and group it runs as, and two commands to copy. `own` gives
     * that user the app's files, so the button works from then on; `root` updates on the server as
     * root and hands the web server back the folders the guide gives it, keeping the permissions
     * the install chose.
     *
     * $thorough walks every file under base_path() but the install's own (exclude_folders) and every folder the copy writes into (one it
     * cannot add a file to fails the copy half way); that takes seconds, so it runs when Update is pressed. Without it, the
     * files and folders the update always replaces are looked at, which is what a page can afford
     * on every view and is enough for the common case (an install that kept the app root-owned).
     *
     * @return array{path: string, user: string, group: string, own: string, root: string}|null
     */
    public function filesBlocked(bool $thorough = true): ?array
    {
        $path = $thorough ? $this->firstUnwritablePath(base_path()) : $this->firstUnwritableKnownPath();

        return $path === null ? null : $this->blockedAt($path);
    }

    /**
     * The first path this process cannot write, the user and group it runs as, and the two
     * commands (see filesBlocked()).
     *
     * @return array{path: string, user: string, group: string, own: string, root: string}
     */
    protected function blockedAt(string $path): array
    {
        [$user, $group] = $this->processOwner();
        $owner = $user.':'.$group;
        $base = self::shellWord(base_path());
        $handBack = implode(' ', array_map(fn ($folder) => self::shellWord(base_path($folder)), ['storage', 'bootstrap', 'public']));

        return [
            'path' => $path,
            'user' => $user,
            'group' => $group,
            'own' => 'sudo chown -R '.$owner.' '.$base.' && sudo chmod -R u+w '.$base,
            // `;`: an update that refuses has still written its caches and logs as root.
            'root' => 'cd '.$base.' && sudo php artisan app:update; sudo chown -R '.$owner.' '.$handBack,
        ];
    }

    /**
     * What an App Update page says stands in the way of the update it offers, before the click:
     * nothing unless an update is waiting and none is running; then what the last click found
     * (flashed as BLOCKED_FLASH), or else what the page's own walk of the files found.
     *
     * @return array{path: string, user: string, group: string, own: string, root: string}|null
     */
    public function blockedForPage(): ?array
    {
        // Nor when the scheduler runs the update: that it can write the app is asked of it.
        if (! $this->isUpdateAvailable() || $this->updateRunningSince() !== null || app(BackgroundUpdate::class)->available()) {
            return null;
        }

        $flashed = session(self::BLOCKED_FLASH);

        return is_array($flashed) && isset($flashed['path'], $flashed['user'], $flashed['own'], $flashed['root'])
            ? $flashed
            : $this->pageFilesCheck()['blocked'];
    }

    /**
     * When the pages last walked the files and whether that walk saw them all, for the line under
     * the Update button: null when no walk stands behind what the page shows (nothing is waiting,
     * one is running, or the click's own answer was flashed).
     *
     * @return array{checked_at: Carbon, complete: bool}|null
     */
    public function filesCheckShown(): ?array
    {
        if (! $this->isUpdateAvailable() || $this->updateRunningSince() !== null || is_array(session(self::BLOCKED_FLASH)) || app(BackgroundUpdate::class)->available()) {
            return null;
        }

        $check = $this->pageFilesCheck();

        return $check['checked_at'] === null ? null : [
            'checked_at' => Carbon::createFromTimestamp($check['checked_at']),
            'complete' => $check['complete'],
        ];
    }

    /**
     * The walk of every file the click makes (filesBlocked()), made for the pages too, so a file
     * deep in the install that this process cannot write is said before the click and not only
     * after it: first the files and folders every update replaces (instant), then every file, for
     * at most $filesCheckBudget seconds. Kept for FILES_CHECK_SECONDS, so the pages open at once
     * and a walk runs at most once in that time; Check again forgets it. The one path a kept
     * answer names is looked at again on every view (one stat), so the page's "then reload this
     * page" holds: once it can be written, the files are walked again. Never on the nexus, which
     * deploys from git and has no such page.
     *
     * @return array{blocked: array{path: string, user: string, group: string, own: string, root: string}|null, complete: bool, checked_at: int|null}
     */
    public function pageFilesCheck(): array
    {
        if (config('app.is_nexus')) {
            return ['blocked' => null, 'complete' => true, 'checked_at' => null];
        }

        $kept = Cache::get(self::FILES_CHECK_KEY.$this->versionInstalled());
        $path = is_array($kept) ? ($kept['blocked']['path'] ?? null) : null;

        if (is_string($path) && (! file_exists($path) || is_writable($path))) {
            $this->forgetFilesCheck();
        }

        return Cache::remember(self::FILES_CHECK_KEY.$this->versionInstalled(), self::FILES_CHECK_SECONDS, function () {
            $path = $this->firstUnwritableKnownPath();
            $complete = true;

            if ($path === null) {
                $this->walkCutShort = false;
                $path = $this->firstUnwritablePath(base_path(), microtime(true) + $this->filesCheckBudget);
                // A path found is an answer, however far the walk had got.
                $complete = $path !== null || ! $this->walkCutShort;
            }

            return [
                'blocked' => $path === null ? null : $this->blockedAt($path),
                'complete' => $complete,
                'checked_at' => now()->timestamp,
            ];
        });
    }

    /**
     * The dashboard's card is hidden for this person until a release newer than $version is out
     * (cardHiddenFor()). The App Update pages, the System tab's badge and the alert row are not
     * touched: they say what the install needs, the card is a reminder.
     */
    public function hideCardFor(User $user, string $version): void
    {
        $hidden = $this->hiddenCards();
        $hidden[(string) $user->id] = $version;

        Setting::set(self::CARD_HIDDEN_SETTING, json_encode($hidden));
    }

    /** Whether this person hid the card for $version (or a later one). */
    public function cardHiddenFor(User $user, string $version): bool
    {
        $hidden = $this->hiddenCards()[(string) $user->id] ?? null;

        return is_string($hidden) && version_compare($this->normalize($hidden), $this->normalize($version), '>=');
    }

    /** @return array<string, string> */
    private function hiddenCards(): array
    {
        $hidden = json_decode((string) Setting::get(self::CARD_HIDDEN_SETTING), true);

        return is_array($hidden) ? $hidden : [];
    }

    /** Check again: the next page view walks the files afresh. */
    public function forgetFilesCheck(): void
    {
        Cache::forget(self::FILES_CHECK_KEY.$this->versionInstalled());
    }

    /** The user and group this process runs as, by name where the system has one. */
    public function processOwner(): array
    {
        if (! function_exists('posix_geteuid') || ! function_exists('posix_getegid')) {
            // posix is missing on hardly any server; www-data is the guide's own example.
            return ['www-data', 'www-data'];
        }

        return [$this->userName(posix_geteuid()), $this->groupName(posix_getegid())];
    }

    /** Who a folder belongs to, as chown takes it. */
    public function ownerOf(string $folder): string
    {
        return $this->userName((int) fileowner($folder)).':'.$this->groupName((int) filegroup($folder));
    }

    private function userName(int $id): string
    {
        // Each on its own: a host that disables one function of posix leaves the others.
        return (string) ((function_exists('posix_getpwuid') ? (posix_getpwuid($id) ?: []) : [])['name'] ?? $id);
    }

    private function groupName(int $id): string
    {
        return (string) ((function_exists('posix_getgrgid') ? (posix_getgrgid($id) ?: []) : [])['name'] ?? $id);
    }

    /** A path as one word for a shell, quoted only when it needs to be. */
    protected static function shellWord(string $path): string
    {
        return preg_match('#^[A-Za-z0-9_./:@%+=,-]+$#', $path) ? $path : escapeshellarg($path);
    }

    /** The files and folders every update replaces, the first this process cannot write. */
    protected function firstUnwritableKnownPath(): ?string
    {
        foreach (['', 'artisan', 'composer.json', 'app', 'config', 'config/self-update.php', 'database', 'public', 'public/index.php', 'resources', 'routes', 'routes/web.php', 'vendor', 'vendor/autoload.php'] as $relative) {
            $path = $relative === '' ? base_path() : base_path($relative);

            if (file_exists($path) && ! is_writable($path)) {
                return $path;
            }
        }

        return null;
    }

    /** The top-level folders a release zip ships, so the only ones the copy can add a file to. */
    private const RELEASE_FOLDERS = ['app', 'bootstrap', 'config', 'database', 'docs', 'lang', 'public', 'resources', 'routes', 'storage', 'tests', 'tools', 'vendor'];

    /**
     * Whether the copy can add a file to this folder ($relative to the install, with a trailing
     * slash): one under a top-level folder the release ships, and with no hidden folder on the way.
     * A folder the install's own server put there (public/.well-known left by a certificate tool
     * run as root, lost+found on a mount of its own) is never in a release, so the copy writes
     * nothing into it, and refusing it hid the Update button from an install that updated before.
     */
    private function releaseWritesInto(string $relative): bool
    {
        $segments = explode('/', trim($relative, '/'));

        return in_array($segments[0], self::RELEASE_FOLDERS, true)
            && ! collect($segments)->contains(fn ($segment) => str_starts_with($segment, '.'));
    }

    /**
     * Every file, and every folder the copy writes into
     * (exclude_folders are never written), the first this process cannot write. A package's .git
     * that only needs its owner's chmod is fixed first (makeVendorGitWritable()). Given $until (a
     * microtime), it stops there and sets $walkCutShort.
     */
    protected function firstUnwritablePath(string $directory, ?float $until = null): ?string
    {
        if (! is_writable($directory)) {
            return $directory;
        }

        $this->makeVendorGitWritable($directory.'/vendor');
        $excluded = array_map(fn ($folder) => rtrim($directory, '/').'/'.trim((string) $folder, '/').'/', (array) config('self-update.exclude_folders', []));
        $owners = OwnersFiles::in($directory);

        try {
            $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST, \RecursiveIteratorIterator::CATCH_GET_CHILD);

            $seen = 0;

            foreach ($paths as $path) {
                // The clock is read at the first entry and every 256th: dearer than a stat.
                if ($until !== null && ($seen++ & 255) === 0 && microtime(true) >= $until) {
                    $this->walkCutShort = true;

                    return null;
                }

                if ($path->isLink()) {
                    continue;
                }

                if ($path->isDir()) {
                    $folder = $path->getPathname().'/';

                    if (! $path->isWritable() && $this->releaseWritesInto(substr($folder, strlen(rtrim($directory, '/')) + 1))
                        && ! collect($excluded)->contains(fn ($skip) => str_starts_with($folder, $skip))) {
                        return $path->getPathname();
                    }

                    continue;
                }

                // A session, a compiled page, an upload, what an update kept: often another user's
                // (the website's, the scheduler's, root's), and no update writes over it.
                if (! $path->isWritable() && ! collect($excluded)->contains(fn ($skip) => str_starts_with($path->getPathname(), $skip))
                    // An owner's edited .htaccess is never written (OwnersFiles).
                    && ! $owners->isEdited(substr($path->getPathname(), strlen(rtrim($directory, '/')) + 1), $path->getPathname())) {
                    return $path->getPathname();
                }
            }
        } catch (\UnexpectedValueException $e) {
            // The folder itself cannot be read, so nothing in it can be replaced.
            return $directory;
        }

        return null;
    }

    /**
     * The updater package's GitHub source remembers the newest version it found in a file of its
     * own the first time isNewVersionAvailable() says so, answers getVersionAvailable() from that
     * file instead of asking GitHub, and deletes it only after a copy that went through. An update
     * that was refused or failed therefore froze "the latest version": the daily check and Check
     * for updates kept reporting it after GitHub had moved on, and the next update installed it.
     * So it lives only for the length of one update, and every lookup asks GitHub.
     */
    protected function forgetPackageVersionFile(): void
    {
        try {
            Storage::delete(self::PACKAGE_VERSION_FILE);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Recorded by each cron rail on every tick, and for the website by the update pages and an
     * update run from the browser (see PHP_SEEN_KEY).
     */
    public static function recordPhp(string $runner): void
    {
        // The nexus is deployed as a container and never updates itself. A selfhosted SaaS
        // (hosted, not the nexus) does, as can_self_update() and app:update say.
        if (config('app.is_nexus') || ! isset(self::PHP_RUNNERS[$runner])) {
            return;
        }

        // A stamp must never fail what it rides on (a scheduler tick, the HTTP cron, a page).
        try {
            Cache::put(self::PHP_SEEN_KEY.$runner, self::phpVersion(), self::PHP_RUNNERS[$runner]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Every PHP this install was seen running on: this process, and each runner seen within its
     * window.
     *
     * Run from the command line with the website not seen in that time, the website is taken to
     * run the oldest PHP the INSTALLED version allows (it is up, so it runs at least that): a
     * `php artisan app:update` on a newer command-line PHP would otherwise vouch for a web server
     * it has never met, and install a release that stops the site.
     *
     * @return array<string, string>
     */
    public function phpRuntimes(): array
    {
        $runtimes = ['this_process' => self::phpVersion()];

        foreach (array_keys(self::PHP_RUNNERS) as $runner) {
            $version = Cache::get(self::PHP_SEEN_KEY.$runner);

            if (is_string($version) && preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                $runtimes[$runner] = $version;
            }
        }

        if (app()->runningInConsole() && ! isset($runtimes['web']) && ($installed = $this->phpRequiredBy(base_path())) !== null) {
            $runtimes['web_assumed'] = $installed;
        }

        return $runtimes;
    }

    /**
     * The oldest PHP the release extracted in $folder runs on, or null when it does not say.
     *
     * Read from vendor/composer/platform_check.php, which Composer writes from the root
     * composer.json and every package and which is what stops the app on boot under an older
     * PHP; from composer.json's own requirement when that file is missing.
     */
    public function phpRequiredBy(string $folder): ?string
    {
        if ($folder === '') {
            return null;
        }

        $check = $folder.'/vendor/composer/platform_check.php';

        if (is_file($check) && preg_match_all('/PHP_VERSION_ID\s*>=\s*(\d{5,6})\b/', (string) file_get_contents($check), $matches)) {
            $id = max(array_map('intval', $matches[1]));

            return intdiv($id, 10000).'.'.intdiv($id % 10000, 100).'.'.($id % 100);
        }

        $composer = $folder.'/composer.json';

        if (is_file($composer)) {
            $constraint = json_decode((string) file_get_contents($composer), true)['require']['php'] ?? null;

            return is_string($constraint) ? self::lowestPhpIn($constraint) : null;
        }

        return null;
    }

    /**
     * The lowest version a Composer constraint such as "^8.3", ">=8.2.0" or "^8.2 || ^8.3"
     * allows, or null when a branch is not one of those plain shapes.
     */
    public static function lowestPhpIn(string $constraint): ?string
    {
        $lowest = null;

        foreach (preg_split('/\s*\|\|?\s*/', trim($constraint)) as $branch) {
            if (! preg_match('/^(?:\^|~|>=|==?)?\s*v?(\d+)(?:\.(\d+|\*))?(?:\.(\d+|\*))?/', $branch, $m)) {
                return null;
            }

            $version = $m[1].'.'.(int) ($m[2] ?? 0).'.'.(int) ($m[3] ?? 0);

            if ($lowest === null || version_compare($version, $lowest, '<')) {
                $lowest = $version;
            }
        }

        return $lowest;
    }

    /** @param  array<string, string>  $runtimes */
    protected function oldestOf(array $runtimes): string
    {
        return collect($runtimes)->reduce(
            fn (?string $oldest, string $version) => $oldest === null || version_compare($version, $oldest, '<') ? $version : $oldest
        );
    }

    /** This PHP as major.minor.release: PHP_VERSION can carry a distribution's suffix. */
    protected static function phpVersion(): string
    {
        return PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION;
    }

    /**
     * Runs what an update left undone: the migrations and the cache clears that performUpdate()
     * runs in the same process right after copying the files, where the old framework's classes
     * are still loaded. An update from before that was caught (v1.0.139 and earlier) does not
     * survive it moving from Laravel 11 to 12: the files are replaced, the migrations never run,
     * and the admin sees a blank 500. This runs in a fresh process, which loaded one framework:
     * at the START of each scheduler tick (both rails), so the tick's own jobs meet the new schema,
     * and on the App Update pages, so an install whose cron does not run is finished when an admin
     * opens one ($fromPage: a failure is retried there once a minute, by the scheduler hourly).
     *
     * Once per installed state (marker(): the version AND the migration files on disk), so a tick
     * costs a directory listing and one cache read. The version alone was not enough: a tick that
     * started while an update was still copying folders saw the new version beside half its
     * migrations, and would have marked it done. The caches are cleared only when something says
     * they are stale (migrations pending, a cached config holding another version than the one on
     * disk, or an in-place update that left them: CLEAR_KEY), never merely because the marker is
     * missing: `cache:clear` empties it, and clearing then threw away an `optimize`.
     *
     * Never raises: whatever fails here stays out of the tick or the page that asked.
     */
    public static function finishUpdate(bool $fromPage = false): void
    {
        try {
            if ($fromPage) {
                app(self::class)->readNewFiles();
            }

            self::putBackOwnersFiles();

            self::finish($fromPage);
        } catch (\Throwable $e) {
            @error_log('Event Schedule: finishing an update failed: '.get_class($e).': '.$e->getMessage());
        }
    }

    /**
     * The owner's edited .htaccess and public/.user.ini that the updater of the version before this
     * one replaced, put back (OwnersFiles::restoreAfterOldUpdater()); once, and only where this
     * install's updates are its own: a git checkout keeps no backups to put back from.
     */
    private static function putBackOwnersFiles(): void
    {
        $version = (string) config('self-update.version_installed');

        if (config('app.is_nexus') || ! self::finishes() || Cache::get(self::OWNERS_FILES_KEY) === $version) {
            return;
        }

        // Asked once a version: what an update kept lists every file it replaced.
        Cache::forever(self::OWNERS_FILES_KEY, $version);

        foreach (OwnersFiles::restoreAfterOldUpdater(base_path(), storage_path('app/update-backup'), $version) as $file) {
            @error_log('Event Schedule: the update replaced your edited '.$file['path'].', so it was put back; the new version\'s copy is in '.$file['copy'].'.');
        }
    }

    private static function finish(bool $fromPage): void
    {
        if (config('app.is_nexus') || config('app.is_testing') || ! self::finishes()) {
            return;
        }

        // The setup wizard migrates a fresh install itself, a slice at a time.
        if (selfhost_needs_setup()) {
            return;
        }

        $marker = self::marker((string) config('self-update.version_installed'));

        if ($marker === null || Cache::get(self::FINISHED_KEY) === $marker) {
            return;
        }

        // A finish that failed is not tried again on every tick: a migration that fails once fails
        // the same way a minute later, and each attempt is a report.
        if (Cache::get(self::FAILED_KEY) === $marker && (! $fromPage || ! Cache::add(self::FAILED_KEY.'.page', 1, 60))) {
            return;
        }

        // Held by performUpdate() too, from the copy to its own migrations, so the two never run
        // migrations at once. Longer than the work may take.
        $lock = Cache::lock(self::LOCK_KEY, 1200);

        if (! $lock->get()) {
            return;
        }

        try {
            // Finished by another process while this one was on its way here.
            if (Cache::get(self::FINISHED_KEY) === $marker) {
                return;
            }

            // A page request is given the time a migration may take; the command line has no limit,
            // and must not be given one for the rest of its tick.
            if (! app()->runningInConsole() && function_exists('set_time_limit')) {
                @set_time_limit(900);
            }

            $pending = self::pendingMigrations();

            if ($pending === null) {
                return;
            }

            if ($pending !== [] || Cache::get(self::CLEAR_KEY) || self::configCacheIsStale()) {
                app(self::class)->clearStaleCaches();
            }

            if ($pending !== []) {
                Artisan::call('migrate', ['--force' => true]);
            }

            Cache::forever(self::FINISHED_KEY, $marker);
            Cache::forget(self::FAILED_KEY);
            Cache::forget(self::CLEAR_KEY);
        } catch (\Throwable $e) {
            Cache::put(self::FAILED_KEY, $marker, 3600);

            report($e);
        } finally {
            $lock->release();
        }
    }

    /**
     * The migrations on disk that have not run, or null when there is no migrations table yet.
     *
     * @return list<string>|null
     */
    private static function pendingMigrations(): ?array
    {
        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            return null;
        }

        $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));

        return array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
    }

    /**
     * An update that is in but not finished, as the App Update pages say it, or null when there is
     * none: `stale` (files copied in, and this server still reports the version before them),
     * `failed` (finishing it failed; the error is in the log), `pending` (migrations still to run,
     * which the scheduler or opening the page will do) or `manual` (migrations still to run on an
     * install that does not finish its own updates, a git checkout). The pages used to say "You're
     * up to date!" over all four. Read after the page's own finishUpdate(), so it is how it stands.
     *
     * @return array{state: string, version: string}|null
     */
    public function unfinishedUpdate(): ?array
    {
        if (config('app.is_nexus')) {
            return null;
        }

        $installed = $this->versionInstalled();

        if (($just = $this->justInstalled()) !== null) {
            return ['state' => 'stale', 'version' => $just];
        }

        try {
            $pending = self::pendingMigrations();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (! $pending) {
            return null;
        }

        if (! self::finishes()) {
            return ['state' => 'manual', 'version' => $installed];
        }

        return ['state' => Cache::get(self::FAILED_KEY) === self::marker($installed) ? 'failed' : 'pending', 'version' => $installed];
    }

    /**
     * A config cached before the files changed holds another version than the one the config file
     * on disk now says. That is what keeps an install reporting its old version and offering the
     * same update again.
     */
    private static function configCacheIsStale(): bool
    {
        if (! app()->configurationIsCached()) {
            return false;
        }

        $onDisk = (require config_path('self-update.php'))['version_installed'] ?? null;

        return is_string($onDisk) && $onDisk !== config('self-update.version_installed');
    }

    /**
     * Whether this install finishes its own updates. self-update.finish_updates when it is set to
     * a yes or a no; otherwise (unset, blank, or not a yes or a no) whether this is a release-zip
     * install: no .git, which is a folder in a clone and a file in a worktree or a submodule. Read
     * here and not only in the config file: an install that cached its config under v1.0.139 has
     * no such key, and the update this exists for is the one that never cleared that cache.
     */
    public static function finishes(): bool
    {
        $setting = config('self-update.finish_updates');

        if (is_bool($setting)) {
            return $setting;
        }

        $parsed = is_string($setting) ? filter_var($setting, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : null;

        return $parsed ?? ! file_exists(base_path('.git'));
    }

    /** The installed version and the migration files beside it, or null with no version. */
    public static function marker(string $version): ?string
    {
        if ($version === '') {
            return null;
        }

        $files = [];

        foreach (array_merge([database_path('migrations')], app('migrator')->paths()) as $path) {
            $files = array_merge($files, glob($path.'/*.php') ?: []);
        }

        sort($files);

        return $version.'|'.md5(implode(',', array_map('basename', $files)));
    }

    /**
     * fetch() downloads and extracts the release to a folder named for the package, not the
     * version, and the next fetch() reuses any such folder without downloading again
     * (Release::isSourceAlreadyFetched()). Left behind by a refused update, it was installed
     * by the next attempt, under whatever version GitHub then called the newest.
     */
    protected function forgetFetchedRelease(Release $release): void
    {
        $archive = $release->getStoragePath();
        $name = $release->getRelease();

        // Only the archive fetch() named and the folder beside it. createFolderFromFile('/tmp')
        // is '/tmp', so a path that is not that archive must never reach deleteDirectory().
        if (! $archive || ! $name || basename($archive) !== $name) {
            return;
        }

        $folder = createFolderFromFile($archive);

        if ($folder === '' || $folder === $archive || dirname($folder) !== dirname($archive)) {
            return;
        }

        // A folder fetch() would reuse is not always one it made. A download path that holds the
        // install names the install itself (SELF_UPDATER_DOWNLOAD_PATH=/var/www beside
        // /var/www/eventschedule), and deleteDirectory() follows a link, so one planted at
        // /tmp/eventschedule would have it empty whatever it leads to.
        if (is_link($folder) || $this->holdsTheApp($folder)) {
            return;
        }

        File::delete($archive);
        File::deleteDirectory($folder);
    }

    /** Whether `$folder` is the app's own folder or its storage, or a folder above either. */
    protected function holdsTheApp(string $folder): bool
    {
        $real = realpath($folder);

        if ($real === false) {
            return false;
        }

        // rtrim first: realpath('/') is '/', and '//' starts no path.
        $prefix = rtrim($real, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        foreach ([base_path(), storage_path()] as $path) {
            $path = realpath($path);

            if ($path !== false && str_starts_with($path.DIRECTORY_SEPARATOR, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Composer installs a package that has no archive to download (codedge/laravel-selfupdater, from
     * codeberg.org) as a git clone, and git writes its pack files read-only. Release zips up to
     * v1.0.151 shipped them, so on an install whose files all belong to the PHP user the copy step
     * refused (firstUnwritablePath() wants every file under base_path() writable) over files the app
     * never reads, and the admin was told the web server could not write the app. The owner
     * of a file may always make it writable, so this process does that for its own files inside a
     * package's .git, and nothing else: any other read-only file is still the refusal it was.
     */
    protected function makeVendorGitWritable(string $vendor): void
    {
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;

        foreach (glob($vendor.'/*/*/.git', GLOB_ONLYDIR) ?: [] as $git) {
            try {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($git, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file->isFile() && ! $file->isLink() && ! $file->isWritable() && ($uid === null || $file->getOwner() === $uid)) {
                        @chmod($file->getPathname(), ($file->getPerms() & 0777) | 0200);
                    }
                }
            } catch (\UnexpectedValueException $e) {
                // A folder that cannot be read stays as it is, and the copy step says so.
            }
        }
    }

    /**
     * bootstrap/cache is in config/self-update.php's exclude_folders, so a release never
     * replaces it. On an install that followed docs/SECURITY_CONFIG.md and ran
     * `php artisan optimize`, that leaves config.php holding the pre-update
     * self-update.version_installed - the app then reports the old version forever and
     * re-offers the same update on every visit - and routes-v7.php freezing the route table.
     *
     * Deliberately not cache:clear, and not optimize:clear (which contains cache:clear). The
     * application cache holds Cache::lock mutexes that serialise Stripe installment charges,
     * 30-day sms_signup tokens, in-flight phone and email verification codes, and every
     * brute-force counter. Wiping those to refresh one version string would trade a cosmetic
     * bug for a real one, and would hand a throttled attacker a fresh budget.
     *
     * Note this runs in the OLD code's process, so it repairs the update that just landed
     * for every subsequent request, and it is the next update that benefits from this method
     * existing at all.
     */
    protected function clearStaleCaches(): void
    {
        // config:clear  - the bug this exists for: bootstrap/cache/config.php keeps the
        //                 pre-update self-update.version_installed, so the app reports the old
        //                 version forever and re-offers the same update on every visit.
        // route:clear    - routes-v7.php freezes the route table, and releases add routes.
        // event:clear    - `php artisan optimize` writes bootstrap/cache/events.php too.
        // view:clear     - copied Blade files get a fresh mtime so Blade normally recompiles on
        //                  its own; this is the backstop for an archive that kept timestamps.
        // clear-compiled - services.php and packages.php. vendor/ IS replaced by a release, but
        //                  bootstrap/cache is not, so a release that adds a Composer package
        //                  ships the code and never registers its service provider.
        foreach (['config:clear', 'route:clear', 'event:clear', 'view:clear', 'clear-compiled'] as $command) {
            try {
                Artisan::call($command);
            } catch (\Exception $e) {
                // A cache that will not clear is not a reason to report a successful update
                // as a failure. The operator can run the command by hand.
                report($e);
            }
        }
    }

    /**
     * Tags are published as v1.0.124 but nothing guarantees the two sides agree on the
     * prefix, and version_compare treats a leading v as a separate part.
     */
    protected function normalize(string $version): string
    {
        return ltrim(trim($version), 'vV');
    }
}
