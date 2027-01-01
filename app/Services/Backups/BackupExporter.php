<?php

namespace App\Services\Backups;

use App\Models\AppointmentType;
use App\Models\AudienceSetting;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventFaq;
use App\Models\EventFeedback;
use App\Models\EventInterest;
use App\Models\EventPart;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\EventSeatingMap;
use App\Models\EventVideo;
use App\Models\GiftCard;
use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\NewsletterUnsubscribe;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingItem;
use App\Models\PromoCode;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\Sale;
use App\Models\SeatingDecoration;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\SeatingTable;
use App\Models\Ticket;
use App\Models\TicketWaitlist;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\LinkRights;
use App\Services\GuestPages\Aurora;
use App\Services\Translation\TranslationGlossary;
use Illuminate\Support\Facades\Log;

/**
 * Writing a backup: everything a schedule holds, as the JSON of the archive, with the list of
 * picture files the archive takes beside it (BackupImages). Each id travels as a `_ref` into the
 * same file, never as a row of this install. ProcessBackupExport packs the result.
 */
final class BackupExporter
{
    private const MAX_SEATING_MAPS_PER_EVENT = 500;

    /**
     * Seating snapshots dropped by the per-event cap during this export.
     *
     * Carried into the file's meta block rather than only the log, so an operator restoring a
     * backup that comes back short of dates can see why without server access.
     *
     * @var array<int,string>
     */
    private array $seatingTruncationWarnings = [];

    public function exportSchedules(array $roles, bool $includeImages, BackupJob $job): array
    {
        $schedules = [];
        $imageFiles = [];
        $total = count($roles);

        foreach ($roles as $index => $role) {
            $job->update(['progress' => [
                'current' => $index + 1,
                'total' => $total,
                'current_label' => $role->name,
            ]]);

            $scheduleData = $this->exportRole($role, $includeImages, $imageFiles);
            $schedules[] = $scheduleData;
        }

        $meta = [
            'version' => '1.0',
            'app_version' => config('app.version', '1.0.0'),
            'exported_at' => now()->toIso8601String(),
            'exported_by' => $job->user->email,
            'includes_images' => $includeImages,
        ];

        if ($this->seatingTruncationWarnings) {
            $meta['warnings'] = $this->seatingTruncationWarnings;
        }

        return [
            'json' => ['meta' => $meta, 'schedules' => $schedules],
            'images' => $imageFiles,
        ];
    }

    private function exportRole(Role $role, bool $includeImages, array &$imageFiles): array
    {
        $stripNewsletterPii = config('app.hosted');

        $roleData = $this->exportRoleData($role, $includeImages, $imageFiles);

        $groupsData = $this->exportGroups($role);

        $events = $role->events()->get();
        $givenIds = $role->events()->tap(fn ($links) => LinkRights::constrain($links))->pluck('events.id')->flip();
        $ownIds = $role->ownEvents()->pluck('events.id')->flip();
        $eventsData = [];
        foreach ($events as $event) {
            // The rule the sales pages ask (EventRights::canViewEventData()), for the schedule: its
            // own events, and one it accepted as the venue or a performer, by a link that gives
            // rights (LinkRights). A listing, a request
            // nobody answered and a declined one are the public event and nothing more, and one no
            // guest can open is left out.
            $whole = $ownIds->has($event->id) || (! $role->isCurator() && $event->pivot->is_accepted && $givenIds->has($event->id));
            if (! $whole && ($event->is_draft || $event->is_internal || $event->isPasswordProtected() || $event->appointment_type_id)) {
                continue;
            }

            $eventsData[] = $this->exportEvent($event, $role, $includeImages, $imageFiles, $whole);
        }

        $newsletters = Newsletter::where('role_id', $role->id)->get();
        $newslettersData = [];
        foreach ($newsletters as $newsletter) {
            $newslettersData[] = $this->exportNewsletter($newsletter, $stripNewsletterPii);
        }

        $segmentsData = $this->exportSegments($role, $stripNewsletterPii);

        $abTestsData = $this->exportAbTests($role);

        $unsubscribesData = $this->exportUnsubscribes($role, $stripNewsletterPii);

        $subscribersData = $this->exportSubscribers($role, $stripNewsletterPii);

        return [
            'role' => $roleData,
            'groups' => $groupsData,
            'events' => $eventsData,
            'newsletters' => $newslettersData,
            'newsletter_segments' => $segmentsData,
            'newsletter_ab_tests' => $abTestsData,
            'newsletter_unsubscribes' => $unsubscribesData,
            'role_subscribers' => $subscribersData,
            // The Followers tab's switch, with the sign-ups it held (held_at, above). It names nobody.
            'audience_settings' => ['review_signups' => AudienceSetting::reviewsSignups($role)],
            'gift_cards' => $this->exportGiftCards($role),
            'promoter_links' => $this->exportPromoterLinks($role),
            'participant_bookings' => $this->exportParticipantBookings($role),
            'appointment_types' => $this->exportAppointmentTypes($role),
            // Templates, exported with the schedule that owns them. The per-occurrence snapshots
            // travel with their event, because that is what they belong to.
            'seating_plans' => $this->exportSeatingPlans($role),
        ];

        // Curator event sources are deliberately NOT carried in a backup. A restore always
        // creates a new schedule whose events are fresh copies, so re-establishing a live
        // link to the source as well would list every event twice - once as the imported
        // copy, once as the live original. The exported events already hold the calendar;
        // the source list is re-added by hand on the restored schedule.
    }

    private function exportRoleData(Role $role, bool $includeImages, array &$imageFiles): array
    {
        $roleData = [];
        foreach (BackupFields::ROLE_EXPORT_FIELDS as $field) {
            $roleData[$field] = $role->getAttributes()[$field] ?? null;
        }
        $roleData['subdomain'] = $role->subdomain;
        // Aurora lives beside the schedule (aurora_settings). The seed is the one the page draws,
        // even with no row: without a row it comes from the schedule's id, and a restored schedule
        // has a new one, which would rearrange its page.
        $aurora = Aurora::for($role);
        $roleData['aurora_settings'] = [
            'palette' => $aurora->palette,
            'colors' => $role->auroraSetting->colors,
            'seed' => $aurora->seed,
            'motion' => $aurora->moves(),
        ];

        // What the guest page shows lives beside the schedule too (guest_page_settings).
        $roleData['guest_page_settings'] = [
            'show_next_event' => (bool) $role->guestPageSetting->show_next_event,
            'page_mode' => $role->guestPageSetting->page_mode ?? 'auto',
            'list_image_size' => $role->guestPageSetting->list_image_size ?? 'small',
            'page_design' => $role->guestPageSetting->page_design ?? 'classic',
        ];

        // When ticket holders are reminded lives beside the schedule too (ticket_reminder_settings).
        // `enabled` is null while the owner has not chosen, so a restore keeps following the default.
        $roleData['ticket_reminder_settings'] = [
            'enabled' => is_null($role->ticketReminderSetting->enabled) ? null : (bool) $role->ticketReminderSetting->enabled,
            'hours_before' => (int) $role->ticketReminderSetting->hours_before,
        ];

        // Whether new events take performers lives beside the schedule too (new_event_settings).
        $roleData['new_event_settings'] = [
            'add_performers' => (bool) $role->newEventSetting->add_performers,
        ];

        // The translation glossary (translation_glossary_entries), in its order. A null
        // translation keeps the term as written.
        $roleData['translation_glossary'] = array_map(
            fn ($entry) => ['term' => $entry['term'], 'translation' => $entry['translation']],
            TranslationGlossary::entries($role)
        );

        if ($includeImages) {
            BackupImages::collectRoleImages($role, $roleData, $imageFiles);
        }

        return $roleData;
    }

    private function exportGroups(Role $role): array
    {
        $groups = $role->groups()->get();
        $groupsData = [];
        foreach ($groups as $group) {
            $groupsData[] = [
                '_ref_id' => $group->id,
                'name' => $group->name,
                'name_en' => $group->name_en,
                'slug' => $group->slug,
                'color' => $group->color,
            ];
        }

        return $groupsData;
    }

    private function exportSegments(Role $role, bool $stripNewsletterPii): array
    {
        $segments = NewsletterSegment::where('role_id', $role->id)->get();
        $segmentsData = [];
        foreach ($segments as $segment) {
            $segmentData = [
                '_ref_id' => $segment->id,
                'name' => $segment->name,
                'type' => $segment->type,
                'filter_criteria' => $segment->filter_criteria,
            ];
            if ($stripNewsletterPii) {
                $segmentData['segment_users'] = [];
            } else {
                $segmentUsers = NewsletterSegmentUser::where('newsletter_segment_id', $segment->id)->get();
                $segmentData['segment_users'] = $segmentUsers->map(function ($user) {
                    return [
                        'email' => $user->email,
                        'name' => $user->name,
                    ];
                })->toArray();
            }
            $segmentsData[] = $segmentData;
        }

        return $segmentsData;
    }

    private function exportAbTests(Role $role): array
    {
        $abTests = NewsletterAbTest::where('role_id', $role->id)->get();
        $abTestsData = $abTests->map(function ($test) {
            return [
                '_ref_id' => $test->id,
                'name' => $test->name,
                'test_field' => $test->test_field,
                'sample_percentage' => $test->sample_percentage,
                'winner_criteria' => $test->winner_criteria,
                'winner_wait_hours' => $test->winner_wait_hours,
                'winner_selected_at' => $test->winner_selected_at?->toDateTimeString(),
                'winner_variant' => $test->winner_variant,
                'status' => $test->status,
            ];
        })->toArray();

        return $abTestsData;
    }

    private function exportUnsubscribes(Role $role, bool $stripNewsletterPii): array
    {
        if ($stripNewsletterPii) {
            $unsubscribesData = [];
        } else {
            $unsubscribes = NewsletterUnsubscribe::where('role_id', $role->id)->get();
            $unsubscribesData = $unsubscribes->map(function ($unsub) {
                return [
                    'email' => $unsub->email,
                    'unsubscribed_at' => $unsub->unsubscribed_at,
                ];
            })->toArray();
        }

        return $unsubscribesData;
    }

    private function exportSubscribers(Role $role, bool $stripNewsletterPii): array
    {
        // Account-less audience. Schedule data, not user data - and without it a restore silently
        // loses the schedule's whole subscriber list. Honours the same PII gate as the
        // unsubscribes above, and carries confirmed_at so a restore cannot promote somebody who
        // never confirmed into a mailable recipient.
        if ($stripNewsletterPii) {
            $subscribersData = [];
        } else {
            $subscribersData = RoleSubscriber::where('role_id', $role->id)
                ->get()
                // held_at, only on a sign-up still waiting for the owner's review (issue #144): it
                // comes back waiting, not as one that was mailed and never confirmed.
                ->map(fn ($subscriber) => $subscriber->only(['email', 'name', 'locale', 'source', 'confirmed_at', 'created_at'])
                    + array_filter(['held_at' => $subscriber->held_at]))
                ->toArray();
        }

        return $subscribersData;
    }

    /**
     * Reusable seating plans belonging to a schedule.
     *
     * Soft-deleted plans go too: an event may still point at one, and dropping it here would make
     * the restore write a dangling seating_plan_id.
     */
    private function exportSeatingPlans(Role $role): array
    {
        return SeatingPlan::where('role_id', $role->id)->get()->map(fn ($plan) => array_merge([
            '_ref_id' => $plan->id,
            'name' => $plan->name,
            'description' => $plan->description,
            'is_deleted' => (bool) $plan->is_deleted,
            // The room's own selling rules. Dropped, a restore silently turns the single-seat rule
            // back ON for a venue that deliberately turned it off - and materialize() then seeds
            // every future date from the wrong default.
            'orphan_rule_enabled' => (bool) $plan->orphan_rule_enabled,
            'orphan_rule_min_gap' => (int) $plan->orphan_rule_min_gap,
            'orphan_rule_lift_pct' => (int) $plan->orphan_rule_lift_pct,
        ], $this->exportSeatingStructure('seating_plan_id', $plan->id)))->toArray();
    }

    /**
     * Per-occurrence snapshots, with who is sitting where.
     *
     * Dropping these would restore a sold-out house as an empty map, so every seat a buyer already
     * holds a confirmation for would go back on sale.
     */
    private function exportSeatingMaps(Event $event): array
    {
        if (! $event->seating_plan_id) {
            return [];
        }

        $maps = EventSeatingMap::where('event_id', $event->id)->orderBy('event_date')->get();

        // FILTER FIRST, then cap. The other way round - which is how this was written - takes the
        // first 500 dates in calendar order and only then asks which of them carry anything, so an
        // event with 800 mostly-untouched dates could export ZERO snapshots while silently dropping
        // the sold ones sitting at positions 501+. Dropping a booked date out of a backup is the
        // one thing this code exists to prevent.
        $maps = $maps->filter(fn ($map) => $this->snapshotIsWorthKeeping($map, $event))->values();

        if ($maps->count() > self::MAX_SEATING_MAPS_PER_EVENT) {
            // Never a silent truncation: say what was dropped, so a restore that comes back short
            // is explicable rather than mysterious.
            Log::warning('Backup: seating snapshots truncated', [
                'event_id' => $event->id,
                'total' => $maps->count(),
                'exported' => self::MAX_SEATING_MAPS_PER_EVENT,
            ]);
            $this->seatingTruncationWarnings[] = __('messages.backup_truncated_seating', [
                'limit' => number_format(self::MAX_SEATING_MAPS_PER_EVENT),
                'total' => number_format($maps->count()),
                'event' => $event->name ?? '',
            ]);
            $maps = $maps->take(self::MAX_SEATING_MAPS_PER_EVENT);
        }

        return $maps
            ->map(fn ($map) => array_merge([
                'event_date' => $map->event_date,
                '_seating_plan_ref_id' => $map->seating_plan_id,
                'orphan_rule_enabled' => (bool) $map->orphan_rule_enabled,
                'orphan_rule_min_gap' => $map->orphan_rule_min_gap,
                'orphan_rule_lift_pct' => $map->orphan_rule_lift_pct,
                'materialized_at' => $map->materialized_at,
            ], $this->exportSeatingStructure('event_seating_map_id', $map->id)))
            ->toArray();
    }

    /**
     * Is this snapshot carrying anything the plan cannot reproduce?
     *
     * A materialized map is a COPY of the template, so a date nobody has touched adds nothing to a
     * backup and is re-materialized on first use after the restore. Exporting them all anyway is
     * not a rounding error: a 1,200-seat house over 30 dates measured at 36,000 seat rows and
     * 11.6 MB of JSON, and the cap above allows sixty times that. A long run of untouched dates
     * would produce a backup nobody can take.
     *
     * Kept when: a seat is sold or held back, a section has been removed, a seat exists that no
     * template seat produced, or the seat count no longer matches the plan.
     *
     * The one thing this loses is a per-date edit that MOVED seats without changing how many there
     * are and without selling any - the restored date falls back to the template layout. That is a
     * cosmetic regression on an unsold date, traded against backups that can actually be written.
     */
    private function snapshotIsWorthKeeping(EventSeatingMap $map, Event $event): bool
    {
        $hasBookings = SeatingSeat::where('event_seating_map_id', $map->id)
            ->where('status', '!=', 'available')
            ->exists();

        if ($hasBookings) {
            return true;
        }

        $removedSection = SeatingSection::where('event_seating_map_id', $map->id)
            ->where('is_deleted', true)
            ->exists();

        if ($removedSection) {
            return true;
        }

        $orphanSeat = SeatingSeat::where('event_seating_map_id', $map->id)
            ->whereNull('source_seat_id')
            ->exists();

        if ($orphanSeat) {
            return true;
        }

        $planId = $map->seating_plan_id ?: $event->seating_plan_id;

        if (! $planId) {
            return true;
        }

        // Decorations too, on the same reasoning as the seat count: a date that has had its stage
        // moved or a label added is no longer a copy of the template, and dropping it would restore
        // the template's layout over the operator's per-date edit.
        if (SeatingDecoration::where('event_seating_map_id', $map->id)->count()
            !== SeatingDecoration::where('seating_plan_id', $planId)->count()) {
            return true;
        }

        return SeatingSeat::where('event_seating_map_id', $map->id)->count()
            !== SeatingSeat::where('seating_plan_id', $planId)->count();
    }

    /**
     * Levels, sections, tables and seats for one owner - a plan or a map, which share these tables
     * and differ only by which owner column is set.
     *
     * Every parent link travels as a _ref into the SAME export, never as a raw id: the restore
     * lands on a different install (or the same one with different ids), and a raw id would either
     * abort on the foreign key or, worse, bind a seat to a stranger's booking.
     */
    private function exportSeatingStructure(string $ownerColumn, int $ownerId): array
    {
        $levels = SeatingLevel::where($ownerColumn, $ownerId)->orderBy('position')->get();
        $sections = SeatingSection::where($ownerColumn, $ownerId)->orderBy('position')->get();
        $tables = SeatingTable::whereIn('seating_section_id', $sections->pluck('id'))->get();
        $seats = SeatingSeat::where($ownerColumn, $ownerId)
            ->orderBy('row_position')->orderBy('position')->get();
        $decorations = SeatingDecoration::where($ownerColumn, $ownerId)->orderBy('position')->get();

        return [
            'levels' => $levels->map(fn ($l) => [
                '_ref_id' => $l->id,
                'name' => $l->name, 'position' => $l->position,
                'width' => $l->width, 'height' => $l->height,
            ])->all(),
            'decorations' => $decorations->map(fn ($d) => [
                '_level_ref_id' => $d->seating_level_id,
                'kind' => $d->kind, 'label' => $d->label,
                'x' => $d->x, 'y' => $d->y,
                'width' => $d->width, 'height' => $d->height,
                'rotation' => $d->rotation, 'position' => $d->position,
            ])->all(),
            'sections' => $sections->map(fn ($sec) => [
                '_ref_id' => $sec->id,
                '_level_ref_id' => $sec->seating_level_id,
                '_ticket_ref_id' => $sec->ticket_id,
                '_table_ticket_ref_id' => $sec->table_ticket_id,
                'name' => $sec->name, 'color' => $sec->color, 'kind' => $sec->kind,
                'capacity' => $sec->capacity, 'band' => $sec->band,
                'accessibility_only' => (bool) $sec->accessibility_only,
                'x' => $sec->x, 'y' => $sec->y, 'rotation' => $sec->rotation,
                'position' => $sec->position, 'shape' => $sec->shape,
                'is_deleted' => (bool) $sec->is_deleted,
            ])->all(),
            'tables' => $tables->map(fn ($t) => [
                '_ref_id' => $t->id,
                '_section_ref_id' => $t->seating_section_id,
                'label' => $t->label, 'shape' => $t->shape, 'seat_count' => $t->seat_count,
                'booking_mode' => $t->booking_mode,
                'x' => $t->x, 'y' => $t->y, 'rotation' => $t->rotation,
                'width' => $t->width, 'height' => $t->height,
            ])->all(),
            'seats' => $seats->map(fn ($seat) => [
                '_ref_id' => $seat->id,
                '_section_ref_id' => $seat->seating_section_id,
                '_table_ref_id' => $seat->seating_table_id,
                '_source_seat_ref_id' => $seat->source_seat_id,
                '_sale_ref_id' => $seat->sale_id,
                '_sale_ticket_ref_id' => $seat->sale_ticket_id,
                'row_label' => $seat->row_label, 'row_position' => $seat->row_position,
                'seat_label' => $seat->seat_label,
                'x' => $seat->x, 'y' => $seat->y, 'kind' => $seat->kind,
                'aisle_after' => (bool) $seat->aisle_after, 'position' => $seat->position,
                'status' => $seat->status,
                'hold_kind' => $seat->hold_kind, 'hold_note' => $seat->hold_note,
                'hold_expires_at' => $seat->hold_expires_at,
                // Who is already through the door. Restoring a night in progress without this
                // silently empties the arrivals the sheet and the console are drawing.
                'checked_in_at' => $seat->checked_in_at,
            ])->all(),
        ];
    }

    private function exportAppointmentTypes(Role $role): array
    {
        return AppointmentType::where('role_id', $role->id)->get()->map(function ($type) {
            return [
                '_ref_id' => $type->id,
                'name' => $type->name,
                'slug' => $type->slug,
                'description' => $type->description,
                'duration_minutes' => $type->duration_minutes,
                'slot_interval_minutes' => $type->slot_interval_minutes,
                'buffer_before_minutes' => $type->buffer_before_minutes,
                'buffer_after_minutes' => $type->buffer_after_minutes,
                'min_notice_hours' => $type->min_notice_hours,
                'max_advance_days' => $type->max_advance_days,
                'weekly_windows' => $type->weekly_windows,
                'date_overrides' => $type->date_overrides,
                'location_type' => $type->location_type,
                'location_address' => $type->location_address,
                'location_url' => $type->location_url,
                'location_phone' => $type->location_phone,
                'price' => $type->price,
                'currency_code' => $type->currency_code,
                'payment_method' => $type->payment_method,
                'requires_approval' => $type->requires_approval,
                'capacity' => $type->capacity,
                'custom_fields' => $type->custom_fields,
                'ask_phone' => $type->ask_phone,
                'require_phone' => $type->require_phone,
                'is_active' => $type->is_active,
                'is_deleted' => $type->is_deleted,
                'created_at' => $type->created_at?->toDateTimeString(),
            ];
        })->toArray();
    }

    /** The schedule's promoter links: the sales that cite one carry `_promoter_link_ref_id`. */
    private function exportPromoterLinks(Role $role): array
    {
        return PromoterLink::where('role_id', $role->id)->get()->map(fn ($link) => [
            '_ref_id' => $link->id,
            'name' => $link->name,
            'code' => $link->code,
            'commission_percent' => $link->commission_percent,
            'clicks' => $link->clicks,
            'first_click_at' => $link->first_click_at?->toDateTimeString(),
            'archived_at' => $link->archived_at?->toDateTimeString(),
            'created_at' => $link->created_at?->toDateTimeString(),
        ])->all();
    }

    /**
     * Booking details (the Participants tab): their text, contacts and links. The participant is
     * named and not referenced, because a backup carries no participants (attachToSchedule() attaches
     * only the restored schedule), so a restore brings them back as "not on an event yet".
     * Files and photos are not in the archive, which the user guide says.
     */
    private function exportParticipantBookings(Role $role): array
    {
        return ParticipantBooking::where('role_id', $role->id)
            ->with(['participant:id,name', 'contacts', 'items' => fn ($q) => $q->where('kind', ParticipantBookingItem::KIND_LINK)])
            ->get()
            ->map(fn ($booking) => [
                'name' => $booking->participant?->name ?: $booking->name,
                'promo_text' => $booking->promo_text,
                'notes' => $booking->notes,
                'hidden' => (bool) $booking->hidden_at,
                'contacts' => $booking->contacts->map(fn ($c) => $c->only(['label', 'name', 'organisation', 'email_address', 'phone', 'website']))->values()->all(),
                'links' => $booking->items->map(fn ($i) => ['label' => $i->label, 'url' => $i->url, 'viewers_can_see' => (bool) $i->viewers_can_see])->values()->all(),
            ])->all();
    }

    private function exportGiftCards(Role $role): array
    {
        return GiftCard::where('role_id', $role->id)->get()->map(function ($card) {
            return [
                '_ref_id' => $card->id,
                'code' => $card->code,
                'secret' => $card->secret,
                'amount' => $card->amount,
                'remaining_amount' => $card->remaining_amount,
                'currency_code' => $card->currency_code,
                'status' => $card->status,
                'payment_method' => $card->payment_method,
                'transaction_reference' => $card->transaction_reference,
                'purchaser_name' => $card->purchaser_name,
                'purchaser_email' => $card->purchaser_email,
                'recipient_name' => $card->recipient_name,
                'recipient_email' => $card->recipient_email,
                'message' => $card->message,
                'valid_days' => $card->valid_days,
                'activated_at' => $card->activated_at?->toDateTimeString(),
                'expires_at' => $card->expires_at?->toDateTimeString(),
                'created_at' => $card->created_at?->toDateTimeString(),
            ];
        })->toArray();
    }

    /** What a guest could read of an event that is somebody else's: no buyers, no codes, no private links. */
    private function publicPartOf(array $eventData): array
    {
        foreach (['sales', 'waitlists', 'interests', 'feedbacks', 'promo_codes', 'seating_maps'] as $rows) {
            $eventData[$rows] = [];
        }

        foreach (['custom_field_values', 'event_password', 'event_url', 'ticket_notes', 'payment_instructions', 'agenda_ai_prompt', 'rsvp_sold'] as $field) {
            $eventData[$field] = null;
        }

        $eventData['tickets'] = array_map(fn ($ticket) => ['sold' => null] + $ticket, $eventData['tickets']);
        foreach (['comments', 'videos'] as $rows) {
            $eventData[$rows] = array_values(array_filter($eventData[$rows], fn ($row) => $row['is_approved']));
        }
        $eventData['polls'] = array_map(
            fn ($poll) => ['pending_options' => null] + $poll,
            array_values(array_filter($eventData['polls'], fn ($poll) => $poll['is_active']))
        );

        return $eventData;
    }

    /** $whole: the schedule may read who bought (exportRole()); otherwise only the public part goes in. */
    private function exportEvent(Event $event, Role $role, bool $includeImages, array &$imageFiles, bool $whole): array
    {
        $pivot = $event->pivot ?? $event->roles()->where('role_id', $role->id)->first()?->pivot;

        $eventData = [];
        $attributes = $event->getAttributes();
        $fillable = $event->getFillable();

        foreach ($fillable as $field) {
            if (in_array($field, BackupFields::EVENT_EXPORT_EXCLUDE)) {
                continue;
            }
            $eventData[$field] = $attributes[$field] ?? null;
        }

        // An event another schedule created or saved carries answers keyed by THAT schedule's
        // fields. The restore reads them against the importing schedule's own (see the
        // custom_field_values_role_id exclusion above), so they are left behind rather than
        // re-keyed into whichever of its fields happens to share the key. Unknown ownership (a
        // legacy row with no creator) is kept: a backup that silently drops data is worse, and
        // such rows are this schedule's own booking requests.
        if (! CustomFieldDisplay::customFieldValuesBelongTo($event, $role, unknownCounts: true)) {
            $eventData['custom_field_values'] = null;
        }

        $eventData['_ref_id'] = $event->id;
        $eventData['_group_ref_id'] = $pivot?->group_id;
        $eventData['_is_accepted'] = (bool) ($pivot->is_accepted ?? true);
        // Preserve the pivot tri-state (null = pending approval) so appointment bookings restore
        // in the right state; the bool above would flip pending to accepted.
        $eventData['_is_accepted_raw'] = $pivot?->is_accepted;
        // appointment_type_id is not fillable, so the fillable loop above drops it - export the
        // ref explicitly and remap on import.
        $eventData['_appointment_type_ref_id'] = $event->appointment_type_id;
        $eventData['days_of_week'] = $event->days_of_week;
        $eventData['recurring_include_dates'] = $event->recurring_include_dates;
        $eventData['recurring_exclude_dates'] = $event->recurring_exclude_dates;
        // Cancellation state is not fillable (set only via cancel()/restore()), so export it
        // explicitly or a restored cancelled event would come back active and resell tickets.
        $eventData['is_cancelled'] = (bool) $event->is_cancelled;
        $eventData['cancelled_at'] = optional($event->cancelled_at)->toDateTimeString();
        $eventData['ical_sequence'] = (int) $event->ical_sequence;
        // Also not fillable. Only for an event this schedule owns: a restore makes the new
        // schedule the owner of every event in the archive, the ones it merely listed included,
        // and the id is unique per owner. Another schedule's id is not this archive's to carry.
        if ($event->external_id !== null && (int) $event->creator_role_id === (int) $role->id) {
            $eventData['external_id'] = $event->external_id;
        }
        // Also not fillable: it gates the reschedule cooldown, so losing it on restore would let a
        // just-moved booking be moved again immediately.
        $eventData['rescheduled_at'] = optional($event->rescheduled_at)->toDateTimeString();
        // Also not fillable: it marks a user_id that is a stand-in for an anonymous submitter.
        // Losing it on restore makes EventListingController::decline() mail that person about a request
        // they never made - the exact bug the column exists to prevent.
        $eventData['is_guest_submission'] = (bool) $event->is_guest_submission;
        // Also not fillable (deliberately - see the migration): the details of whoever sent a guest
        // booking request. They are the owner's own record of their own requests, so a restore that
        // dropped them would leave every pending request unanswerable all over again. Only the
        // schedule whose form it was has them (RequestSummary::isFormRequestTo()).
        $theirRequest = $whole && ($event->creator_role_id === null || (int) $event->creator_role_id === (int) $role->id);
        $eventData['contact_name'] = $theirRequest ? $event->contact_name : null;
        $eventData['contact_email'] = $theirRequest ? $event->contact_email : null;
        $eventData['contact_phone'] = $theirRequest ? $event->contact_phone : null;
        // Also not fillable: which translations a person corrected by hand. Without it a restored
        // event's corrections would read as automatic, and the next change of the original would
        // throw them away.
        $eventData['translation_overrides'] = $event->translationOverrides() ?: null;
        // Also not fillable. A flyer that is a picture on another site travels as its address; one
        // stored here travels as a file, when the images do (collectEventImages()).
        if (BackupImages::isExternalImageUrl($attributes['flyer_image_url'] ?? null)) {
            $eventData['flyer_image_url'] = $attributes['flyer_image_url'];
        }

        if ($includeImages) {
            BackupImages::collectEventImages($event, $eventData, $imageFiles, approvedOnly: ! $whole);
        }

        $eventData['tickets'] = $this->exportTickets($event);
        $eventData['promo_codes'] = $this->exportPromoCodes($event);
        $eventData['sales'] = $this->exportSales($event);
        $eventData['parts'] = $this->exportParts($event);
        $eventData['faqs'] = $this->exportFaqs($event);
        $eventData['polls'] = $this->exportPolls($event);
        $eventData['comments'] = $this->exportComments($event);
        $eventData['videos'] = $this->exportVideos($event);
        $eventData['feedbacks'] = $this->exportFeedbacks($event);
        $eventData['waitlists'] = $this->exportWaitlists($event);
        $eventData['interests'] = $this->exportInterests($event);
        // Carried as a _ref, never as the raw id: EVENT_EXPORT_EXCLUDE drops seating_plan_id
        // precisely because a raw id means a dangling FK on another install and, on the same
        // install, a silent link to another schedule's seat map.
        $eventData['_seating_plan_ref_id'] = $event->seating_plan_id;
        $eventData['seating_maps'] = $this->exportSeatingMaps($event);

        return $whole ? $eventData : $this->publicPartOf($eventData);
    }

    private function exportTickets(Event $event): array
    {
        return Ticket::where('event_id', $event->id)->get()->map(function ($ticket) {
            return [
                '_ref_id' => $ticket->id,
                'type' => $ticket->type,
                'quantity' => $ticket->quantity,
                'sold' => $ticket->sold,
                'price' => $ticket->price,
                'description' => $ticket->description,
                'sales_start_at' => $ticket->sales_start_at,
                'sales_end_at' => $ticket->sales_end_at,
                'custom_fields' => $ticket->custom_fields,
                // Names the seating band this ticket prices. Dropped here, a restored event keeps
                // its tickets AND its seating_plan_id but nothing maps to a section, so it quietly
                // reverts to selling by quantity with no seats assigned - and nothing errors.
                'seating_band' => $ticket->seating_band,
                'is_pass' => $ticket->is_pass,
                'pass_usage_type' => $ticket->pass_usage_type,
                'pass_max_uses' => $ticket->pass_max_uses,
                'pass_valid_days' => $ticket->pass_valid_days,
                'pass_scope' => $ticket->pass_scope,
                'pass_scope_group_id' => $ticket->pass_scope_group_id,
                'pass_event_ids' => $ticket->pass_event_ids,
                'pass_allow_booking' => $ticket->pass_allow_booking,
                'pass_seats_per_occurrence' => $ticket->pass_seats_per_occurrence,
                'pass_cancel_cutoff_hours' => $ticket->pass_cancel_cutoff_hours,
                'pass_late_cancel_policy' => $ticket->pass_late_cancel_policy,
                'pass_admits_per_event' => $ticket->pass_admits_per_event,
            ];
        })->toArray();
    }

    private function exportPromoCodes(Event $event): array
    {
        return PromoCode::where('event_id', $event->id)->get()->map(function ($code) {
            return [
                '_ref_id' => $code->id,
                '_ticket_ref_ids' => $code->ticket_ids,
                'code' => $code->code,
                'type' => $code->type,
                'value' => $code->value,
                'max_uses' => $code->max_uses,
                'times_used' => $code->times_used,
                'expires_at' => $code->expires_at,
                'is_active' => $code->is_active,
            ];
        })->toArray();
    }

    private function exportSales(Event $event): array
    {
        return Sale::where('event_id', $event->id)->with('saleTickets', 'refunds', 'installmentPlan.installments')->get()->map(function ($sale) {
            $saleData = [
                '_ref_id' => $sale->id,
                '_promo_code_ref_id' => $sale->promo_code_id,
                '_gift_card_ref_id' => $sale->gift_card_id,
                '_promoter_link_ref_id' => $sale->promoter_link_id,
                '_group_ref_id' => $sale->group_id,
                '_order_ref_id' => $sale->order_id,
                '_newsletter_ref_id' => $sale->newsletter_id,
                'name' => $sale->name,
                'email' => $sale->email,
                'phone' => $sale->phone,
                'event_date' => $sale->event_date,
                'status' => $sale->status,
                // Exported so a deleted sale does not come back to life on restore. Without it
                // every row restored with the column default (false), resurrecting rows the owner
                // had removed - and, once order_id was remapped, silently rejoining them to their
                // order.
                'is_deleted' => (bool) $sale->is_deleted,
                'payment_method' => $sale->payment_method,
                'payment_amount' => $sale->payment_amount,
                'transaction_reference' => $sale->transaction_reference,
                'discount_amount' => $sale->discount_amount,
                'gift_card_amount' => $sale->gift_card_amount,
                'donation_amount' => $sale->donation_amount,
                'utm_source' => $sale->utm_source,
                'utm_medium' => $sale->utm_medium,
                'utm_campaign' => $sale->utm_campaign,
                'feedback_sent_at' => $sale->feedback_sent_at?->toDateTimeString(),
                'reminder_sent_at' => $sale->reminder_sent_at?->toDateTimeString(),
                'guest_timezone' => $sale->guest_timezone,
                'language_code' => $sale->language_code,
                'confirmed_at' => $sale->confirmed_at?->toDateTimeString(),
                'paid_at' => $sale->paid_at?->toDateTimeString(),
                'created_at' => $sale->created_at?->toDateTimeString(),
            ];

            for ($i = 1; $i <= 10; $i++) {
                $field = "custom_value{$i}";
                $saleData[$field] = $sale->$field;
            }

            // Installment plan, as a RECORD only. The plan's own secret and its Stripe customer /
            // payment-method ids are deliberately omitted, exactly as $sale->secret is above: a
            // backup file must never carry a live payment link, and the stored card belongs to
            // the exporting owner's connected account, which the importer is not. The per-payment
            // transaction references are kept because they are what an organizer needs to
            // reconcile or refund by hand.
            if ($plan = $sale->installmentPlan) {
                $saleData['installment_plan'] = [
                    'currency' => $plan->currency,
                    'total_amount' => $plan->total_amount,
                    'amount_paid' => $plan->amount_paid,
                    'installment_count' => $plan->installment_count,
                    'card_brand' => $plan->card_brand,
                    'card_last4' => $plan->card_last4,
                    'mandate_accepted_at' => $plan->mandate_accepted_at?->toDateTimeString(),
                    'created_at' => $plan->created_at?->toDateTimeString(),
                    'installments' => $plan->installments->map(fn ($i) => [
                        'sequence' => $i->sequence,
                        'amount' => $i->amount,
                        'due_at' => $i->due_at?->toDateTimeString(),
                        'status' => $i->status,
                        'paid_at' => $i->paid_at?->toDateTimeString(),
                        'transaction_reference' => $i->transaction_reference,
                    ])->toArray(),
                ];
            }

            // Refund history, as a RECORD only - no idempotency key, since that is a live claim on
            // the exporting owner's gateway account and means nothing to an importer. Carried at
            // all because a restored sale that had lost its refunds would read as fully refundable
            // again, and the same money could go back a second time.
            if ($sale->refunds->isNotEmpty()) {
                $saleData['refunds'] = $sale->refunds->map(fn ($refund) => [
                    'amount' => $refund->amount,
                    'currency_code' => $refund->currency_code,
                    'gateway' => $refund->gateway,
                    'gateway_refund_id' => $refund->gateway_refund_id,
                    'status' => $refund->status,
                    'reason' => $refund->reason,
                    'created_at' => $refund->created_at?->toDateTimeString(),
                ])->toArray();
            }

            $saleData['sale_tickets'] = $sale->saleTickets->map(function ($st) {
                $stData = [
                    // Allocated seats bind to the LINE, so the snapshot needs to find it again.
                    '_ref_id' => $st->id,
                    '_ticket_ref_id' => $st->ticket_id,
                    'seats' => $st->seats,
                    'quantity' => $st->quantity,
                    'pass_checkins' => $st->pass_checkins,
                    'pass_usages' => $st->pass_usages,
                    'pass_expires_at' => $st->pass_expires_at,
                ];
                for ($i = 1; $i <= 10; $i++) {
                    $field = "custom_value{$i}";
                    $stData[$field] = $st->$field;
                }

                return $stData;
            })->toArray();

            return $saleData;
        })->toArray();
    }

    private function exportParts(Event $event): array
    {
        return EventPart::where('event_id', $event->id)->get()->map(function ($part) {
            return [
                '_ref_id' => $part->id,
                'name' => $part->name,
                'name_en' => $part->name_en,
                'description' => $part->description,
                'description_en' => $part->description_en,
                'start_time' => $part->start_time,
                'end_time' => $part->end_time,
                'sort_order' => $part->sort_order,
            ];
        })->toArray();
    }

    /** The event's FAQ with its anchors, which links already sent point at. */
    private function exportFaqs(Event $event): array
    {
        return EventFaq::where('event_id', $event->id)->orderBy('sort_order')->orderBy('id')->get()->map(fn (EventFaq $faq) => [
            'question' => $faq->question,
            'question_en' => $faq->question_en,
            'answer' => $faq->answer,
            'answer_en' => $faq->answer_en,
            'anchor' => $faq->anchor,
            'sort_order' => $faq->sort_order,
        ])->toArray();
    }

    private function exportPolls(Event $event): array
    {
        return EventPoll::where('event_id', $event->id)->get()->map(function ($poll) {
            $votes = EventPollVote::where('event_poll_id', $poll->id)->get()->map(function ($vote) {
                return [
                    'option_index' => $vote->option_index,
                    'event_date' => $vote->event_date,
                ];
            })->toArray();

            return [
                '_ref_id' => $poll->id,
                'question' => $poll->question,
                'options' => $poll->options,
                'is_active' => $poll->is_active,
                'sort_order' => $poll->sort_order,
                'allow_user_options' => $poll->allow_user_options,
                'require_option_approval' => $poll->require_option_approval,
                'pending_options' => $poll->pending_options,
                'votes' => $votes,
            ];
        })->toArray();
    }

    private function exportComments(Event $event): array
    {
        return EventComment::where('event_id', $event->id)->get()->map(function ($comment) {
            return [
                '_event_part_ref_id' => $comment->event_part_id,
                'event_date' => $comment->event_date,
                // Guest attribution round-trips; guest_email is deliberately dropped as PII,
                // the same way user_id is not exported.
                'guest_name' => $comment->guest_name,
                'comment' => $comment->comment,
                'is_approved' => $comment->is_approved,
            ];
        })->toArray();
    }

    private function exportVideos(Event $event): array
    {
        return EventVideo::where('event_id', $event->id)->get()->map(function ($video) {
            return [
                '_event_part_ref_id' => $video->event_part_id,
                'event_date' => $video->event_date,
                'guest_name' => $video->guest_name,
                'youtube_url' => $video->youtube_url,
                'is_approved' => $video->is_approved,
            ];
        })->toArray();
    }

    private function exportFeedbacks(Event $event): array
    {
        return EventFeedback::where('event_id', $event->id)->get()->map(function ($feedback) {
            return [
                '_sale_ref_id' => $feedback->sale_id,
                'event_date' => $feedback->event_date,
                'rating' => $feedback->rating,
                'comment' => $feedback->comment,
            ];
        })->toArray();
    }

    private function exportWaitlists(Event $event): array
    {
        return TicketWaitlist::where('event_id', $event->id)->get()->map(function ($wl) {
            return [
                'event_date' => $wl->event_date,
                'name' => $wl->name,
                'email' => $wl->email,
                'status' => $wl->status,
                'locale' => $wl->locale,
                'notified_at' => $wl->notified_at,
                'expires_at' => $wl->expires_at,
            ];
        })->toArray();
    }

    /**
     * The people who asked to hear about this event. Exported for the same reason waitlists are:
     * without it an owner who exports and reimports silently loses a list they cannot rebuild.
     *
     * The unsubscribe token is deliberately NOT carried across. A token is a capability, and a
     * restored copy must not hand out live unsubscribe links minted for a different row; importing
     * mints a fresh one, exactly as a new capture does.
     */
    private function exportInterests(Event $event): array
    {
        return EventInterest::where('event_id', $event->id)->get()->map(function ($interest) {
            return [
                'event_date' => $interest->event_date,
                'email' => $interest->email,
                'name' => $interest->name,
                'locale' => $interest->locale,
                'source' => $interest->source,
                'confirmed_at' => $interest->confirmed_at,
                'tickets_notified_at' => $interest->tickets_notified_at,
                'reminder_sent_at' => $interest->reminder_sent_at,
            ];
        })->toArray();
    }

    private function exportNewsletter(Newsletter $newsletter, bool $stripPii = false): array
    {
        $data = [
            '_ref_id' => $newsletter->id,
            '_ab_test_ref_id' => $newsletter->ab_test_id,
            '_segment_ref_ids' => $newsletter->segment_ids,
            'subject' => $newsletter->subject,
            'blocks' => $newsletter->blocks,
            'style_settings' => $newsletter->style_settings,
            'template' => $newsletter->template,
            'event_ids' => $newsletter->event_ids,
            'status' => $newsletter->status,
            'scheduled_at' => $newsletter->scheduled_at,
            'sent_at' => $newsletter->sent_at,
            'ab_variant' => $newsletter->ab_variant,
            'sent_count' => $newsletter->sent_count,
            'open_count' => $newsletter->open_count,
            'click_count' => $newsletter->click_count,
            'type' => $newsletter->type,
        ];

        if ($stripPii) {
            $data['recipients'] = [];
        } else {
            $data['recipients'] = NewsletterRecipient::where('newsletter_id', $newsletter->id)
                ->get()
                ->map(function ($r) {
                    return [
                        'email' => $r->email,
                        'name' => $r->name,
                        'status' => $r->status,
                        'sent_at' => $r->sent_at,
                        'error_message' => $r->error_message,
                        'opened_at' => $r->opened_at,
                        'open_count' => $r->open_count,
                        'clicked_at' => $r->clicked_at,
                        'click_count' => $r->click_count,
                    ];
                })->toArray();
        }

        return $data;
    }
}
