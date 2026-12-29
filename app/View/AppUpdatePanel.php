<?php

namespace App\View;

use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Updates\AutomaticUpdates;
use App\Services\Updates\OwnersFiles;
use App\Services\Updates\ReleaseInstaller;
use App\Services\Updates\ReleaseNotes;
use App\Services\Updates\UpdateMail;
use Illuminate\Support\Carbon;

/**
 * App Update, which a selfhost install has in two places: Admin > System > App Update, for its
 * admins, and Settings > App Update, for whoever may update it (can_self_update()). Both are this
 * one panel (partials/app-update-panel) and answer to one controller (AppUpdateController), so they
 * say the same thing and do the same thing.
 */
final class AppUpdatePanel
{
    public function __construct(private readonly AppUpdateService $updates, private readonly UpdateMail $mail, private readonly AutomaticUpdates $automatic) {}

    /**
     * What the panel shows. Asks GitHub when the latest version is not in the cache.
     *
     * @param  mixed  $blocked  what the last click was refused for (flashed as AppUpdateService::BLOCKED_FLASH)
     */
    public function data(User $viewer, mixed $blocked): array
    {
        // The website's PHP, for an update later run from the command line; and what an update left
        // undone, for an install whose cron does not run (finishUpdate()).
        AppUpdateService::recordPhp('web');
        AppUpdateService::finishUpdate(fromPage: true);

        $installed = $this->updates->versionInstalled();
        // null when the lookup failed, which the panel says as "unknown" rather than as a version
        // that differs from the installed one.
        $available = $this->updates->versionAvailable();

        return [
            'version_installed' => $installed,
            'version_available' => $available,
            'update_available' => $waiting = $this->updates->isUpdateAvailable(),
            'last_checked_at' => $this->updates->lastCheckedAt(),
            'update_running_since' => $since = $this->updates->updateRunningSince(),
            'update_progress' => $progress = $this->updates->progressForPage(),
            'update_running' => $since !== null || ($progress['active'] ?? false),
            'obstacle' => $obstacle = $this->updates->obstacleForPage(),
            // The walk of every file is worth making only where the files are what is left to ask.
            'files_blocked' => $obstacle === null ? $this->updates->blockedForPage($blocked) : null,
            'files_check' => $obstacle === null ? $this->updates->filesCheckShown($blocked) : null,
            'unfinished' => $this->updates->unfinishedUpdate(),
            'last_update' => $last = $this->lastUpdate($installed),
            // The owner's edited files that update left as they were.
            'kept_files' => OwnersFiles::lastKept(storage_path('app/update-backup'), $installed),
            'release_notes' => $this->notes($installed, $waiting ? $available : null, $last['from'] ?? null),
            'notes_available_url' => $available !== null ? $this->updates->releaseNotesUrl($available) : null,
            'notes_installed_url' => $this->updates->releaseNotesUrl($installed),
            'notes_all_url' => $this->updates->releaseNotesUrl(),
            // Told by email of a new version: the admins are, so only they are asked.
            'update_mail' => $viewer->isAdmin() ? ['wanted' => $this->mail->wanted($viewer), 'email' => (string) $viewer->email, 'can_send' => UpdateMail::canSend()] : null,
            // The install's own switch, for its admins, where it can update itself at all.
            'automatic_updates' => $viewer->isAdmin() && AutomaticUpdates::possible() ? ['on' => $this->automatic->on(), 'hour' => AutomaticUpdates::HOUR, 'timezone' => (string) config('app.timezone'), 'can_send' => UpdateMail::canSend()] : null,
        ];
    }

    /**
     * The version this one was updated from, and when, where an update from here put it in.
     *
     * @return array{from: string, at: Carbon}|null
     */
    private function lastUpdate(string $installed): ?array
    {
        $update = ReleaseInstaller::updateTo($installed, storage_path('app/update-backup'));

        try {
            return $update === null ? null : ['from' => $update['from'], 'at' => Carbon::parse($update['at'])];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * What is new: in every version between the one here and the one waiting, or, with none waiting,
     * in what the last update brought (the version here, where that is not known).
     *
     * @return list<array{version: string, date: Carbon|null, html: string}>
     */
    private function notes(string $installed, ?string $waiting, ?string $from): array
    {
        $notes = $this->updates->cachedRelease()->notes ?? [];

        return match (true) {
            $waiting !== null => ReleaseNotes::between($notes, $installed, $waiting),
            $from !== null => ReleaseNotes::between($notes, $from, $installed),
            default => ReleaseNotes::of($notes, $installed),
        };
    }
}
