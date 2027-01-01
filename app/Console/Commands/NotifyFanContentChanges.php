<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Notifications\NewFanContentNotification;
use App\Services\Events\ScheduleForEvent;
use App\Services\Messaging\OneSignalService;
use App\Services\Schedules\NotificationEmails;
use App\Utils\UrlUtils;
use Illuminate\Console\Command;

class NotifyFanContentChanges extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:notify-fan-content-changes';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify event owners when their event has new pending fan content';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Get all events that have pending fan content (videos, comments, or photos)
        $events = Event::where(function ($query) {
            $query->whereHas('pendingVideos')
                ->orWhereHas('pendingComments')
                ->orWhereHas('pendingPhotos');
        })->with(['user', 'roles', 'pendingVideos', 'pendingComments', 'pendingPhotos'])->get();

        $notifiedCount = 0;

        foreach ($events as $event) {
            // Count current pending fan content
            $currentCount = $event->pendingVideos->count() + $event->pendingComments->count() + $event->pendingPhotos->count();

            // Get last notified count (default to 0 if null)
            $lastNotifiedCount = $event->last_notified_fan_content_count ?? 0;

            // Only notify if current count is greater than last notified count
            if ($currentCount > $lastNotifiedCount) {

                // Skip if event has no user
                if (! $event->user) {
                    continue;
                }

                // Skip if event has no associated roles (no valid URL)
                if ($event->roles->isEmpty()) {
                    continue;
                }

                // Its own schedule, where its maker can open it: never the list of a curator first.
                $role = (new ScheduleForEvent($event))->own() ?? $event->roles->first();
                $subdomain = $role->subdomain;

                // Check if event creator has opted in to fan content notifications
                $editors = (new NotificationEmails($role))->getEditorsWantingNotification('new_fan_content');
                if (! $editors->contains('id', $event->user->id)) {
                    continue;
                }

                $event->user->notify(new NewFanContentNotification($event, $currentCount, $subdomain));

                OneSignalService::pushToUser($event->user, [
                    'title_key' => 'messages.push_new_fan_content_title',
                    'body_key' => 'messages.push_new_fan_content_body',
                    'url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]).'#section-fan-content',
                    'options' => ['icon' => $role->profile_image_url],
                ], $role);

                $event->last_notified_fan_content_count = $currentCount;
                $event->save();

                $notifiedCount++;
            }
        }

        $this->info("Notified {$notifiedCount} events with new fan content.");
    }
}
