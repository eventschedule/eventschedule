<?php

namespace App\Actions\Events\Save;

use App\Jobs\NotifyEventChange;
use App\Jobs\SendQueuedEmail;
use App\Jobs\SendQueuedSms;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Mail\ClaimRole;
use App\Mail\ClaimVenue;
use App\Models\Event;
use App\Services\Events\EventAnnouncer;
use App\Services\Events\EventCalendarSync;
use App\Services\Events\EventChangeNotifier;
use App\Services\Messaging\SmsService;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleCalendars;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Who an event's save tells: the performers and the venue nobody runs yet, invited to claim their
 * page, the calendars and the webhooks, and the people who hold a ticket to an event that changed.
 */
final class OutsideTheSave
{
    public function __construct(private EventAnnouncer $announcer) {}

    public function inviteUnclaimedSchedules(EventFields $fields, Event $event, array $roles): void
    {
        if (config('app.hosted') && ! $event->is_draft) {
            $sendEmailToMembers = $fields->input('send_email_to_members', []);
            $sendSmsToMembers = $fields->input('send_sms_to_members', []);

            foreach ($roles as $role) {
                if (! $role->isClaimed() && $role->is_subscribed) {
                    $shouldSendEmail = false;
                    $shouldSendSms = false;

                    if ($role->email) {
                        if ($role->isVenue()) {
                            $shouldSendEmail = ! empty($fields->input('send_email_to_venue', false));
                        } elseif ($role->isTalent()) {
                            $shouldSendEmail = ! empty($sendEmailToMembers[$role->email]);
                        }
                    } elseif ($role->phone && SmsService::isConfigured() && SmsService::mayNotify($role->phone)) {
                        if ($role->isVenue()) {
                            $shouldSendSms = ! empty($fields->input('send_sms_to_venue', false));
                        } elseif ($role->isTalent()) {
                            $shouldSendSms = ! empty($sendSmsToMembers[$role->phone]);
                        }
                    }

                    if ($shouldSendEmail) {
                        // $role->language_code, not the request locale: this is the fourth
                        // argument SendQueuedEmail has always taken and this call has never
                        // passed, so an invitation rendered in whatever language the CURATOR
                        // happened to be using. The third stays null on purpose - a null roleId
                        // is what keeps this on the platform mailer instead of metering it
                        // against a schedule's own allowance and dropping it inside their SMTP
                        // failure window.
                        if ($role->isVenue()) {
                            SendQueuedEmail::dispatch(
                                new ClaimVenue($event),
                                $role->email,
                                null,
                                $role->language_code
                            );
                        } elseif ($role->isTalent()) {
                            // $role, explicitly: ClaimRole used to resolve its own recipient as
                            // $event->role(), the FIRST talent on the bill, so every act after the
                            // first was mailed about someone else and handed that someone's email
                            // address and unsubscribe link.
                            SendQueuedEmail::dispatch(
                                new ClaimRole($event, $role),
                                $role->email,
                                null,
                                $role->language_code
                            );
                        }
                    } elseif ($shouldSendSms) {
                        $token = Str::random(40);
                        Cache::put('sms_signup_'.$token, $role->phone, now()->addDays(30));
                        $url = route('sign_up', ['sms_token' => $token]);
                        $eventName = str_replace(["\r", "\n"], ' ', Str::limit($event->name, 60));
                        $message = __('messages.sms_claim_message', ['event' => $eventName, 'url' => $url]);
                        SendQueuedSms::dispatch($role->phone, $message);
                    }
                }
            }
        }
    }

    /** The calendars the schedule is connected to and the event webhooks, for an event that is published or was until now. */
    public function announce(Event $event, $currentRole, bool $wasDraftBeforeSave, bool $wasJustUnpublished): void
    {
        // Skip external sync and webhooks for draft events
        if (! $event->is_draft) {
            $isNewOrJustPublished = $event->wasRecentlyCreated || $wasDraftBeforeSave;

            $this->announcer->announceSave($event, $currentRole, $isNewOrJustPublished);
        } elseif ($wasJustUnpublished) {
            // Remove from external calendars when un-publishing
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToGoogle()) {
                (new EventCalendarSync($event))->syncToGoogleCalendar('delete');
            } elseif ($currentRole) {
                // Delete from member calendars even when owner sync is not enabled
                foreach ((new NotificationEmails($currentRole))->getMembersWithCalendarSync() as $member) {
                    if ($member->google_token) {
                        SyncEventToGoogleCalendar::dispatchSync(
                            $event, $currentRole, 'delete', $member, $member->pivot->google_calendar_id
                        );
                    }
                }
            }
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToMicrosoft()) {
                (new EventCalendarSync($event))->syncToMicrosoftCalendar('delete');
            }
            if ($currentRole && (new ScheduleCalendars($currentRole))->syncsToCalDAV()) {
                (new EventCalendarSync($event))->syncToCalDAV('delete');
            }
        }
    }

    /**
     * Tell the people who hold a ticket to the event, or asked to hear of it, what changed.
     *
     * @return array{0: ?int, 1: ?int} how many are told, and how many of those are on the interest list
     */
    public function notifyAttendees(Event $event, array $changes, $note): array
    {
        $isPast = ! $event->days_of_week
            && $event->starts_at
            && Carbon::createFromFormat('Y-m-d H:i:s', $event->starts_at, 'UTC')->isPast();

        // hasAnyoneToTell(), not hasRecipients(): the latter counts SALES only, so an
        // event with an interest list and no sales never dispatched at all and the
        // interest half of notifyChange() was unreachable - while event_interest_help
        // promised a note "if the date or venue changes and the organizer sends one".
        if (! $isPast && EventChangeNotifier::hasAnyoneToTell($event)) {
            NotifyEventChange::dispatch($event->id, $changes, $note ? Str::limit($note, 280, '') : null);
            // notifiableCount(), not recipientCount(): the latter counts buyers who
            // EXIST, and this number is used to tell the organizer who was told. A
            // schedule on the platform mailer cannot write to its buyers at all, and an
            // event with an interest list and no sales was reporting 0 - so the app showed
            // "saved without notifying" while the mail went out.
            $notified = EventChangeNotifier::notifiableCount($event);

            // The GATED count, matching what notifyInterested() will actually send. The raw
            // interestedCount() would report people the 50-recipient ceiling refuses.
            return [$notified, EventChangeNotifier::interestedNotifiableCount($event)];
        }

        return [null, null];
    }
}
