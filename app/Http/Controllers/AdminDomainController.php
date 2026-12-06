<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Schedules\DigitalOceanService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminDomainController extends Controller
{
    /**
     * Admin domains management page.
     */
    public function domains(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $query = Role::whereNotNull('custom_domain');

        if ($search = $request->input('search')) {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('subdomain', 'like', "%{$search}%")
                    ->orWhere('custom_domain', 'like', "%{$search}%")
                    ->orWhere('custom_domain_host', 'like', "%{$search}%");
            });
        }

        if ($mode = $request->input('mode')) {
            $query->where('custom_domain_mode', $mode);
        }

        if ($status = $request->input('status')) {
            $query->where('custom_domain_status', $status);
        }

        $roles = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        // Statistics
        $totalCustomDomains = Role::whereNotNull('custom_domain')->count();
        $directCount = Role::where('custom_domain_mode', 'direct')->count();
        $activeCount = Role::where('custom_domain_mode', 'direct')->where('custom_domain_status', 'active')->count();
        $pendingCount = Role::where('custom_domain_mode', 'direct')->where('custom_domain_status', 'pending')->count();

        // Fetch live DO statuses for direct-mode domains on this page
        $doStatuses = [];
        $doService = app(DigitalOceanService::class);
        if ($doService->isConfigured()) {
            try {
                $doStatuses = $doService->getAppDomains();
            } catch (\Exception $e) {
                Log::error('Failed to fetch DO domain statuses', ['error' => $e->getMessage()]);
            }
        }

        return view('admin.domains', compact(
            'roles',
            'totalCustomDomains',
            'directCount',
            'activeCount',
            'pendingCount',
            'doStatuses',
        ));
    }

    /**
     * Re-provision a custom domain in DigitalOcean.
     */
    public function domainReprovision(Role $role)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (! $role->custom_domain_host || $role->custom_domain_mode !== 'direct') {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $doService = app(DigitalOceanService::class);
        if (! $doService->isConfigured()) {
            return redirect()->back()->with('error', 'DigitalOcean service not configured.');
        }

        // One spec write, not a remove followed by an add: each one redeploys the App Platform app,
        // and the second used to run while the container serving this very request was being
        // replaced, which is what answered the admin with a 503.
        $success = $doService->syncDomains([$role->custom_domain_host]);

        try {
            $role->update([
                'custom_domain_status' => $success ? 'pending' : 'failed',
                'custom_domain_error' => $success ? null : $doService->lastError(),
            ]);
            Cache::forget("custom_domain:{$role->custom_domain_host}");

            AuditService::log(AuditService::ADMIN_DOMAIN_REPROVISION, auth()->id(), 'Role', $role->id, null, null, "Re-provisioned domain: {$role->custom_domain_host}");
        } catch (QueryException $e) {
            // The DigitalOcean side may well have succeeded; app:sync-domain-statuses reconciles
            // the stored status either way. Never surface the driver's message.
            report($e);

            return redirect()->back()->with('error', __('messages.reprovision_failed'));
        }

        if (! $success) {
            return redirect()->back()->with('error', __('messages.reprovision_failed'));
        }

        // Nothing to write means the domain was already registered, so re-provisioning cannot move
        // it along. Say that instead of implying work happened: from here the fix is a DNS check,
        // or Remove followed by adding it back.
        if ($doService->lastWasNoop()) {
            return redirect()->back()->with('success', __('messages.reprovision_already_registered'));
        }

        return redirect()->back()->with('success', __('messages.reprovision_success'));
    }

    /**
     * Remove a custom domain from DigitalOcean.
     */
    public function domainRemove(Role $role)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (! $role->custom_domain_host) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $hostname = $role->custom_domain_host;

        $doService = app(DigitalOceanService::class);
        if ($doService->isConfigured() && $role->custom_domain_mode === 'direct') {
            // The bool is the only failure signal there is. syncDomains() catches
            // LockTimeoutException and \Exception internally - including getApp()'s
            // RuntimeException - and returns false, so the try/catch this used to rely on was
            // unreachable. Discarding it meant a failed removal nulled every custom_domain*
            // column and flashed success while the hostname stayed live in the DO app spec,
            // with nothing left in the database pointing at it to retry from.
            if (! $doService->removeDomain($hostname)) {
                Log::error('Failed to remove domain from DO', [
                    'role_id' => $role->id,
                    'hostname' => $hostname,
                    'error' => $doService->lastError(),
                ]);

                $role->forceFill(['custom_domain_status' => 'failed'])->save();

                return redirect()->back()->with('error', __('messages.domain_remove_failed'));
            }
        }

        $role->update([
            'custom_domain' => null,
            'custom_domain_mode' => null,
            'custom_domain_host' => null,
            'custom_domain_status' => null,
            'custom_domain_error' => null,
        ]);

        Cache::forget("custom_domain:{$hostname}");

        AuditService::log(AuditService::ADMIN_DOMAIN_REMOVE, auth()->id(), 'Role', $role->id, null, null, "Removed domain: {$hostname}");

        return redirect()->back()->with('success', __('messages.domain_removed'));
    }
}
