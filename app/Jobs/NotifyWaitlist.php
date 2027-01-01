<?php

namespace App\Jobs;

use App\Mail\WaitlistNotification;
use App\Models\Event;
use App\Models\TicketWaitlist;
use App\Queries\Events\EventStock;
use App\Services\Mail\InstallMail;
use App\Services\Messaging\OneSignalService;
use App\Services\Ticketing\EventSelling;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class NotifyWaitlist implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    protected int $eventId;

    protected string $eventDate;

    public function __construct(int $eventId, string $eventDate)
    {
        $this->eventId = $eventId;
        $this->eventDate = $eventDate;
    }

    public function handle(): void
    {
        $event = Event::with('tickets', 'roles')->find($this->eventId);

        if (! $event) {
            return;
        }

        // Check if availability has opened up
        if ($event->rsvp_enabled) {
            if ((new EventStock($event))->isRsvpFull($this->eventDate)) {
                return;
            }
        } else {
            if ((new EventStock($event))->allTicketsSoldOut($this->eventDate)) {
                return;
            }

            // Both halves, matching WaitlistController::join(). canOfferWaitlist() is the plan
            // check; canSellTickets() stops the mail promising a 24-hour window and linking to
            // ?tickets=true on a page whose ticket form no longer renders. Entries from schedules
            // that were selling under the old free allowance are still in the table, so this runs
            // against rows that were legitimately created.
            if (! (new EventSelling($event))->canOfferWaitlist() || ! $event->canSellTickets($this->eventDate)) {
                return;
            }
        }

        $role = $event->getRoleWithEmailSettings();

        // Nobody can be told, so nobody is offered a place that runs out a day later and costs them
        // theirs in the line. They wait on, as the page they joined from told them.
        if (! InstallMail::sends() && ! OneSignalService::isEnabled($role)) {
            return;
        }

        // Find the oldest waiting entry and atomically mark as notified
        $entry = DB::transaction(function () {
            $entry = TicketWaitlist::where('event_id', $this->eventId)
                ->where('event_date', $this->eventDate)
                ->where('status', 'waiting')
                ->orderBy('created_at', 'asc')
                ->lockForUpdate()
                ->first();

            if (! $entry) {
                return null;
            }

            $entry->update([
                'status' => 'notified',
                'notified_at' => now(),
                'expires_at' => now()->addHours(24),
            ]);

            return $entry;
        });

        if (! $entry) {
            return;
        }

        $mailable = new WaitlistNotification($entry, $event, $role);

        SendQueuedEmail::dispatch(
            $mailable,
            $entry->email,
            $role?->id,
            $entry->locale
        );

        OneSignalService::pushToGuestEmail($entry->email, $entry->locale ?: app()->getLocale(), [
            'title_key' => 'messages.push_waitlist_title',
            'body_key' => 'messages.push_waitlist_body',
            'body_params' => ['event' => $event->readIn(is_valid_language_code($entry->locale) ? $entry->locale : null)->name],
            'url' => $event->getGuestUrl(false, $entry->event_date, true),
            'options' => ['icon' => $role?->profile_image_url],
        ], $role);
    }
}
