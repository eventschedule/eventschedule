<?php

namespace App\Actions\Events;

use App\Actions\Schedules\AutoCurateEvent;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Events\PendingRequestNotice;
use App\Services\Outbound\ScheduleWebhooks;
use App\Services\Schedules\BookingForm;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Schedules\Subdomains;
use App\Utils\ColorUtils;
use App\Utils\SlugUtils;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * File a booking request with the schedule it was sent to: the place it names, the event itself
 * (built here, never through SaveEvent), its count toward the schedule's daily cap,
 * its place on the schedule and the venue, the owners told, and the schedule's default curators.
 *
 * The door (BookingRequestController::bookingRequest()) keeps what only it knows: the honeypot,
 * the schedule's gates and its daily cap, the validation by the schedule's own form, the account
 * the visitor asked for and the sign-in, the session and the funnel counter, and the answer.
 * Moved out of the door as it was (docs/REFACTOR_PLAN.md, Stage 4 for events; the plan's S2.8
 * tail), reading its input where the door read the request.
 */
final class SubmitBookingRequest
{
    public function handle(SubmitBookingRequestInput $input): SubmitBookingRequestOutcome
    {
        $role = $input->role;
        $user = $input->submitter;
        $allowOnline = (new BookingForm($role))->bookingFormAllowsOnline();
        $askPhone = (new BookingForm($role))->bookingFormAsksPhone();

        // A schedule that switched Online off never gets an online event from this form.
        $isOnline = $allowOnline && $input->wantsOnline;

        // Create venue Role with location info
        $venue = $this->placeOf($input, $role, $user);

        [$startsAt, $startsAtTimezone] = $this->startsAt($input, $role, $user);

        $event = $this->newEvent($input, $role, $startsAt, $startsAtTimezone, $isOnline);

        // Same stand-in as SaveEvent: user_id is NOT NULL, so an anonymous request has
        // to borrow the schedule owner. This path hand-builds the Event and never reaches
        // saveEvent(), so it sets the flag itself - AutoCurateEvent below fans the row onto the
        // schedule's default curators, and a decline there would otherwise mail the owner about a
        // request a stranger made. Ticking "create an account" logs the submitter in at the door,
        // so they stay false: they really are the submitter.
        $isGuestSubmission = ! $user;

        $this->recordContact($event, $input, $user, $isGuestSubmission, $askPhone);

        $user = $user ?: $role->user;
        $event->user_id = $user->id;
        $event->is_guest_submission = $isGuestSubmission;

        $this->recordAnswers($event, $input, $role);

        $eventName = $input->eventName ?: __('messages.booking_request');
        // Both inputs can collapse under Str::slug alone: a non-Latin event_name, and the
        // translated fallback above when the locale is Hebrew or similar.
        $event->slug = SlugUtils::slugOrRomanize($eventName, 'booking').'-'.strtolower(Str::random(6));
        $event->save();

        // Anti-abuse: count this booking-request event toward the schedule's daily cap.
        UsageTrackingService::track(UsageTrackingService::EVENT_CREATE, $role->id);

        $isAccepted = $this->fileOnSchedules($event, $role, $venue, $input, $isGuestSubmission);

        // Auto-curate event
        app(AutoCurateEvent::class)->handle($role, $event, $input->submitter);

        return new SubmitBookingRequestOutcome($event, $isAccepted, $isGuestSubmission);
    }

    /**
     * The place the request names: the schedule itself when it is a venue, or a new venue made
     * from the address the visitor typed (theirs when they are signed in), or none.
     */
    private function placeOf(SubmitBookingRequestInput $input, Role $role, ?User $user): ?Role
    {
        $venue = null;

        if ($role->isVenue()) {
            // Venue schedule: use the schedule itself as the venue
            $venue = $role;
        } elseif ($input->venueName || $input->venueAddress1 || $input->venueCity) {
            $venue = new Role;
            $venue->name = $input->venueName ?? null;
            $venue->type = 'venue';
            $venue->address1 = $input->venueAddress1;
            $venue->city = $input->venueCity;
            $venue->state = $input->venueState;
            $venue->postal_code = $input->venuePostalCode;
            // Named after the address when the visitor gave none (Role::fillNameFromAddress()). Its
            // public address stays random then: a booking names a place before anyone accepts it,
            // and that place is often somebody's home.
            $venue->subdomain = Subdomains::generateSubdomain($input->venueName, $input->venueNameEn, shortest: false);
            $venue->fillNameFromAddress();
            $countryCode = $input->venueCountryCode ?: $role->country_code;
            $venue->country_code = $countryCode ? strtolower($countryCode) : null;
            $venue->language_code = $role->language_code;
            $venue->timezone = $role->timezone;
            $venue->background_colors = ColorUtils::randomGradient();
            $venue->background_rotation = rand(0, 359);
            $venue->font_color = '#ffffff';
            $venue->save();
            $venue->refresh();

            if ($user) {
                $venue->user_id = $user->id;
                $venue->email_verified_at = $user->email_verified_at;
                $venue->save();

                $user->roles()->attach($venue->id, ['level' => 'owner', 'created_at' => now()]);

                if (! $user->default_role_id) {
                    $user->default_role_id = $venue->id;
                    $user->save();
                }
            }
            // No "or whoever has an account under the contact email": the address is typed by a
            // stranger and proves nothing. That branch made any visitor able to plant a venue,
            // verified and public, in any user's account, and to make it their default schedule.
        }

        return $venue;
    }

    /**
     * @return array{0: ?string, 1: ?string} the start in UTC, and the zone it was typed in
     */
    private function startsAt(SubmitBookingRequestInput $input, Role $role, ?User $user): array
    {
        // Build starts_at from date + time, anchored to the schedule's timezone (not the
        // submitting user's personal account timezone) so the saved time matches the schedule.
        $startsAt = null;
        $startsAtTimezone = null;
        if ($input->date && $input->startTime) {
            $startsAtTimezone = $role->timezone ?? $user->timezone ?? config('app.timezone');
            $startsAt = Carbon::createFromFormat('Y-m-d H:i', $input->date.' '.$input->startTime, $startsAtTimezone)
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s');
        }

        return [$startsAt, $startsAtTimezone];
    }

    /**
     * The event the request asks for: its schedule, name, description, time, length and link.
     */
    private function newEvent(SubmitBookingRequestInput $input, Role $role, ?string $startsAt, ?string $startsAtTimezone, bool $isOnline): Event
    {
        // Create the event
        $event = new Event;
        // Every other persisted creation site sets this (SaveEvent, AppointmentService,
        // the calendar syncs, BackupImporter); this one did not, so every booking-request event
        // carried a NULL creator_role_id. That kills arm 1 of Event::scopeManagedThrough(), and
        // with require_approval on the pivot below is attached at is_accepted = null, which kills
        // arm 2 - leaving the event visible to the owner and invisible to the schedule's own
        // admins in the check-in and scan pickers. CheckData cannot see it either: its creator
        // check opens whereNotNull('creator_role_id').
        $event->creator_role_id = $role->id;
        $event->name = $input->eventName ?: __('messages.booking_request');
        $event->description = $input->description;
        $event->starts_at = $startsAt;
        $event->timezone = $startsAtTimezone;
        if ($startsAt && $input->endTime !== null) {
            // Hours, as every other event stores it. An end before the start is the next day.
            [$startHour, $startMinute] = array_map('intval', explode(':', $input->startTime));
            [$endHour, $endMinute] = array_map('intval', explode(':', $input->endTime));
            $minutes = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);
            $minutes += $minutes < 0 ? 1440 : 0;
            $event->duration = $minutes > 0 ? round($minutes / 60, 2) : null;
        }
        $event->event_url = $isOnline ? ($input->eventUrl ?: 'online') : null;

        return $event;
    }

    private function recordContact(Event $event, SubmitBookingRequestInput $input, ?User $user, bool $isGuestSubmission, bool $askPhone): void
    {
        // The submitter's own details. Collected and then dropped before now, which left the owner a
        // request they had no way to answer (issue #124). Written HERE, above the owner fallback
        // below, because that line replaces $user with the schedule owner. A signed-in submitter is
        // recorded the same way so the Requests card has one place to read from - the same reason an
        // appointment booking copies name/email/phone onto its sale even for a signed-in guest.
        // strip_tags on the phone only, matching AppointmentService::book(): it is the one value
        // rendered inside an href (tel:), and the other two are echoed as text.
        $event->contact_name = $isGuestSubmission ? $input->contactName : $user->name;
        $event->contact_email = $isGuestSubmission ? $input->contactEmail : $user->email;
        $event->contact_phone = $askPhone && $input->contactPhone !== null
            ? strip_tags(trim($input->contactPhone))
            : null;
    }

    private function recordAnswers(Event $event, SubmitBookingRequestInput $input, Role $role): void
    {
        // This path builds the Event by hand instead of going through SaveEvent, so it
        // has to run the same option whitelist itself.
        if ($input->requestFields) {
            $customFieldValues = (new ScheduleCustomFields($role))->sanitizeCustomFieldValues(
                $input->customFieldValues,
                $input->requestFields
            );
            $event->custom_field_values = ! empty($customFieldValues) ? $customFieldValues : null;
            $event->custom_field_values_role_id = $event->custom_field_values ? $role->id : null;
        }
    }

    /**
     * The request on the schedule it was sent to and on the place it names, each accepted or
     * waiting by the one acceptance rule, and the owners told of one that waits.
     */
    private function fileOnSchedules(Event $event, Role $role, ?Role $venue, SubmitBookingRequestInput $input, bool $isGuestSubmission): ?bool
    {
        // The one acceptance rule (ScheduleAccess::autoAcceptsEventFrom()), with the person who is really
        // signed in. The line that was here read require_approval and nothing else, so the owner's
        // own request waited for the owner, and a schedule nobody owns filed every request as
        // waiting for an approval nobody could give.
        $submitter = $isGuestSubmission ? null : $input->submitter;
        $isAccepted = (new ScheduleAccess($role))->autoAcceptsEventFrom($submitter) ? true : null;
        $event->roles()->attach($role->id, ['is_accepted' => $isAccepted]);

        // The place follows the request (skip if the venue is the schedule itself). It was
        // attached as accepted whatever happened to the request, so a request the schedule had not
        // answered, or had declined, was listed on the venue's public page. A venue the submitter
        // owns is theirs to list on; one made up for this request is listed when the request is.
        if ($venue && $venue->id !== $role->id) {
            $onVenue = $venue->user_id ? (new ScheduleAccess($venue))->autoAcceptsEventFrom($submitter) : (bool) $isAccepted;
            $event->roles()->attach($venue->id, ['is_accepted' => $onVenue ? true : null]);

            if (! $onVenue) {
                ScheduleWebhooks::requested($venue, $event);
            }
        }

        if ($isAccepted === null) {
            PendingRequestNotice::tell($role);
            ScheduleWebhooks::requested($role, $event);
        }

        return $isAccepted;
    }
}
