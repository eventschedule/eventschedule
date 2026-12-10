<?php

namespace App\Services\Schedules;

use App\Actions\Schedules\ScheduleForm;
use App\Models\Role;
use App\Models\RoleUser;
use App\Services\Promotions\Stay22Service;

/**
 * What a schedule save may not change, put back before UpdateSchedule fills the schedule from
 * the form (RoleUpdateRequest::toInput() runs it over the posted fields first): what demo mode holds, a calendar direction
 * drawn before it changed, what the plan does not include, a list whose marker says it was not on
 * the page, what is the owner's alone, and the columns no form posts. Moved verbatim out of the top of update()
 * (docs/REFACTOR_PLAN.md, S2.2), with the stored-mail-password check that update() and the Test
 * email button both ask. Static, like the helpers of S1.2: a group of rules, not an Action.
 */
final class ScheduleSaveGuard
{
    /**
     * Columns of a schedule that only the server writes. They are fillable for the code that sets
     * them by hand, and update() fills from the whole request, which every member who may edit
     * the schedule can post: the state of the custom domain's verification (which is what makes a
     * domain route to the schedule), the notification counters, the credentials of the CalDAV
     * server its events are synced to (CalDAVController takes those from the owner, over https,
     * after testing them), the import list, which is rebuilt from import_urls through a check of
     * each address, and the event graphics settings, which decide who is mailed and how often and
     * are saved by SaveGraphicSettings after it has checked them. sponsor_logos and
     * the geocode columns are held elsewhere.
     */
    public const SERVER_OWNED_FIELDS = [
        'custom_domain_host',
        'custom_domain_status',
        'custom_domain_error',
        'last_notified_request_count',
        'last_notified_poll_option_count',
        'caldav_settings',
        'import_config',
        'graphic_settings',
    ];

    /**
     * Rewrites the form's fields in place, as the prelude always did to the request, and saves
     * nothing: RoleUpdateRequest::toInput() calls it before any typed field is
     * read, so the input is what it leaves.
     */
    public static function apply(ScheduleForm $form, Role $role, bool $isOwner, bool $demoMode): void
    {
        // Demo mode restrictions - prevent changes to sensitive settings
        if ($demoMode) {
            self::keepDemoSettings($form, $role);
        }

        // A calendar row posts the direction it was drawn with (role/partials/calendar-publish-
        // switch). When that is what is posted, the owner left the radios alone, and a direction
        // that changed since the page was opened (the operator paused reading, a transfer stopped
        // it) stays as it is: a tab left open must not start reading the calendar again.
        foreach (['google' => 'sync_direction', 'microsoft' => 'microsoft_sync_direction', 'caldav' => 'caldav_sync_direction'] as $provider => $field) {
            if ($form->has("{$provider}_direction_rendered") && $form->has($field)
                && (string) $form->input($field) === (string) $form->input("{$provider}_direction_rendered")
                && (string) $role->{$field} !== (string) $form->input("{$provider}_direction_rendered")) {
                $form->merge([$field => $role->{$field}]);
            }
        }

        // Guard custom_css behind Pro plan
        if (! $role->isPro()) {
            $form->merge(['custom_css' => $role->custom_css]);
        }

        // Custom fields and custom labels are Pro too, and each is rebuilt by its own block
        // below, which runs on Pro when the list was on the page (it posts a marker beside
        // itself). Both columns are fillable, so anywhere that block does not run - another plan,
        // or a post without the marker - the posted array used to be kept exactly as it came.
        if (! $role->isPro() || ! $form->has('event_custom_fields_submitted')) {
            $form->merge(['event_custom_fields' => $role->event_custom_fields]);
        }
        if (! $role->isPro() || ! $form->has('custom_labels_submitted')) {
            $form->merge(['custom_labels' => $role->custom_labels]);
        }
        // The same for the two other lists a block below tidies only when its marker says the list
        // was on the page: without the marker the posted array was filled in and kept as it came.
        if (! $form->boolean('approved_subdomains_submitted')) {
            $form->merge(['approved_subdomains' => $role->approved_subdomains]);
        }
        if (! $form->boolean('event_categories_submitted')) {
            $form->merge(['event_categories' => $role->event_categories]);
        }

        // The CalDAV connection belongs to the owner (CalDAVController refuses anyone else), and
        // so does the direction it syncs in: the radios are on the page for every member.
        // The same goes for what a deleted calendar event does here ("delete it too" removes
        // events), which sits beside those radios.
        if (! $isOwner) {
            $form->merge([
                'caldav_sync_direction' => $role->caldav_sync_direction,
                'calendar_delete_action' => $role->calendar_delete_action,
            ]);
        }

        // A curator schedule's page has no "default curator schedules", and the block further
        // down that checks the posted ids is skipped for one: without this they were stored as
        // posted, and new events were added to whatever they named.
        if ($role->isCurator()) {
            $form->merge(['default_curator_ids' => $role->default_curator_ids]);
        }

        // sponsor_logos is fillable, but no form posts it on any plan: the sponsor block at the end
        // of this method rebuilds it from existing_sponsors, and deletes every logo the rebuilt list
        // drops from the stored one. A posted sponsor_logos was filled and saved before that block
        // ran, so it became the stored list, and any filename in it - another schedule's logo - was
        // deleted as an orphan.
        $form->merge(['sponsor_logos' => $role->sponsor_logos]);

        // Guard sponsor logos behind Pro plan
        if (! $role->isPro()) {
            $form->merge([
                'sponsor_background_color' => $role->sponsor_background_color,
            ]);
            $form->removeFile('new_sponsor_logos'); // the sponsor step asks for Pro itself too
        }

        // Guard feedback settings behind Pro plan
        if (! $role->isPro()) {
            $form->merge([
                'feedback_enabled' => $role->feedback_enabled,
                'feedback_delay_hours' => $role->feedback_delay_hours,
                'feedback_public' => $role->feedback_public,
            ]);
        }

        // Guard carpool_enabled behind Pro plan
        if (! $role->isPro()) {
            $form->merge(['carpool_enabled' => $role->carpool_enabled]);
        }

        // Guard the Stay22 fields behind the instance-level switch. The fields are only
        // rendered when the operator has enabled the integration, and the save below is
        // fill($form->all()) rather than validated(), so without this a hand-crafted POST
        // could store them on an install that never opted in. Restoring the stored values
        // (rather than nulling them) means an owner's choice survives an operator toggling
        // the integration off and back on.
        if (! Stay22Service::isEnabled()) {
            $form->merge([
                'stay22_enabled' => $role->stay22_enabled,
                'stay22_aid' => $role->stay22_aid,
            ]);
        }

        // Normalize gift card denominations (unique, positive, sorted). The marker says the list
        // was on the page: with every amount taken off nothing else is posted, and the stored
        // list used to stay as it was while the page showed it empty.
        if ($form->has('gift_card_amounts') || $form->boolean('gift_card_amounts_submitted')) {
            $form->merge([
                'gift_card_amounts' => collect($form->input('gift_card_amounts', []))
                    ->map(fn ($amount) => round((float) $amount, 2))
                    ->filter(fn ($amount) => $amount > 0)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all(),
            ]);
        }

        // Guard gift card settings behind Pro plan
        if (! $role->isPro()) {
            $form->merge([
                'gift_cards_enabled' => $role->gift_cards_enabled,
                'gift_card_amounts' => $role->gift_card_amounts,
                'gift_card_currency_code' => $role->gift_card_currency_code,
                'gift_card_valid_days' => $role->gift_card_valid_days,
                'gift_card_payment_method' => $role->gift_card_payment_method,
            ]);
        }

        // Guard banner behind Pro plan
        if (! $role->isPro()) {
            $form->merge([
                'banner_enabled' => $role->banner_enabled,
                'banner_on_event_pages' => $role->banner_on_event_pages,
                'banner_message' => $role->banner_message,
                'banner_message_en' => $role->banner_message_en,
            ]);
        }

        // Guard custom_domain behind Enterprise plan
        if (! $role->isEnterprise()) {
            $form->merge([
                'custom_domain' => $role->custom_domain,
                'custom_domain_mode' => $role->custom_domain_mode,
            ]);
        }
    }

    /**
     * The demo account's save (apply()): the settings a visitor must not change put back as stored,
     * and no pictures taken.
     */
    private static function keepDemoSettings(ScheduleForm $form, Role $role): void
    {
        // Put the sensitive fields back as stored
        $form->merge([
            'language_code' => $role->language_code,
            'translation_language_code' => $role->translation_language_code,
            'timezone' => $role->timezone,
            'new_subdomain' => $role->subdomain,
            'custom_domain' => $role->custom_domain,
            'custom_css' => $role->custom_css,
            'google_calendar_id' => RoleUser::where('role_id', $role->id)->where('user_id', $role->user_id)->first()?->google_calendar_id,
            'sync_direction' => $role->sync_direction,
            'caldav_sync_direction' => $role->caldav_sync_direction,
            'email_settings' => null,
            // Adding a source rewrites thousands of event links, which is exactly the
            // kind of change demo mode exists to prevent.
            'source_schedules_submitted' => 0,
        ]);
        // No pictures from the demo account. `$request->files->remove()` never took effect here
        // (allFiles() had already been read) and named the wrong header and background keys.
        array_map($form->removeFile(...), ['profile_image', 'header_image_url', 'background_image_url', 'new_sponsor_logos']);
    }

    /**
     * The stored mail password belongs to the server it was typed for. A save or a test that names
     * another server, port, sign-in name or encryption while leaving the password as the masked
     * placeholder (or leaving it out) would send that password to wherever the new values point,
     * and every member who may edit the schedule can post this form.
     */
    public static function mailServerMovedWithoutPassword(array $stored, array $submitted): bool
    {
        if (empty($stored['password'])) {
            return false;
        }

        $typed = trim((string) ($submitted['password'] ?? ''));

        if ($typed !== '' && $typed !== str_repeat('•', 10)) {
            return false;
        }

        foreach (['host', 'port', 'username', 'encryption'] as $key) {
            if (array_key_exists($key, $submitted) && (string) $submitted[$key] !== (string) ($stored[$key] ?? '')) {
                return true;
            }
        }

        return false;
    }
}
