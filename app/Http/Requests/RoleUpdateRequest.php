<?php

namespace App\Http\Requests;

use App\Actions\Schedules\ScheduleForm;
use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\CustomDomainSetting;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Models\TicketReminderSetting;
use App\Rules\NoFakeEmail;
use App\Rules\SquareImage;
use App\Rules\UsableTimezone;
use App\Services\CustomFields\CustomFieldUtils;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\PageDesign;
use App\Services\Links\ShortLinks;
use App\Services\Links\SocialPlatforms;
use App\Services\Links\WebAddresses;
use App\Services\Schedules\ScheduleCategories;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\Schedules\ScheduleUrls;
use App\Services\Ticketing\TicketPresets;
use App\Services\Translation\TranslationGlossary;
use App\Utils\MoneyUtils;
use App\Utils\TimezoneUtils;
use App\Utils\UrlUtils;
use App\View\Schedules\CustomLabelsEditor;
use App\View\Schedules\ScheduleLook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->input('custom_domain')) {
            $this->merge(['custom_domain_mode' => null]);
        }

        // Unwrap a pasted link shim before max:255 measures it, so copying a link out of Facebook
        // (390 characters for a 23-character site) stores the site rather than 500ing on the
        // varchar(255). has(), never unconditional: update() fills from $request->all(), so
        // merging a value for an absent key would null a stored website on any save that omits it.
        if ($this->has('website')) {
            $this->merge(['website' => WebAddresses::normalizeWebsiteUrl($this->input('website'))]);
        }

        // A schedule created before aliases were canonicalized may still hold Asia/Calcutta, and
        // the edit form round-trips it. Store the listed name; junk is left for the rule to refuse.
        if (is_string($this->input('timezone')) && ($timezone = TimezoneUtils::canonicalize($this->input('timezone')))) {
            $this->merge(['timezone' => $timezone]);
        }

        // '' and null must not both be storable: Stay22Service::resolveAid() reads null as
        // "fall back to the instance operator's ID", and an empty string would compare
        // differently everywhere that distinction is made.
        if ($this->has('stay22_aid')) {
            $aid = trim((string) $this->input('stay22_aid'));
            $this->merge(['stay22_aid' => $aid === '' ? null : $aid]);
        }

        // Normalize custom short-link slugs BEFORE validation, so the rules below and the value
        // the controller finally stores are the same string. A malformed payload is left alone
        // for the 'json' rule to report rather than being silently rewritten.
        if ($this->has('social_links')) {
            $links = json_decode((string) $this->input('social_links'), true);

            if (is_array($links)) {
                foreach ($links as &$link) {
                    if (! is_array($link) || ! array_key_exists('slug', $link)) {
                        continue;
                    }

                    $slug = ShortLinks::normalizeLinkSlug(
                        is_string($link['slug']) ? $link['slug'] : null
                    );

                    // Keep the raw value alongside it: a slug that normalizes away to nothing
                    // (Hebrew that romanizes to "", punctuation only) has to be reportable as an
                    // error rather than vanishing as though the owner had cleared the box.
                    $link['slug_input'] = is_string($link['slug']) ? $link['slug'] : '';
                    $link['slug'] = $slug;
                }
                unset($link);

                $this->merge(['social_links' => json_encode($links)]);
            }
        }
    }

    private ?Role $roleForValidation = null;

    /**
     * The save as values (docs/REFACTOR_PLAN.md 6.2, "An Action's input"): built here and nowhere
     * else. ScheduleSaveGuard runs first, over a copy of the post (the request itself is left as it
     * came), and puts back what this member may not change; every typed field below is read from
     * what it left, and the form the input carries is that copy.
     */
    public function toInput(Role $role, bool $isOwner): UpdateScheduleInput
    {
        $form = new ScheduleForm($this->input(), $this->allFiles());
        $demoMode = is_demo_mode();
        ScheduleSaveGuard::apply($form, $role, $isOwner, $demoMode);

        return new UpdateScheduleInput(
            role: $role,
            user: $this->user(),
            isOwner: $isOwner,
            form: $form,
            demoMode: $demoMode,
            customDomainShown: true,
            auroraSubmitted: $form->boolean('aurora_submitted'),
            showNextEvent: $form->has('show_next_event') ? $form->boolean('show_next_event') : null,
            addPerformers: $form->has('add_performers') ? $form->boolean('add_performers') : null,
            ticketRemindersEnabled: $form->has('ticket_reminders_enabled') ? $form->boolean('ticket_reminders_enabled') : null,
            ticketRemindersShown: $form->has('ticket_reminders_shown') ? $form->boolean('ticket_reminders_shown') : null,
            ticketReminderHours: $form->filled('ticket_reminders_hours') ? (int) $form->input('ticket_reminders_hours') : null,
            customDomainMainAddress: $form->boolean('custom_domain_main_address_submitted') ? $form->input('custom_domain_main_address') : null,
            pageMode: $form->input('page_mode'),
            listImageSize: $form->input('list_image_size'),
            pageDesign: $form->input('page_design'),
            showVenuesMap: $form->has('show_venues_map') ? $form->boolean('show_venues_map') : null,
            venuesMapOpen: $form->has('venues_map_open') ? $form->boolean('venues_map_open') : null,
            customFields: $form->has('event_custom_fields_submitted') ? (array) $form->input('event_custom_fields', []) : null,
            customLabelsSubmitted: $form->has('custom_labels_submitted'),
            customLabels: $form->input('custom_labels', []),
            eventCategories: $form->boolean('event_categories_submitted') ? (is_array($categories = $form->input('event_categories', [])) ? $categories : []) : null,
            approvedSubdomainsSubmitted: $form->boolean('approved_subdomains_submitted'),
            approvedSubdomains: $form->input('approved_subdomains', []),
            importListsSent: $form->has('import_urls') || $form->has('import_cities') || $form->boolean('import_lists_submitted'),
            importUrls: $form->input('import_urls', []),
            importCities: $form->input('import_cities', []),
            defaultCuratorIdsSent: $form->has('default_curator_ids'),
            defaultCuratorIds: $form->input('default_curator_ids', []),
            glossary: $form->boolean('glossary_submitted') ? (array) $form->input('glossary', []) : null,
            glossarySeen: $form->boolean('glossary_seen_submitted') ? (array) $form->input('glossary_seen', []) : null,
            ticketPresets: $form->has('ticket_presets_submitted') ? (array) $form->input('ticket_presets', []) : null,
            ticketPresetsSeen: (array) $form->input('ticket_presets_seen', []),
            ticketPresetsDefaultSeen: $form->input('ticket_presets_default_seen'),
            ticketPresetsTeam: $form->boolean('ticket_presets_team'),
            groupsSubmitted: $form->boolean('groups_submitted'),
            groups: $form->input('groups', []),
            googleIntegrationSubmitted: $form->has('google_integration_submitted'),
            syncDirection: $form->input('sync_direction'),
            googleCalendarId: $form->filled('google_calendar_id') ? $form->input('google_calendar_id') : null,
            googlePublishOnArrival: $form->has('google_publish_on_arrival') ? $form->boolean('google_publish_on_arrival') : null,
            googlePublishRendered: $form->input('google_publish_rendered'),
            microsoftIntegrationSubmitted: $form->has('microsoft_integration_submitted'),
            microsoftSyncDirection: $form->input('microsoft_sync_direction'),
            microsoftCalendarId: $form->filled('microsoft_calendar_id') ? $form->input('microsoft_calendar_id') : null,
            microsoftCreateTeamsMeetings: $form->boolean('microsoft_create_teams_meetings'),
            microsoftPublishOnArrival: $form->has('microsoft_publish_on_arrival') ? $form->boolean('microsoft_publish_on_arrival') : null,
            microsoftPublishRendered: $form->input('microsoft_publish_rendered'),
            caldavSyncDirectionSent: $form->has('caldav_sync_direction'),
            caldavSyncDirection: $form->input('caldav_sync_direction'),
            caldavIntegrationSubmitted: $form->has('caldav_integration_submitted'),
            caldavPublishOnArrival: $form->has('caldav_publish_on_arrival') ? $form->boolean('caldav_publish_on_arrival') : null,
            caldavPublishRendered: $form->input('caldav_publish_rendered'),
            translationEnabled: $form->has('translation_enabled') ? $form->boolean('translation_enabled') : null,
            youtubeLinksSent: $form->has('youtube_links'),
            youtubeLinks: $form->input('youtube_links'),
            socialLinksSent: $form->has('social_links'),
            socialLinks: $form->input('social_links'),
            paymentLinksSent: $form->has('payment_links'),
            paymentLinks: $form->input('payment_links'),
            logoWallOrder: $form->filled('logo_wall_order') ? $form->input('logo_wall_order') : null,
            newSubdomain: $form->new_subdomain,
            backgroundColors: $form->background_colors,
            customBackgroundSent: $form->has('background_colors') || $form->has('custom_color1'),
            customColor1: $form->custom_color1,
            customColor2: $form->custom_color2,
            emailSettingsSent: (array) $form->input('email_settings', []),
            emailSettings: $form->filled('email_settings') ? $form->input('email_settings', []) : null,
            notificationEmailSent: $form->has('notification_email'),
            notificationEmail: $form->input('notification_email'),
            notificationEmailToggles: collect(Role::NOTIFICATION_EMAIL_TYPES)->filter(fn ($type) => $form->has('notification_email_'.$type))->mapWithKeys(fn ($type) => [$type => $form->boolean('notification_email_'.$type)])->all(),
            notificationToggles: collect(['new_sale', 'new_request', 'new_fan_content', 'new_feedback', 'new_poll_option', 'installment_due', 'weekly_digest', 'feed'])->filter(fn ($key) => $form->has('notification_'.$key))->mapWithKeys(fn ($key) => [$key => $form->boolean('notification_'.$key)])->all(),
            galleryImagesSent: $form->has('gallery_images'),
            galleryImages: $form->input('gallery_images'),
            galleryDraftToken: $form->input('gallery_draft_token'),
            galleryKnownIds: $form->input('gallery_known_ids'),
        );
    }

    private function role(): Role
    {
        return $this->roleForValidation ??= Role::subdomain(request()->subdomain)->firstOrFail();
    }

    /**
     * The rules, by the section of the form they belong to, in the order the messages are listed.
     */
    public function rules(): array
    {
        $role = $this->role();

        return [
            ...$this->detailsRules(),
            ...$this->notificationRules(),
            ...$this->addressRules($role),
            ...$this->sourceRules(),
            ...$this->customDomainRules($role),
            ...$this->pictureRules(),
            ...$this->mailServerRules(),
            ...$this->styleRules(),
            ...$this->customFieldRules(),
            ...$this->pageRules(),
            ...$this->translationRules(),
            ...$this->optionRules(),
            ...$this->categoryRules($role),
            ...$this->subScheduleRules(),
            ...$this->listRules(),
            ...$this->engagementRules(),
            ...$this->glossaryRules(),
            ...$this->giftCardRules(),
            ...$this->sponsorRules(),
            ...$this->labelRules(),
            ...$this->linkRules(),
            ...$this->ticketPresetRules(),
        ];
    }

    /** Details: the name, the timezone and the contact address. */
    private function detailsRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // A schedule must have a timezone (event times are captured and displayed in it). The
            // field is disabled in demo mode, so it is only enforced outside demo.
            'timezone' => array_merge(
                is_demo_mode() ? [] : ['required'],
                [new UsableTimezone]
            ),
            'email' => array_merge(
                ['required', 'string', 'email', 'max:255'],
                config('app.hosted') ? [new NoFakeEmail] : []
            ),
        ];
    }

    /** Notifications: the shared notification address and what it is sent. */
    private function notificationRules(): array
    {
        return [
            // The shared notification address (Settings > Notifications). Optional; blank removes it.
            'notification_email' => array_merge(
                ['nullable', 'string', 'email', 'max:255'],
                config('app.hosted') ? [new NoFakeEmail] : []
            ),
            'notification_email_new_request' => ['nullable', 'boolean'],
            'notification_email_new_sale' => ['nullable', 'boolean'],
            'notification_email_new_feedback' => ['nullable', 'boolean'],
            'notification_email_new_poll_option' => ['nullable', 'boolean'],
            'notification_email_installment_due' => ['nullable', 'boolean'],
            'notification_email_feed' => ['nullable', 'boolean'],
        ];
    }

    /** Details: the schedule's address on the site, its phone number and website. */
    private function addressRules(Role $role): array
    {
        return [
            'new_subdomain' => array_merge(
                is_demo_mode() ? [] : ['required'],
                ['string', 'max:50'],
                [
                    // demo- belongs to the demo (see Subdomains::cleanSubdomain()). Only a CHANGE is
                    // refused: this field is posted on every save, so a schedule that already
                    // holds demo-night must keep saving, and RoleController::update() leaves an
                    // unchanged value alone.
                    function ($attribute, $value, $fail) use ($role) {
                        if (is_string($value) && $value !== $role->subdomain
                            && str_starts_with(Str::slug($value), 'demo-')) {
                            $fail(__('messages.subdomain_reserved'));
                        }
                    },
                ]
            ),
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{1,14}$/'],
            // string, not url: a scheme-less "example.com" is a legitimate stored value (clean()
            // and detectPlatform() both handle one deliberately), and this request runs on EVERY
            // settings save from one big form - a url rule would lock owners with such a value out
            // of changing anything until they fixed a field they never touched.
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** A curator's event sources. */
    private function sourceRules(): array
    {
        return [
            // Curator event sources. Bounded here rather than trimmed in the controller so
            // an over-long list is refused with a message instead of coming back silently
            // short - one source can move thousands of event links.
            'source_schedules' => ['nullable', 'array', 'max:'.(int) config('usage.curator_source_limit', 100)],
            'source_schedules.*' => ['nullable', 'string', 'max:255'],
            // Typed as string because saveEventSources hands each element to
            // UrlUtils::decodeId(), whose Sqids::decode(string) type hint fatals on an array.
            'source_groups' => ['nullable', 'array'],
            'source_groups.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** The custom domain, how it is served and its main address. */
    private function customDomainRules(Role $role): array
    {
        return [
            'custom_domain' => [
                'nullable', 'string', 'url', 'max:255',
                // An address that parses to a plain host. The `url` rule also passes one with a
                // quote in its path or a port that cannot exist, and Role::setCustomDomainAttribute()
                // keeps such a value whole, because it cannot parse it to trim it.
                function ($attribute, $value, $fail) {
                    if (! $value) {
                        return;
                    }
                    $host = is_string($value) ? parse_url($value, PHP_URL_HOST) : null;
                    if (! is_string($host) || ! preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $host) || preg_match('/[\'"<>\\\\\s]/', $value)) {
                        $fail(__('validation.url', ['attribute' => $attribute]));
                    }
                },
                Rule::unique('roles', 'custom_domain')->ignore($role->id),
                function ($attribute, $value, $fail) use ($role) {
                    if (! $value) {
                        return;
                    }

                    $host = parse_url($value, PHP_URL_HOST);

                    // Grandfathered: a value the role ALREADY carries passes. The custom_domain
                    // input is rendered on every settings page and posted on every save, so
                    // rejecting a stored reserved host would block the owner from changing their
                    // name or timezone - on a field they never touched - until they cleared it.
                    // Only a change is refused.
                    if ($host !== null && strcasecmp((string) $host, (string) $role->custom_domain_host) === 0) {
                        return;
                    }

                    if (ScheduleUrls::isReservedCustomDomainHost($host)) {
                        $fail(__('messages.invalid_custom_domain', ['domain' => $host]));
                    }
                },
                function ($attribute, $value, $fail) use ($role) {
                    if ($value) {
                        $host = parse_url($value, PHP_URL_HOST);
                        if ($host && Role::where('custom_domain_host', $host)->where('id', '!=', $role->id)->exists()) {
                            $fail(__('messages.custom_domain_already_taken'));
                        }
                    }
                },
            ],
            'custom_domain_mode' => [
                'nullable', 'string', 'in:redirect,direct',
                function ($attribute, $value, $fail) {
                    if ($value && ! $this->input('custom_domain')) {
                        $fail(__('messages.custom_domain_mode_requires_domain'));
                    }
                },
            ],
            // Which address a directly served domain's schedule calls its main one
            // (custom_domain_settings, saved by RoleController::update()).
            'custom_domain_main_address' => ['nullable', 'string', 'in:'.implode(',', CustomDomainSetting::VALUES)],
        ];
    }

    /** Branding: the pictures, the background and Aurora. */
    private function pictureRules(): array
    {
        return [
            'profile_image' => ['image', 'max:2500', new SquareImage],
            'background_image_url' => ['image', 'max:2500'],
            // What `roles.background` can hold: anything else used to reach the ENUM and fail the
            // save there. Aurora's own fields go to aurora_settings (App\Services\GuestPages\Aurora).
            'background' => ['sometimes', 'string', Rule::in(Role::BACKGROUNDS)],
            'aurora_palette' => ['nullable', 'string', Rule::in(array_merge(array_keys(Aurora::PALETTES), Aurora::SPECIAL_PALETTES))],
            'aurora_seed' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'aurora_color1' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'aurora_color2' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'aurora_color3' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'aurora_motion' => ['nullable', 'boolean'],
            'header_image_url' => ['image', 'max:2500'],
        ];
    }

    /** The schedule's own mail server. */
    private function mailServerRules(): array
    {
        return [
            'email_settings.host' => ['nullable', 'string', 'max:255'],
            'email_settings.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'email_settings.encryption' => ['nullable', 'string', 'in:tls,ssl'],
            'email_settings.username' => ['nullable', 'string', 'max:255'],
            'email_settings.password' => ['nullable', 'string', 'max:255'],
            'email_settings.from_address' => ['nullable', 'email', 'max:255'],
            'email_settings.from_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Branding: the custom CSS, the accent colour and the font. */
    private function styleRules(): array
    {
        return [
            'custom_css' => ['nullable', 'string', 'max:10000'],
            // Must be a plain hex color: it is interpolated into Vue :style expressions on
            // guest-facing pages, which the runtime compiler evaluates as JS (CSTI otherwise).
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'font_family' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** Events' custom fields. */
    private function customFieldRules(): array
    {
        return [
            'event_custom_fields' => ['nullable', 'array', 'max:10'],
            'event_custom_fields.*.name' => ['required_with:event_custom_fields', 'string', 'max:100'],
            'event_custom_fields.*.type' => ['required_with:event_custom_fields', 'string', 'in:string,multiline_string,switch,date,dropdown,multiselect'],
            'event_custom_fields.*.options' => ['nullable', 'string', 'max:500'],
            'event_custom_fields.*.required' => ['nullable'],
            'event_custom_fields.*.private' => ['nullable'],
            'event_custom_fields.*.show_on_request' => ['nullable'],
            'event_custom_fields.*.show_on_event' => ['nullable'],
            'event_custom_fields.*.filter' => ['nullable'],
            'event_custom_fields.*.regex' => ['nullable', 'string', 'max:200'],
            'event_custom_fields.*.regex_hint' => ['nullable', 'string', 'max:200'],
            'event_custom_fields.*.ai_prompt' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** The guest page: the short description, the banner, event addresses, the layout and the animation. */
    private function pageRules(): array
    {
        return [
            'short_description' => ['nullable', 'string', 'max:200'],
            'banner_enabled' => ['nullable', 'boolean'],
            'banner_on_event_pages' => ['nullable', 'boolean'],
            'banner_message' => ['nullable', 'string', 'max:500'],
            'banner_message_en' => ['nullable', 'string', 'max:500'],
            'slug_pattern' => ['nullable', 'string', 'max:500'],
            'event_layout' => ['nullable', 'string', 'in:calendar,list'],
            'header_style' => ['nullable', 'string', 'in:banner,compact'],
            'list_animation' => ['nullable', 'string', Rule::in(Role::LIST_ANIMATIONS)],
        ];
    }

    /** Details: the second language. */
    private function translationRules(): array
    {
        return [
            // Auto-translation target language. Nullable (not submitted in demo mode, where the
            // selects are disabled); the controller maps the "offer translation" toggle to this
            // value, so a valid non-null code is always what actually gets persisted.
            'translation_enabled' => ['nullable', 'boolean'],
            // Switched on, a language must be chosen: "Choose a language" posts nothing, which
            // update() would otherwise read as no translation at all.
            'translation_language_code' => ['nullable', 'required_if:translation_enabled,1', 'string', 'in:'.implode(',', array_keys(config('app.supported_languages')))],
        ];
    }

    /** Settings: the switches for the guest page, events and reminders. */
    private function optionRules(): array
    {
        return [
            'direct_registration' => ['nullable', 'boolean'],
            'hide_past_events' => ['nullable', 'boolean'],
            'promotions_opt_out' => ['nullable', 'boolean'],
            'stay22_enabled' => ['nullable', 'boolean'],
            // Interpolated into the embed URL as the FIRST query parameter, so a value
            // containing '&' or '#' could append arbitrary Stay22 parameters or truncate the
            // query. This is the primary control; Stay22Service::sanitizeAid() re-checks at
            // read time because the operator-level Setting bypasses this rule entirely.
            'stay22_aid' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'federation_enabled' => ['nullable', 'boolean'],
            'draft_events_default' => ['nullable', 'boolean'],
            'default_event_visibility' => ['nullable', 'string', 'in:public,draft,internal,unlisted'],
            'calendar_delete_action' => ['nullable', 'string', 'in:ignore,cancel,delete'],
            'hide_videos' => ['nullable', 'boolean'],
            'show_accessibility_widget' => ['nullable', 'boolean'],
            // sometimes, not nullable: both columns are NOT NULL, and the toggle always posts 0 or
            // 1. An empty value used to pass as null and 500 on the UPDATE.
            'show_subscribe_panel' => ['sometimes', 'boolean'],
            'show_sponsors' => ['sometimes', 'boolean'],
            'page_mode' => ['nullable', Rule::in(GuestPageSetting::MODES)],
            'list_image_size' => ['nullable', Rule::in(GuestPageSetting::LIST_IMAGE_SIZES)],
            'page_design' => ['nullable', PageDesign::rule()],
            'show_venues_map' => ['sometimes', 'boolean'],
            'show_next_event' => ['sometimes', 'boolean'],
            'add_performers' => ['sometimes', 'boolean'],
            'ticket_reminders_enabled' => ['sometimes', 'boolean'],
            'ticket_reminders_shown' => ['sometimes', 'boolean'],
            'ticket_reminders_hours' => ['sometimes', 'integer', 'in:'.implode(',', TicketReminderSetting::HOURS_OPTIONS)],
            'venues_map_open' => ['sometimes', 'boolean'],
            'show_event_interest' => ['sometimes', 'boolean'],
        ];
    }

    /** The schedule's event categories and the default one. */
    private function categoryRules(Role $role): array
    {
        // Default-category id must be one of this schedule's enabled categories,
        // unless the column is null (in which case the system defaults apply).
        $allowedDefaultIds = collect((new ScheduleCategories($role))->getEventCategories())->pluck('id')->all();

        return [
            'default_category_id' => ['nullable', 'integer', $allowedDefaultIds ? 'in:'.implode(',', $allowedDefaultIds) : 'in:'.implode(',', array_keys(config('app.event_categories', [])))],
            'event_categories' => ['nullable', 'array', 'max:32'],
            'event_categories.*.id' => ['required_with:event_categories', 'integer', 'min:1'],
            'event_categories.*.name' => ['required_with:event_categories', 'string', 'max:80', 'regex:/^[^<>\n\r]+$/'],
            'event_categories.*.name_en' => ['nullable', 'string', 'max:80', 'regex:/^[^<>\n\r]+$/'],
            'event_categories.*.color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    /** Customize > Sub-schedules: a name or a colour longer than its column was a 500 on the whole form. */
    private function subScheduleRules(): array
    {
        return [
            'groups' => ['nullable', 'array'],
            'groups.*.name' => ['nullable', 'string', 'max:255'],
            'groups.*.name_en' => ['nullable', 'string', 'max:255'],
            'groups.*.slug' => ['nullable', 'string', 'max:255'],
            'groups.*.color' => ['nullable', 'string', 'max:7'],
        ];
    }

    /** The calendar: the first day of the week, the list wording and announcing new events. */
    private function listRules(): array
    {
        return [
            'first_day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'list_wording' => ['nullable', 'in:standard,caption,custom'],
            'list_template' => ['nullable', 'string', 'max:2000'],
            'announce_new_events' => ['nullable', 'boolean'],
        ];
    }

    /** Engagement: feedback, fan content, carpools and gift cards on or off. */
    private function engagementRules(): array
    {
        return [
            'feedback_enabled' => ['nullable', 'boolean'],
            'feedback_public' => ['nullable', 'boolean'],
            'fan_comments_enabled' => ['nullable', 'boolean'],
            'fan_photos_enabled' => ['nullable', 'boolean'],
            'fan_videos_enabled' => ['nullable', 'boolean'],
            'fan_content_require_account' => ['nullable', 'boolean'],
            'carpool_enabled' => ['nullable', 'boolean'],
            'feedback_delay_hours' => ['nullable', 'integer', 'in:1,2,6,12,24,48'],
            'gift_cards_enabled' => ['nullable', 'boolean'],
        ];
    }

    /** Details > Translation glossary. */
    private function glossaryRules(): array
    {
        return [
            // Details > Translation glossary (App\Services\Translation\TranslationGlossary::save(), which drops
            // empty rows and repeats).
            'glossary' => ['nullable', 'array', 'max:'.TranslationGlossary::MAX_ENTRIES],
            'glossary.*.term' => ['nullable', 'string', 'max:'.TranslationGlossary::MAX_LENGTH],
            'glossary.*.translation' => ['nullable', 'string', 'max:'.TranslationGlossary::MAX_LENGTH],
            'glossary_seen' => ['nullable', 'array', 'max:'.TranslationGlossary::MAX_ENTRIES],
            'glossary_seen.*' => ['nullable', 'string', 'max:'.TranslationGlossary::MAX_LENGTH],
        ];
    }

    /** Gift cards: the amounts, the currency, how long they last and how they are paid. */
    private function giftCardRules(): array
    {
        return [
            'gift_card_amounts' => ['nullable', 'array', 'max:12'],
            'gift_card_amounts.*' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'gift_card_currency_code' => ['nullable', 'string', 'size:3'],
            'gift_card_valid_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'gift_card_payment_method' => ['nullable', 'in:cash,stripe,invoiceninja,payment_url'],
        ];
    }

    /** Page content > Sponsors. */
    private function sponsorRules(): array
    {
        return [
            'existing_sponsors' => ['nullable', 'string', 'json'],
            'sponsor_background_color' => ['nullable', 'string', 'regex:/^(transparent|#[0-9a-fA-F]{6})$/'],
            'new_sponsor_logos.*' => ['image', 'max:2500'],
            'new_sponsor_names.*' => ['nullable', 'string', 'max:100'],
            'new_sponsor_urls.*' => ['nullable', 'url', 'max:500'],
            'new_sponsor_tiers.*' => ['nullable', 'string', 'in:gold,silver,bronze'],
        ];
    }

    /** Custom labels. */
    private function labelRules(): array
    {
        return [
            'custom_labels' => ['nullable', 'array', 'max:30'],
            'custom_labels.*.value' => ['required_with:custom_labels', 'string', 'max:200'],
            'custom_labels.*.value_en' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** Videos, social and payment links, and the logo wall. */
    private function linkRules(): array
    {
        return [
            'youtube_links' => ['nullable', 'json'],
            'social_links' => ['nullable', 'json'],
            'payment_links' => ['nullable', 'json'],
            'logo_wall_order' => ['nullable', 'string', 'json', 'max:2000'],
        ];
    }

    /** Tickets > Ticket presets. */
    private function ticketPresetRules(): array
    {
        return [
            // Tickets > Ticket presets (App\Services\Ticketing\TicketPresets::saveFromSchedule()). Every
            // ticket type in a preset has a price, 0 for a free one: a blank price saving as a free
            // ticket is what issue #130 was about.
            'ticket_presets' => ['nullable', 'array', 'max:30'],
            'ticket_presets.*.id' => ['nullable', 'string', 'max:64'],
            'ticket_presets.*.name' => ['required_without:ticket_presets.*.id', 'nullable', 'string', 'max:100'],
            'ticket_presets.*.kind' => ['nullable', 'in:rsvp,tickets,none'],
            'ticket_presets.*.is_default' => ['nullable', 'boolean'],
            'ticket_presets.*.currency_code' => ['nullable', 'string', Rule::in(MoneyUtils::currencyCodes())],
            'ticket_presets.*.payment_method' => ['nullable', 'string', 'in:'.implode(',', payment_gateways()->selectableKeys())],
            'ticket_presets.*.payment_instructions' => ['nullable', 'string', 'max:5000'],
            'ticket_presets.*.rsvp_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'ticket_presets.*.copy_event' => ['nullable', 'string', 'max:64'],
            'ticket_presets.*.tickets' => ['nullable', 'array', 'max:30'],
            'ticket_presets.*.tickets.*.type' => ['nullable', 'string', 'max:255'],
            'ticket_presets.*.tickets.*.price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'ticket_presets.*.tickets.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'ticket_presets.*.tickets.*.src' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'ticket_presets_team' => ['nullable', 'boolean'],
            'ticket_presets_seen' => ['nullable', 'array', 'max:30'],
            'ticket_presets_seen.*' => ['nullable', 'string', 'max:64'],
            'ticket_presets_default_seen' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** Tickets > Ticket presets: messages name the field as the editor labels it, not by its key. */
    public function attributes(): array
    {
        return [
            'groups.*.name' => __('messages.name'),
            'groups.*.name_en' => __('messages.name'),
            'groups.*.slug' => __('messages.slug'),
            'groups.*.color' => __('messages.color'),
            'ticket_presets.*.name' => __('messages.name'),
            'ticket_presets.*.kind' => __('messages.ticket_preset_how'),
            'ticket_presets.*.currency_code' => __('messages.currency'),
            'ticket_presets.*.payment_method' => __('messages.payment'),
            'ticket_presets.*.payment_instructions' => __('messages.payment_instructions'),
            'ticket_presets.*.rsvp_limit' => __('messages.ticket_preset_limit'),
            'ticket_presets.*.tickets.*.price' => __('messages.price'),
            'ticket_presets.*.tickets.*.quantity' => __('messages.quantity'),
            'ticket_presets.*.tickets.*.type' => __('messages.type'),
        ];
    }

    /**
     * Customize > Custom labels: a word left with no text is refused in words that name the word, said
     * under its row (role/edit), not as the rule's own sentence about "custom_labels.venue.value".
     */
    public function messages(): array
    {
        $messages = [];
        $labels = $this->input('custom_labels');
        if (! is_array($labels)) {
            return $messages;
        }

        $customizable = ScheduleLook::getCustomizableLabels();
        foreach (array_keys($labels) as $key) {
            if (is_string($key) && array_key_exists($key, $customizable)) {
                $messages['custom_labels.'.$key.'.value.required_with'] = __('messages.custom_label_value_required', ['label' => CustomLabelsEditor::labelName($key)]);
            }
        }

        return $messages;
    }

    public function withValidator($validator): void
    {
        // Details > Translation glossary: two rows that are one term to the database ("Café" and
        // "Cafe", "Straße" and "Strasse", a name pasted with a zero-width space) are said on the
        // later row, before anything is saved.
        $validator->after(function ($validator) {
            if (! $this->boolean('glossary_submitted') || ! is_array($this->input('glossary'))) {
                return;
            }

            foreach (TranslationGlossary::duplicates($this->input('glossary')) as $index => $earlier) {
                $validator->errors()->add('glossary.'.$index.'.term', __('messages.glossary_duplicate', ['term' => $earlier]));
            }
        });

        // The owner's "Team members pick from these presets" needs presets to pick from, and each
        // must say how people sign up (the one copied from the old single default never did).
        // Refused here, before RoleController::update() starts saving: the calendar blocks there
        // save as they go.
        $validator->after(function ($validator) {
            $role = $this->role();

            if (! $this->has('ticket_presets_submitted') || ! $this->boolean('ticket_presets_team')
                || (int) $role->user_id !== (int) auth()->id() || ! TicketPresets::teamSwitchOffered($role)) {
                return;
            }

            $rows = array_values((array) $this->input('ticket_presets', []));
            if (! $rows) {
                $validator->errors()->add('ticket_presets_team', __('messages.ticket_preset_team_needs_presets'));

                return;
            }

            $stored = TicketPresets::for($role)->keyBy('id');
            foreach ($rows as $i => $row) {
                $raw = ! empty($row['id']) ? UrlUtils::decodeId((string) $row['id']) : null;
                $kind = $row['kind'] ?? ($raw ? $stored->get($raw)?->kind : null);
                if (! in_array($kind, TicketPreset::KINDS, true)) {
                    $name = trim((string) ($row['name'] ?? '')) ?: ($raw ? $stored->get($raw)?->label() : '');
                    $validator->errors()->add("ticket_presets.{$i}.kind", __('messages.ticket_preset_needs_kind', ['preset' => $name]));
                }
            }
        });

        $validator->after(function ($validator) {
            // A custom field's validation pattern is owner-authored, so reject anything PCRE
            // cannot compile here - otherwise it saves silently and is skipped at validation time,
            // leaving the owner believing the field is guarded when it is not.
            foreach ((array) $this->input('event_custom_fields') as $fieldKey => $field) {
                if (! is_array($field) || ! isset($field['regex'])) {
                    continue;
                }

                if (! CustomFieldUtils::isValidPattern($field['regex'])) {
                    $validator->errors()->add(
                        "event_custom_fields.{$fieldKey}.regex",
                        __('messages.field_regex_invalid')
                    );
                }
            }
        });

        $validator->after(function ($validator) {
            $entries = $this->input('event_categories');
            if (! is_array($entries)) {
                return;
            }
            $seen = [];
            foreach ($entries as $idx => $entry) {
                if (! is_array($entry) || ! isset($entry['id'])) {
                    continue;
                }
                $id = (int) $entry['id'];
                if (isset($seen[$id])) {
                    $validator->errors()->add("event_categories.{$idx}.id", __('messages.category_ids_must_be_unique'));
                }
                $seen[$id] = true;
            }
        });

        $validator->after(function ($validator) {
            $this->validateShortLinkSlugs($validator);
        });
    }

    /**
     * Validate the owner-typed short-link slugs on social_links.
     *
     * Errors land on 'social_links' as a whole because it is one hidden JSON input; the AP
     * reports collisions inline as the owner types, and renders these as the backstop.
     *
     * Only a CHANGED slug is checked, mirroring Subdomains::cleanSubdomain()'s documented behaviour:
     * reservedPathSlugs() grows whenever a route is added, and an owner must never find that an
     * unrelated save of their schedule now fails because of a slug they set months ago.
     */
    private function validateShortLinkSlugs($validator): void
    {
        if (! $this->has('social_links')) {
            return;
        }

        $links = json_decode((string) $this->input('social_links'), true);

        if (! is_array($links)) {
            return;
        }

        $role = $this->role();
        $stored = [];

        foreach ($role->decodeLinks('social_links') as $link) {
            $stored[(string) $link->url] = ShortLinks::normalizeLinkSlug($link->slug ?? null);
        }

        $groupSlugs = $role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->all();
        $platforms = SocialPlatforms::getUniquePlatforms();
        $reserved = ShortLinks::reservedPathSlugs();
        $seen = [];

        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }

            $url = is_string($link['url'] ?? null) ? $link['url'] : '';
            $slug = is_string($link['slug'] ?? null) ? $link['slug'] : '';
            $raw = trim((string) ($link['slug_input'] ?? $slug));

            if ($slug === '' && $raw === '') {
                continue;
            }

            // Unchanged from what is already stored: grandfathered, whatever the rules now say.
            if ($url !== '' && ($stored[$url] ?? null) === $slug) {
                continue;
            }

            $add = fn (string $message) => $validator->errors()->add('social_links', $message);

            if ($slug === '') {
                $add(__('messages.short_link_invalid', ['slug' => $raw]));

                continue;
            }

            if (! preg_match('/^[a-z0-9][a-z0-9-]{0,29}$/', $slug)) {
                $add(__('messages.short_link_invalid', ['slug' => $raw]));

                continue;
            }

            // A slug equal to another platform's name would shadow that platform's short link.
            // Its OWN platform is fine and is a no-op: /facebook already points here.
            $ownPlatform = $url !== '' ? SocialPlatforms::detectPlatform($url) : 'website';

            if ($slug !== $ownPlatform && (in_array($slug, $platforms, true) || $slug === 'website')) {
                $add(__('messages.short_link_reserved', ['slug' => $slug]));

                continue;
            }

            if (in_array($slug, $reserved, true)) {
                $add(__('messages.short_link_reserved', ['slug' => $slug]));

                continue;
            }

            if (in_array($slug, $groupSlugs, true)) {
                $add(__('messages.short_link_taken', ['slug' => $slug]));

                continue;
            }

            if (isset($seen[$slug])) {
                $add(__('messages.short_link_taken', ['slug' => $slug]));

                continue;
            }

            $seen[$slug] = true;
        }
    }
}
