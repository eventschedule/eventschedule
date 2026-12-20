<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * What the schedule form's calendar rows start from (Integrations > Google Calendar, Outlook and CalDAV;
 * resources/js/pages/role-edit/calendars.js): the calendars the person signed in has chosen for this
 * schedule, the addresses the rows ask and post to, and their words. A schedule not saved yet has no
 * address of its own, so the resend address is empty and CalDAV's schedule is null there (its Connect
 * then asks for a save first). A team member who is not the owner and has a Google account syncs a
 * calendar of their own: the four keys of that part are there only for them.
 */
final class CalendarsEditor
{
    public function __construct(
        private Role $role,
        private User $viewer,
        private ?string $googleCalendarId,
        private ?string $microsoftCalendarId,
    ) {}

    /** @return array<string, mixed> */
    public function setup(): array
    {
        $saved = $this->role->exists && $this->role->subdomain;
        $memberSync = $this->viewer->id != $this->role->user_id && (bool) $this->viewer->google_token;

        $setup = [
            'userCalendarId' => $this->googleCalendarId ?? '',
            'userMicrosoftCalendarId' => $this->microsoftCalendarId ?? '',
            'googleCalendarsUrl' => url('/google-calendar/calendars'),
            'microsoftCalendarsUrl' => url('/microsoft-calendar/calendars'),
            'forceSyncToGoogleUrl' => $saved ? route('google.calendar.force_sync_to_google', ['subdomain' => $this->role->subdomain]) : '',
            'googleSyncUrl' => url('/google-calendar/sync/'.$this->role->subdomain),
            'caldavSubdomain' => $saved ? $this->role->subdomain : null,
            'caldavTestConnectionUrl' => url('/caldav/test-connection'),
            'caldavDiscoverCalendarsUrl' => url('/caldav/discover-calendars'),
            // The schedule's subdomain is added to these three.
            'caldavSettingsUrl' => url('/caldav/settings').'/',
            'caldavSyncDirectionUrl' => url('/caldav/sync-direction').'/',
            'caldavDisconnectUrl' => url('/caldav/disconnect').'/',
            'memberGoogleSyncOn' => $memberSync,
            't' => [
                'select_a_calendar_u' => __('messages.select_a_calendar'),
                'main_calendar_suffix_u' => __('messages.main_calendar_suffix'),
                'no_calendars_available_u' => __('messages.no_calendars_available'),
                'error_loading_calendars_u' => __('messages.error_loading_calendars'),
                'google_calendar_not_connected_u' => __('messages.google_calendar_not_connected'),
                'access_denied_calendar_u' => __('messages.access_denied_calendar'),
                'microsoft_calendar_not_connected_u' => __('messages.microsoft_calendar_not_connected'),
                'access_denied_microsoft_calendar_u' => __('messages.access_denied_microsoft_calendar'),
                'google_force_resync_save_first_u' => __('messages.google_force_resync_save_first'),
                'google_force_resync_confirm_u' => __('messages.google_force_resync_confirm'),
                'syncing_u' => __('messages.syncing'),
                'sync_error_u' => __('messages.sync_error'),
                'sync_error' => __('messages.sync_error'),
                'fill_all_fields_u' => __('messages.fill_all_fields'),
                'caldav_https_required_u' => __('messages.caldav_https_required'),
                'testing_u' => __('messages.testing'),
                'test_connection_u' => __('messages.test_connection'),
                'connection_successful_u' => __('messages.connection_successful'),
                'connection_failed_u' => __('messages.connection_failed'),
                'no_calendars_found_u' => __('messages.no_calendars_found'),
                'error_discovering_calendars_u' => __('messages.error_discovering_calendars'),
                'save_schedule_first_u' => __('messages.save_schedule_first'),
                'connecting_u' => __('messages.connecting'),
                'connect_u' => __('messages.connect'),
                'caldav_settings_saved_u' => __('messages.caldav_settings_saved'),
                'failed_to_save_settings_u' => __('messages.failed_to_save_settings'),
                'sync_direction_updated_u' => __('messages.sync_direction_updated'),
                'confirm_disconnect_caldav_u' => __('messages.confirm_disconnect_caldav'),
                'disconnecting_u' => __('messages.disconnecting'),
                'disconnect_u' => __('messages.disconnect'),
                'failed_to_disconnect_u' => __('messages.failed_to_disconnect'),
            ],
        ];

        if ($memberSync) {
            $setup += [
                'memberGoogleCalendarsUrl' => url('/google-calendar/calendars'),
                // Set as the member's list's markup, so the words are escaped as the page printed them.
                'noSyncOption' => '<option value="">'.e(__('messages.no_sync')).'</option>',
                'errorLoadingCalendarsOption' => '<option value="">'.e(__('messages.error_loading_calendars')).'</option>',
                'memberSyncUrl' => url('/google-calendar/member-sync/'.$this->role->subdomain),
            ];
        }

        return $setup;
    }
}
