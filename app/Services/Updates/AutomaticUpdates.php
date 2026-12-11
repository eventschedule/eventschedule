<?php

namespace App\Services\Updates;

use App\Mail\AppAutoUpdated;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Demo\DemoService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Automatic updates, an install's admin's choice on the App Update page, off until turned on (the
 * owner, 2026-12-10: "it should be an option"). Once a day, in the hour from HOUR o'clock in the
 * install's time zone, a release that is waiting is installed the way the Update button installs
 * it (AppUpdateService::startUpdate(), with every guard that has), and the admins are told by email
 * what version it moved to, or why it did not.
 *
 * Asked every hour by app:auto-update on both cron rails. Never on a hosted install, and only where
 * the files are a release zip's (UpdatePreflight::installKind()): a git checkout and a Docker image
 * are updated their own way.
 *
 * The scheduler only asks for the update (BackgroundUpdate), and its last entry runs it, because the
 * process that copies a release in holds the old version's classes and must have nothing after it to
 * do; the HTTP cron runs it itself, as the button does, as the last thing that request does. So how
 * it ended is told by a LATER run (report()), from a process that loaded one version: never by the
 * one that copied the files.
 *
 * While they are on, the daily check does not send its "vX is available" mail (UpdateMail::send()):
 * the night's mail says what happened. One that says why it did not happen is followed by the
 * available mail, which is still owed.
 *
 * What stops it is told once for each version and reason (TOLD_SETTING), whether it stopped before
 * it began or part way. And a version that did not go through is not tried again for a week
 * (FAILED_SETTING, RETRY_AFTER_DAYS): a reason that stands (a file it may not write) failed the same
 * way every night, the release downloaded again each time. A newer release is tried at once.
 */
class AutomaticUpdates
{
    /** '1' when they are on. */
    public const SETTING = 'app_update_automatic';

    /** The update begun automatically and not yet told: {"from", "to", "at"}. */
    public const ATTEMPT_SETTING = 'app_update_automatic_attempt';

    /** "version|reason" of the last refusal or failure mailed, so one that stands is told once. */
    public const TOLD_SETTING = 'app_update_automatic_told';

    /** The hour, in the install's own time zone, an update may start in. */
    public const HOUR = 3;

    public const TRIED_KEY = 'app_update.automatic_tried.';

    /** "version|date" of the last automatic update that did not go through, and the night it was begun. */
    public const FAILED_SETTING = 'app_update_automatic_failed';

    /** The nights a version that did not go through waits before it is tried again. */
    public const RETRY_AFTER_DAYS = 7;

    /** An update begun this long ago and still not in is told as one that did not finish. */
    public const GIVE_UP_SECONDS = 10800;

    public function __construct(private readonly AppUpdateService $updates, private readonly BackgroundUpdate $background) {}

    /** Whether this install may update itself at all: a release zip's files, never hosted or the nexus. */
    public static function possible(): bool
    {
        return ! config('app.hosted') && ! config('app.is_nexus') && app(UpdatePreflight::class)->installKind() === 'zip';
    }

    public function on(): bool
    {
        return self::possible() && Setting::get(self::SETTING) === '1';
    }

    public function set(bool $on): void
    {
        Setting::set(self::SETTING, $on ? '1' : '0');
    }

    /** One hourly run: tells how the last automatic update ended, and in its hour starts the next. */
    public function tick(): string
    {
        if (! self::possible()) {
            return 'not on this install';
        }

        $this->report();

        if (! $this->on()) {
            return 'off';
        }

        // Both rails run this hourly: the first in the hour takes the day's one try.
        if (now()->hour !== self::HOUR || ! Cache::add(self::TRIED_KEY.now()->toDateString(), 1, 172800)) {
            return 'not now';
        }

        return $this->attempt();
    }

    private function attempt(): string
    {
        // A failed check is tried again tomorrow and told to nobody: GitHub refuses one now and then.
        if ($this->updates->versionAvailable(true) === null) {
            return 'the check failed';
        }

        if (! $this->updates->isUpdateAvailable()) {
            return 'up to date';
        }

        if ($this->updates->updateRunningSince() !== null || $this->background->pending()) {
            return 'an update is already running';
        }

        $from = $this->updates->versionInstalled();
        $to = (string) $this->updates->cachedVersionAvailable();

        if (($refused = $this->refusal()) !== null) {
            $this->tellOnce($from, $to, ...$refused);

            return 'refused: '.$refused[0];
        }

        if ($this->waitingAfterFailure($to)) {
            return 'waiting after a failed update to '.$to;
        }

        Setting::set(self::ATTEMPT_SETTING, (string) json_encode(['from' => $from, 'to' => $to, 'at' => now()->timestamp]));
        $result = $this->updates->startUpdate();

        // Refused before a file was replaced (or put back): this process is still the version it
        // was, so it may say so now. Updated or handed over: a later run says how it ended.
        if ($result['status'] === 'error') {
            $this->report();
        }

        return $result['status'];
    }

    /**
     * What would stop the update before it starts, as a lang key and its values; null when nothing
     * does. On the scheduler, which must not copy a release in the middle of its run, an update it
     * cannot hand to its own last entry is not started at all.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private function refusal(): ?array
    {
        if (($obstacle = $this->updates->obstacleForPage()) !== null) {
            return [$obstacle->key, $obstacle->with];
        }

        return app()->runningInConsole() && ! $this->background->available() ? ['messages.app_update_auto_scheduler', []] : null;
    }

    /** How the update begun automatically ended, mailed to the admins once it has. */
    public function report(): void
    {
        $attempt = json_decode((string) Setting::get(self::ATTEMPT_SETTING), true);

        if (! is_array($attempt) || ! isset($attempt['to'], $attempt['from'])) {
            return;
        }

        $done = version_compare(ltrim($this->updates->versionInstalled(), 'vV'), ltrim((string) $attempt['to'], 'vV'), '>=');
        $running = $this->updates->updateRunningSince() !== null || $this->background->pending();

        if (! $done && $running && now()->timestamp - (int) ($attempt['at'] ?? 0) < self::GIVE_UP_SECONDS) {
            return;
        }

        Setting::set(self::ATTEMPT_SETTING, null);

        if ($done) {
            Setting::set(self::FAILED_SETTING, null);
            $this->mail(new AppAutoUpdated((string) $attempt['from'], (string) $attempt['to'], true, unfinished: $this->updates->unfinishedUpdate() !== null));
        } else {
            $begun = Carbon::createFromTimestamp((int) ($attempt['at'] ?? now()->timestamp), config('app.timezone'))->toDateString();
            Setting::set(self::FAILED_SETTING, $attempt['to'].'|'.$begun);
            $why = $this->whyItStopped();
            $this->tellOnce((string) $attempt['from'], (string) $attempt['to'], $why['reason'], $why['reasonWith'],
                Carbon::parse($begun, config('app.timezone'))->addDays(self::RETRY_AFTER_DAYS)->toDateString());
        }
    }

    /** Whether $to did not go through less than RETRY_AFTER_DAYS nights ago. */
    private function waitingAfterFailure(string $to): bool
    {
        [$version, $begun] = explode('|', (string) Setting::get(self::FAILED_SETTING), 2) + ['', ''];

        return $version === $to && $begun !== ''
            && now()->toDateString() < Carbon::parse($begun, config('app.timezone'))->addDays(self::RETRY_AFTER_DAYS)->toDateString();
    }

    /**
     * The "vX is available" mail the daily check held back while automatic updates are on
     * (UpdateMail::send()): an update that did not go through leaves the version waiting, so the
     * admins who want that mail are told of it after the reason. Once each, as always.
     */
    private function sendOwedAvailableMail(): void
    {
        app(UpdateMail::class)->send(evenWhenAutomatic: true);
    }

    /** @return array{reason: string, reasonWith: array<string, mixed>} */
    private function whyItStopped(): array
    {
        $progress = app(UpdateProgress::class)->current() ?? [];

        return match ($progress['step'] ?? null) {
            'failed' => ['reason' => (string) ($progress['key'] ?? '') ?: 'messages.app_update_failed', 'reasonWith' => (array) ($progress['with'] ?? [])],
            'queued' => ['reason' => 'messages.app_update_not_picked_up', 'reasonWith' => []],
            default => ['reason' => 'messages.app_update_interrupted', 'reasonWith' => []],
        };
    }

    /**
     * Why it did not update, mailed unless the same reason was the last told for the same version.
     *
     * @param  array<string, mixed>  $with
     */
    private function tellOnce(string $from, string $to, string $reason, array $with, ?string $retryOn = null): void
    {
        if (Setting::get(self::TOLD_SETTING) === $to.'|'.$reason) {
            return;
        }

        Setting::set(self::TOLD_SETTING, $to.'|'.$reason);
        $this->mail(new AppAutoUpdated($from, $to, false, reason: $reason, reasonWith: $with, retryOn: $retryOn));
        $this->sendOwedAvailableMail();
    }

    /** To each admin, in their own language, through the install's own mail settings. */
    private function mail(AppAutoUpdated $mail): void
    {
        if (! UpdateMail::canSend()) {
            return;
        }

        $admins = User::where('is_admin', true)->whereNull('blocked_at')->whereNotNull('email')->where('email', '!=', DemoService::DEMO_EMAIL)->get();

        foreach ($admins as $admin) {
            try {
                Mail::to($admin->email)->locale($admin->language_code ?: config('app.locale'))->send(clone $mail);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
