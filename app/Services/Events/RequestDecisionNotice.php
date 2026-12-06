<?php

namespace App\Services\Events;

use App\Jobs\SendQueuedEmail;
use App\Mail\EventAccepted;
use App\Mail\EventDeclined;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Messaging\OneSignalService;
use Illuminate\Mail\Mailable;

/**
 * Telling whoever asked a schedule to list an event that it was accepted or declined: the mail and
 * the push, to the one person who really asked, if anybody did. Sent by the two Actions that
 * decide a request, App\Actions\Events\AcceptEventRequest and DeclineEventRequest, which until
 * 2026-12 were EventController::accept(), ::decline() and ::acceptAll(), each with its own copy of
 * the push.
 */
final class RequestDecisionNotice
{
    public function send(Event $event, Role $role, bool $accepted): void
    {
        if ($recipient = $this->recipient($event, $role)) {
            $this->mail($accepted ? new EventAccepted($event, $role, $recipient) : new EventDeclined($event, $role, $recipient), $recipient);

            OneSignalService::pushToUser($recipient, [
                'title_key' => $accepted ? 'messages.push_event_accepted_title' : 'messages.push_event_declined_title',
                'body_key' => $accepted ? 'messages.push_event_accepted_body' : 'messages.push_event_declined_body',
                'body_params' => ['event' => $event->name],
                'url' => $event->getGuestUrl(false, null, true),
                'options' => ['icon' => $role->profile_image_url],
            ], $role);
        }
    }

    /**
     * Who to tell that $role accepted or declined this event, or null if nobody asked $role for
     * anything. One rule for both verbs deliberately: the question "did this person request a
     * listing here" has the same answer either way, and two copies would drift.
     *
     * events.user_id is the event's CREATOR, stamped once at creation (SaveEvent, behind
     * an $isNewEvent guard) and never updated. It is NOT a record of who requested this schedule, so
     * "your event request at X has been accepted" (or declined) is only true for some of the rows
     * that reach here. Three shapes put a user in user_id who never made a request; each gets its
     * own skip.
     */
    private function recipient(Event $event, Role $role): ?User
    {
        // The curator pulled this event in themselves via a source, so a decision on it is an edit
        // to their own listing, not an answer to anybody. uncurate() already makes the identical
        // pivot write silently - this is what keeps the two routes agreeing.
        //
        // Defensive today rather than a live path: CuratorSourceService::linkMissing() inserts
        // is_accepted = 1, so these rows miss the Requests tab (pending only), and the Schedule
        // tab's Unscheduled list is populated for non-curators only (RoleAdminController) while
        // auto-sourced rows exist on curators only. This route is a plain isEditor()-gated POST
        // though, so it stays reachable outside those two buttons.
        //
        // Known trade-off of keying on the flag: a GENUINE request can be adopted as auto-sourced.
        // SaveEvent's roles()->sync() detaches curators absent from the posted list, and the next
        // CuratorSourceService::linkMissing() pass re-inserts them with is_accepted, is_auto_sourced
        // = 1, 1 (SaveEvent notes the same adoption path where it repairs those rows). Such a row
        // would be suppressed here. Exposure is small - it comes back accepted, so it leaves the
        // Requests queue - but it is a real edge, not an impossible one.
        $isAutoSourced = $event->roles()
            ->wherePivot('role_id', $role->id)
            ->wherePivot('is_auto_sourced', true)
            ->exists();

        if ($isAutoSourced) {
            return null;
        }

        // An appointment booking: the guest already got AppointmentConfirmed or AppointmentDeclined
        // from the Action that decided it, and user_id here is the schedule's own owner
        // (AppointmentService sets it that way), so this would be a second mail with the wrong
        // wording to the wrong person. Accept all skipped bookings before reaching here for the same
        // reason until both doors became AcceptEventRequest.
        if ($event->appointment_type_id) {
            return null;
        }

        // An anonymous submission borrowed the receiving schedule owner's id to satisfy a NOT NULL
        // column. They are a stand-in, never a submitter.
        if ($event->is_guest_submission) {
            return null;
        }

        $user = $event->user;

        if (! $user || ! $user->email || is_demo_mode()) {
            return null;
        }

        // Somebody on the deciding schedule's own team: they can see the outcome in the UI.
        if ($user->isMember($role->subdomain)) {
            return null;
        }

        return $user;
    }

    /**
     * The email half of telling a submitter about a decision. The push that follows it in send()
     * is gated separately, by push_settings inside OneSignalService.
     *
     * users.is_subscribed is the account-wide opt-out that the signed link in this email's footer
     * sets. A loose check, never `=== false`: the column has no cast, so MySQL hands back int 0 and
     * a strict comparison would never fire - which is the bug that kept these arriving after
     * somebody unsubscribed.
     */
    private function mail(Mailable $mail, User $recipient): void
    {
        if (! $recipient->is_subscribed) {
            return;
        }

        SendQueuedEmail::dispatch($mail, $recipient->email, null, $recipient->language_code);
    }
}
