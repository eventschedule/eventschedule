<?php

namespace App\View\Schedules;

use App\Models\EventFeed;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleCalendars;
use App\Services\Schedules\ScheduleMailServer;
use App\Utils\MoneyUtils;

/**
 * What the one-line summaries of the schedule form are made of: the line under each tab's name and beside
 * each row (role/edit.blade.php), which resources/js/pages/role-edit/summaries.js works out in the browser
 * from the fields as they stand. Here are the words, and the few facts no field of the form holds: the plan,
 * what the gallery stores before its editor has started, which calendars are connected and which way they
 * sync, whether mail is failing, and how many sponsors are stored on a plan that draws no list of them.
 */
final class SummariesEditor
{
    public function __construct(private Role $role, private ?User $viewer, private GalleryEditor $gallery) {}

    /** @return array<string, mixed> */
    public function setup(): array
    {
        return [
            'words' => $this->stateWords() + $this->tabWords() + $this->rowWords() + $this->facts(),
            'defaultCategoriesSummary' => __('messages.default_categories_summary', ['count' => '__N__']),
            'storedSponsorCount' => (new SponsorsEditor($this->role))->storedCount(),
        ];
    }

    /**
     * What a line says of a state. A row of one switch is On or Off, a row of several names them or says
     * "All on" / "All off"; an empty tab prompts where adding is the next step and is quiet elsewhere.
     *
     * @return array<string, mixed>
     */
    private function stateWords(): array
    {
        return [
            'none' => __('messages.none'),
            'on' => __('messages.summary_on'),
            'off' => __('messages.summary_off'),
            'all_on' => __('messages.summary_all_on'),
            'all_off' => __('messages.summary_all_off'),
            'defaults' => __('messages.summary_defaults'),
            'not_set_up' => __('messages.summary_not_set_up'),
            'not_connected' => __('messages.settings_not_connected'),
            'none_connected' => __('messages.settings_none_connected'),
            'nothing_added' => __('messages.summary_nothing_added'),
            'prompt_address' => __('messages.summary_prompt_address'),
            'prompt_sources' => __('messages.summary_prompt_sources'),
            'gallery_prompt' => __('messages.gallery_add_first'),
        ];
    }

    /**
     * What a tab names: its rows, by what is in them.
     *
     * @return array<string, mixed>
     */
    private function tabWords(): array
    {
        return [
            'announcement' => __('messages.summary_announcement'),
            'background' => __('messages.background'),
            'new_events' => __('messages.settings_group_new_events'),
            // Not the address: it is under the page's title, and the line holds some 25 characters.
            'settings_holds' => implode(', ', [__('messages.settings_group_new_events'), __('messages.notifications')]),
            'subschedules' => __('messages.subschedules'),
            'custom_fields' => __('messages.custom_fields'),
            'categories' => __('messages.categories'),
            'custom_labels' => __('messages.custom_labels'),
            'social_links' => __('messages.social_links'),
            'videos' => __('messages.videos'),
            'gallery' => __('messages.gallery'),
            'sponsors' => __('messages.sponsors'),
            'venue_map' => __('messages.venue_map'),
            'accommodation' => __('messages.accommodation'),
            'gift_cards' => __('messages.tickets_row_gift_cards'),
            'requests' => __('messages.requests'),
            'mailing_list' => __('messages.engagement_row_mailing_list'),
            'fan_content' => __('messages.fan_content'),
            'feedback' => __('messages.feedback'),
            'carpool' => __('messages.carpool'),
            'email' => __('messages.email'),
            'auto_import' => __('messages.auto_import_settings'),
            'feeds' => __('messages.feeds'),
        ];
    }

    /**
     * What a row says of its own fields.
     *
     * @return array<string, mixed>
     */
    private function rowWords(): array
    {
        return [
            'week_starts' => __('messages.summary_week_starts', ['day' => ':day']),
            'hours_12' => __('messages.settings_12_hour'),
            'hours_24' => __('messages.settings_24_hour'),
            'aurora_still' => __('messages.aurora_still'),
            'past_events_hidden' => __('messages.summary_past_events_hidden'),
            'next_event_hidden' => __('messages.summary_next_event_hidden'),
            'sponsors_hidden' => __('messages.sponsors_hidden'),
            'venue_map_starts_open' => __('messages.venue_map_starts_open'),
            'gallery_hidden' => __('messages.gallery_hidden_title'),
            'gallery_one' => trans_choice('messages.gallery_photo_count', 1, ['count' => 1]),
            'gallery_many' => trans_choice('messages.gallery_photo_count', 2, ['count' => ':count']),
            'performers_off' => __('messages.summary_performers_off'),
            'accessibility_widget' => __('messages.summary_accessibility_widget'),
            'promotions_hidden' => __('messages.summary_promotions_hidden'),
            'on_network' => __('messages.summary_on_network'),
            'approval_required' => __('messages.summary_approval_required'),
            'signup_panel' => __('messages.summary_signup_panel'),
            'notify_card' => __('messages.summary_notify_card'),
            'comments' => __('messages.fan_comments_enabled'),
            'photos' => __('messages.fan_photos_enabled'),
            'videos_label' => __('messages.fan_videos_enabled'),
            'reminders' => __('messages.ticket_reminders'),
            'preset_default' => __('messages.ticket_preset_default'),
            'preset_team' => __('messages.ticket_presets_team_summary'),
            'default_sender' => __('messages.summary_default_sender'),
            'custom_text' => __('messages.summary_custom_text'),
            'default_text' => __('messages.summary_default_text'),
            'sync_to' => __('messages.sync_summary_to', ['calendar' => ':calendar']),
            'sync_from' => __('messages.sync_summary_from', ['calendar' => ':calendar']),
            'sync_both' => __('messages.sync_summary_both'),
            'sync_off' => __('messages.sync_summary_off'),
        ];
    }

    /**
     * What the lines need to know of the schedule and is not a field of the form.
     *
     * @return array<string, mixed>
     */
    private function facts(): array
    {
        return [
            'banner_is_pro' => $this->role->isPro(),
            'gallery_mode' => $this->gallery->mode(),
            'gallery_count' => count($this->gallery->state()['images']),
            'money' => MoneyUtils::displayRules(),
            'email_failing' => (new ScheduleMailServer($this->role))->isEmailSettingsFailureActive() ? __('messages.email_settings_failed_warning_title') : '',
            'google_direction' => $this->savedDirection('google_token', $this->role->sync_direction),
            'microsoft_direction' => $this->savedDirection('microsoft_token', $this->role->microsoft_sync_direction),
            // "Connected" is said of a schedule that syncs, not of an account that could.
            'google_connected' => (bool) $this->role->sync_direction,
            'microsoft_connected' => (bool) $this->role->microsoft_sync_direction,
            'caldav_connected' => (new ScheduleCalendars($this->role))->hasCalDAVSettings(),
            'has_feeds' => $this->role->exists && $this->role->subdomain && EventFeed::namesFor($this->role) !== [],
        ];
    }

    /**
     * The saved direction of a calendar, for a member who has no radios to read. Empty for an owner whose
     * account is not connected: the row offers to connect it, and says so.
     */
    private function savedDirection(string $token, ?string $direction): string
    {
        return $this->viewer?->id === $this->role->user_id && ! $this->viewer?->{$token} ? '' : (string) $direction;
    }
}
