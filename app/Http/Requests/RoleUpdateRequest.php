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
use App\Services\TicketPresets;
use App\Services\TranslationGlossary;
use App\Utils\Aurora;
use App\Utils\CustomFieldUtils;
use App\Utils\MoneyUtils;
use App\Utils\TimezoneUtils;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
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
            $this->merge(['website' => UrlUtils::normalizeWebsiteUrl($this->input('website'))]);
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

                    $slug = UrlUtils::normalizeLinkSlug(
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
     * else, after ScheduleSaveGuard has put back what this member may not change, so the form it
     * carries is the post as the guard left it.
     */
    public function toInput(Role $role, bool $isOwner): UpdateScheduleInput
    {
        return new UpdateScheduleInput(
            role: $role,
            user: $this->user(),
            isOwner: $isOwner,
            form: new ScheduleForm($this->input(), $this->allFiles()),
            demoMode: is_demo_mode(),
            auroraSubmitted: $this->boolean('aurora_submitted'),
            showNextEvent: $this->has('show_next_event') ? $this->boolean('show_next_event') : null,
            ticketRemindersEnabled: $this->has('ticket_reminders_enabled') ? $this->boolean('ticket_reminders_enabled') : null,
            ticketRemindersShown: $this->has('ticket_reminders_shown') ? $this->boolean('ticket_reminders_shown') : null,
            ticketReminderHours: $this->filled('ticket_reminders_hours') ? (int) $this->input('ticket_reminders_hours') : null,
            customDomainMainAddress: $this->boolean('custom_domain_main_address_submitted') ? $this->input('custom_domain_main_address') : null,
            pageMode: $this->input('page_mode'),
            listImageSize: $this->input('list_image_size'),
            showVenuesMap: $this->has('show_venues_map') ? $this->boolean('show_venues_map') : null,
            venuesMapOpen: $this->has('venues_map_open') ? $this->boolean('venues_map_open') : null,
            customFields: $this->has('event_custom_fields_submitted') ? (array) $this->input('event_custom_fields', []) : null,
            customLabelsSubmitted: $this->has('custom_labels_submitted'),
            customLabels: $this->input('custom_labels', []),
            eventCategories: $this->boolean('event_categories_submitted') ? (is_array($categories = $this->input('event_categories', [])) ? $categories : []) : null,
            approvedSubdomainsSubmitted: $this->boolean('approved_subdomains_submitted'),
            approvedSubdomains: $this->input('approved_subdomains', []),
            importListsSent: $this->has('import_urls') || $this->has('import_cities') || $this->boolean('import_lists_submitted'),
            importUrls: $this->input('import_urls', []),
            importCities: $this->input('import_cities', []),
            defaultCuratorIdsSent: $this->has('default_curator_ids'),
            defaultCuratorIds: $this->input('default_curator_ids', []),
            glossary: $this->boolean('glossary_submitted') ? (array) $this->input('glossary', []) : null,
            glossarySeen: $this->boolean('glossary_seen_submitted') ? (array) $this->input('glossary_seen', []) : null,
            ticketPresets: $this->has('ticket_presets_submitted') ? (array) $this->input('ticket_presets', []) : null,
            ticketPresetsSeen: (array) $this->input('ticket_presets_seen', []),
            ticketPresetsDefaultSeen: $this->input('ticket_presets_default_seen'),
            ticketPresetsTeam: $this->boolean('ticket_presets_team'),
            groupsSubmitted: $this->boolean('groups_submitted'),
            groups: $this->input('groups', []),
            googleIntegrationSubmitted: $this->has('google_integration_submitted'),
            syncDirection: $this->input('sync_direction'),
            googleCalendarId: $this->filled('google_calendar_id') ? $this->input('google_calendar_id') : null,
            googlePublishOnArrival: $this->has('google_publish_on_arrival') ? $this->boolean('google_publish_on_arrival') : null,
            googlePublishRendered: $this->input('google_publish_rendered'),
            microsoftIntegrationSubmitted: $this->has('microsoft_integration_submitted'),
            microsoftSyncDirection: $this->input('microsoft_sync_direction'),
            microsoftCalendarId: $this->filled('microsoft_calendar_id') ? $this->input('microsoft_calendar_id') : null,
            microsoftCreateTeamsMeetings: $this->boolean('microsoft_create_teams_meetings'),
            microsoftPublishOnArrival: $this->has('microsoft_publish_on_arrival') ? $this->boolean('microsoft_publish_on_arrival') : null,
            microsoftPublishRendered: $this->input('microsoft_publish_rendered'),
            caldavSyncDirectionSent: $this->has('caldav_sync_direction'),
            caldavSyncDirection: $this->input('caldav_sync_direction'),
            caldavIntegrationSubmitted: $this->has('caldav_integration_submitted'),
            caldavPublishOnArrival: $this->has('caldav_publish_on_arrival') ? $this->boolean('caldav_publish_on_arrival') : null,
            caldavPublishRendered: $this->input('caldav_publish_rendered'),
            translationEnabled: $this->has('translation_enabled') ? $this->boolean('translation_enabled') : null,
            youtubeLinksSent: $this->has('youtube_links'),
            youtubeLinks: $this->input('youtube_links'),
            socialLinksSent: $this->has('social_links'),
            socialLinks: $this->input('social_links'),
            paymentLinksSent: $this->has('payment_links'),
            paymentLinks: $this->input('payment_links'),
            logoWallOrder: $this->filled('logo_wall_order') ? $this->input('logo_wall_order') : null,
            newSubdomain: $this->new_subdomain,
            backgroundColors: $this->background_colors,
            customBackgroundSent: $this->has('background_colors') || $this->has('custom_color1'),
            customColor1: $this->custom_color1,
            customColor2: $this->custom_color2,
            emailSettingsSent: (array) $this->input('email_settings', []),
            emailSettings: $this->filled('email_settings') ? $this->input('email_settings', []) : null,
            notificationEmailSent: $this->has('notification_email'),
            notificationEmail: $this->input('notification_email'),
            notificationEmailToggles: collect(Role::NOTIFICATION_EMAIL_TYPES)->filter(fn ($type) => $this->has('notification_email_'.$type))->mapWithKeys(fn ($type) => [$type => $this->boolean('notification_email_'.$type)])->all(),
            notificationToggles: collect(['new_sale', 'new_request', 'new_fan_content', 'new_feedback', 'new_poll_option', 'installment_due', 'weekly_digest', 'feed'])->filter(fn ($key) => $this->has('notification_'.$key))->mapWithKeys(fn ($key) => [$key => $this->boolean('notification_'.$key)])->all(),
            galleryImagesSent: $this->has('gallery_images'),
            galleryImages: $this->input('gallery_images'),
            galleryDraftToken: $this->input('gallery_draft_token'),
            galleryKnownIds: $this->input('gallery_known_ids'),
        );
    }

    private function role(): Role
    {
        return $this->roleForValidation ??= Role::subdomain(request()->subdomain)->firstOrFail();
    }

    public function rules(): array
    {
        $role = $this->role();

        // Default-category id must be one of this schedule's enabled categories,
        // unless the column is null (in which case the system defaults apply).
        $allowedDefaultIds = collect($role->getEventCategories())->pluck('id')->all();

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
            'new_subdomain' => array_merge(
                is_demo_mode() ? [] : ['required'],
                ['string', 'max:50'],
                [
                    // demo- belongs to the demo (see Role::cleanSubdomain()). Only a CHANGE is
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
            // Curator event sources. Bounded here rather than trimmed in the controller so
            // an over-long list is refused with a message instead of coming back silently
            // short - one source can move thousands of event links.
            'source_schedules' => ['nullable', 'array', 'max:'.(int) config('usage.curator_source_limit', 100)],
            'source_schedules.*' => ['nullable', 'string', 'max:255'],
            // Typed as string because saveEventSources hands each element to
            // UrlUtils::decodeId(), whose Sqids::decode(string) type hint fatals on an array.
            'source_groups' => ['nullable', 'array'],
            'source_groups.*' => ['nullable', 'string', 'max:255'],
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

                    if (Role::isReservedCustomDomainHost($host)) {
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
            'profile_image' => ['image', 'max:2500', new SquareImage],
            'background_image_url' => ['image', 'max:2500'],
            // What `roles.background` can hold: anything else used to reach the ENUM and fail the
            // save there. Aurora's own fields go to aurora_settings (App\Utils\Aurora).
            'background' => ['sometimes', 'string', Rule::in(Role::BACKGROUNDS)],
            'aurora_palette' => ['nullable', 'string', Rule::in(array_merge(array_keys(Aurora::PALETTES), Aurora::SPECIAL_PALETTES))],
            'aurora_seed' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'aurora_color1' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'aurora_color2' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'aurora_color3' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'aurora_motion' => ['nullable', 'boolean'],
            'header_image_url' => ['image', 'max:2500'],
            'email_settings.host' => ['nullable', 'string', 'max:255'],
            'email_settings.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'email_settings.encryption' => ['nullable', 'string', 'in:tls,ssl'],
            'email_settings.username' => ['nullable', 'string', 'max:255'],
            'email_settings.password' => ['nullable', 'string', 'max:255'],
            'email_settings.from_address' => ['nullable', 'email', 'max:255'],
            'email_settings.from_name' => ['nullable', 'string', 'max:255'],
            'custom_css' => ['nullable', 'string', 'max:10000'],
            // Must be a plain hex color: it is interpolated into Vue :style expressions on
            // guest-facing pages, which the runtime compiler evaluates as JS (CSTI otherwise).
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'font_family' => ['nullable', 'string', 'max:100'],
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
            'short_description' => ['nullable', 'string', 'max:200'],
            'banner_enabled' => ['nullable', 'boolean'],
            'banner_on_event_pages' => ['nullable', 'boolean'],
            'banner_message' => ['nullable', 'string', 'max:500'],
            'banner_message_en' => ['nullable', 'string', 'max:500'],
            'slug_pattern' => ['nullable', 'string', 'max:500'],
            'event_layout' => ['nullable', 'string', 'in:calendar,list'],
            'header_style' => ['nullable', 'string', 'in:banner,compact'],
            'list_animation' => ['nullable', 'string', Rule::in(Role::LIST_ANIMATIONS)],
            // Auto-translation target language. Nullable (not submitted in demo mode, where the
            // selects are disabled); the controller maps the "offer translation" toggle to this
            // value, so a valid non-null code is always what actually gets persisted.
            'translation_enabled' => ['nullable', 'boolean'],
            // Switched on, a language must be chosen: "Choose a language" posts nothing, which
            // update() would otherwise read as no translation at all.
            'translation_language_code' => ['nullable', 'required_if:translation_enabled,1', 'string', 'in:'.implode(',', array_keys(config('app.supported_languages')))],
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
            'show_venues_map' => ['sometimes', 'boolean'],
            'show_next_event' => ['sometimes', 'boolean'],
            'ticket_reminders_enabled' => ['sometimes', 'boolean'],
            'ticket_reminders_shown' => ['sometimes', 'boolean'],
            'ticket_reminders_hours' => ['sometimes', 'integer', 'in:'.implode(',', TicketReminderSetting::HOURS_OPTIONS)],
            'venues_map_open' => ['sometimes', 'boolean'],
            'show_event_interest' => ['sometimes', 'boolean'],
            'default_category_id' => ['nullable', 'integer', $allowedDefaultIds ? 'in:'.implode(',', $allowedDefaultIds) : 'in:'.implode(',', array_keys(config('app.event_categories', [])))],
            'event_categories' => ['nullable', 'array', 'max:32'],
            'event_categories.*.id' => ['required_with:event_categories', 'integer', 'min:1'],
            'event_categories.*.name' => ['required_with:event_categories', 'string', 'max:80', 'regex:/^[^<>\n\r]+$/'],
            'event_categories.*.name_en' => ['nullable', 'string', 'max:80', 'regex:/^[^<>\n\r]+$/'],
            'event_categories.*.color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'first_day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'list_wording' => ['nullable', 'in:standard,caption,custom'],
            'list_template' => ['nullable', 'string', 'max:2000'],
            'announce_new_events' => ['nullable', 'boolean'],
            'feedback_enabled' => ['nullable', 'boolean'],
            'feedback_public' => ['nullable', 'boolean'],
            'fan_comments_enabled' => ['nullable', 'boolean'],
            'fan_photos_enabled' => ['nullable', 'boolean'],
            'fan_videos_enabled' => ['nullable', 'boolean'],
            'fan_content_require_account' => ['nullable', 'boolean'],
            'carpool_enabled' => ['nullable', 'boolean'],
            'feedback_delay_hours' => ['nullable', 'integer', 'in:1,2,6,12,24,48'],
            'gift_cards_enabled' => ['nullable', 'boolean'],
            // Details > Translation glossary (App\Services\TranslationGlossary::save(), which drops
            // empty rows and repeats).
            'glossary' => ['nullable', 'array', 'max:'.TranslationGlossary::MAX_ENTRIES],
            'glossary.*.term' => ['nullable', 'string', 'max:'.TranslationGlossary::MAX_LENGTH],
            'glossary.*.translation' => ['nullable', 'string', 'max:'.TranslationGlossary::MAX_LENGTH],
            'glossary_seen' => ['nullable', 'array', 'max:'.TranslationGlossary::MAX_ENTRIES],
            'glossary_seen.*' => ['nullable', 'string', 'max:'.TranslationGlossary::MAX_LENGTH],
            'gift_card_amounts' => ['nullable', 'array', 'max:12'],
            'gift_card_amounts.*' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'gift_card_currency_code' => ['nullable', 'string', 'size:3'],
            'gift_card_valid_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'gift_card_payment_method' => ['nullable', 'in:cash,stripe,invoiceninja,payment_url'],
            'existing_sponsors' => ['nullable', 'string', 'json'],
            'sponsor_background_color' => ['nullable', 'string', 'regex:/^(transparent|#[0-9a-fA-F]{6})$/'],
            'new_sponsor_logos.*' => ['image', 'max:2500'],
            'new_sponsor_names.*' => ['nullable', 'string', 'max:100'],
            'new_sponsor_urls.*' => ['nullable', 'url', 'max:500'],
            'new_sponsor_tiers.*' => ['nullable', 'string', 'in:gold,silver,bronze'],
            'custom_labels' => ['nullable', 'array', 'max:30'],
            'custom_labels.*.value' => ['required_with:custom_labels', 'string', 'max:200'],
            'custom_labels.*.value_en' => ['nullable', 'string', 'max:200'],
            'youtube_links' => ['nullable', 'json'],
            'social_links' => ['nullable', 'json'],
            'payment_links' => ['nullable', 'json'],
            'logo_wall_order' => ['nullable', 'string', 'json', 'max:2000'],
            // Tickets > Ticket presets (App\Services\TicketPresets::saveFromSchedule()). Every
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
     * Only a CHANGED slug is checked, mirroring Role::cleanSubdomain()'s documented behaviour:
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
            $stored[(string) $link->url] = UrlUtils::normalizeLinkSlug($link->slug ?? null);
        }

        $groupSlugs = $role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->all();
        $platforms = UrlUtils::getUniquePlatforms();
        $reserved = UrlUtils::reservedPathSlugs();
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
            $ownPlatform = $url !== '' ? UrlUtils::detectPlatform($url) : 'website';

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
