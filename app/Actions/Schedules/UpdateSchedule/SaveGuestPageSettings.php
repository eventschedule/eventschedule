<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Jobs\PlaceScheduleVenues;
use App\Models\CustomDomainSetting;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Models\TicketReminderSetting;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\PageDesign;
use App\Services\Venues\VenueMap;

/**
 * A step of UpdateSchedule: what the schedule's guest page shows and how its ticket holders are
 * reminded, each in a table beside the schedule (`roles` is at its row limit), and each written
 * only from a save whose form carried it, because absent is not off. Run after the schedule's
 * own save and its pictures, so Aurora's Match header samples the header this save leaves.
 */
final class SaveGuestPageSettings
{
    /** Whether the venue map was on before this save, which decides what the page is told. */
    public function handle(UpdateScheduleInput $input, Role $role): bool
    {
        // Aurora's palette, arrangement and motion, which live beside the schedule
        // (aurora_settings) as the map's switches below do. Only on a save whose form drew the
        // Background row (aurora_submitted), and after the header pictures (UpdateSchedule saves them first), so Match header
        // samples the header this save leaves the schedule with.
        if ($input->auroraSubmitted) {
            Aurora::saveFromRequest($role, $input->form);
        }

        // What the guest page shows (guest_page_settings), beside the schedule for the reason
        // Aurora's settings are. Only on a save that carries the switch: absent is not off.
        if ($input->showNextEvent !== null) {
            GuestPageSetting::store($role, ['show_next_event' => $input->showNextEvent]);
        }

        // When ticket holders are reminded (ticket_reminder_settings), beside the schedule for the
        // same reason. Only fields the save carried: absent is not off. A switch left as the page
        // showed it, on a schedule whose owner has never chosen, is not stored: the schedule keeps
        // following Role::optionalMailOnByDefault(), which moves with its plan. Compared with what
        // the page SHOWED (ticket_reminders_shown), not with the default now, because this same save
        // may have added the schedule's own email settings and moved the default under it.
        $reminders = [];
        if ($input->ticketRemindersEnabled !== null) {
            $on = $input->ticketRemindersEnabled;
            $untouched = $input->ticketRemindersShown !== null && $on === $input->ticketRemindersShown;

            if (! $untouched || ! is_null($role->ticketReminderSetting->enabled)) {
                $reminders['enabled'] = $on;
            }
        }
        if ($input->ticketReminderHours !== null) {
            $reminders['hours_before'] = $input->ticketReminderHours;
        }
        TicketReminderSetting::store($role, $reminders);

        // The main address of a schedule served directly on its own domain, which lives beside
        // the schedule (custom_domain_settings) as Aurora's settings do. Only on a save that drew
        // the choice, for Direct mode, and on Enterprise, where every custom domain field is
        // frozen otherwise (the guard above).
        if ($input->customDomainMainAddress !== null
            && $role->isEnterprise()
            && $role->custom_domain_mode === 'direct'
            && in_array($input->customDomainMainAddress, CustomDomainSetting::VALUES, true)) {
            CustomDomainSetting::store($role, $input->customDomainMainAddress);
        }

        // The page style (Style > Background), in a table of its own as the map's switches are:
        // only on a save that carries it.
        if (in_array($input->pageMode, GuestPageSetting::MODES, true)) {
            GuestPageSetting::store($role, ['page_mode' => $input->pageMode]);
        }
        if (in_array($input->listImageSize, GuestPageSetting::LIST_IMAGE_SIZES, true)) {
            GuestPageSetting::store($role, ['list_image_size' => $input->listImageSize]);
        }
        // Only a change is written: every form carries it, and a save that leaves it alone must work
        // on an install whose migration has not run yet.
        if (PageDesign::exists($input->pageDesign) && $input->pageDesign !== ($role->guestPageSetting->page_design ?? GuestPageSetting::DEFAULTS['page_design'])) {
            GuestPageSetting::store($role, ['page_design' => $input->pageDesign]);
        }

        // The two switches are stored here and not by the fill above: the map's settings have a
        // table of their own, because `roles` cannot take another column. Only on a save that
        // carries the switch, so a save from anywhere else leaves the map as it was.
        $venueMapWasOn = VenueMap::enabledFor($role);

        if ($input->showVenuesMap !== null && VenueMap::offeredTo($role)) {
            // "Open on arrival" only when its switch was on the form: it is not drawn on an
            // install where nobody can allow cookies, and absent is not off.
            VenueMap::saveSettings(
                $role,
                $input->showVenuesMap,
                $input->venuesMapOpen ?? VenueMap::startsOpen($role)
            );
        }

        // A venue map that has not had its first pass: note its venues' addresses now, and give
        // them a head start from the queue (a dozen or so, a second apart). The timer does the
        // rest at four a minute, so a map of thirty venues is on the page in about five minutes.
        // Never inside this request: on the sync driver the job would run right here, and the
        // every-minute app:place-venues does the same work four addresses at a time.
        //
        // Nothing is looked up here: the addresses are noted, and asked about by the queued job
        // (one a second) or, where the queue runs inline, by app:place-venues on the timer. A map
        // whose addresses are all known already is ready on the spot.
        if (VenueMap::enabledFor($role) && ! VenueMap::refreshReady($role)) {
            if (config('queue.default') !== 'sync') {
                PlaceScheduleVenues::dispatch($role->id);
            }
        }

        return $venueMapWasOn;
    }
}
