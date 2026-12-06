<?php

namespace App\View;

use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Updates\UpdateMail;
use Codedge\Updater\UpdaterManager;

/**
 * App Update, which a selfhost install has in two places: Admin > System > App Update, for its
 * admins, and Settings > App Update, for whoever may update it (can_self_update()). Both are this
 * one panel (partials/app-update-panel) and answer to one controller (AppUpdateController), so they
 * say the same thing and do the same thing.
 */
final class AppUpdatePanel
{
    public function __construct(private readonly AppUpdateService $updates, private readonly UpdaterManager $updater, private readonly UpdateMail $mail) {}

    /** What the panel shows. Asks GitHub when the latest version is not in the cache. */
    public function data(User $viewer): array
    {
        // The website's PHP, for an update later run from the command line; and what an update left
        // undone, for an install whose cron does not run (finishUpdate()).
        AppUpdateService::recordPhp('web');
        AppUpdateService::finishUpdate(fromPage: true);

        $installed = $this->updates->versionInstalled();
        // null when the lookup failed, which the panel says as "unknown" rather than as a version
        // that differs from the installed one.
        $available = $this->updates->versionAvailable($this->updater);

        return [
            'version_installed' => $installed,
            'version_available' => $available,
            'update_available' => $this->updates->isUpdateAvailable(),
            'last_checked_at' => $this->updates->lastCheckedAt(),
            'update_running_since' => $since = $this->updates->updateRunningSince(),
            'update_progress' => $progress = $this->updates->progressForPage(),
            'update_running' => $since !== null || ($progress['active'] ?? false),
            'obstacle' => $obstacle = $this->updates->obstacleForPage(),
            // The walk of every file is worth making only where the files are what is left to ask.
            'files_blocked' => $obstacle === null ? $this->updates->blockedForPage() : null,
            'files_check' => $obstacle === null ? $this->updates->filesCheckShown() : null,
            'unfinished' => $this->updates->unfinishedUpdate(),
            'notes_available_url' => $available !== null ? $this->updates->releaseNotesUrl($available) : null,
            'notes_installed_url' => $this->updates->releaseNotesUrl($installed),
            'notes_all_url' => $this->updates->releaseNotesUrl(),
            // Told by email of a new version: the admins are, so only they are asked.
            'update_mail' => $viewer->isAdmin() ? ['wanted' => $this->mail->wanted($viewer), 'email' => (string) $viewer->email, 'can_send' => UpdateMail::canSend()] : null,
        ];
    }
}
