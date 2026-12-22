<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * A save of a schedule's settings, as values (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). The
 * web form builds it in one place, RoleUpdateRequest::toInput(), which first runs ScheduleSaveGuard
 * over the posted fields, so every typed field is read from what the guard left.
 *
 * Each field the save acts on is a typed field below, computed by toInput() with the read the
 * save used to make: a switch or a marked list is null when the form did not send it (leave it
 * alone), and a list that can be emptied is `?array`, with [] for emptied. Where the save never
 * cast a posted list, the marker and the value are two fields, so a malformed post is read as
 * before. $form keeps what fill() takes, the uploaded files, and what a few helpers still read.
 */
final readonly class UpdateScheduleInput
{
    public function __construct(
        public Role $role,
        public User $user,
        public bool $isOwner,
        public ScheduleForm $form,
        /** The save is the demo account's (is_demo_mode()): what it may not change is held. */
        public bool $demoMode = false,
        /** The form drew Style > Background (aurora_submitted): Aurora's fields are the form's to save. */
        public bool $auroraSubmitted = false,
        /** The guest page shows the next event (show_next_event); null when the switch was not on the form. */
        public ?bool $showNextEvent = null,
        /** New events may be given performers (add_performers, Settings > New events); null when the switch was not on the form. */
        public ?bool $addPerformers = null,
        /** Ticket holders are reminded (ticket_reminders_enabled); null when not on the form. */
        public ?bool $ticketRemindersEnabled = null,
        /** How the reminders switch was drawn (ticket_reminders_shown), to tell a switch left alone from a choice; null when not sent. */
        public ?bool $ticketRemindersShown = null,
        /** Hours before the event the reminder goes (ticket_reminders_hours); null when empty or not sent. */
        public ?int $ticketReminderHours = null,
        /** The main address of a direct custom domain (custom_domain_main_address), as posted; null unless the form drew the choice (custom_domain_main_address_submitted). */
        public mixed $customDomainMainAddress = null,
        /** The page style (page_mode), as posted; null when not sent. */
        public mixed $pageMode = null,
        /** The list's picture size (list_image_size) and the page's design (page_design), as posted; null when not sent. */
        public mixed $listImageSize = null,
        public mixed $pageDesign = null,
        /** The venue map is on (show_venues_map); null when the switch was not on the form. */
        public ?bool $showVenuesMap = null,
        /** The map opens on arrival (venues_map_open); null when its switch was not drawn. */
        public ?bool $venuesMapOpen = null,
        /** The custom fields (event_custom_fields); null unless the form drew them (event_custom_fields_submitted). */
        public ?array $customFields = null,
        /** The form drew the custom labels (custom_labels_submitted). */
        public bool $customLabelsSubmitted = false,
        /** The custom labels as posted (custom_labels), [] when absent. */
        public mixed $customLabels = [],
        /** The event categories (event_categories, [] when not a list); null unless the form drew them (event_categories_submitted). */
        public ?array $eventCategories = null,
        /** The form drew the schedules pre-approved to list this one (approved_subdomains_submitted). */
        public bool $approvedSubdomainsSubmitted = false,
        /** Those schedules as posted (approved_subdomains), [] when absent. */
        public mixed $approvedSubdomains = [],
        /** The import addresses or cities were posted, or the form drew both lists (import_lists_submitted). */
        public bool $importListsSent = false,
        /** The addresses events are imported from (import_urls), [] when absent. */
        public mixed $importUrls = [],
        /** The cities events are imported for (import_cities), [] when absent. */
        public mixed $importCities = [],
        /** The default curator picker was posted (default_curator_ids). */
        public bool $defaultCuratorIdsSent = false,
        /** The curators ticked (default_curator_ids), [] when absent. */
        public mixed $defaultCuratorIds = [],
        /** The translation glossary (glossary); null unless the form drew it (glossary_submitted). */
        public ?array $glossary = null,
        /** The glossary rows the page showed (glossary_seen), the only ones it may remove; null when the page sent no such list (glossary_seen_submitted). */
        public ?array $glossarySeen = null,
        /** The ticket presets (ticket_presets); null unless the form drew them (ticket_presets_submitted). */
        public ?array $ticketPresets = null,
        /** The presets the page showed (ticket_presets_seen), the only ones it may remove. */
        public array $ticketPresetsSeen = [],
        /** The default preset the page showed (ticket_presets_default_seen). */
        public mixed $ticketPresetsDefaultSeen = null,
        /** Team members pick from the presets (ticket_presets_team). */
        public bool $ticketPresetsTeam = false,
        /** The form drew the sub-schedules (groups_submitted): one it no longer lists is removed. */
        public bool $groupsSubmitted = false,
        /** The sub-schedules as posted (groups), [] when absent. */
        public mixed $groups = [],
        /** The form drew the Google controls (google_integration_submitted), which it does for the connected owner only. */
        public bool $googleIntegrationSubmitted = false,
        /** The Google sync direction chosen (sync_direction), as posted. */
        public mixed $syncDirection = null,
        /** The Google calendar chosen (google_calendar_id); null when the select was empty or not sent, which is never a choice. */
        public mixed $googleCalendarId = null,
        /** Google's events publish on arrival (google_publish_on_arrival); null when the switch was not drawn. */
        public ?bool $googlePublishOnArrival = null,
        /** The calendar the publish switch was drawn for (google_publish_rendered). */
        public mixed $googlePublishRendered = null,
        /** The form drew the Outlook tab (microsoft_integration_submitted). */
        public bool $microsoftIntegrationSubmitted = false,
        /** The Outlook sync direction chosen (microsoft_sync_direction), as posted. */
        public mixed $microsoftSyncDirection = null,
        /** The Outlook calendar chosen (microsoft_calendar_id); null when the select was empty or not sent. */
        public mixed $microsoftCalendarId = null,
        /** Outlook events get a Teams meeting (microsoft_create_teams_meetings). */
        public bool $microsoftCreateTeamsMeetings = false,
        /** Outlook's events publish on arrival (microsoft_publish_on_arrival); null when the switch was not drawn. */
        public ?bool $microsoftPublishOnArrival = null,
        /** The calendar the Outlook publish switch was drawn for (microsoft_publish_rendered). */
        public mixed $microsoftPublishRendered = null,
        /** The CalDAV sync direction was posted (caldav_sync_direction). */
        public bool $caldavSyncDirectionSent = false,
        /** The CalDAV sync direction as posted (caldav_sync_direction). */
        public mixed $caldavSyncDirection = null,
        /** The form drew the CalDAV row (caldav_integration_submitted). */
        public bool $caldavIntegrationSubmitted = false,
        /** CalDAV's events publish on arrival (caldav_publish_on_arrival); null when the switch was not drawn. */
        public ?bool $caldavPublishOnArrival = null,
        /** The calendar the CalDAV publish switch was drawn for (caldav_publish_rendered). */
        public mixed $caldavPublishRendered = null,
        /** A second language is offered (translation_enabled); null when the toggle was not on the form. */
        public ?bool $translationEnabled = null,
        /** The videos list was posted (youtube_links). */
        public bool $youtubeLinksSent = false,
        /** The videos list, as posted JSON (youtube_links). */
        public mixed $youtubeLinks = null,
        /** The social links were posted (social_links). */
        public bool $socialLinksSent = false,
        /** The social links, as posted JSON (social_links). */
        public mixed $socialLinks = null,
        /** The payment links were posted (payment_links). */
        public bool $paymentLinksSent = false,
        /** The payment links, as posted JSON (payment_links). */
        public mixed $paymentLinks = null,
        /** The logo wall's order, as posted JSON (logo_wall_order); null when empty, which is a wall nobody dragged. */
        public mixed $logoWallOrder = null,
        /** From the schedule form, which shows the custom domain: only then is a direct-mode domain provisioned or a failed one retried (an API update rewrote the DO app spec, a redeploy). */
        public bool $customDomainShown = false,
        /** The schedule's address as posted (new_subdomain), which every page of the form posts. */
        /** The address to rename to; null (the API sends none) is no rename. */
        public mixed $newSubdomain = null,
        /** The background gradient chosen (background_colors), as posted. */
        public mixed $backgroundColors = null,
        /** The background select or its first colour was posted (background_colors, custom_color1). */
        public bool $customBackgroundSent = false,
        /** The custom gradient first colour (custom_color1). */
        public mixed $customColor1 = null,
        /** The custom gradient second colour (custom_color2). */
        public mixed $customColor2 = null,
        /** The mail settings as posted, as a list (email_settings), for the check that a moved server keeps no stored password. */
        public array $emailSettingsSent = [],
        /** The mail settings to store (email_settings); null when not filled in. */
        public mixed $emailSettings = null,
        /** The shared notification address was posted (notification_email). */
        public bool $notificationEmailSent = false,
        /** The shared notification address as posted (notification_email). */
        public mixed $notificationEmail = null,
        /** What the shared address is told about, by type, for the toggles the form posted (notification_email_*). */
        public array $notificationEmailToggles = [],
        /** The member's own notifications, by key, for the toggles the form posted (notification_*). */
        public array $notificationToggles = [],
        /** The schedule's gallery was posted (gallery_images). */
        public bool $galleryImagesSent = false,
        /** The gallery as posted JSON (gallery_images). */
        public mixed $galleryImages = null,
        /** The token of this page's uploaded drafts (gallery_draft_token). */
        public mixed $galleryDraftToken = null,
        /** The gallery photos the page knew of (gallery_known_ids). */
        public mixed $galleryKnownIds = null,
    ) {}
}
