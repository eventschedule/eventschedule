<?php

namespace App\Jobs;

use App\Models\CalendarImportHold;
use App\Models\Role;
use App\Services\Calendars\CalendarArrival;
use App\Services\Events\EventLifecycleService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * One chunk of "Publish all" on a schedule's calendar review page (CalendarReviewController):
 * events a calendar sync brought in as drafts that wait for nothing but a look. Not the ones held
 * for meeting details or an email thread, which are published one at a time. A job per chunk, so
 * no one job holds the queue for long: each publish pushes to the connected calendars and fires a
 * webhook, and the queue is drained between jobs.
 */
class PublishCalendarHolds implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 50;

    /** @param  list<int>  $eventIds */
    public function __construct(public int $roleId, public ?int $userId, public array $eventIds) {}

    /** Where "Publish all is under way" is counted down, chunk by chunk, for the review page. */
    public static function publishingKey(int $roleId): string
    {
        return 'calendar_review.publishing.'.$roleId;
    }

    public function handle(EventLifecycleService $lifecycle): void
    {
        try {
            $this->publish($lifecycle);
        } finally {
            // Counted down whatever happened to this chunk; the last one clears it, so the page
            // stops saying it is publishing when it is done.
            $left = Cache::decrement(self::publishingKey($this->roleId), count($this->eventIds));
            if ($left !== false && $left <= 0) {
                Cache::forget(self::publishingKey($this->roleId));
            }
        }
    }

    private function publish(EventLifecycleService $lifecycle): void
    {
        $role = Role::find($this->roleId);
        if (! $role || $role->is_deleted || ! CalendarArrival::tablesReady()) {
            return;
        }

        $holds = CalendarImportHold::where('role_id', $role->id)
            ->whereIn('event_id', $this->eventIds)
            ->whereNull('decided_at')
            ->where('was_public', false)
            ->where('reason', CalendarArrival::HOLD_REVIEW)
            ->with('event.roles')
            ->get();

        $lifecycle->publishingTogether($holds->pluck('event'), function () use ($holds, $role, $lifecycle) {
            foreach ($holds as $hold) {
                $event = $hold->event;
                if (! $event || (int) $event->creator_role_id !== (int) $role->id || ! $event->is_draft) {
                    continue;
                }

                try {
                    $lifecycle->publish($event, $this->userId, $role);
                } catch (\Throwable $e) {
                    Log::warning('Publish all: an event could not be published', ['event_id' => $event->id, 'error' => $e->getMessage()]);
                }
            }
        });
    }
}
