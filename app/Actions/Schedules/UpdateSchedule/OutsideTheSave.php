<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Jobs\RetranslateGlossaryTerms;
use App\Services\Ai\AiImageIssuance;
use App\Services\Schedules\CuratorSourceService;
use App\Services\Storage\PendingFiles;
use App\Support\AfterCommit;
use Closure;
use Illuminate\Database\DetectsConcurrencyErrors;
use Throwable;

/**
 * What a schedule save does once its rows are committed: the files it replaced, the calendars and the
 * custom domain told, the confirmation mail, the queued work, and two things worked out from rows and
 * brought in step by a timer as well (the events a curator's sources list, the venue map).
 *
 * The save has happened by now, so none of these can undo it or be reported to the owner as a save
 * that failed, and one that fails does not stop the next: each is reported and the rest go on.
 */
final class OutsideTheSave
{
    use DetectsConcurrencyErrors;

    public function __construct(
        private readonly SaveCalendarSync $calendarSync,
        private readonly ForgetRenamedDomain $forgetRenamedDomain,
        private readonly SaveNotificationSettings $notifications,
        private readonly ProvisionCustomDomain $customDomain,
        private readonly SaveGuestPageSettings $guestPageSettings,
        private readonly CuratorSourceService $curatorSources,
    ) {}

    /**
     * @param  list<string>  $aiImages  the generated pictures the schedule now holds
     * @return string|null how the confirmation of a new shared notification address went, or null when none was due
     */
    public function handle(UpdateScheduleInput $input, WrittenSchedule $written, StoredSchedule $stored, CalendarChanges $calendar, PendingFiles $files, array $aiImages, bool $notificationEmailChanged): ?string
    {
        $role = $written->role;
        $confirmation = null;

        $this->attempt(fn () => $files->settle());
        $this->attempt(fn () => AiImageIssuance::consume(...$aiImages));
        $this->attempt(fn () => $this->forgetRenamedDomain->handle($role, $stored->subdomain, $stored->customDomainHost));
        $this->attempt(fn () => $this->calendarSync->outside($role, $calendar));

        if ($written->glossaryChanges) {
            $this->attempt(fn () => RetranslateGlossaryTerms::dispatch($role, $written->glossaryChanges));
        }

        // A new shared address is sent its confirmation; the result is flashed at the end, in place
        // of the success toast.
        $this->attempt(function () use ($input, $role, $notificationEmailChanged, &$confirmation) {
            $confirmation = $this->notifications->confirmSharedAddress($input, $role, $notificationEmailChanged);
        });

        if ($input->customDomainShown) {
            $this->attempt(fn () => $this->customDomain->handle($role, $stored->customDomainHost, $stored->customDomainMode, $stored->customDomainStatus));
        }

        // pruneDeclined: editing the source list is the one moment a per-event removal should be
        // cleared, so re-adding a source restores everything it covers. Events still covered by a
        // remaining source are unaffected - they never become ineligible. Not among the save's own
        // rows: it reads other people's events, up to 50,000 of them. Two saves relinking at once can
        // deadlock, and each of its statements may run twice, so it is tried again.
        if ($written->sourcesSubmitted) {
            $this->attempt(fn () => retry(3, fn () => $this->curatorSources->reconcile($role, null, true), 50, fn (Throwable $e) => $this->causedByConcurrencyError($e)));
        }

        $this->attempt(fn () => $this->guestPageSettings->startVenueMap($role));

        return $confirmation;
    }

    private function attempt(Closure $work): void
    {
        AfterCommit::run(static function () use ($work) {
            try {
                $work();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
