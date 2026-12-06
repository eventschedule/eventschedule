<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Models\Role;
use App\Services\Schedules\DigitalOceanService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** A step of UpdateSchedule: a direct-mode custom domain added to or taken off the hosted app (DigitalOcean), with the schedule's record of how that went. */
final class ProvisionCustomDomain
{
    public function handle(Role $role, $oldCustomDomainHost, $oldCustomDomainMode, $oldCustomDomainStatus): void
    {
        // Handle DigitalOcean custom domain provisioning
        $newCustomDomainHost = $role->custom_domain_host;
        $newCustomDomainMode = $role->custom_domain_mode;
        $doService = app(DigitalOceanService::class);

        if ($doService->isConfigured()) {
            try {
                // Remove the old domain from DO if it was direct mode and the domain/mode changed
                $removeHost = ($oldCustomDomainMode === 'direct' && $oldCustomDomainHost &&
                    ($oldCustomDomainHost !== $newCustomDomainHost || $newCustomDomainMode !== 'direct'))
                    ? $oldCustomDomainHost
                    : null;

                // Add the new domain to DO if direct mode
                $addHost = ($newCustomDomainMode === 'direct' && $newCustomDomainHost &&
                    ($oldCustomDomainHost !== $newCustomDomainHost || $oldCustomDomainMode !== 'direct'
                     || $oldCustomDomainStatus === 'failed'))
                    ? $newCustomDomainHost
                    : null;

                // Both sides go in one spec write. Two separate calls would redeploy the App
                // Platform app twice on a single domain change, with the owner's request held open
                // across both of them.
                if ($removeHost || $addHost) {
                    // Clear any stale cache for the new domain (e.g., previously assigned to a different schedule)
                    foreach (array_filter([$removeHost, $addHost]) as $host) {
                        Cache::forget("custom_domain:{$host}");
                    }

                    $success = $doService->syncDomains(
                        $addHost ? [$addHost] : [],
                        $removeHost ? [$removeHost] : [],
                    );

                    if ($addHost) {
                        $role->update([
                            'custom_domain_status' => $success ? 'pending' : 'failed',
                            'custom_domain_error' => $success ? null : $doService->lastError(),
                        ]);
                    } elseif (! $success) {
                        // Remove-only. Nothing above records the outcome in that case, so a
                        // failed removal was silent: the hostname stayed in the DO app spec
                        // while the owner saw a successful save.
                        \Log::error('Custom domain left in the DO app spec after a remove', [
                            'role_id' => $role->id,
                            'hostname' => $removeHost,
                            'error' => $doService->lastError(),
                        ]);
                    }

                    foreach (array_filter([$removeHost, $addHost]) as $host) {
                        Cache::forget("custom_domain:{$host}");
                    }
                }

                // Clear status and cache if switching away from direct mode
                if ($newCustomDomainMode !== 'direct' && $oldCustomDomainMode === 'direct') {
                    $role->update(['custom_domain_status' => null, 'custom_domain_error' => null]);
                    if ($oldCustomDomainHost) {
                        Cache::forget("custom_domain:{$oldCustomDomainHost}");
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Failed to manage custom domain in DO', [
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
                report($e);
                $role->update([
                    'custom_domain_status' => 'failed',
                    'custom_domain_error' => Str::limit($e->getMessage(), 240),
                ]);
                if ($newCustomDomainHost) {
                    Cache::forget("custom_domain:{$newCustomDomainHost}");
                }
            }
        }
    }
}
