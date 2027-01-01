<?php

namespace App\Console\Commands;

use App\Models\EventPoll;
use App\Models\Role;
use App\Notifications\NewPollOptionsNotification;
use App\Services\Events\LinkRights;
use App\Services\Mail\NotificationEmailService;
use App\Services\Messaging\OneSignalService;
use App\Services\Schedules\NotificationEmails;
use Illuminate\Console\Command;

class NotifyPollOptionChanges extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:notify-poll-option-changes';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify team members when their schedule has new pending poll option suggestions';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Selfhosted: check that a real mailer is configured
        if (! config('app.hosted') && in_array(config('mail.default'), [null, 'log', 'array'])) {
            $this->info('No mailer configured. Skipping poll option notifications.');

            return;
        }

        // Get all roles that have events with polls containing pending options
        $roles = Role::whereHas('events', function ($query) {
            $query->whereHas('polls', function ($pollQuery) {
                $pollQuery->whereNotNull('pending_options');
            });
        })->with('user')->get();

        $notifiedCount = 0;

        foreach ($roles as $role) {
            // On hosted, skip roles without email settings
            if (config('app.hosted') && ! $role->hasEmailSettings()) {
                continue;
            }

            // Count current pending poll options for this role
            $currentCount = EventPoll::whereHas('event', function ($query) use ($role) {
                $query->whereHas('roles', function ($roleQuery) use ($role) {
                    // Its own events, and the ones its link gives a say over (LinkRights).
                    $roleQuery->where('event_role.role_id', $role->id)
                        ->where(fn ($say) => $say->whereColumn('events.creator_role_id', 'event_role.role_id')
                            ->orWhere('roles.type', 'curator')
                            ->orWhere(fn ($given) => LinkRights::constrain($given)));
                });
            })->whereNotNull('pending_options')
                ->get()
                ->sum(function ($poll) {
                    return count($poll->pending_options ?? []);
                });

            // Get last notified count (default to 0 if null)
            $lastNotifiedCount = $role->last_notified_poll_option_count ?? 0;

            // Only notify if current count is greater than last notified count
            if ($currentCount > $lastNotifiedCount) {

                $editors = (new NotificationEmails($role))->getEditorsWantingNotification('new_poll_option');

                if ($editors->isNotEmpty()) {
                    $pushUrl = route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']);

                    foreach ($editors as $editor) {
                        $editor->notify(new NewPollOptionsNotification($role, $currentCount));

                        OneSignalService::pushToUser($editor, [
                            'title_key' => 'messages.push_new_poll_option_title',
                            'body_key' => 'messages.push_new_poll_option_body',
                            'url' => $pushUrl,
                            'options' => ['icon' => $role->profile_image_url],
                        ], $role);
                    }
                }

                $sharedSent = app(NotificationEmailService::class)
                    ->sendNotification($role, 'new_poll_option', new NewPollOptionsNotification($role, $currentCount), $editors);

                if ($editors->isNotEmpty() || $sharedSent) {
                    $role->last_notified_poll_option_count = $currentCount;
                    $role->save();

                    $notifiedCount++;
                }
            }
        }

        $this->info("Notified {$notifiedCount} roles with new poll option suggestions.");
    }
}
