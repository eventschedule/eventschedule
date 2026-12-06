<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\CuratorSourceService;
use App\Services\GuestPages\ListWording;
use App\Services\Links\ShortLinks;
use App\Utils\UrlUtils;

/**
 * Fields of the schedule form that a save writes by hand rather than by fill() (CreateSchedule
 * and UpdateSchedule): the list wording, the import form's fields, the booking form, the link lists and
 * the schedules events are imported from. Moved verbatim from RoleController (S2.3(b)), so
 * saveEventSources() still asks auth() for the member its audit rows name.
 */
final class ScheduleFormFields
{
    /**
     * "Event list wording" (Style, Events; App\Services\GuestPages\ListWording): how the schedule's list
     * words each event. Kept in graphic_settings, which no fill reaches (SERVER_OWNED_FIELDS), so it
     * is written here, by key, and only from a save whose form carried the field: absent is not
     * "standard". A wording of the list's own is kept when another choice is made, so choosing it
     * again brings it back.
     */
    public static function applyListWording(Role $role, $request): void
    {
        if (! $request->boolean('list_wording_submitted')) {
            return;
        }

        $mode = $request->input('list_wording');
        $settings = $role->graphic_settings ?? [];
        $settings['list_wording'] = in_array($mode, ListWording::MODES, true) ? $mode : 'standard';
        $settings['list_template'] = mb_substr(str_replace("\r\n", "\n", (string) $request->input('list_template', '')), 0, 2000);
        $role->graphic_settings = $settings;
    }

    /**
     * The AI import form's optional fields (Settings > New events): which ones it shows, and which of
     * those a submitter must fill in. Only when the section was on the page.
     */
    public static function applyImportFormFields($request, Role $role): void
    {
        if (! $request->has('import_fields')) {
            return;
        }

        $fields = [];
        $required = [];
        foreach (['short_description', 'description', 'ticket_price', 'coupon_code', 'registration_url', 'category_id', 'group_id'] as $field) {
            $fields[$field] = (bool) $request->input('import_fields.'.$field);
            $required[$field] = (bool) $request->input('required_fields.'.$field);
        }

        $importConfig = $role->import_config;
        $importConfig['fields'] = $fields;
        $importConfig['required_fields'] = $required;
        $role->import_config = $importConfig;
    }

    /**
     * The booking form options (Engagement > Requests): which default fields a visitor must fill in,
     * and whether the form offers Online.
     *
     * Gated on the section's sentinel, so a save from anywhere that does not render it leaves the
     * stored options alone. A key that was not posted keeps its stored value - the Location row is
     * not rendered on a venue, where it can never apply.
     */
    public static function applyBookingFormConfig($request, Role $role): void
    {
        if (! $request->boolean('booking_form_submitted')) {
            return;
        }

        $current = (new BookingForm($role))->bookingFormConfig();
        $submitted = $request->input('booking_required_fields');
        $submitted = is_array($submitted) ? $submitted : [];

        $required = [];
        foreach (Role::BOOKING_FORM_REQUIRABLE_FIELDS as $field) {
            $required[$field] = array_key_exists($field, $submitted)
                ? filter_var($submitted[$field], FILTER_VALIDATE_BOOLEAN)
                : $current['required_fields'][$field];
        }

        if ($role->isVenue()) {
            $required['location'] = false;
        }

        $role->booking_form_config = [
            'required_fields' => $required,
            'allow_online' => $request->has('booking_allow_online')
                ? $request->boolean('booking_allow_online')
                : $current['allow_online'],
            'ask_phone' => $request->has('booking_ask_phone')
                ? $request->boolean('booking_ask_phone')
                : $current['ask_phone'],
        ];
    }

    /**
     * @param  bool  $withSlugs  normalize the optional custom short-link slug (social links only)
     */
    public static function sanitizeLinksJson($value, bool $withSlugs = false)
    {
        $links = json_decode($value ?? '');

        if (! is_array($links)) {
            return null;
        }

        $links = array_values(array_filter($links, function ($link) {
            return $link && isset($link->url) && $link->url !== '';
        }));

        if ($withSlugs) {
            foreach ($links as $link) {
                // Scratch field added by RoleUpdateRequest so a slug that normalizes away to
                // nothing is still reportable. It must never reach the column.
                unset($link->slug_input);

                // Kept off the page (Role::isShownSocialLink()): stored only as `true`, so a link
                // that is shown stays byte-identical to how it was stored before the switch.
                if (empty($link->hidden)) {
                    unset($link->hidden);
                } else {
                    $link->hidden = true;
                }

                if (! isset($link->slug)) {
                    continue;
                }

                // RoleUpdateRequest has already normalized and validated these; this is the
                // belt-and-braces pass so no other caller can land an unnormalized slug in the
                // column. An empty result drops the key rather than storing "", which keeps an
                // untouched link byte-identical to how it was stored before this feature.
                $slug = ShortLinks::normalizeLinkSlug(is_string($link->slug) ? $link->slug : null);

                if ($slug === '') {
                    unset($link->slug);
                } else {
                    $link->slug = $slug;
                }
            }
        }

        return $links ? json_encode($links) : null;
    }

    /**
     * Persist the curator's event sources and relink its calendar.
     *
     * Adding a source can move thousands of event_role rows, so this both audit-logs each
     * change and leans on CuratorSourceService's set queries rather than looping rows.
     */
    public static function saveEventSources(Role $role, $request): void
    {
        if (! $request->boolean('source_schedules_submitted') || ! $role->isCurator()) {
            return;
        }

        $subdomains = array_map('trim', (array) $request->input('source_schedules', []));
        $groups = (array) $request->input('source_groups', []);

        $ownGroupIds = $role->groups()->pluck('id')->all();
        $desired = [];

        // The count is bounded by RoleUpdateRequest so an over-long list is refused outright
        // rather than trimmed here, where the user would get no feedback.
        foreach ($subdomains as $index => $subdomain) {
            if ($subdomain === '') {
                continue;
            }

            $source = Role::subdomain($subdomain)->where('is_deleted', false)->first();

            // Only talent and venue schedules, and never the curator itself: a curator
            // pulling from a curator would chain one aggregation onto another.
            if (! $source || $source->id === $role->id || ! in_array($source->type, ['talent', 'venue'])) {
                continue;
            }

            $groupId = ! empty($groups[$index]) ? UrlUtils::decodeId($groups[$index]) : null;

            $desired[$source->id] = in_array($groupId, $ownGroupIds) ? $groupId : null;
        }

        $existing = $role->sources()->get()->keyBy('source_role_id');

        foreach ($existing as $sourceRoleId => $source) {
            if (! array_key_exists($sourceRoleId, $desired)) {
                $source->delete();
                AuditService::log('source.removed', auth()->id(), 'Role', $role->id, ['source_role_id' => $sourceRoleId], null);
            }
        }

        $curatorSources = app(CuratorSourceService::class);

        foreach ($desired as $sourceRoleId => $groupId) {
            $current = $existing->get($sourceRoleId);

            if (! $current) {
                $role->sources()->create(['source_role_id' => $sourceRoleId, 'group_id' => $groupId]);
                AuditService::log('source.added', auth()->id(), 'Role', $role->id, null, ['source_role_id' => $sourceRoleId]);
            } elseif ($current->group_id != $groupId) {
                $current->update(['group_id' => $groupId]);
                // Existing links keep the old sub-schedule unless they are moved explicitly.
                $curatorSources->refileSource($role, $sourceRoleId, $groupId);
            }
        }

        // pruneDeclined: editing the source list is the one moment a per-event removal should be
        // cleared, so re-adding a source restores everything it covers. Events still covered by a
        // remaining source are unaffected - they never become ineligible.
        $curatorSources->reconcile($role, null, true);
    }
}
