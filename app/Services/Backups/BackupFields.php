<?php

namespace App\Services\Backups;

/**
 * What a backup carries of a schedule and of an event, read by both halves of the round trip:
 * BackupExporter writes these columns and BackupImporter reads them back.
 */
final class BackupFields
{
    public const ROLE_EXPORT_FIELDS = [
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

    public const EVENT_EXPORT_EXCLUDE = [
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
}
