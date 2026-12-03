<?php

namespace App\Queries\Schedules;

use Illuminate\Support\Facades\Schema;

/**
 * A schedule's columns without its long texts, for a page that loads schedules beside many events
 * and reads only their names, addresses, links and pictures (the iCal and RSS feeds).
 *
 * An event's schedules are eager loaded once per event, not once per schedule: a curator's own
 * row comes back beside every event it lists, descriptions, settings and all. A feed of 600
 * events by a curator with a long description held some 200 MB that way, and production stops a
 * request at 128 (Sentry, /feed/ical, 2026-11-14 and 2026-12-02).
 *
 * The columns left out are listed rather than the ones kept, so a column a name, an address or a
 * guest URL comes to need later is loaded without anybody remembering this list. Never save a
 * schedule read this way.
 */
final class ScheduleListColumns
{
    /** Long texts and settings no list of events reads. */
    public const LEFT_OUT = [
        'description', 'description_html', 'description_en', 'description_html_en',
        'short_description', 'short_description_en',
        'banner_message', 'banner_message_en', 'banner_message_html', 'banner_message_html_en',
        'social_links', 'payment_links', 'youtube_links', 'approved_subdomains', 'default_curator_ids',
        'default_tickets', 'caldav_settings', 'calendar_description_template', 'import_config',
        'email_settings', 'email_settings_failed_message', 'custom_domain_error',
        'request_terms', 'request_terms_en', 'custom_css', 'event_custom_fields', 'custom_fields',
        'graphic_settings', 'sponsor_logos', 'custom_labels', 'event_categories',
        'microsoft_sync_token', 'google_sync_token', 'gift_card_amounts', 'logo_wall_order',
        'subdomain_before_delete', 'booking_form_config', 'header_image_variants',
        'background_image_variants', 'notification_email_settings',
    ];

    /** Every other column of `roles`, qualified, for a select beside a join (event_role has an id too). */
    public static function select(): array
    {
        return array_values(array_map(
            fn (string $column) => 'roles.'.$column,
            array_diff(Schema::getColumnListing('roles'), self::LEFT_OUT),
        ));
    }
}
