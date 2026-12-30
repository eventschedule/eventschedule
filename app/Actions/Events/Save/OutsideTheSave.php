<?php

namespace App\Actions\Events\Save;

use App\Jobs\NotifyEventChange;
use App\Jobs\SendQueuedEmail;
use App\Jobs\SendQueuedSms;
use App\Mail\ClaimRole;
use App\Mail\ClaimVenue;
use App\Models\Event;
use App\Services\Admin\UsageTrackingService;
use App\Services\Events\EventAnnouncer;
use App\Services\Events\EventChangeNotifier;
use App\Services\Messaging\SmsService;
use App\Support\AfterCommit;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * What an event's save does once its rows are stored: the event counted toward the day's cap, the
 * performers and the venue nobody runs yet invited to claim their page, the calendars and the
 * webhooks told, and the people who hold a ticket to an event that changed.
 *
 * The save has happened by now, so none of these can undo it or be reported to the organizer as a
 * save that failed, and one that fails does not stop the next: each is reported and the rest go on.
 */
final class OutsideTheSave
{
    public function __construct(private EventAnnouncer $announcer) {}

    /** @return array{0: ?int, 1: ?int} how many attendees were told of a change, and how many of those are on the interest list */
    public function handle(PreparedEvent $save, WrittenEvent $written): array
    {
        [$event, $fields, $currentRole] = [$written->event, $save->fields, $save->currentRole];
        $notified = [null, null];

        // Anti-abuse: count this newly-created event toward the schedule's / user's daily cap.
        // Hosted-only and silent-fail inside track(); mirrors the enforcement guard in SaveEvent.
        if ($written->isNew && $currentRole) {
            AfterCommit::attempt(fn () => UsageTrackingService::track(UsageTrackingService::EVENT_CREATE, $currentRole->id));
        }

        AfterCommit::attempt(fn () => $this->inviteUnclaimedSchedules($fields, $event, $written->roles));

        AfterCommit::attempt(fn () => $this->announce($event, $currentRole, $written->wasDraft, $written->wasUnpublished));

        if ($written->changes && $fields->boolean('notify_attendees')) {
            AfterCommit::attempt(function () use ($event, $fields, $written, &$notified) {
                $notified = $this->notifyAttendees($event, $written->changes, $fields->input('notify_message'));
            });
        }

        return $notified;
    }

    private function inviteUnclaimedSchedules(EventFields $fields, Event $event, array $roles): void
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
    private function announce(Event $event, $currentRole, bool $wasDraftBeforeSave, bool $wasJustUnpublished): void
    {
        // Skip external sync and webhooks for draft events
        if (! $event->is_draft) {
            $this->announcer->announceSave($event, $currentRole, $event->wasRecentlyCreated || $wasDraftBeforeSave);
        } elseif ($wasJustUnpublished) {
            $this->announcer->takeOffCalendars($event, $currentRole);
        }
    }

    /**
     * Tell the people who hold a ticket to the event, or asked to hear of it, what changed.
     *
     * @return array{0: ?int, 1: ?int} how many are told, and how many of those are on the interest list
     */
    private function notifyAttendees(Event $event, array $changes, $note): array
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
