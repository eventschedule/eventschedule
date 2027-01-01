<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Queries\Events\GraphicEvents;
use App\Services\Graphics\GraphicLink;
use App\Services\Graphics\HeaderDesign;
use App\Services\Graphics\HeaderPictures;
use App\Services\Storage\StoredFiles;

/**
 * Save the Events graphic page's settings over the stored ones. The door has checked who asks and
 * the shape of what was sent: a setting that was not sent keeps its stored value.
 */
final class SaveGraphicSettings
{
    public function handle(Role $role, array $sent): ?SaveGraphicSettingsRefused
    {
        $mentionsLink = array_key_exists('link_enabled', $sent);

        // The public link is Enterprise: below it the page does not send the switch, and a
        // request that does changes nothing, so a lapsed plan keeps its address for its return.
        if (! $role->isEnterprise()) {
            unset($sent['link_enabled']);
        }

        if (array_key_exists('events_off', $sent)) {
            $sent['events_off'] = GraphicEvents::leftOutToStore($role, $sent['events_off']);
        }

        // Merge with existing settings to preserve defaults
        $currentSettings = $role->graphic_settings ?? [];
        $newSettings = array_merge($currentSettings, $sent);
        // link_key is the server's: never taken from the request (the door does not validate it).
        $newSettings = $mentionsLink && $role->isEnterprise() ? GraphicLink::settle($newSettings) : $newSettings;

        if ($refused = $this->refuseAnEmailNobodyGets($sent, $newSettings)) {
            return $refused;
        }

        $gone = [];
        if (array_key_exists('header_design', $sent)) {
            // Which pictures the schedule has is the server's (HeaderPictures), and read before the
            // new design takes the old one's place.
            $newSettings['header_design'] = HeaderDesign::clean($role, $sent['header_design']);
            [$newSettings['header_pictures'], $gone] = HeaderPictures::sweep($role, $newSettings['header_design']);
        }

        $role->graphic_settings = $newSettings;
        $role->save();
        array_map(StoredFiles::delete(...), $gone);

        // Only now that the save is in: a refused save above must leave the picture where it is.
        $oldKey = $currentSettings['link_key'] ?? null;
        if ($oldKey !== ($newSettings['link_key'] ?? null)) {
            GraphicLink::close($oldKey);
        }

        GraphicLink::redraw($role);

        return null;
    }

    /**
     * Require recipient_emails when enabled is true. Only when the request is about the email
     * at all: the page leaves these keys out for a schedule whose plan no longer shows the
     * email row, and what is stored there (switched on, perhaps with a legacy day and no
     * send_days) must not refuse a save that only changed the layout.
     */
    private function refuseAnEmailNobodyGets(array $sent, array $newSettings): ?SaveGraphicSettingsRefused
    {
        $isEnabled = $newSettings['enabled'] ?? false;
        $recipientEmails = trim($newSettings['recipient_emails'] ?? '');
        $aboutEmail = array_intersect(['enabled', 'frequency', 'send_days', 'send_day', 'send_hour', 'recipient_emails'], array_keys($sent)) !== [];

        if ($isEnabled && $aboutEmail) {
            // At least one email is valid
            $emailList = array_map('trim', explode(',', $recipientEmails));
            $validEmails = array_filter($emailList, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

            if (empty($validEmails)) {
                return new SaveGraphicSettingsRefused(SaveGraphicSettingsRefused::EMAIL_REQUIRED);
            }

            if (($newSettings['frequency'] ?? null) === 'weekly' && empty($newSettings['send_days'])) {
                return new SaveGraphicSettingsRefused(SaveGraphicSettingsRefused::SEND_DAYS_REQUIRED);
            }
        }

        return null;
    }
}
