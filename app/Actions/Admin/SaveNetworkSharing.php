<?php

namespace App\Actions\Admin;

use App\Models\Setting;
use App\Services\Admin\AuditService;
use App\Services\Federation\FederationService;
use App\Utils\UrlUtils;

/**
 * An install's platform admin saves the network card of /admin/settings: sharing with the network
 * switched on or off, the contact address, and the admin's own undecided schedules ticked to list.
 * Switching on introduces the install to the network (and drops a withdrawal still queued), a new
 * address is sent again, switching off takes every listing down; the setting is saved whatever the
 * network answers, and the change is logged. Moved from AdminSettingsController::updateSettings()
 * with its body unchanged but for what the door now passes in (docs/REFACTOR_PLAN.md, lane 14h);
 * the door words the outcome.
 */
final class SaveNetworkSharing
{
    public function handle(SaveNetworkSharingInput $input): SaveNetworkSharingOutcome
    {
        $federation = app(FederationService::class);
        $wasEnabled = (bool) Setting::get('federation_enabled');
        $nowEnabled = $input->enabled;
        $newEmail = trim((string) $input->contactEmail);
        $statusBefore = $federation->status();

        Setting::set('federation_enabled', $nowEnabled ? '1' : null);
        Setting::set('federation_contact_email', $input->contactEmail);

        if ($nowEnabled && ! $wasEnabled) {
            // A withdrawal still queued from an earlier "off" is moot now, and left in
            // place the next run would take every listing down and send it all again.
            Setting::set('federation_withdraw_pending', null);

            // Introduce this install the moment the operator opts in, so the
            // registration is already queued for review before the first push runs.
            try {
                $federation->register();
            } catch (\Throwable $e) {
                report($e);
            }
        } elseif ($nowEnabled && $federation->registrationIsStale()) {
            // The address otherwise only travels when sharing is switched on, so an
            // operator who adds one later could never hear that they were approved.
            // Compared against what the network last accepted, not the value saved here,
            // so an earlier attempt that never arrived is sent again too (and the hourly
            // run keeps trying). register() is safe to repeat: it is signed, and the
            // network only fills in what it is sent.
            try {
                $federation->register();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // The operator's own schedules, ticked on this card. Listed after the switch is
        // on, which listSchedulesFor() checks, and only from the set the card offered.
        $listed = collect();
        if ($nowEnabled && ! $input->demoMode) {
            $offered = $federation->ownedUndecidedSchedules($input->admin)->pluck('id')->flip();
            $ticked = collect($input->listSchedules)
                ->map(fn ($hash) => (int) UrlUtils::decodeId($hash))
                ->filter(fn ($id) => $id && isset($offered[$id]))
                ->values()
                ->all();

            $listed = $federation->listSchedulesFor($input->admin, $ticked);
        }

        // And take everything down the moment they opt out. Turning the switch off
        // stops the hourly run, which is also what would have told the nexus to
        // drop the listings - so without this they stay published until each event
        // expires on its own. The setting is already cleared above whatever
        // happens here: the operator's decision does not wait on the network.
        if ($wasEnabled && ! $nowEnabled) {
            try {
                $federation->withdraw();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            $input->admin->id,
            null,
            null,
            ['federation_enabled' => $wasEnabled],
            ['federation_enabled' => $nowEnabled, 'listed_schedules' => $listed->count()],
            'Updated network sharing settings',
        );

        return new SaveNetworkSharingOutcome($wasEnabled, $nowEnabled, $newEmail, $statusBefore, $federation->status(), $listed);
    }
}
