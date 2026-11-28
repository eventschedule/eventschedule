<?php

namespace App\Services;

use App\Models\AppointmentType;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventFeedback;
use App\Models\EventInterest;
use App\Models\EventPart;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\EventSeatingMap;
use App\Models\EventVideo;
use App\Models\GalleryImage;
use App\Models\GiftCard;
use App\Models\Group;
use App\Models\GuestPageSetting;
use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\NewsletterUnsubscribe;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\PromoCode;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\SaleInstallmentPlan;
use App\Models\SaleRefund;
use App\Models\SaleTicket;
use App\Models\SeatingDecoration;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\SeatingTable;
use App\Models\Ticket;
use App\Models\TicketReminderSetting;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Services\Participants\ParticipantBookings;
use App\Utils\Aurora;
use App\Utils\CountryUtils;
use App\Utils\CssUtils;
use App\Utils\GalleryUtils;
use App\Utils\GeminiUtils;
use App\Utils\JsonUtils;
use App\Utils\MarkdownUtils;
use App\Utils\TextUtils;
use App\Utils\TimezoneUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BackupService
{
    private const ROLE_EXPORT_FIELDS = [
        'type', 'is_unlisted', 'design', 'header_style', 'background', 'background_rotation', 'background_colors',
        'background_color', 'accent_color', 'font_color', 'font_family', 'name', 'name_en',
        'phone', 'email', 'website', 'address1', 'address1_en', 'address2', 'address2_en',
        'city', 'city_en', 'state', 'state_en', 'postal_code', 'country_code', 'language_code', 'translation_language_code',
        'description', 'description_en', 'short_description', 'short_description_en',
        'banner_enabled', 'banner_on_event_pages', 'banner_message', 'banner_message_en',
        'accept_requests', 'event_request_form', 'require_account', 'use_24_hour_time', 'timezone',
        'formatted_address', 'geo_address', 'geo_lat', 'geo_lon', 'show_email', 'show_phone',
        'require_approval', 'event_layout', 'list_animation', 'request_terms', 'request_terms_en', 'custom_css',
        'event_custom_fields', 'graphic_settings', 'agenda_ai_prompt', 'agenda_show_times',
        'agenda_show_description', 'agenda_save_image', 'slug_pattern', 'direct_registration',
        'default_event_visibility',
        // Per-schedule federation choice (opt-in; null is undecided, false vetoes co-listed
        // events). ROLE_EXPORT_FIELDS is an explicit allowlist, so a new column silently
        // vanishes on export and returns as its default.
        'federation_enabled',
        // Same reasoning: a schedule that declined to host paid promotions must not
        // silently start hosting them again after a restore.
        'promotions_opt_out',
        // Same again. last_announced_at is deliberately NOT exported: it is operational state,
        // and restoring an old one would make the first run after a restore announce everything
        // published since. Absent, it restores as NULL, which the command treats as a first
        // sighting and stamps without sending.
        'announce_new_events',
        // And the sharpest version of it: without these, a restore silently drops the
        // owner's Stay22 affiliate ID, so the accommodation map keeps rendering but the
        // commission falls back to the instance operator. That is precisely the outcome the
        // disclosure on the settings page exists to prevent.
        'stay22_enabled',
        'stay22_aid',
        // The guest sign-up switches. Their defaults differ (panel on, "Notify me" card off), so
        // dropping either would flip whichever one the owner had changed.
        'show_subscribe_panel',
        'show_sponsors',
        'show_event_interest',
        'feedback_enabled', 'feedback_delay_hours', 'feedback_public', 'fan_comments_enabled',
        'fan_photos_enabled', 'fan_videos_enabled', 'fan_content_require_account',
        'first_day_of_week', 'sponsor_logos', 'sponsor_background_color', 'sponsor_section_title',
        'sponsor_section_title_en', 'custom_labels', 'ai_style_instructions', 'ai_content_instructions',
        'social_links', 'payment_links', 'youtube_links', 'background_image', 'header_image',
        'profile_image_url', 'header_image_url', 'background_image_url',
        'gift_cards_enabled', 'gift_card_amounts', 'gift_card_currency_code',
        'gift_card_valid_days', 'gift_card_payment_method',
        // The booking form's required fields and Online option. Without this a restore silently
        // puts the form back to "nothing required, Online offered".
        'booking_form_config',
    ];

    private const EVENT_EXPORT_EXCLUDE = [
        'id', 'user_id', 'creator_role_id', 'translation_attempts', 'last_translated_at',
        'last_notified_fan_content_count', 'created_at', 'updated_at',
        'description_html', 'description_html_en',
        'ticket_notes_html', 'payment_instructions_html',
        // Instance-local federation sync state. These are also non-fillable today, and
        // the exporter iterates getFillable() - but listing them keeps the exclusion
        // intentional rather than a side effect, if that ever changes.
        'federated_at', 'federated_hash',
        // The one-time paid-selling amnesty (2026_09_20). Non-fillable, so both halves of the
        // round-trip already skip it - listed here so a future $fillable addition for event
        // cloning cannot silently reopen the backup loophole the stamp exists to close.
        'tickets_grandfathered_at',
        // How and in which sitting an event was imported on THIS install. Non-fillable, so both
        // halves of the round-trip already skip them; listed so that stays a decision. A restored
        // event was not imported by anyone, and a batch id from elsewhere must never line up with
        // a live one here (it is what "Undo this import" deletes by).
        'import_source', 'import_batch',
        // The ticket preset an event's tickets came from: a ticket_presets row on THIS install.
        // Non-fillable, so the round-trip already skips it; listed so that stays a decision.
        'ticket_preset_id',
        // Points at a seating_plans row on THIS install. It is fillable so event cloning
        // carries it, and both the exporter and importEvent() walk getFillable() - so a raw id
        // would either abort the WHOLE restore on the foreign key, or (restoring onto the same
        // install) silently point the event at another schedule's seat map. The plan travels
        // instead as `_seating_plan_ref_id` and is remapped through $idMap['seating_plans'].
        'seating_plan_id',
        // Names the schedule whose custom field definitions key custom_field_values. Non-fillable,
        // and an id from this install. A restore leaves it null, so the values are read against
        // creator_role_id - the importing schedule - which is why exportEvent() only carries values
        // that were keyed by the exporting schedule's own fields.
        'custom_field_values_role_id',
        // The team member an appointment was booked with: a user id from THIS install, which on
        // the install a backup is restored to is nobody, or somebody else. Non-fillable, so both
        // halves already skip it; listed so that stays a decision. A restored type is unhosted
        // too: exportAppointmentTypes() names its fields and leaves the host out.
        'appointment_host_user_id',
    ];

    private const MAX_SCHEDULES = 50;

    private const MAX_EVENTS_PER_SCHEDULE = 10000;

    private const MAX_TICKETS_PER_EVENT = 10000;

    private const MAX_SALES_PER_SCHEDULE = 100000;

    private const MAX_RECIPIENTS_PER_SCHEDULE = 10000;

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

        $roleData = [];
        foreach (self::ROLE_EXPORT_FIELDS as $field) {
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
        ];

        // When ticket holders are reminded lives beside the schedule too (ticket_reminder_settings).
        // `enabled` is null while the owner has not chosen, so a restore keeps following the default.
        $roleData['ticket_reminder_settings'] = [
            'enabled' => is_null($role->ticketReminderSetting->enabled) ? null : (bool) $role->ticketReminderSetting->enabled,
            'hours_before' => (int) $role->ticketReminderSetting->hours_before,
        ];

        // The translation glossary (translation_glossary_entries), in its order. A null
        // translation keeps the term as written.
        $roleData['translation_glossary'] = array_map(
            fn ($entry) => ['term' => $entry['term'], 'translation' => $entry['translation']],
            TranslationGlossary::entries($role)
        );

        if ($includeImages) {
            $this->collectRoleImages($role, $roleData, $imageFiles);
        }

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

        $events = $role->events()->get();
        $eventsData = [];
        foreach ($events as $event) {
            $eventsData[] = $this->exportEvent($event, $role, $includeImages, $imageFiles);
        }

        $newsletters = Newsletter::where('role_id', $role->id)->get();
        $newslettersData = [];
        foreach ($newsletters as $newsletter) {
            $newslettersData[] = $this->exportNewsletter($newsletter, $stripNewsletterPii);
        }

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

        // Account-less audience. Schedule data, not user data - and without it a restore silently
        // loses the schedule's whole subscriber list. Honours the same PII gate as the
        // unsubscribes above, and carries confirmed_at so a restore cannot promote somebody who
        // never confirmed into a mailable recipient.
        if ($stripNewsletterPii) {
            $subscribersData = [];
        } else {
            $subscribersData = RoleSubscriber::where('role_id', $role->id)
                ->get()
                ->map(function ($subscriber) {
                    return [
                        'email' => $subscriber->email,
                        'name' => $subscriber->name,
                        'locale' => $subscriber->locale,
                        'source' => $subscriber->source,
                        'confirmed_at' => $subscriber->confirmed_at,
                        'created_at' => $subscriber->created_at,
                    ];
                })->toArray();
        }

        return [
            'role' => $roleData,
            'groups' => $groupsData,
            'events' => $eventsData,
            'newsletters' => $newslettersData,
            'newsletter_segments' => $segmentsData,
            'newsletter_ab_tests' => $abTestsData,
            'newsletter_unsubscribes' => $unsubscribesData,
            'role_subscribers' => $subscribersData,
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
     * named and not referenced, because a backup carries no participants (importEvent() attaches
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

    private function importParticipantBooking(Role $role, array $data): void
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return;
        }
        $text = fn ($value, int $max) => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;

        $booking = ParticipantBookings::createByName($role, $name);
        $booking->promo_text = $text($data['promo_text'] ?? null, 20000);
        $booking->notes = $text($data['notes'] ?? null, 20000);
        $booking->hidden_at = ! empty($data['hidden']) ? now() : null;
        $booking->save();

        foreach (array_slice((array) ($data['contacts'] ?? []), 0, ParticipantBookingContact::MAX_PER_BOOKING) as $position => $row) {
            $row = (array) $row;
            $website = $text($row['website'] ?? null, 1000);
            $contact = new ParticipantBookingContact([
                'label' => $text($row['label'] ?? null, 100),
                'name' => $text($row['name'] ?? null, 255),
                'organisation' => $text($row['organisation'] ?? null, 255),
                'email_address' => filter_var($row['email_address'] ?? '', FILTER_VALIDATE_EMAIL) ? $text($row['email_address'], 255) : null,
                'phone' => $text($row['phone'] ?? null, 100),
                'website' => $website && preg_match('#^https?://#i', $website) ? $website : null,
                'position' => $position,
            ]);
            $contact->participant_booking_id = $booking->id;
            $contact->save();
        }

        foreach (array_slice((array) ($data['links'] ?? []), 0, ParticipantBookingItem::MAX_FILES_AND_LINKS) as $position => $row) {
            $row = (array) $row;
            $url = $text($row['url'] ?? null, 2000);
            $label = $text($row['label'] ?? null, 100);
            if (! $url || ! $label || ! preg_match('#^https?://#i', $url)) {
                continue;
            }
            $item = new ParticipantBookingItem([
                'kind' => ParticipantBookingItem::KIND_LINK,
                'label' => $label,
                'url' => $url,
                'viewers_can_see' => ! empty($row['viewers_can_see']),
                'position' => $position,
            ]);
            $item->participant_booking_id = $booking->id;
            $item->save();
        }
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

    private function exportEvent(Event $event, Role $role, bool $includeImages, array &$imageFiles): array
    {
        $pivot = $event->pivot ?? $event->roles()->where('role_id', $role->id)->first()?->pivot;

        $eventData = [];
        $attributes = $event->getAttributes();
        $fillable = $event->getFillable();

        foreach ($fillable as $field) {
            if (in_array($field, self::EVENT_EXPORT_EXCLUDE)) {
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
        if (! $event->customFieldValuesBelongTo($role, unknownCounts: true)) {
            $eventData['custom_field_values'] = null;
        }

        $eventData['_ref_id'] = $event->id;
        $eventData['_group_ref_id'] = $pivot?->group_id;
        $eventData['_is_accepted'] = (bool) ($pivot?->is_accepted ?? true);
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
        // Losing it on restore makes EventController::decline() mail that person about a request
        // they never made - the exact bug the column exists to prevent.
        $eventData['is_guest_submission'] = (bool) $event->is_guest_submission;
        // Also not fillable (deliberately - see the migration): the details of whoever sent a guest
        // booking request. They are the owner's own record of their own requests, so a restore that
        // dropped them would leave every pending request unanswerable all over again.
        $eventData['contact_name'] = $event->contact_name;
        $eventData['contact_email'] = $event->contact_email;
        $eventData['contact_phone'] = $event->contact_phone;
        // Also not fillable: which translations a person corrected by hand. Without it a restored
        // event's corrections would read as automatic, and the next change of the original would
        // throw them away.
        $eventData['translation_overrides'] = $event->translationOverrides() ?: null;

        if ($includeImages) {
            $this->collectEventImages($event, $eventData, $imageFiles);
        }

        $eventData['tickets'] = $this->exportTickets($event);
        $eventData['promo_codes'] = $this->exportPromoCodes($event);
        $eventData['sales'] = $this->exportSales($event);
        $eventData['parts'] = $this->exportParts($event);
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

        return $eventData;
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
        return Sale::where('event_id', $event->id)->with('saleTickets', 'refunds')->get()->map(function ($sale) {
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

    private function collectRoleImages(Role $role, array &$roleData, array &$imageFiles): void
    {
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $field) {
            $rawValue = $role->getAttributes()[$field] ?? null;
            if ($rawValue && ! str_starts_with($rawValue, 'http')) {
                $storagePath = config('filesystems.default') == 'local' ? 'public/'.$rawValue : $rawValue;
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$rawValue;
                    $imageFiles[$imageKey] = $storagePath;
                    $roleData['_'.$field] = $imageKey;
                }
            }
        }

        // Sponsor logos, as collectEventImages() reads them: the column is a JSON string, and each
        // entry names its file under 'logo'. Read as an array with an 'image' key, it matched
        // nothing, so no archive ever carried a schedule's sponsor logos.
        $sponsorLogos = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
        foreach ($sponsorLogos as $i => $logo) {
            $logoFile = is_array($logo) ? ($logo['logo'] ?? null) : null;
            if (is_string($logoFile) && $logoFile !== '' && ! str_starts_with($logoFile, 'http')) {
                $storagePath = config('filesystems.default') == 'local' ? 'public/'.$logoFile : $logoFile;
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$logoFile;
                    $imageFiles[$imageKey] = $storagePath;
                    $roleData['_sponsor_logo_'.$i] = $imageKey;
                }
            }
        }

        if ($gallery = $this->collectGallery($role->galleryImages()->get(), $imageFiles)) {
            $roleData['_gallery'] = $gallery;
        }
    }

    /**
     * An organizer gallery's committed photos, in order, for the archive. Drafts are never
     * exported: they belong to an edit form that was never saved.
     *
     * @param  iterable<GalleryImage>  $images
     */
    private function collectGallery(iterable $images, array &$imageFiles): array
    {
        $gallery = [];

        foreach ($images as $image) {
            $raw = $image->getAttributes()['filename'] ?? null;
            if (! $raw || str_starts_with($raw, 'http')) {
                continue;
            }

            $storagePath = config('filesystems.default') == 'local' ? 'public/'.$raw : $raw;
            if (! Storage::exists($storagePath)) {
                continue;
            }

            $imageKey = 'images/'.$raw;
            $imageFiles[$imageKey] = $storagePath;
            $gallery[] = [
                '_image' => $imageKey,
                'caption' => $image->caption,
                'credit' => $image->credit,
                'width' => $image->width,
                'height' => $image->height,
                'color' => $image->color,
            ];
        }

        return $gallery;
    }

    private function collectEventImages(Event $event, array &$eventData, array &$imageFiles): void
    {
        $rawFlyer = $event->getAttributes()['flyer_image_url'] ?? null;
        if ($rawFlyer && ! str_starts_with($rawFlyer, 'http')) {
            $storagePath = config('filesystems.default') == 'local' ? 'public/'.$rawFlyer : $rawFlyer;
            if (Storage::exists($storagePath)) {
                $imageKey = 'images/'.$rawFlyer;
                $imageFiles[$imageKey] = $storagePath;
                $eventData['_flyer_image'] = $imageKey;
            }
        }

        // Event sponsor logos
        $eventSponsorLogos = json_decode($event->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
        foreach ($eventSponsorLogos as $i => $logo) {
            $logoFile = $logo['logo'] ?? null;
            if ($logoFile && ! str_starts_with($logoFile, 'http')) {
                $storagePath = config('filesystems.default') == 'local' ? 'public/'.$logoFile : $logoFile;
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$logoFile;
                    $imageFiles[$imageKey] = $storagePath;
                    $eventData['_event_sponsor_logo_'.$i] = $imageKey;
                }
            }
        }

        $photos = EventPhoto::where('event_id', $event->id)->get();
        $photosData = [];
        foreach ($photos as $photo) {
            $rawPhoto = $photo->getAttributes()['photo_url'] ?? null;
            if ($rawPhoto && ! str_starts_with($rawPhoto, 'http')) {
                $storagePath = config('filesystems.default') == 'local' ? 'public/'.$rawPhoto : $rawPhoto;
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$rawPhoto;
                    $imageFiles[$imageKey] = $storagePath;
                    $photosData[] = [
                        '_photo_image' => $imageKey,
                        '_event_part_ref_id' => $photo->event_part_id,
                        'event_date' => $photo->event_date,
                        'guest_name' => $photo->guest_name,
                        'is_approved' => $photo->is_approved,
                    ];
                }
            }
        }
        if (! empty($photosData)) {
            $eventData['photos'] = $photosData;
        }

        if ($gallery = $this->collectGallery($event->galleryImages()->get(), $imageFiles)) {
            $eventData['_gallery'] = $gallery;
        }
    }

    // ========== IMPORT ==========

    public function validateBackupJson(array $data): array
    {
        $errors = [];

        if (! isset($data['meta']) || ! isset($data['schedules'])) {
            return ['Invalid backup file structure.'];
        }

        $meta = $data['meta'];
        if (! isset($meta['version']) || ! in_array($meta['version'], ['1.0'])) {
            $errors[] = 'Unsupported backup version.';
        }

        if (! is_array($data['schedules']) || empty($data['schedules'])) {
            $errors[] = 'No schedules found in backup.';
        }

        if (count($data['schedules']) > self::MAX_SCHEDULES) {
            $errors[] = 'Too many schedules in backup (max '.self::MAX_SCHEDULES.').';
        }

        foreach ($data['schedules'] as $i => $schedule) {
            if (! isset($schedule['role']) || ! is_array($schedule['role'])) {
                $errors[] = 'Schedule #'.($i + 1).' is missing role data.';

                continue;
            }
            if (empty($schedule['role']['name'])) {
                $errors[] = 'Schedule #'.($i + 1).' is missing a name.';
            }
            if (empty($schedule['role']['type']) || ! in_array($schedule['role']['type'], ['talent', 'venue', 'curator'])) {
                $errors[] = 'Schedule #'.($i + 1).' has an invalid type.';
            }
        }

        return $errors;
    }

    public function getImportPreview(array $data): array
    {
        $preview = [];
        foreach ($data['schedules'] as $schedule) {
            $role = $schedule['role'] ?? [];
            $events = $schedule['events'] ?? [];

            $ticketCount = 0;
            $salesCount = 0;
            $dates = [];

            foreach ($events as $event) {
                $ticketCount += count($event['tickets'] ?? []);
                $salesCount += count($event['sales'] ?? []);
                if (! empty($event['starts_at'])) {
                    $dates[] = $event['starts_at'];
                }
            }

            sort($dates);
            $dateRange = '';
            if (! empty($dates)) {
                $first = Carbon::parse($dates[0])->format('M Y');
                $last = Carbon::parse(end($dates))->format('M Y');
                $dateRange = $first === $last ? $first : $first.' - '.$last;
            }

            $preview[] = [
                'subdomain' => $role['subdomain'] ?? 'unknown',
                'name' => $role['name'] ?? __('messages.unknown'),
                'type' => $role['type'] ?? 'talent',
                'events' => count($events),
                'tickets' => $ticketCount,
                'sales' => $salesCount,
                'newsletters' => count($schedule['newsletters'] ?? []),
                'date_range' => $dateRange,
            ];
        }

        return $preview;
    }

    public function importSchedules(array $data, array $selectedIndices, int $userId, BackupJob $job): array
    {
        $report = [];
        $total = count($selectedIndices);
        $schedules = $data['schedules'];
        $includesImages = $data['meta']['includes_images'] ?? false;

        foreach ($selectedIndices as $step => $index) {
            if (! isset($schedules[$index])) {
                continue;
            }

            $scheduleData = $schedules[$index];
            $scheduleName = $scheduleData['role']['name'] ?? __('messages.unknown');

            $job->update(['progress' => [
                'current' => $step + 1,
                'total' => $total,
                'current_label' => $scheduleName,
            ]]);

            try {
                $scheduleReport = $this->importSchedule($scheduleData, $userId, $includesImages, $job);
                $report[] = array_merge(['name' => $scheduleName], $scheduleReport);
            } catch (\Exception $e) {
                report($e);
                $report[] = [
                    'name' => $scheduleName,
                    'error' => __('messages.backup_import_schedule_failed'),
                    'schedules' => ['success' => 0, 'failed' => 1, 'failures' => [__('messages.backup_import_item_failed', ['name' => $scheduleName])]],
                ];
            }
        }

        return $report;
    }

    /**
     * Whether this restore is for somebody whose restored audience the platform's mail would reach
     * unpaid (AudienceMailGuard): the waitlists and interest lists are then not restored as live.
     */
    private bool $restoreUnsolicited = false;

    private function importSchedule(array $scheduleData, int $userId, bool $includesImages, BackupJob $job): array
    {
        $restorer = User::find($userId);
        $this->restoreUnsolicited = config('app.hosted') && $restorer && ! $restorer->isAdmin()
            && ! AudienceMailGuard::ownerHasPaid($restorer);

        $report = [
            'schedules' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'sub_schedules' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'events' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'tickets' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'sales' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'promo_codes' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'newsletters' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'warnings' => [],
        ];

        $idMap = [
            'groups' => [],
            'events' => [],
            'tickets' => [],
            'promo_codes' => [],
            'gift_cards' => [],
            'promoter_links' => [],
            'appointment_types' => [],
            'sales' => [],
            'parts' => [],
            'newsletters' => [],
            'segments' => [],
            'ab_tests' => [],
            'polls' => [],
            'seating_plans' => [],
            'seating_seats' => [],
            'sale_tickets' => [],
        ];

        return DB::transaction(function () use ($scheduleData, $userId, $includesImages, $job, &$report, &$idMap) {
            // Create Role + Groups
            $role = $this->importRole($scheduleData['role'] ?? [], $userId);
            $report['schedules']['success'] = 1;
            $report['subdomain'] = $role->subdomain;

            foreach ($scheduleData['groups'] ?? [] as $groupData) {
                try {
                    $group = $this->importGroup($groupData, $role);
                    if (isset($groupData['_ref_id'])) {
                        $idMap['groups'][$groupData['_ref_id']] = $group->id;
                    }
                    $report['sub_schedules']['success']++;
                } catch (\Exception $e) {
                    report($e);
                    $report['sub_schedules']['failed']++;
                    $report['sub_schedules']['failures'][] = __('messages.backup_import_item_failed', ['name' => $groupData['name'] ?? __('messages.unknown')]);
                }
            }

            // Seating plans before events: importEvent() resolves seating_plan_id through this map,
            // and a map's snapshot points its seats back at the template they were copied from.
            foreach ($scheduleData['seating_plans'] ?? [] as $planData) {
                try {
                    $plan = $this->importSeatingPlan($planData, $role, $idMap);
                    if (isset($planData['_ref_id'])) {
                        $idMap['seating_plans'][$planData['_ref_id']] = $plan->id;
                    }
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Promoter links before events, too: sales reference them by promoter_link_id. A code
            // that does not fit is left out rather than failing the restore.
            foreach ($scheduleData['promoter_links'] ?? [] as $linkData) {
                try {
                    $code = PromoterLinks::cleanCode($linkData['code'] ?? null);
                    $name = trim((string) ($linkData['name'] ?? ''));
                    if ($code === null || $name === '' || PromoterLinks::codeTaken($role, $code)) {
                        continue;
                    }
                    $link = new PromoterLink([
                        'role_id' => $role->id,
                        'name' => mb_substr($name, 0, 100),
                        'code' => $code,
                        'commission_percent' => is_numeric($linkData['commission_percent'] ?? null) ? max(0, min(100, (float) $linkData['commission_percent'])) : null,
                    ]);
                    $link->clicks = max(0, (int) ($linkData['clicks'] ?? 0));
                    $link->first_click_at = ! empty($linkData['first_click_at']) ? Carbon::parse($linkData['first_click_at']) : null;
                    $link->archived_at = ! empty($linkData['archived_at']) ? Carbon::parse($linkData['archived_at']) : null;
                    $link->save();
                    if (isset($linkData['_ref_id'])) {
                        $idMap['promoter_links'][$linkData['_ref_id']] = $link->id;
                    }
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Booking details, unlinked: the backup carries no participants to point them at.
            foreach ($scheduleData['participant_bookings'] ?? [] as $bookingData) {
                try {
                    $this->importParticipantBooking($role, (array) $bookingData);
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Import gift cards before events - sales reference them by gift_card_id
            foreach ($scheduleData['gift_cards'] ?? [] as $giftCardData) {
                try {
                    $giftCard = $this->importGiftCard($giftCardData, $role);
                    if (isset($giftCardData['_ref_id'])) {
                        $idMap['gift_cards'][$giftCardData['_ref_id']] = $giftCard->id;
                    }
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Import appointment types before events - appointment events reference them.
            foreach ($scheduleData['appointment_types'] ?? [] as $typeData) {
                try {
                    $type = $this->importAppointmentType($typeData, $role);
                    if (isset($typeData['_ref_id'])) {
                        $idMap['appointment_types'][$typeData['_ref_id']] = $type->id;
                    }
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Import AB Tests first (newsletters reference them)
            foreach ($scheduleData['newsletter_ab_tests'] ?? [] as $abTestData) {
                try {
                    $abTest = $this->importAbTest($abTestData, $role);
                    if (isset($abTestData['_ref_id'])) {
                        $idMap['ab_tests'][$abTestData['_ref_id']] = $abTest->id;
                    }
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Open ZIP once for all image imports
            $zip = null;
            if ($includesImages) {
                $zipPath = $job->file_path;
                if ($zipPath && Storage::disk('local')->exists($zipPath)) {
                    $zipFullPath = Storage::disk('local')->path($zipPath);
                    $zip = new \ZipArchive;
                    if ($zip->open($zipFullPath) !== true) {
                        $zip = null;
                    }
                }
            }

            // Import events
            $events = $scheduleData['events'] ?? [];
            if (count($events) > self::MAX_EVENTS_PER_SCHEDULE) {
                $report['warnings'][] = __('messages.backup_truncated_events', ['limit' => number_format(self::MAX_EVENTS_PER_SCHEDULE), 'total' => number_format(count($events))]);
                $events = array_slice($events, 0, self::MAX_EVENTS_PER_SCHEDULE);
            }

            $salesCount = 0;
            $salesTruncated = false;
            foreach ($events as $eventData) {
                try {
                    $event = $this->importEvent($eventData, $role, $userId, $idMap);
                    if (isset($eventData['_ref_id'])) {
                        $idMap['events'][$eventData['_ref_id']] = $event->id;
                    }
                    $report['events']['success']++;

                    // Import tickets
                    $tickets = $eventData['tickets'] ?? [];
                    if (count($tickets) > self::MAX_TICKETS_PER_EVENT) {
                        $report['warnings'][] = __('messages.backup_truncated_tickets', ['limit' => self::MAX_TICKETS_PER_EVENT, 'total' => count($tickets), 'event' => $eventData['name'] ?? '']);
                        $tickets = array_slice($tickets, 0, self::MAX_TICKETS_PER_EVENT);
                    }
                    foreach ($tickets as $ticketData) {
                        try {
                            $ticket = $this->importTicket($ticketData, $event);
                            if (isset($ticketData['_ref_id'])) {
                                $idMap['tickets'][$ticketData['_ref_id']] = $ticket->id;
                            }
                            $report['tickets']['success']++;
                        } catch (\Exception $e) {
                            report($e);
                            $report['tickets']['failed']++;
                            $report['tickets']['failures'][] = __('messages.backup_import_item_failed', ['name' => $ticketData['type'] ?? __('messages.unknown')]);
                        }
                    }

                    // Import promo codes
                    foreach ($eventData['promo_codes'] ?? [] as $promoData) {
                        try {
                            $promo = $this->importPromoCode($promoData, $event, $idMap);

                            if (isset($promoData['_ref_id'])) {
                                $idMap['promo_codes'][$promoData['_ref_id']] = $promo->id;
                            }
                            $report['promo_codes']['success']++;
                        } catch (\Exception $e) {
                            report($e);
                            $report['promo_codes']['failed']++;
                            $report['promo_codes']['failures'][] = __('messages.backup_import_item_failed', ['name' => $promoData['code'] ?? __('messages.unknown')]);
                        }
                    }

                    // Import sales
                    $sales = $eventData['sales'] ?? [];
                    if (! $salesTruncated) {
                        foreach ($sales as $saleData) {
                            if ($salesCount >= self::MAX_SALES_PER_SCHEDULE) {
                                $salesTruncated = true;
                                break;
                            }
                            try {
                                $sale = $this->importSale($saleData, $event, $role, $userId, $idMap);
                                if (isset($saleData['_ref_id'])) {
                                    $idMap['sales'][$saleData['_ref_id']] = $sale->id;
                                }
                                $report['sales']['success']++;
                                $salesCount++;

                                // Import sale tickets
                                foreach ($saleData['sale_tickets'] ?? [] as $stData) {
                                    try {
                                        $line = $this->importSaleTicket($stData, $sale, $idMap);
                                        // Seats bind to the LINE, not just the sale, so the
                                        // snapshot below needs this remap too.
                                        if ($line && isset($stData['_ref_id'])) {
                                            $idMap['sale_tickets'][$stData['_ref_id']] = $line->id;
                                        }
                                    } catch (\Exception $e) {
                                        report($e);
                                    }
                                }
                            } catch (\Exception $e) {
                                report($e);
                                $report['sales']['failed']++;
                                $report['sales']['failures'][] = __('messages.backup_import_item_failed', ['name' => $saleData['name'] ?? __('messages.unknown')]);
                            }
                        }
                    }

                    // Import parts
                    foreach ($eventData['parts'] ?? [] as $partData) {
                        try {
                            $part = $this->importPart($partData, $event);
                            if (isset($partData['_ref_id'])) {
                                $idMap['parts'][$partData['_ref_id']] = $part->id;
                            }
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import polls
                    foreach ($eventData['polls'] ?? [] as $pollData) {
                        try {
                            $poll = $this->importPoll($pollData, $event);
                            if (isset($pollData['_ref_id'])) {
                                $idMap['polls'][$pollData['_ref_id']] = $poll->id;
                            }
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import comments
                    foreach ($eventData['comments'] ?? [] as $commentData) {
                        try {
                            $this->importComment($commentData, $event, $idMap);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import videos
                    foreach ($eventData['videos'] ?? [] as $videoData) {
                        try {
                            $this->importVideo($videoData, $event, $idMap);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import feedbacks
                    foreach ($eventData['feedbacks'] ?? [] as $feedbackData) {
                        try {
                            $this->importFeedback($feedbackData, $event, $idMap);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import waitlists
                    foreach ($eventData['waitlists'] ?? [] as $wlData) {
                        try {
                            $this->importWaitlist($wlData, $event, $role);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import event-interest rows
                    foreach ($eventData['interests'] ?? [] as $interestData) {
                        try {
                            $this->importInterest($interestData, $event);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Seating snapshots LAST: every seat resolves a ticket, a sale and a sale line,
                    // so all three have to be in the map already.
                    foreach ($eventData['seating_maps'] ?? [] as $mapData) {
                        try {
                            $this->importSeatingMap($mapData, $event, $idMap);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }

                    // Import images if included
                    if ($includesImages && $zip) {
                        $this->importEventImages($eventData, $event, $zip, $idMap);
                    }

                } catch (\Exception $e) {
                    report($e);
                    $report['events']['failed']++;
                    $report['events']['failures'][] = __('messages.backup_import_item_failed', ['name' => $eventData['name'] ?? __('messages.unknown')]);
                }
            }

            if ($salesTruncated) {
                $report['warnings'][] = __('messages.backup_truncated_sales', ['limit' => number_format(self::MAX_SALES_PER_SCHEDULE)]);
            }

            // Recalculate ticket sold counts from actual imported SaleTickets
            foreach ($idMap['tickets'] as $newTicketId) {
                $saleTickets = SaleTicket::where('ticket_id', $newTicketId)
                    ->whereHas('sale', function ($q) {
                        $q->whereIn('status', ['paid', 'unpaid', 'amount_mismatch']);
                    })
                    ->with('sale:id,event_date')
                    ->get();
                $sold = [];
                foreach ($saleTickets as $st) {
                    $date = $st->sale->event_date;
                    if ($date) {
                        $sold[$date] = ($sold[$date] ?? 0) + $st->quantity;
                    }
                }
                Ticket::where('id', $newTicketId)->update([
                    'sold' => ! empty($sold) ? json_encode($sold) : null,
                ]);
            }

            // Second pass: fix the Sale group_id and order_id self-references.
            //
            // order_id points at a sale that may live under a DIFFERENT event, and for a cart
            // spanning two schedules under a different schedule node entirely. Remapping only when
            // the target made it into $idMap is what stops a restored order pointing at a stale or
            // foreign id; a leg whose order primary was not in this archive is simply left
            // standalone, which is the same fallback group_id already takes.
            foreach ($events as $eventData) {
                foreach ($eventData['sales'] ?? [] as $saleData) {
                    if (! isset($idMap['sales'][$saleData['_ref_id'] ?? null])) {
                        continue;
                    }

                    $newSaleId = $idMap['sales'][$saleData['_ref_id']];
                    $updates = [];

                    $groupRefId = $saleData['_group_ref_id'] ?? null;
                    if ($groupRefId && ($newGroupId = $idMap['sales'][$groupRefId] ?? null)) {
                        $updates['group_id'] = $newGroupId;
                    }

                    $orderRefId = $saleData['_order_ref_id'] ?? null;
                    if ($orderRefId && ($newOrderId = $idMap['sales'][$orderRefId] ?? null)) {
                        $updates['order_id'] = $newOrderId;
                    }

                    if ($updates) {
                        Sale::where('id', $newSaleId)->update($updates);
                    }
                }
            }

            // Import segments (before newsletters, so segment_ids can be remapped)
            foreach ($scheduleData['newsletter_segments'] ?? [] as $segmentData) {
                try {
                    $segment = $this->importSegment($segmentData, $role, $idMap);
                    if (isset($segmentData['_ref_id'])) {
                        $idMap['segments'][$segmentData['_ref_id']] = $segment->id;
                    }

                    foreach ($segmentData['segment_users'] ?? [] as $userData) {
                        try {
                            $this->importSegmentUser($userData, $segment);
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Import newsletters
            $recipientCount = 0;
            $recipientsTruncated = false;
            foreach ($scheduleData['newsletters'] ?? [] as $nlData) {
                try {
                    $newsletter = $this->importNewsletter($nlData, $role, $userId, $idMap);
                    if (isset($nlData['_ref_id'])) {
                        $idMap['newsletters'][$nlData['_ref_id']] = $newsletter->id;
                    }
                    $report['newsletters']['success']++;

                    // Import recipients
                    if (! $recipientsTruncated) {
                        foreach ($nlData['recipients'] ?? [] as $recipientData) {
                            if ($recipientCount >= self::MAX_RECIPIENTS_PER_SCHEDULE) {
                                $recipientsTruncated = true;
                                break;
                            }
                            try {
                                $this->importRecipient($recipientData, $newsletter);
                                $recipientCount++;
                            } catch (\Exception $e) {
                                report($e);
                            }
                        }
                    }
                } catch (\Exception $e) {
                    report($e);
                    $report['newsletters']['failed']++;
                    $report['newsletters']['failures'][] = __('messages.backup_import_item_failed', ['name' => $nlData['subject'] ?? __('messages.unknown')]);
                }
            }

            if ($recipientsTruncated) {
                $report['warnings'][] = __('messages.backup_truncated_recipients', ['limit' => number_format(self::MAX_RECIPIENTS_PER_SCHEDULE)]);
            }

            // Second pass: fix Sale newsletter_id references
            foreach ($events as $eventData) {
                foreach ($eventData['sales'] ?? [] as $saleData) {
                    $nlRefId = $saleData['_newsletter_ref_id'] ?? null;
                    if ($nlRefId && isset($idMap['sales'][$saleData['_ref_id'] ?? null]) && isset($idMap['newsletters'][$nlRefId])) {
                        $newSaleId = $idMap['sales'][$saleData['_ref_id']];
                        Sale::where('id', $newSaleId)->update(['newsletter_id' => $idMap['newsletters'][$nlRefId]]);
                    }
                }
            }

            // Import unsubscribes
            foreach ($scheduleData['newsletter_unsubscribes'] ?? [] as $unsubData) {
                try {
                    NewsletterUnsubscribe::withoutEvents(function () use ($role, $unsubData) {
                        NewsletterUnsubscribe::create([
                            'role_id' => $role->id,
                            'email' => $unsubData['email'],
                            'unsubscribed_at' => $unsubData['unsubscribed_at'] ?? now(),
                        ]);
                    });
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Import account-less subscribers. A fresh token per row: the exported one may still
            // be live in somebody's inbox pointing at the original schedule.
            foreach ($scheduleData['role_subscribers'] ?? [] as $subData) {
                try {
                    RoleSubscriber::withoutEvents(function () use ($role, $subData) {
                        // forceFill, not create(): created_at is not in $fillable, so create()
                        // dropped it silently and every restored subscriber came back dated the
                        // restore - while exportRole() has always written it, and the followers
                        // tab renders it as that subscriber's "Date". An explicitly set
                        // created_at survives updateTimestamps(), which only stamps when the
                        // column is not already dirty. The mutator on email still runs, because
                        // forceFill() goes through fill() and so through setAttribute().
                        (new RoleSubscriber)->forceFill([
                            'role_id' => $role->id,
                            'email' => $subData['email'],
                            'name' => $subData['name'] ?? null,
                            'locale' => $subData['locale'] ?? null,
                            'source' => $subData['source'] ?? 'import',
                            'confirmed_at' => $subData['confirmed_at'] ?? null,
                            // Kept confirmed, so a migrating schedule keeps its list, and marked:
                            // a backup is a file its owner can edit, so a restored subscriber is
                            // mailed only once the owner has paid (AudienceMailGuard, rule A),
                            // and not by the automatic announcements before then either.
                            'origin' => 'restore',
                            'token' => RoleSubscriber::newToken(),
                            // ?? then ?:, not either alone: ?? misses an empty string (which a
                            // hand-edited backup can carry, and which Carbon would choke on),
                            // and a bare ?: warns on the absent key.
                            'created_at' => ($subData['created_at'] ?? null) ?: now(),
                        ])->save();
                    });
                } catch (\Exception $e) {
                    report($e);
                }
            }

            // Import role images if included
            if ($includesImages && $zip) {
                $this->importRoleImages($scheduleData['role'] ?? [], $role, $zip);
            }

            // Close ZIP after all image imports
            if ($zip) {
                $zip->close();
            }

            return $report;
        });
    }

    /**
     * The value to assign when restoring an exported column onto a model.
     *
     * The exporters copy raw attributes, so a column with an `array` cast arrives as its JSON text.
     * Assigning that text as-is double-encodes it (Eloquent JSON-encodes any non-null value for a
     * JSON-cast attribute), and the restored row then reads back a string - which is what broke
     * restored custom fields and gift card amounts. Decode it first. Text that is not valid JSON
     * restores as null rather than failing the whole import.
     */
    private function restorableValue(Model $model, string $field, mixed $value): mixed
    {
        if (is_string($value) && $model->hasCast($field, ['array', 'json', 'object', 'collection'])) {
            return JsonUtils::decodeToArray($value);
        }

        return $value;
    }

    private function importRole(array $data, int $userId): Role
    {
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'timezone' => 'nullable|string|max:100',
            'language_code' => 'nullable|string|max:5',
            'translation_language_code' => 'nullable|string|max:5',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid schedule data: '.$validator->errors()->first());
        }

        // Generate unique subdomain. cleanSubdomain() rather than a bare Str::slug(): the loop
        // below guarantees uniqueness but not non-emptiness, and "" is a perfectly unique first
        // value - a Hebrew-named schedule restored that way is reachable at no URL at all.
        $baseSubdomain = trim((string) ($data['subdomain'] ?? ''));

        // The backup's name is kept only where a new schedule could have been given it, the
        // same rules cleanSubdomain() applies. demo- is the demo's namespace, so demo-night
        // restores as demonight, the name a new "Demo Night" gets. Anything else cleanSubdomain()
        // would not hand out as it stands is rebuilt from the schedule's name like a missing one:
        // a reserved name, which belongs to an app route, and the upper case, the slash or the
        // two letters of a hand-edited file, which no schedule could otherwise be given.
        if (str_starts_with(strtolower($baseSubdomain), 'demo-')) {
            $baseSubdomain = Role::cleanSubdomain($baseSubdomain);
        }

        if (! Role::isCleanSubdomain($baseSubdomain)) {
            $baseSubdomain = Role::cleanSubdomain($data['name'] ?? '', $data['name_en'] ?? null);
        }
        $subdomain = $baseSubdomain;
        $counter = 1;
        while (Role::where('subdomain', $subdomain)->exists()) {
            $subdomain = $baseSubdomain.'-'.$counter;
            $counter++;
        }

        if (config('app.hosted')) {
            $user = User::find($userId);
            if ($user && $user->owner()->count() >= 50) {
                throw new \Exception(__('messages.schedule_limit'));
            }
        }

        $role = new Role;
        foreach (self::ROLE_EXPORT_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $role->$field = $this->restorableValue($role, $field, $data[$field]);
            }
        }
        // A restore is a new schedule: it must not take over the public address of the graphic it
        // was copied from (GraphicLink), where both would draw over one picture. Read from the raw
        // value: a hand-edited file may hold anything there, and the accessor expects an array.
        $graphicSettings = $role->getAttributes()['graphic_settings'] ?? null;
        $graphicSettings = is_string($graphicSettings) ? json_decode($graphicSettings, true) : $graphicSettings;
        if (is_array($graphicSettings)) {
            unset($graphicSettings['link_enabled'], $graphicSettings['link_key']);
            $role->graphic_settings = $graphicSettings;
        } else {
            $role->graphic_settings = null;
        }
        // Pre-feature backups have no header_style key; force null (resolves to the
        // "banner" style) so the model's "compact" default doesn't change a restored
        // schedule's appearance.
        $role->header_style = $data['header_style'] ?? null;
        // `background` is an ENUM: a value this install does not know (a hand-edited file, or a
        // type added after this release) would fail the INSERT and abort the whole restore.
        if (! in_array($role->getAttributes()['background'] ?? null, Role::BACKGROUNDS, true)) {
            $role->background = 'gradient';
        }
        // Import assigns without validation, so a hand-edited backup could carry any string;
        // keep only a design this install knows, or an over-long value would fail the INSERT
        // and abort the whole restore.
        $role->list_animation = in_array($data['list_animation'] ?? null, Role::LIST_ANIMATIONS, true)
            ? $data['list_animation']
            : null;
        $role->subdomain = $subdomain;
        $role->user_id = $userId;

        // A backup taken before timezone aliases were canonicalized can carry Asia/Calcutta and the
        // like, which the schedule form's timezone select has no option for.
        if (is_string($role->timezone) && $role->timezone !== '') {
            $role->timezone = TimezoneUtils::canonicalize($role->timezone) ?? $role->timezone;
        }

        // Clear local image paths since they reference the source system. External URLs are
        // preserved, and local images are restored by importRoleImages() under new names if the
        // archive carries them. Read raw: the accessors turn a filename into a full URL, so this
        // used to see http on every value and keep them all - and a kept filename is shared with
        // whichever row on this install holds it, so the restored schedule's next image replace
        // or delete deleted that row's file.
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $imgField) {
            if (! $this->isExternalImageUrl($role->getAttributes()[$imgField] ?? null)) {
                $role->$imgField = null;
            }
        }

        // The same for sponsor logos. The column is a JSON string with the file under 'logo', and
        // this read it as an array with an 'image' key, so it cleared nothing.
        $role->sponsor_logos = $this->withoutLocalLogos($role->getAttributes()['sponsor_logos'] ?? null);

        // Regenerate HTML fields from markdown
        $role->description_html = MarkdownUtils::convertToHtml($role->description);
        $role->description_html_en = MarkdownUtils::convertToHtml($role->description_en);
        $role->banner_message_html = MarkdownUtils::convertToHtml($role->banner_message);
        $role->banner_message_html_en = MarkdownUtils::convertToHtml($role->banner_message_en);

        // saveQuietly() below skips the Role saving hook, so re-apply its country_code
        // normalization here. An old or self-hosted backup can carry an alpha-3 value
        // ("ISR") that would otherwise persist un-normalized and crash the country picker.
        $role->country_code = CountryUtils::normalizeCountryCode($role->country_code);

        // Same reason: the hook is also where roles.website is unwrapped and clamped to its
        // varchar(255). A backup carrying a link-shim URL longer than that would be a 1406 on
        // restore, failing the whole import.
        $role->website = TextUtils::clamp(UrlUtils::normalizeWebsiteUrl($role->website), 255);
        $role->agenda_ai_prompt = TextUtils::clamp(TextUtils::normalizeNewlines($role->agenda_ai_prompt), 500);

        // And the hook is where a schedule with no name is named after its address, and where the
        // *_normalized columns the venue lookups and Role::withOwnName() read are kept.
        $role->fillNameFromAddress();
        foreach (['name', 'name_en', 'city', 'address1', 'address1_en'] as $source) {
            $normalized = GeminiUtils::normalizeForMatch($role->{$source});
            $role->{$source.'_normalized'} = $normalized === '' ? null : $normalized;
        }

        if ($role->custom_css) {
            $role->custom_css = CssUtils::sanitizeCss($role->custom_css);
        }

        // Retry on unique constraint violation (race condition with concurrent imports)
        $saved = false;
        $maxRetries = 100;
        while (! $saved) {
            try {
                $role->saveQuietly();
                $saved = true;
            } catch (QueryException $e) {
                if ($e->errorInfo[1] === 1062) {
                    if ($counter >= $maxRetries) {
                        throw new \RuntimeException('Failed to generate unique subdomain after '.$maxRetries.' attempts');
                    }
                    $role->subdomain = $baseSubdomain.'-'.$counter;
                    $counter++;
                } else {
                    throw $e;
                }
            }
        }

        // Auto-confirm email if it matches the importing user's verified email
        $user = User::find($userId);
        if ($role->email && $user && $user->email === $role->email && $user->email_verified_at) {
            $role->email_verified_at = now();
            $role->saveQuietly();
        }

        // Attach user as owner
        $role->users()->attach($userId, ['level' => 'owner']);

        // Aurora's palette, arrangement and motion, through the same door the form uses, which
        // keeps only what it understands.
        if (is_array($data['aurora_settings'] ?? null)) {
            $aurora = $data['aurora_settings'];
            Aurora::saveSettings(
                $role,
                is_string($aurora['palette'] ?? null) ? $aurora['palette'] : 'accent',
                is_string($aurora['colors'] ?? null) ? $aurora['colors'] : null,
                is_numeric($aurora['seed'] ?? null) ? (int) $aurora['seed'] : null,
                ! array_key_exists('motion', $aurora) || (bool) $aurora['motion'],
            );
        }

        if (is_array($data['guest_page_settings'] ?? null) && array_key_exists('show_next_event', $data['guest_page_settings'])) {
            GuestPageSetting::store($role, ['show_next_event' => (bool) $data['guest_page_settings']['show_next_event']]);
        }
        if (in_array($data['guest_page_settings']['page_mode'] ?? null, GuestPageSetting::MODES, true)) {
            GuestPageSetting::store($role, ['page_mode' => $data['guest_page_settings']['page_mode']]);
        }
        if (in_array($data['guest_page_settings']['list_image_size'] ?? null, GuestPageSetting::LIST_IMAGE_SIZES, true)) {
            GuestPageSetting::store($role, ['list_image_size' => $data['guest_page_settings']['list_image_size']]);
        }

        if (is_array($data['ticket_reminder_settings'] ?? null)) {
            $reminders = $data['ticket_reminder_settings'];
            $values = [];
            if (isset($reminders['enabled'])) {
                $values['enabled'] = (bool) $reminders['enabled'];
            }
            if (in_array((int) ($reminders['hours_before'] ?? 0), TicketReminderSetting::HOURS_OPTIONS, true)) {
                $values['hours_before'] = (int) $reminders['hours_before'];
            }
            TicketReminderSetting::store($role, $values);
        }

        // save() cleans and caps the rows as the schedule form's are. Nothing to re-translate: a
        // restored schedule has no translations of its own yet.
        if (is_array($data['translation_glossary'] ?? null)) {
            TranslationGlossary::save($role, $data['translation_glossary']);
        }

        return $role;
    }

    private function importGroup(array $data, Role $role): Group
    {
        $group = new Group;
        $group->role_id = $role->id;
        $group->name = $data['name'] ?? '';
        $group->name_en = $data['name_en'] ?? null;
        // Cleaned rather than trusted: an older backup can carry an empty slug, and the
        // restored schedule needs its own uniqueness anyway.
        $group->slug = Group::cleanSlug($role->id, $group->name, $group->name_en, $data['slug'] ?? null);
        $group->color = $data['color'] ?? null;
        $group->saveQuietly();

        return $group;
    }

    private function importEvent(array $data, Role $role, int $userId, array &$idMap): Event
    {
        $validator = Validator::make($data, [
            'name' => 'required|string|max:1000',
            'starts_at' => 'required|date',
            'duration' => 'nullable|numeric|min:0|max:10080',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid event data: '.$validator->errors()->first());
        }

        $event = new Event;

        $excludeFields = array_merge(self::EVENT_EXPORT_EXCLUDE, [
            '_ref_id', '_group_ref_id', '_order_ref_id', '_is_accepted', '_flyer_image',
            'tickets', 'promo_codes', 'sales', 'parts', 'polls',
            'comments', 'videos', 'feedbacks', 'waitlists', 'interests', 'photos',
            'days_of_week', 'recurring_include_dates', 'recurring_exclude_dates',
        ]);

        $fillable = $event->getFillable();
        foreach ($data as $field => $value) {
            if (str_starts_with($field, '_')) {
                continue;
            }
            if (in_array($field, $excludeFields)) {
                continue;
            }
            if (in_array($field, $fillable)) {
                $event->$field = $this->restorableValue($event, $field, $value);
            }
        }

        // Re-assert the visibility invariant: is_internal implies is_draft (and excludes is_private).
        // saveQuietly() fires no model hooks, so a hand-edited or legacy backup carrying
        // is_internal=true without is_draft would otherwise restore an event that leaks through every
        // is_draft-keyed read gate.
        if ($event->is_internal) {
            $event->is_draft = true;
            $event->is_private = false;
        }

        // Same reason: the hook is also where the short varchar columns are normalized and clamped
        // to their widths. A backup carrying a value longer than its column - hand-edited, or taken
        // from an install whose schema differs - would be a 1406 on restore, failing the whole
        // import. Mirrors Event::boot()'s saving hook, including which field gets newline handling.
        $event->agenda_ai_prompt = TextUtils::normalizeNewlines($event->agenda_ai_prompt);
        foreach (Event::CLAMPED_COLUMNS as $column => $width) {
            $event->{$column} = TextUtils::clamp($event->{$column}, $width);
        }

        $event->creator_role_id = $role->id;
        $event->user_id = $userId;

        // Handle non-fillable fields
        $event->days_of_week = $data['days_of_week'] ?? null;
        if (! empty($data['recurring_include_dates'])) {
            $event->recurring_include_dates = $data['recurring_include_dates'];
        }
        if (! empty($data['recurring_exclude_dates'])) {
            $event->recurring_exclude_dates = $data['recurring_exclude_dates'];
        }

        // Cancellation state (not fillable; mirrors the export side so a cancelled event stays cancelled)
        $event->is_cancelled = (bool) ($data['is_cancelled'] ?? false);
        $event->cancelled_at = $data['cancelled_at'] ?? null;
        $event->ical_sequence = (int) ($data['ical_sequence'] ?? 0);
        // Only when the archive has one: an event without it does not name the column at all.
        // And only once per schedule: the id is unique for its owner, so an archive that names
        // the same one twice (edited by hand, or an older export) would otherwise stop the whole
        // restore on a duplicate key. The first event keeps it.
        if (isset($data['external_id']) && is_scalar($data['external_id']) && (string) $data['external_id'] !== '') {
            $externalId = TextUtils::clamp((string) $data['external_id'], 255);

            if (! Event::where('creator_role_id', $role->id)->where('external_id', $externalId)->exists()) {
                $event->external_id = $externalId;
            }
        }
        $event->rescheduled_at = $data['rescheduled_at'] ?? null;
        // ?? false keeps archives written before the column existed importable.
        $event->is_guest_submission = (bool) ($data['is_guest_submission'] ?? false);

        // Clamped by hand: importEvent() persists with saveQuietly(), so the model's clamping hook
        // never runs, and the loop above only walks CLAMPED_COLUMNS. A hand-edited archive with an
        // over-long value would otherwise be a MySQL 1406 that fails the whole restore.
        $event->contact_name = TextUtils::clamp($data['contact_name'] ?? null, 255);
        $event->contact_email = TextUtils::clamp($data['contact_email'] ?? null, 255);
        $event->contact_phone = TextUtils::clamp($data['contact_phone'] ?? null, 255);

        // Corrections made by hand (not fillable), read back through the model so an archive edited
        // by hand cannot carry anything but known fields and hashes. Only where a translation came
        // back with it.
        $event->translation_overrides = null;
        if (is_array($data['translation_overrides'] ?? null)) {
            foreach (Event::HAND_TRANSLATABLE_FIELDS as $field) {
                $source = $data['translation_overrides'][$field]['source'] ?? null;
                if (isset($data['translation_overrides'][$field]) && is_string($source) && filled($event->{$field.'_en'})) {
                    $lang = $data['translation_overrides'][$field]['lang'] ?? null;
                    $event->markTranslationManual($field, $source, is_string($lang) ? $lang : null);
                }
            }
        }

        // Remap the appointment type (not fillable). Drop the link if the type didn't import.
        $apptRefId = $data['_appointment_type_ref_id'] ?? null;
        if ($apptRefId && isset($idMap['appointment_types'][$apptRefId])) {
            $event->appointment_type_id = $idMap['appointment_types'][$apptRefId];
        }

        // A booking is always unlisted, as Event's saving hook has it, and saveQuietly() skips that
        // hook. Keyed on the archive rather than the remap: a booking whose type did not come back
        // is still named after its guest.
        if ($apptRefId) {
            $event->setVisibilityState('unlisted');
        }

        // Regenerate HTML fields
        $event->description_html = MarkdownUtils::convertToHtml($event->description);
        $event->description_html_en = MarkdownUtils::convertToHtml($event->description_en);
        $event->ticket_notes_html = MarkdownUtils::convertToHtml($event->ticket_notes);
        $event->payment_instructions_html = MarkdownUtils::convertToHtml($event->payment_instructions);

        // Excluded from the raw field walk on purpose; resolved through the plans imported just
        // above so the event points at ITS OWN restored plan, not whatever id used to be there.
        $planRefId = $data['_seating_plan_ref_id'] ?? null;
        $event->seating_plan_id = $planRefId ? ($idMap['seating_plans'][$planRefId] ?? null) : null;

        // The flyer is not fillable, so the walk above never restores it; only importEventImages()
        // sets one, under a new name. Read raw all the same, for the reason importRole() gives.
        if (! $this->isExternalImageUrl($event->getAttributes()['flyer_image_url'] ?? null)) {
            $event->flyer_image_url = null;
        }

        // Sponsor logos are fillable, so the walk above restored the list as it came.
        $event->sponsor_logos = $this->withoutLocalLogos($event->getAttributes()['sponsor_logos'] ?? null);

        $event->saveQuietly();

        // Attach to role via pivot. Prefer the raw tri-state (null = pending approval) when present
        // so pending appointment bookings restore pending; fall back to the legacy bool.
        $pivotData = ['is_accepted' => array_key_exists('_is_accepted_raw', $data) ? $data['_is_accepted_raw'] : ($data['_is_accepted'] ?? true)];
        // A request restored as waiting is old news: without this the next request mail would
        // spell out every pending request in the backup as though it had just arrived.
        if ($pivotData['is_accepted'] === null) {
            $pivotData['request_notified_at'] = now();
        }
        $groupRefId = $data['_group_ref_id'] ?? null;
        if ($groupRefId && isset($idMap['groups'][$groupRefId])) {
            $pivotData['group_id'] = $idMap['groups'][$groupRefId];
        }
        $event->roles()->attach($role->id, $pivotData);

        return $event;
    }

    private function importTicket(array $data, Event $event): Ticket
    {
        $validator = Validator::make($data, [
            'type' => 'required|string|max:255',
            'quantity' => 'nullable|integer|min:0',
            'sold' => 'nullable',
            'price' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid ticket data: '.$validator->errors()->first());
        }

        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = $data['type'];
        $ticket->quantity = $data['quantity'] ?? null;
        $ticket->sold = $data['sold'] ?? null;
        $ticket->price = $data['price'] ?? 0;
        $ticket->description = $data['description'] ?? null;
        $ticket->sales_start_at = $data['sales_start_at'] ?? null;
        $ticket->sales_end_at = $data['sales_end_at'] ?? null;
        $ticket->custom_fields = $data['custom_fields'] ?? null;
        $ticket->seating_band = $data['seating_band'] ?? null;
        // Deliberately NOT plan-gated, unlike the equivalent scrub in EventRepo::saveEvent(). A
        // restore always lands on a schedule importRole() has just created, and ROLE_EXPORT_FIELDS
        // carries no plan columns, so roles.plan_type falls back to its 'free' default - meaning a
        // gate here fires on every hosted restore, including a paying customer reloading their own
        // backup, and quietly turns their sold passes into ordinary tickets. Restoring is not a way
        // to acquire the feature: PassBookingService::isBookable() still refuses to book a pass on a
        // free schedule, so the flag is inert until the schedule is Pro again.
        $ticket->is_pass = $data['is_pass'] ?? false;
        $ticket->pass_usage_type = $data['pass_usage_type'] ?? 'per_occurrence';
        $ticket->pass_max_uses = $data['pass_max_uses'] ?? null;
        $ticket->pass_valid_days = $data['pass_valid_days'] ?? null;
        $ticket->pass_scope = $data['pass_scope'] ?? 'this_event';
        $ticket->pass_scope_group_id = $data['pass_scope_group_id'] ?? null;
        $ticket->pass_event_ids = $data['pass_event_ids'] ?? null;
        $ticket->pass_allow_booking = $data['pass_allow_booking'] ?? false;
        $ticket->pass_seats_per_occurrence = $data['pass_seats_per_occurrence'] ?? null;
        $ticket->pass_cancel_cutoff_hours = $data['pass_cancel_cutoff_hours'] ?? null;
        $ticket->pass_late_cancel_policy = $data['pass_late_cancel_policy'] ?? 'forfeit';
        $ticket->pass_admits_per_event = $data['pass_admits_per_event'] ?? null;
        $ticket->description_html = MarkdownUtils::convertToHtml($data['description'] ?? null);
        $ticket->saveQuietly();

        return $ticket;
    }

    private function importPromoCode(array $data, Event $event, array &$idMap): PromoCode
    {
        // No plan gate here - see the note on is_pass in importTicket(). A restored schedule is
        // always brand new and therefore always free, so gating on it dropped every promo code from
        // every hosted restore. Imported-and-inert is the right outcome: PromoCode::isValid() already
        // refuses to apply one on a free schedule, and the codes light up again on upgrade.
        $validator = Validator::make($data, [
            'code' => 'required|string|max:50',
            'type' => 'required|in:percentage,fixed',
            'value' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid promo code data: '.$validator->errors()->first());
        }

        // Remap ticket_ids
        $ticketIds = $data['_ticket_ref_ids'] ?? [];
        $newTicketIds = [];
        if (is_array($ticketIds)) {
            foreach ($ticketIds as $refId) {
                if (isset($idMap['tickets'][$refId])) {
                    $newTicketIds[] = $idMap['tickets'][$refId];
                }
            }
        }

        $promo = new PromoCode;
        $promo->event_id = $event->id;
        $promo->code = $data['code'];
        $promo->type = $data['type'];
        $promo->value = $data['value'];
        $promo->max_uses = $data['max_uses'] ?? null;
        $promo->times_used = $data['times_used'] ?? 0;
        $promo->expires_at = $data['expires_at'] ?? null;
        $promo->is_active = $data['is_active'] ?? true;
        $promo->ticket_ids = ! empty($newTicketIds) ? $newTicketIds : null;
        $promo->saveQuietly();

        return $promo;
    }

    private function importGiftCard(array $data, Role $role): GiftCard
    {
        $validator = Validator::make($data, [
            'code' => 'required|string|max:12',
            'amount' => 'required|numeric|min:0',
            'currency_code' => 'required|string|size:3',
            'status' => 'required|in:unpaid,active,cancelled,refunded,amount_mismatch',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid gift card data: '.$validator->errors()->first());
        }

        $giftCard = new GiftCard;
        $giftCard->role_id = $role->id;
        $giftCard->code = $data['code'];
        // Preserve the secret so existing view links keep working; regenerate if absent
        $giftCard->secret = $data['secret'] ?? strtolower(Str::random(32));
        $giftCard->amount = $data['amount'];
        $giftCard->remaining_amount = $data['remaining_amount'] ?? $data['amount'];
        $giftCard->currency_code = $data['currency_code'];
        $giftCard->status = $data['status'];
        $giftCard->payment_method = $data['payment_method'] ?? 'cash';
        $giftCard->transaction_reference = $data['transaction_reference'] ?? null;
        $giftCard->purchaser_name = $data['purchaser_name'] ?? '';
        $giftCard->purchaser_email = $data['purchaser_email'] ?? '';
        $giftCard->recipient_name = $data['recipient_name'] ?? '';
        $giftCard->recipient_email = $data['recipient_email'] ?? '';
        $giftCard->message = $data['message'] ?? null;
        $giftCard->valid_days = $data['valid_days'] ?? null;
        $giftCard->activated_at = $data['activated_at'] ?? null;
        $giftCard->expires_at = $data['expires_at'] ?? null;
        $giftCard->saveQuietly();

        if (! empty($data['created_at'])) {
            GiftCard::where('id', $giftCard->id)->update(['created_at' => $data['created_at']]);
        }

        return $giftCard;
    }

    /**
     * Restore one reusable seating plan.
     *
     * A template carries no ticket_id and no bookings, so nothing here needs the sale maps - the
     * per-occurrence snapshot is where those live.
     */
    private function importSeatingPlan(array $data, Role $role, array &$idMap): SeatingPlan
    {
        $plan = SeatingPlan::create([
            'role_id' => $role->id,
            'name' => $data['name'] ?? __('messages.seating_plan'),
            'description' => $data['description'] ?? null,
            'is_deleted' => (bool) ($data['is_deleted'] ?? false),
            // Defaults match the migration, so a backup taken before these columns existed restores
            // to the same behaviour it had when it was written.
            'orphan_rule_enabled' => (bool) ($data['orphan_rule_enabled'] ?? true),
            'orphan_rule_min_gap' => (int) ($data['orphan_rule_min_gap'] ?? 1),
            'orphan_rule_lift_pct' => (int) ($data['orphan_rule_lift_pct'] ?? 90),
        ]);

        $this->importSeatingStructure($data, ['seating_plan_id' => $plan->id], $idMap);

        return $plan;
    }

    /**
     * Restore one per-occurrence snapshot, including who is sitting where.
     *
     * Must run AFTER the event's tickets, sales and sale tickets: every one of those is a _ref this
     * remaps, and a seat whose sale cannot be resolved is restored as available rather than bound
     * to whatever id happens to occupy that row now.
     */
    private function importSeatingMap(array $data, Event $event, array &$idMap): void
    {
        $planRef = $data['_seating_plan_ref_id'] ?? null;

        $map = EventSeatingMap::create([
            'event_id' => $event->id,
            'event_date' => $data['event_date'] ?? null,
            'seating_plan_id' => $planRef ? ($idMap['seating_plans'][$planRef] ?? null) : null,
            'orphan_rule_enabled' => (bool) ($data['orphan_rule_enabled'] ?? true),
            'orphan_rule_min_gap' => $data['orphan_rule_min_gap'] ?? null,
            'orphan_rule_lift_pct' => $data['orphan_rule_lift_pct'] ?? null,
            'materialized_at' => $data['materialized_at'] ?? null,
        ]);

        $this->importSeatingStructure($data, ['event_seating_map_id' => $map->id], $idMap, true);
    }

    /**
     * Levels, sections, tables and seats for one restored owner.
     *
     * Levels, sections and tables go through create() so the models' casts apply - there are tens of
     * them, not thousands. Seats do not: a 6,000-seat venue with a dozen snapshotted dates is 70,000+
     * rows, and one INSERT each would hold the restore transaction open for minutes while a selfhost
     * install runs it inline in the web request. They are chunked in blocks of 500 the same way
     * SeatingMapService::copyStructure() writes them.
     */
    private function importSeatingStructure(array $data, array $ownerAttrs, array &$idMap, bool $isMap = false): void
    {
        $levelIds = [];
        foreach ($data['levels'] ?? [] as $row) {
            $level = SeatingLevel::create($ownerAttrs + [
                'name' => $row['name'] ?? null,
                'position' => $row['position'] ?? 0,
                'width' => $row['width'] ?? null,
                'height' => $row['height'] ?? null,
            ]);
            if (isset($row['_ref_id'])) {
                $levelIds[$row['_ref_id']] = $level->id;
            }
        }

        // No _ref_id of their own: nothing else in the archive points at a decoration, so there is
        // no id to resolve later. The level reference is the only link it needs.
        foreach ($data['decorations'] ?? [] as $row) {
            $levelRef = $row['_level_ref_id'] ?? null;
            $levelId = $levelRef ? ($levelIds[$levelRef] ?? null) : null;

            if (! $levelId) {
                continue;
            }

            SeatingDecoration::create($ownerAttrs + [
                'seating_level_id' => $levelId,
                'kind' => ($row['kind'] ?? 'stage') === 'text' ? 'text' : 'stage',
                'label' => $row['label'] ?? null,
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'width' => $row['width'] ?? 320, 'height' => $row['height'] ?? 40,
                'rotation' => $row['rotation'] ?? 0,
                'position' => $row['position'] ?? 0,
            ]);
        }

        $sectionIds = [];
        foreach ($data['sections'] ?? [] as $row) {
            $levelRef = $row['_level_ref_id'] ?? null;
            $ticketRef = $row['_ticket_ref_id'] ?? null;
            $tableTicketRef = $row['_table_ticket_ref_id'] ?? null;

            $section = SeatingSection::create($ownerAttrs + [
                'seating_level_id' => $levelRef ? ($levelIds[$levelRef] ?? null) : null,
                // Only a snapshot prices its sections; a template has no event to price against.
                'ticket_id' => ($isMap && $ticketRef) ? ($idMap['tickets'][$ticketRef] ?? null) : null,
                'table_ticket_id' => ($isMap && $tableTicketRef) ? ($idMap['tickets'][$tableTicketRef] ?? null) : null,
                'name' => $row['name'] ?? null,
                'color' => $row['color'] ?? null,
                'kind' => $row['kind'] ?? 'seated',
                'capacity' => $row['capacity'] ?? null,
                'band' => $row['band'] ?? null,
                'accessibility_only' => (bool) ($row['accessibility_only'] ?? false),
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'rotation' => $row['rotation'] ?? 0,
                'position' => $row['position'] ?? 0,
                'shape' => $row['shape'] ?? null,
                'is_deleted' => (bool) ($row['is_deleted'] ?? false),
            ]);
            if (isset($row['_ref_id'])) {
                $sectionIds[$row['_ref_id']] = $section->id;
            }
        }

        $tableIds = [];
        foreach ($data['tables'] ?? [] as $row) {
            $sectionRef = $row['_section_ref_id'] ?? null;
            $sectionId = $sectionRef ? ($sectionIds[$sectionRef] ?? null) : null;

            if (! $sectionId) {
                continue;
            }

            $table = SeatingTable::create([
                'seating_section_id' => $sectionId,
                'label' => $row['label'] ?? null,
                'shape' => $row['shape'] ?? 'round',
                'seat_count' => $row['seat_count'] ?? 0,
                'booking_mode' => $row['booking_mode'] ?? null,
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'rotation' => $row['rotation'] ?? 0,
                'width' => $row['width'] ?? null, 'height' => $row['height'] ?? null,
            ]);
            if (isset($row['_ref_id'])) {
                $tableIds[$row['_ref_id']] = $table->id;
            }
        }

        $now = now();
        $rows = [];
        $refIds = [];

        foreach ($data['seats'] ?? [] as $row) {
            $sectionRef = $row['_section_ref_id'] ?? null;
            $sectionId = $sectionRef ? ($sectionIds[$sectionRef] ?? null) : null;

            if (! $sectionId) {
                continue;
            }

            $tableRef = $row['_table_ref_id'] ?? null;
            $saleRef = $row['_sale_ref_id'] ?? null;
            $saleTicketRef = $row['_sale_ticket_ref_id'] ?? null;
            $sourceRef = $row['_source_seat_ref_id'] ?? null;

            $saleId = ($isMap && $saleRef) ? ($idMap['sales'][$saleRef] ?? null) : null;
            $saleTicketId = ($isMap && $saleTicketRef) ? ($idMap['sale_tickets'][$saleTicketRef] ?? null) : null;

            [$status, $holdKind, $holdNote, $holdExpires] = $this->restoredSeatState($row, $saleId);

            $rows[] = $ownerAttrs + [
                'seating_section_id' => $sectionId,
                'seating_table_id' => $tableRef ? ($tableIds[$tableRef] ?? null) : null,
                // Points back at the template seat this was copied from. Null unless that plan came
                // in the same backup, or it would bind to a stranger's row.
                'source_seat_id' => $sourceRef ? ($idMap['seating_seats'][$sourceRef] ?? null) : null,
                'row_label' => $row['row_label'] ?? null,
                'row_position' => $row['row_position'] ?? 0,
                'seat_label' => $row['seat_label'] ?? null,
                'x' => $row['x'] ?? 0, 'y' => $row['y'] ?? 0,
                'kind' => $row['kind'] ?? 'standard',
                'aisle_after' => (bool) ($row['aisle_after'] ?? false),
                'position' => $row['position'] ?? 0,
                'status' => $status,
                'hold_kind' => $holdKind,
                'hold_note' => $holdNote,
                'hold_expires_at' => $holdExpires,
                'hold_token' => null,
                'sale_id' => $saleId,
                'sale_ticket_id' => $saleTicketId,
                // Only meaningful for a seat that came back sold; $saleId is already null when the
                // sale did not survive the restore, and an arrival without a buyer is noise.
                'checked_in_at' => $saleId ? ($row['checked_in_at'] ?? null) : null,
                'state_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Only a template's seats are ever a source_seat_id target, so only a template pays for
            // reading the ids back.
            $refIds[] = $isMap ? null : ($row['_ref_id'] ?? null);
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            SeatingSeat::insert($chunk);
        }

        if (! $isMap && array_filter($refIds, fn ($ref) => $ref !== null)) {
            // insert() returns no ids. The plan was created moments ago and nothing else writes to
            // it mid-restore, so its seats in id order are exactly the rows we just wrote, in order.
            $ids = SeatingSeat::where($ownerAttrs)->orderBy('id')->pluck('id')->all();

            foreach ($refIds as $i => $ref) {
                if ($ref !== null && isset($ids[$i])) {
                    $idMap['seating_seats'][$ref] = $ids[$i];
                }
            }
        }
    }

    /**
     * What a seat's status means once it has been restored.
     *
     * A cart hold is a live shopper's session - the token and the browser are both gone by the time
     * anyone restores, so keeping it would take seats off sale until a sweeper that may never run
     * clears them. Staff holds (no expiry) are a deliberate decision and survive. A sold seat whose
     * sale did not come through goes back on sale rather than pointing at nothing.
     *
     * @return array{0: string, 1: ?string, 2: ?string, 3: mixed}
     */
    private function restoredSeatState(array $row, ?int $saleId): array
    {
        $status = $row['status'] ?? 'available';
        $expires = $row['hold_expires_at'] ?? null;

        if ($status === 'sold' && ! $saleId) {
            return ['available', null, null, null];
        }

        if ($status === 'held' && $expires) {
            return ['available', null, null, null];
        }

        if ($status === 'held') {
            return ['held', $row['hold_kind'] ?? 'box_office', $row['hold_note'] ?? null, null];
        }

        return [$status, null, null, null];
    }

    private function importAppointmentType(array $data, Role $role): AppointmentType
    {
        // No allowance gate here - see the note on is_pass in importTicket(). A restored schedule is
        // always brand new and therefore always free, so this dropped every type after the first on
        // every hosted restore. Worse, importEvent() only remaps appointment_type_id when the type
        // made it into $idMap, so the bookings for the dropped types came back as ORDINARY events -
        // out of the Bookings tab, into the normal listings, and counting against the ticket
        // allowance, which excludes bookings via whereNull('events.appointment_type_id').
        //
        // The gate is applied where it belongs: AppointmentType::isBookable() refuses a PRICED type
        // the restored schedule may not charge for, and Role::bookableAppointmentTypes() filters on
        // it, then clamps what is left to the free plan's one-type allowance. Everything restores
        // either way; what the plan cannot carry restores intact, stays unbookable, and lights up on
        // upgrade. The grandfather stamp is deliberately not exported.
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid appointment type data: '.$validator->errors()->first());
        }

        $type = new AppointmentType;
        $type->role_id = $role->id;
        $type->name = $data['name'];
        // Cleaned rather than trusted: a backup taken from an affected schedule carries an
        // empty slug, which `??` would happily restore. The column has no unique index, so a
        // collision is silent and the guest is booked onto the wrong type.
        $type->slug = AppointmentType::uniqueSlug($role, $data['name'], $data['slug'] ?? null);
        $type->description = $data['description'] ?? null;
        $type->duration_minutes = $data['duration_minutes'];
        $type->slot_interval_minutes = $data['slot_interval_minutes'] ?? null;
        $type->buffer_before_minutes = $data['buffer_before_minutes'] ?? 0;
        $type->buffer_after_minutes = $data['buffer_after_minutes'] ?? 0;
        $type->min_notice_hours = $data['min_notice_hours'] ?? 0;
        $type->max_advance_days = $data['max_advance_days'] ?? 60;
        $type->weekly_windows = $data['weekly_windows'] ?? [];
        $type->date_overrides = $data['date_overrides'] ?? null;
        $type->location_type = $data['location_type'] ?? 'in_person';
        $type->location_address = $data['location_address'] ?? null;
        $type->location_url = $data['location_url'] ?? null;
        $type->location_phone = $data['location_phone'] ?? null;
        $type->price = $data['price'] ?? 0;
        $type->currency_code = $data['currency_code'] ?? null;
        $type->payment_method = $data['payment_method'] ?? null;
        $type->requires_approval = $data['requires_approval'] ?? false;
        $type->capacity = $data['capacity'] ?? 1;
        $type->custom_fields = $data['custom_fields'] ?? null;
        $type->ask_phone = $data['ask_phone'] ?? false;
        $type->require_phone = $data['require_phone'] ?? false;
        $type->is_active = $data['is_active'] ?? true;
        $type->is_deleted = $data['is_deleted'] ?? false;
        $type->saveQuietly();

        if (! empty($data['created_at'])) {
            AppointmentType::where('id', $type->id)->update(['created_at' => $data['created_at']]);
        }

        return $type;
    }

    private function importSale(array $data, Event $event, Role $role, int $userId, array &$idMap): Sale
    {
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            // amount_mismatch is a live sales.status (a payment webhook writes it when the charge
            // does not reconcile). Leaving it out threw the row away on restore - and if that row
            // anchored a multi-event order, every other leg lost its order_id and the order
            // dissolved.
            'status' => 'required|in:unpaid,paid,cancelled,refunded,expired,amount_mismatch',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid sale data: '.$validator->errors()->first());
        }

        $sale = new Sale;
        $sale->event_id = $event->id;
        $sale->user_id = null;
        $sale->name = $data['name'];
        $sale->email = $data['email'];
        $sale->phone = $data['phone'] ?? null;
        $sale->secret = Str::random(32);
        $sale->event_date = $data['event_date'] ?? null;
        $sale->subdomain = $role->subdomain;
        $sale->status = $data['status'];
        $sale->is_deleted = (bool) ($data['is_deleted'] ?? false);
        $sale->payment_method = $data['payment_method'] ?? null;
        $sale->payment_amount = $data['payment_amount'] ?? null;
        $sale->transaction_reference = $data['transaction_reference'] ?? null;
        $sale->discount_amount = $data['discount_amount'] ?? null;
        $sale->utm_source = $data['utm_source'] ?? null;
        $sale->utm_medium = $data['utm_medium'] ?? null;
        $sale->utm_campaign = $data['utm_campaign'] ?? null;
        $sale->feedback_sent_at = $data['feedback_sent_at'] ?? null;
        $sale->reminder_sent_at = $data['reminder_sent_at'] ?? null;
        $sale->guest_timezone = $data['guest_timezone'] ?? null;
        // Read back through Sale::guestLanguage(), which ignores anything not a supported language.
        $sale->language_code = is_string($data['language_code'] ?? null) ? substr($data['language_code'], 0, 10) : null;
        $sale->confirmed_at = $data['confirmed_at'] ?? null;
        // A backup is a file its owner can edit: a restored buyer is not an opt-in
        // (AudienceMailGuard, rule A) until the owner has paid.
        $sale->origin = 'restore';

        // saveQuietly() below fires no hooks, so the saving() hook that normally stamps paid_at
        // does not run. Carry the original payment time across, falling back to created_at for
        // backups taken before the column existed. paid_at drives the growth export's month
        // attribution and SendActivationNudges::dueForFirstSale(), so a restore that stamped
        // now() would misreport both.
        $sale->paid_at = $data['paid_at']
            ?? (($data['status'] ?? null) === 'paid' ? ($data['created_at'] ?? null) : null);

        // Remap promo_code_id
        $promoRefId = $data['_promo_code_ref_id'] ?? null;
        if ($promoRefId && isset($idMap['promo_codes'][$promoRefId])) {
            $sale->promo_code_id = $idMap['promo_codes'][$promoRefId];
        }

        // Remap gift_card_id
        $giftCardRefId = $data['_gift_card_ref_id'] ?? null;
        if ($giftCardRefId && isset($idMap['gift_cards'][$giftCardRefId])) {
            $sale->gift_card_id = $idMap['gift_cards'][$giftCardRefId];
            $sale->gift_card_amount = $data['gift_card_amount'] ?? null;
        }
        $promoterRefId = $data['_promoter_link_ref_id'] ?? null;
        if ($promoterRefId && isset($idMap['promoter_links'][$promoterRefId])) {
            $sale->promoter_link_id = $idMap['promoter_links'][$promoterRefId];
        }

        // The donation is already inside payment_amount; this keeps it as its own figure.
        $sale->donation_amount = is_numeric($data['donation_amount'] ?? null) && (float) $data['donation_amount'] > 0 ? (float) $data['donation_amount'] : null;

        // newsletter_id is remapped in the second pass after newsletters are imported

        for ($i = 1; $i <= 10; $i++) {
            $field = "custom_value{$i}";
            $sale->$field = $data[$field] ?? null;
        }

        // group_id set to null initially, fixed in second pass
        $sale->group_id = null;

        $sale->saveQuietly();

        // Preserve original created_at
        if (! empty($data['created_at'])) {
            Sale::where('id', $sale->id)->update(['created_at' => $data['created_at']]);
        }

        $this->importInstallmentPlan($data, $sale);
        $this->importSaleRefunds($data, $sale);

        return $sale;
    }

    /**
     * Restore refund history as HISTORY, and specifically so the money cannot go back twice.
     *
     * A restored sale whose refunds were dropped reads as fully refundable again, and the ceiling
     * in SaleRefundService is computed from these rows - so without them an already-refunded sale
     * could be refunded a second time on the importing install.
     *
     * Every row comes back `succeeded` or `failed` and nothing else: `pending` and
     * `awaiting_reconciliation` describe a call in flight against the EXPORTING owner's gateway
     * account, which this install can neither finish nor check. They are folded into `succeeded`
     * because a claim that may have moved money must keep holding its amount. The idempotency key
     * is regenerated rather than copied for the same reason - the original belongs to someone
     * else's account, and it is unique.
     */
    private function importSaleRefunds(array $data, Sale $sale): void
    {
        foreach (($data['refunds'] ?? []) as $refundData) {
            if (! is_array($refundData)) {
                continue;
            }

            $refund = new SaleRefund;
            $refund->sale_id = $sale->id;
            $refund->amount = $refundData['amount'] ?? 0;
            $refund->currency_code = $refundData['currency_code'] ?? null;
            $refund->gateway = $refundData['gateway'] ?? 'unknown';
            $refund->gateway_refund_id = $refundData['gateway_refund_id'] ?? null;
            $refund->status = ($refundData['status'] ?? null) === 'failed' ? 'failed' : 'succeeded';
            $refund->reason = $refundData['reason'] ?? null;
            $refund->idempotency_key = 'restored_'.$sale->id.'_'.Str::uuid();
            $refund->saveQuietly();

            if (! empty($refundData['created_at'])) {
                SaleRefund::where('id', $refund->id)
                    ->update(['created_at' => $refundData['created_at']]);
            }
        }
    }

    /**
     * Restore an installment plan as HISTORY, never as a live mandate.
     *
     * Every plan and installment comes back `cancelled`, with no Stripe customer or payment
     * method. A restore lands on a different schedule, owned by a different Stripe connected
     * account, and the buyer agreed to be charged by the original organizer - not this one.
     * Importing the rows in their original `scheduled` state would have the next cron run email
     * real buyers about payments on a schedule that never sold them anything, and, once a card
     * was somehow attached, charge them.
     */
    private function importInstallmentPlan(array $data, Sale $sale): void
    {
        $planData = $data['installment_plan'] ?? null;

        if (! is_array($planData) || empty($planData['installments'])) {
            return;
        }

        $plan = new SaleInstallmentPlan;
        $plan->sale_id = $sale->id;
        $plan->currency = $planData['currency'] ?? 'USD';
        $plan->total_amount = $planData['total_amount'] ?? 0;
        $plan->amount_paid = $planData['amount_paid'] ?? 0;
        $plan->installment_count = $planData['installment_count'] ?? count($planData['installments']);
        $plan->status = 'cancelled';
        $plan->card_brand = $planData['card_brand'] ?? null;
        $plan->card_last4 = $planData['card_last4'] ?? null;
        $plan->mandate_accepted_at = $planData['mandate_accepted_at'] ?? null;
        $plan->secret = Str::random(32);
        $plan->saveQuietly();

        if (! empty($planData['created_at'])) {
            SaleInstallmentPlan::where('id', $plan->id)
                ->update(['created_at' => $planData['created_at']]);
        }

        foreach ($planData['installments'] as $row) {
            if (! is_array($row) || ! isset($row['sequence'])) {
                continue;
            }

            $installment = new SaleInstallment;
            $installment->sale_installment_plan_id = $plan->id;
            $installment->sequence = (int) $row['sequence'];
            $installment->amount = $row['amount'] ?? 0;
            $installment->due_at = $row['due_at'] ?? now();
            // A payment that really happened stays `paid` so the record reads truthfully;
            // anything still outstanding is cancelled so nothing can ever charge it.
            $installment->status = ($row['status'] ?? null) === 'paid' ? 'paid' : 'cancelled';
            $installment->paid_at = $row['paid_at'] ?? null;
            $installment->transaction_reference = $row['transaction_reference'] ?? null;
            $installment->saveQuietly();
        }
    }

    private function importSaleTicket(array $data, Sale $sale, array &$idMap): ?SaleTicket
    {
        $ticketRefId = $data['_ticket_ref_id'] ?? null;
        $ticketId = $ticketRefId ? ($idMap['tickets'][$ticketRefId] ?? null) : null;

        if (! $ticketId) {
            return null;
        }

        return SaleTicket::withoutEvents(function () use ($data, $sale, $ticketId) {
            $st = new SaleTicket;
            $st->sale_id = $sale->id;
            $st->ticket_id = $ticketId;
            $st->seats = $data['seats'] ?? null;
            $st->pass_checkins = $data['pass_checkins'] ?? null;
            $st->pass_usages = $data['pass_usages'] ?? null;
            $st->pass_expires_at = $data['pass_expires_at'] ?? null;
            $st->quantity = $data['quantity'] ?? 1;

            for ($i = 1; $i <= 10; $i++) {
                $field = "custom_value{$i}";
                $st->$field = $data[$field] ?? null;
            }

            $st->save();

            return $st;
        });
    }

    private function importPart(array $data, Event $event): EventPart
    {
        $part = new EventPart;
        $part->event_id = $event->id;
        $part->name = $data['name'] ?? '';
        $part->name_en = $data['name_en'] ?? null;
        $part->description = $data['description'] ?? null;
        $part->description_en = $data['description_en'] ?? null;
        $part->description_html = MarkdownUtils::convertToHtml($data['description'] ?? null);
        $part->description_html_en = MarkdownUtils::convertToHtml($data['description_en'] ?? null);
        $part->start_time = $data['start_time'] ?? null;
        $part->end_time = $data['end_time'] ?? null;
        $part->sort_order = $data['sort_order'] ?? 0;
        $part->saveQuietly();

        return $part;
    }

    private function importPoll(array $data, Event $event): EventPoll
    {
        $poll = new EventPoll;
        $poll->event_id = $event->id;
        $poll->question = $data['question'] ?? '';
        $poll->options = $data['options'] ?? [];
        $poll->is_active = $data['is_active'] ?? true;
        $poll->sort_order = $data['sort_order'] ?? 0;
        $poll->allow_user_options = $data['allow_user_options'] ?? false;
        $poll->require_option_approval = $data['require_option_approval'] ?? false;
        $poll->pending_options = $data['pending_options'] ?? null;
        $poll->saveQuietly();

        // Import votes (anonymous, no user_id)
        foreach ($data['votes'] ?? [] as $voteData) {
            try {
                EventPollVote::withoutEvents(function () use ($poll, $voteData) {
                    EventPollVote::create([
                        'event_poll_id' => $poll->id,
                        'user_id' => null,
                        'option_index' => $voteData['option_index'],
                        'event_date' => $voteData['event_date'] ?? null,
                    ]);
                });
            } catch (\Exception $e) {
                report($e);
            }
        }

        return $poll;
    }

    private function importComment(array $data, Event $event, array &$idMap): void
    {
        $partRefId = $data['_event_part_ref_id'] ?? null;
        $partId = $partRefId ? ($idMap['parts'][$partRefId] ?? null) : null;

        EventComment::withoutEvents(function () use ($event, $partId, $data) {
            EventComment::create([
                'event_id' => $event->id,
                'event_part_id' => $partId,
                'event_date' => $data['event_date'] ?? null,
                'user_id' => null,
                'guest_name' => $data['guest_name'] ?? null,
                'comment' => $data['comment'] ?? '',
                'is_approved' => $data['is_approved'] ?? true,
            ]);
        });
    }

    private function importVideo(array $data, Event $event, array &$idMap): void
    {
        $partRefId = $data['_event_part_ref_id'] ?? null;
        $partId = $partRefId ? ($idMap['parts'][$partRefId] ?? null) : null;

        $youtubeUrl = $data['youtube_url'] ?? '';
        $youtubeUrl = UrlUtils::getCanonicalYouTubeUrl($youtubeUrl) ?? $youtubeUrl;

        EventVideo::withoutEvents(function () use ($event, $partId, $data, $youtubeUrl) {
            EventVideo::create([
                'event_id' => $event->id,
                'event_part_id' => $partId,
                'event_date' => $data['event_date'] ?? null,
                'user_id' => null,
                'guest_name' => $data['guest_name'] ?? null,
                'youtube_url' => $youtubeUrl,
                'is_approved' => $data['is_approved'] ?? true,
            ]);
        });
    }

    private function importFeedback(array $data, Event $event, array &$idMap): void
    {
        $saleRefId = $data['_sale_ref_id'] ?? null;
        $saleId = $saleRefId ? ($idMap['sales'][$saleRefId] ?? null) : null;

        if (! $saleId) {
            return;
        }

        EventFeedback::withoutEvents(function () use ($event, $saleId, $data) {
            EventFeedback::create([
                'event_id' => $event->id,
                'sale_id' => $saleId,
                'event_date' => $data['event_date'] ?? null,
                'rating' => $data['rating'] ?? null,
                'comment' => $data['comment'] ?? null,
            ]);
        });
    }

    private function importWaitlist(array $data, Event $event, Role $role): void
    {
        $validator = Validator::make($data, [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return;
        }

        TicketWaitlist::withoutEvents(function () use ($event, $data, $role) {
            TicketWaitlist::create([
                'event_id' => $event->id,
                'event_date' => $data['event_date'] ?? null,
                'name' => $data['name'] ?? '',
                'email' => $data['email'],
                'subdomain' => $role->subdomain,
                // Restored for an owner who has not paid (hosted): no longer waiting, so no
                // "tickets are available" mail goes to an address the file named.
                'status' => $this->restoreUnsolicited && in_array($data['status'] ?? 'waiting', ['waiting', 'notified'], true)
                    ? 'expired'
                    : ($data['status'] ?? 'waiting'),
                'locale' => $data['locale'] ?? null,
                'notified_at' => $data['notified_at'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
            ]);
        });
    }

    /**
     * withoutEvents() and a fresh token, matching importWaitlist().
     *
     * The two send-claim columns are carried across so a restore does not re-announce tickets that
     * went on sale months ago, or re-remind people about an event that has already happened - the
     * mailshot the pre-claim in EventInterestController exists to prevent, arriving by another
     * route.
     */
    private function importInterest(array $data, Event $event): void
    {
        $validator = Validator::make($data, [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return;
        }

        EventInterest::withoutEvents(function () use ($event, $data) {
            EventInterest::create([
                'event_id' => $event->id,
                'event_date' => $data['event_date'] ?? '',
                'email' => $data['email'],
                'name' => $data['name'] ?? null,
                'locale' => $data['locale'] ?? null,
                'source' => $data['source'] ?? 'event_page',
                // Restored for an owner who has not paid (hosted): unconfirmed, so no notice about
                // the event goes to an address the file named. Pruned with the unconfirmed sign-ups.
                'confirmed_at' => $this->restoreUnsolicited ? null : ($data['confirmed_at'] ?? null),
                'tickets_notified_at' => $data['tickets_notified_at'] ?? null,
                'reminder_sent_at' => $data['reminder_sent_at'] ?? null,
                'token' => EventInterest::newToken(),
            ]);
        });
    }

    private function importNewsletter(array $data, Role $role, int $userId, array &$idMap): Newsletter
    {
        $validator = Validator::make($data, [
            'subject' => 'required|string|max:500',
            // 'review' is a newsletter held for review when the backup was made: restored as a draft.
            'status' => 'required|in:draft,scheduled,sent,review',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid newsletter data: '.$validator->errors()->first());
        }

        // Remap ab_test_id
        $abTestRefId = $data['_ab_test_ref_id'] ?? null;
        $abTestId = $abTestRefId ? ($idMap['ab_tests'][$abTestRefId] ?? null) : null;

        // Remap segment_ids
        $segmentRefIds = $data['_segment_ref_ids'] ?? [];
        $newSegmentIds = [];
        if (is_array($segmentRefIds)) {
            foreach ($segmentRefIds as $refId) {
                if (isset($idMap['segments'][$refId])) {
                    $newSegmentIds[] = $idMap['segments'][$refId];
                }
            }
        }

        $newsletter = new Newsletter;
        $newsletter->role_id = $role->id;
        $newsletter->user_id = $userId;
        $newsletter->subject = $data['subject'];
        $newsletter->blocks = $data['blocks'] ?? null;
        $newsletter->style_settings = $data['style_settings'] ?? null;
        $newsletter->template = $data['template'] ?? 'default';
        // Remap event_ids
        $eventIds = $data['event_ids'] ?? null;
        if (is_array($eventIds)) {
            $newEventIds = [];
            foreach ($eventIds as $oldEventId) {
                if (isset($idMap['events'][$oldEventId])) {
                    $newEventIds[] = $idMap['events'][$oldEventId];
                }
            }
            $eventIds = ! empty($newEventIds) ? $newEventIds : null;
        }
        $newsletter->event_ids = $eventIds;
        $newsletter->segment_ids = ! empty($newSegmentIds) ? $newSegmentIds : null;
        $newsletter->status = $data['status'] === 'sent' ? 'sent' : 'draft';
        $newsletter->scheduled_at = null;
        $newsletter->sent_at = $data['sent_at'] ?? null;
        $newsletter->ab_test_id = $abTestId;
        $newsletter->ab_variant = $data['ab_variant'] ?? null;
        $newsletter->send_token = Str::random(32);
        $newsletter->sent_count = $data['sent_count'] ?? 0;
        $newsletter->open_count = $data['open_count'] ?? 0;
        $newsletter->click_count = $data['click_count'] ?? 0;
        // Always the schedule's own: a backup is a file its owner can edit, and an 'admin'
        // newsletter is the platform's, which NewsletterService::send() mails to every user.
        $newsletter->type = 'schedule';
        $newsletter->saveQuietly();

        return $newsletter;
    }

    private function importRecipient(array $data, Newsletter $newsletter): void
    {
        NewsletterRecipient::withoutEvents(function () use ($data, $newsletter) {
            NewsletterRecipient::create([
                'newsletter_id' => $newsletter->id,
                'user_id' => null,
                'email' => $data['email'] ?? '',
                'name' => $data['name'] ?? null,
                'token' => Str::random(32),
                'status' => $data['status'] ?? 'sent',
                'sent_at' => $data['sent_at'] ?? null,
                'error_message' => $data['error_message'] ?? null,
                'opened_at' => $data['opened_at'] ?? null,
                'open_count' => $data['open_count'] ?? 0,
                'clicked_at' => $data['clicked_at'] ?? null,
                'click_count' => $data['click_count'] ?? 0,
            ]);
        });
    }

    private function importAbTest(array $data, Role $role): NewsletterAbTest
    {
        $abTest = new NewsletterAbTest;
        $abTest->role_id = $role->id;
        $abTest->name = $data['name'] ?? '';
        $abTest->test_field = $data['test_field'] ?? null;
        $abTest->sample_percentage = $data['sample_percentage'] ?? null;
        $abTest->winner_criteria = $data['winner_criteria'] ?? null;
        $abTest->winner_wait_hours = $data['winner_wait_hours'] ?? null;
        $abTest->winner_selected_at = $data['winner_selected_at'] ?? null;
        $abTest->winner_variant = $data['winner_variant'] ?? null;
        $abTest->status = $data['status'] ?? 'completed';
        $abTest->saveQuietly();

        return $abTest;
    }

    private function importSegment(array $data, Role $role, array $idMap): NewsletterSegment
    {
        $segment = new NewsletterSegment;
        $segment->role_id = $role->id;
        $segment->name = $data['name'] ?? '';
        // Only a schedule's own kinds: 'all_users', 'plan_tier', 'signup_date' and 'admins' are the
        // platform's, and resolve to every account on the install whoever owns the row.
        $segment->type = in_array($data['type'] ?? null, NewsletterSegment::SCHEDULE_TYPES, true) ? $data['type'] : 'manual';

        $criteria = $data['filter_criteria'] ?? null;
        if (is_array($criteria)) {
            if (! empty($criteria['event_id'])) {
                if (isset($idMap['events'][$criteria['event_id']])) {
                    $criteria['event_id'] = $idMap['events'][$criteria['event_id']];
                } else {
                    $criteria['event_id'] = null;
                }
            }
            if (! empty($criteria['group_id'])) {
                if (isset($idMap['groups'][$criteria['group_id']])) {
                    $criteria['group_id'] = $idMap['groups'][$criteria['group_id']];
                } else {
                    $criteria['group_id'] = null;
                }
            }
        }
        $segment->filter_criteria = $criteria;
        $segment->saveQuietly();

        return $segment;
    }

    private function importSegmentUser(array $data, NewsletterSegment $segment): void
    {
        NewsletterSegmentUser::withoutEvents(function () use ($data, $segment) {
            NewsletterSegmentUser::create([
                'newsletter_segment_id' => $segment->id,
                'user_id' => null,
                'email' => $data['email'] ?? '',
                'name' => $data['name'] ?? null,
            ]);
        });
    }

    private function importRoleImages(array $roleData, Role $role, \ZipArchive $zip): void
    {
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $field) {
            $imageKey = $roleData['_'.$field] ?? null;
            if (! $imageKey) {
                continue;
            }

            $imageData = $zip->getFromName($imageKey);
            if ($imageData === false || ! $this->isValidImageData($imageData)) {
                continue;
            }

            $extension = $this->safeImageExtension($imageKey);
            $filename = strtolower(Str::random(32).'.'.$extension);

            if (config('filesystems.default') == 'local') {
                Storage::put('public/'.$filename, $imageData);
            } else {
                Storage::put($filename, $imageData);
            }

            $role->$field = $filename;
        }

        // Sponsor logos, keyed by their position in the list as collectRoleImages() wrote them, and
        // stored under 'logo' in the JSON string, as importEventImages() does for an event's.
        $sponsorLogos = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
        $updated = false;
        foreach ($sponsorLogos as $i => &$logo) {
            $imageKey = $roleData['_sponsor_logo_'.$i] ?? null;
            if (! $imageKey || ! is_array($logo)) {
                continue;
            }

            $imageData = $zip->getFromName($imageKey);
            if ($imageData === false || ! $this->isValidImageData($imageData)) {
                continue;
            }

            $extension = $this->safeImageExtension($imageKey);
            $filename = strtolower(Str::random(32).'.'.$extension);

            if (config('filesystems.default') == 'local') {
                Storage::put('public/'.$filename, $imageData);
            } else {
                Storage::put($filename, $imageData);
            }

            $logo['logo'] = $filename;
            $updated = true;
        }
        unset($logo);
        if ($updated) {
            $role->sponsor_logos = json_encode($sponsorLogos);
        }

        $role->saveQuietly();

        $this->importGallery($roleData['_gallery'] ?? [], $role, null, $zip);
    }

    /**
     * Restore an organizer gallery under new filenames, in the archive's order. Written without
     * events, like the fan photos: `images:backfill-variants --gallery` builds the derivatives.
     * An event's photos belong to the schedule the event was restored under.
     */
    private function importGallery(mixed $gallery, Role $owner, ?Event $event, \ZipArchive $zip): void
    {
        if (! is_array($gallery)) {
            return;
        }

        $position = 0;

        foreach (array_slice($gallery, 0, GalleryUtils::maxImages()) as $item) {
            $imageKey = is_array($item) ? ($item['_image'] ?? null) : null;
            if (! is_string($imageKey) || $imageKey === '') {
                continue;
            }

            $imageData = $zip->getFromName($imageKey);
            if ($imageData === false || ! $this->isValidImageData($imageData)) {
                continue;
            }

            $extension = $this->safeImageExtension($imageKey);
            $filename = strtolower('gallery_'.Str::random(32).'.'.$extension);

            Storage::put(config('filesystems.default') == 'local' ? 'public/'.$filename : $filename, $imageData);

            $text = fn ($value, $max) => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
            $color = is_string($item['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $item['color']) ? strtolower($item['color']) : null;

            GalleryImage::withoutEvents(function () use ($owner, $event, $filename, $item, $text, $color, &$position) {
                GalleryImage::create([
                    'role_id' => $owner->id,
                    'event_id' => $event?->id,
                    'filename' => $filename,
                    'caption' => $text($item['caption'] ?? null, 255),
                    'credit' => $text($item['credit'] ?? null, 100),
                    'width' => is_numeric($item['width'] ?? null) ? (int) $item['width'] : null,
                    'height' => is_numeric($item['height'] ?? null) ? (int) $item['height'] : null,
                    'color' => $color,
                    'sort_order' => $position++,
                ]);
            });
        }
    }

    private function importEventImages(array $eventData, Event $event, \ZipArchive $zip, array &$idMap): void
    {
        // Flyer image
        $flyerKey = $eventData['_flyer_image'] ?? null;
        if ($flyerKey) {
            $imageData = $zip->getFromName($flyerKey);
            if ($imageData !== false && $this->isValidImageData($imageData)) {
                $extension = $this->safeImageExtension($flyerKey);
                $filename = strtolower(Str::random(32).'.'.$extension);

                if (config('filesystems.default') == 'local') {
                    Storage::put('public/'.$filename, $imageData);
                } else {
                    Storage::put($filename, $imageData);
                }

                $event->flyer_image_url = $filename;
                $event->saveQuietly();
            }
        }

        // Event sponsor logos
        if ($event->sponsor_logos) {
            $eventSponsorLogos = json_decode($event->sponsor_logos, true) ?: [];
            $updated = false;
            foreach ($eventSponsorLogos as $i => &$logo) {
                $imageKey = $eventData['_event_sponsor_logo_'.$i] ?? null;
                if (! $imageKey) {
                    continue;
                }

                $imageData = $zip->getFromName($imageKey);
                if ($imageData === false || ! $this->isValidImageData($imageData)) {
                    continue;
                }

                $extension = $this->safeImageExtension($imageKey);
                $filename = strtolower(Str::random(32).'.'.$extension);

                if (config('filesystems.default') == 'local') {
                    Storage::put('public/'.$filename, $imageData);
                } else {
                    Storage::put($filename, $imageData);
                }

                $logo['logo'] = $filename;
                $updated = true;
            }
            unset($logo);
            if ($updated) {
                $event->sponsor_logos = json_encode($eventSponsorLogos);
                $event->saveQuietly();
            }
        }

        // Event photos
        foreach ($eventData['photos'] ?? [] as $photoData) {
            $photoKey = $photoData['_photo_image'] ?? null;
            if (! $photoKey) {
                continue;
            }

            $imageData = $zip->getFromName($photoKey);
            if ($imageData === false || ! $this->isValidImageData($imageData)) {
                continue;
            }

            $extension = $this->safeImageExtension($photoKey);
            $filename = strtolower(Str::random(32).'.'.$extension);

            if (config('filesystems.default') == 'local') {
                Storage::put('public/'.$filename, $imageData);
            } else {
                Storage::put($filename, $imageData);
            }

            $partRefId = $photoData['_event_part_ref_id'] ?? null;
            $partId = $partRefId ? ($idMap['parts'][$partRefId] ?? null) : null;

            EventPhoto::withoutEvents(function () use ($event, $partId, $photoData, $filename) {
                EventPhoto::create([
                    'event_id' => $event->id,
                    'event_part_id' => $partId,
                    'event_date' => $photoData['event_date'] ?? null,
                    'user_id' => null,
                    'guest_name' => $photoData['guest_name'] ?? null,
                    'photo_url' => $filename,
                    'is_approved' => $photoData['is_approved'] ?? true,
                ]);
            });
        }

        $owner = $event->creator_role_id ? Role::find($event->creator_role_id) : null;
        if ($owner) {
            $this->importGallery($eventData['_gallery'] ?? [], $owner, $event, $zip);
        }
    }

    /**
     * Whether a restored image value may stay as it came: an external http(s) URL, which names no
     * file on this install. Anything else is a filename from the source install - or one typed
     * into the archive - and a restored row holding it shares that file with whichever row here
     * already does, so the restored row's next replace or delete would delete it.
     *
     * A ".." segment is refused even in a URL: the delete paths hand the column to
     * Storage::delete(), which resolves it, so "https://x/../../profile_abc.png" names profile_abc.png.
     */
    private function isExternalImageUrl(mixed $value): bool
    {
        return is_string($value)
            && preg_match('#^https?://#i', $value) === 1
            && preg_match('#(?:^|[/\\\\])\.\.(?:[/\\\\]|$)#', $value) === 0;
    }

    /**
     * A restored sponsor list, JSON-encoded, with every logo that is not an external URL cleared,
     * by isExternalImageUrl()'s rule. Entries keep their places: importRoleImages() and
     * importEventImages() match the archive's logo files to them by position. Null for no list.
     */
    private function withoutLocalLogos(mixed $value): ?string
    {
        $sponsors = is_string($value) ? json_decode($value, true) : $value;

        if (! is_array($sponsors) || $sponsors === []) {
            return null;
        }

        foreach ($sponsors as &$sponsor) {
            if (is_array($sponsor) && array_key_exists('logo', $sponsor) && ! $this->isExternalImageUrl($sponsor['logo'])) {
                $sponsor['logo'] = null;
            }
        }
        unset($sponsor);

        return json_encode($sponsors);
    }

    private function isValidImageData(string $data): bool
    {
        if (strlen($data) > 20 * 1024 * 1024) {
            return false;
        }

        $info = @getimagesizefromstring($data);
        if ($info === false) {
            return false;
        }

        if ($info[0] > 10000 || $info[1] > 10000) {
            return false;
        }

        return true;
    }

    private function safeImageExtension(string $path): string
    {
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg');

        return in_array($extension, $allowed) ? $extension : 'jpg';
    }
}
