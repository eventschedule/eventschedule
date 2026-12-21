<?php

namespace App\Http\Controllers;

use App\Exceptions\BillingCancellationException;
use App\Http\Requests\AdminPlanUpdateRequest;
use App\Http\Requests\AdminScheduleDetailsRequest;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Demo\DemoService;
use App\Services\Plans\GrantedNewSchedules;
use App\Services\Schedules\ScheduleDeletionService;
use App\Services\Schedules\Subdomains;
use App\Services\Schedules\SubdomainUnavailableException;
use App\Utils\UrlUtils;
use App\View\Admin\SchedulesPage;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminScheduleController extends Controller
{
    public function schedules(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $filters = [
            'owner' => $request->input('owner'),
            'search' => $request->input('search'),
            'plan_type' => $request->input('plan_type'),
            'status' => $request->input('status'),
            'source' => $request->input('source'),
            'verification' => $request->input('verification'),
        ];

        return view('admin.schedules', (new SchedulesPage)->load($filters));
    }

    /**
     * Show the edit form for a role.
     */
    public function editSchedule($roleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $decodedId = UrlUtils::decodeId($roleId);
        $role = Role::with('user', 'subscriptions')->findOrFail($decodedId);

        // Whether the schedule's original name is spoken for now. Restore can only reclaim it when
        // nothing holds it - which is the expected outcome of a release that did its job - so the
        // card says which of the two will happen BEFORE the admin clicks.
        $originalTaken = $role->subdomain_before_delete
            && Role::where('subdomain', $role->subdomain_before_delete)->where('id', '!=', $role->id)->exists();

        return view('admin.schedules-edit', compact('role', 'originalTaken'));
    }

    /**
     * Update a role's plan.
     */
    public function updateSchedule(AdminPlanUpdateRequest $request, $roleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        // Plans exist only on a hosted install: off it actualPlanTier() is enterprise for every
        // schedule, so what this saves would be read by nothing.
        abort_unless(config('app.hosted'), 404);

        $decodedId = UrlUtils::decodeId($roleId);
        $role = Role::findOrFail($decodedId);

        $validated = $request->validated();

        $oldValues = [
            'plan_type' => $role->plan_type,
            'plan_term' => $role->plan_term,
            'plan_expires' => $role->plan_expires,
            'plan_source' => $role->plan_source,
        ];

        $role->plan_type = $validated['plan_type'];
        $role->plan_term = $validated['plan_term'] ?? 'year';
        $role->plan_expires = $validated['plan_expires'];

        // Record that this paid plan was granted by hand rather than bought, which is what makes
        // the guest footer carry the Event Schedule credit.
        //
        // Two guards. The subscription check keeps editing a paying customer's plan_term from
        // labelling them as comped. The isDirty check keeps a re-save that leaves the plan alone
        // from converting a referral reward into an admin grant, which would put the credit on a
        // plan the owner earned rather than one we gave away. An admin who actually moves the
        // plan is granting it, so that case does claim it.
        // Untagged rows are also claimed, so the migration's fail-closed backfill can be corrected
        // by re-saving the plan here.
        if ($validated['plan_type'] === 'free' || $role->hasActiveSubscription()) {
            $role->plan_source = null;
        } elseif ($role->isDirty(['plan_type', 'plan_expires']) || $role->plan_source === null) {
            $role->plan_source = 'admin';
        }

        $role->save();
        $this->grantOwnersNewSchedules($request, $role);
        $this->auditPlanUpdate($role, $oldValues);

        return redirect()->route('admin.schedules')->with('success', 'Plan updated successfully for '.$role->name.'.');
    }

    /** The plan card's save, in the audit log: what the plan was and what it is now. */
    private function auditPlanUpdate(Role $role, array $oldValues): void
    {
        AuditService::log(
            AuditService::ADMIN_PLAN_UPDATE,
            auth()->id(),
            'App\\Models\\Role',
            $role->id,
            $oldValues,
            [
                'plan_type' => $role->plan_type,
                'plan_term' => $role->plan_term,
                'plan_expires' => $role->plan_expires,
                'plan_source' => $role->plan_source,
                'owner_new_schedule_plan' => $role->user?->new_schedule_plan,
            ],
            "Plan updated for {$role->subdomain}",
        );
    }

    /**
     * The plan card's switch: every schedule the owner makes from now on starts on this plan,
     * given away (GrantedNewSchedules). Only a card that showed the switch sends it, and a free
     * plan, or a schedule somebody pays for, gives nothing.
     */
    private function grantOwnersNewSchedules(AdminPlanUpdateRequest $request, Role $role): void
    {
        if (! $request->has('owner_new_schedules') || ! $role->user) {
            return;
        }

        $give = $request->boolean('owner_new_schedules') && ! $role->hasActiveSubscription();
        GrantedNewSchedules::setFor($role->user, $give ? $role->plan_type : null);
    }

    /**
     * Mark a schedule deleted and release its subdomain, so a newer schedule can take the name.
     *
     * Also the way to clear the backlog: rows that ApiScheduleController::destroy(),
     * RoleFollowController::unfollow(), bulkUnfollow() and MergeSchedule soft-deleted WITHOUT renaming
     * are already is_deleted and still hold their names, so the handler tolerates one and simply
     * releases it. The button reads "Release subdomain" in that case.
     *
     * There is deliberately no bulk backfill of that population. It would rename rows
     * MergeSchedule created, and the merge UI can still revive a merged-away venue
     * (RoleMergeController::mergeVenuesGroup), so renaming them behind the operator's back changes
     * what those flows restore - and a bulk rename touches FEDERATION_FIELDS on every row at
     * once. Each release is a visible, per-name decision instead.
     */
    public function markScheduleDeleted($roleId, ScheduleDeletionService $deletions)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::findOrFail(UrlUtils::decodeId($roleId));

        // editSchedule() finds by id, so a hand-crafted hash reaches the demo schedule even
        // though adminListable() hides it from the list - and renaming it would break
        // DemoService::DEMO_ROLE_SUBDOMAIN, which is hardcoded in that scope.
        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $original = $role->subdomain;

        try {
            $deletions->markDeleted($role, auth()->id());
        } catch (SubdomainUnavailableException $e) {
            return redirect()->back()->with('error', __('messages.subdomain_taken'));
        } catch (BillingCancellationException $e) {
            report($e);

            return redirect()->back()->with('error', __('messages.delete_subscription_cancel_failed'));
        }

        return redirect()->route('admin.schedules.edit', ['role' => $role->encodeId()])
            ->with('success', __('messages.schedule_marked_deleted', ['subdomain' => $original]));
    }

    /**
     * Undo a mark-deleted, reclaiming the original subdomain when nothing else has taken it.
     */
    public function restoreSchedule($roleId, ScheduleDeletionService $deletions)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::findOrFail(UrlUtils::decodeId($roleId));

        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        try {
            $result = $deletions->restore($role, auth()->id());
        } catch (SubdomainUnavailableException $e) {
            return redirect()->back()->with('error', __('messages.subdomain_taken'));
        }

        // The restore SUCCEEDED either way, so both branches flash success. Losing the original
        // name is the expected outcome of a release that did its job, not a failure.
        $message = $result['reclaimed']
            ? __('messages.schedule_restored', ['subdomain' => $result['subdomain']])
            : __('messages.schedule_restored_under_new_subdomain', [
                'subdomain' => $result['subdomain'],
                'original' => $result['original'],
            ]);

        return redirect()->route('admin.schedules.edit', ['role' => $role->encodeId()])
            ->with('success', $message);
    }

    /**
     * Edit a schedule's identity: name, subdomain and contact details.
     *
     * The subdomain change here is validate-and-REJECT, not cleanSubdomain()'s silent rewrite.
     * That rewrite is right for an owner - it rescues a name typed in Hebrew - but an operator
     * typing an exact name on purpose should be told when it is reserved rather than handed
     * Str::random(8). See AdminScheduleDetailsRequest.
     */
    public function updateScheduleDetails(AdminScheduleDetailsRequest $request, $roleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::findOrFail(UrlUtils::decodeId($roleId));

        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $validated = $request->validated();

        $oldValues = [
            'name' => $role->name,
            'subdomain' => $role->subdomain,
            'email' => $role->email,
            'phone' => $role->phone,
        ];

        $role->name = $validated['name'];

        // array_key_exists, not ??: both fields are nullable, so a SUBMITTED but empty box arrives
        // as null and must clear the value, while a field the request never carried must be left
        // alone. `?? null` conflates the two and silently wipes a stored address or number - and
        // for phone that also drops phone_verified_at through the updating hook.
        if (array_key_exists('email', $validated)) {
            $role->email = $validated['email'];
        }

        if (array_key_exists('phone', $validated)) {
            $role->phone = $validated['phone'];
        }

        $renamedFrom = null;
        if ($validated['new_subdomain'] !== $role->subdomain) {
            $renamedFrom = $role->subdomain;
            $role->subdomain = $validated['new_subdomain'];
        }

        try {
            // One transaction, so a rename cannot commit while the approve-list rewrite that keeps
            // it honest fails half way - which would leave curators still auto-accepting the OLD
            // name, ready to hand that trust to whoever claims it next. Safe to hold now that
            // rewriteApprovedSubdomainReferences() writes through the query builder and fires no
            // model events (and so makes no geocoding call).
            DB::transaction(function () use ($role, $renamedFrom) {
                $role->save();

                // The schedule still exists, it just moved - so approve-list entries follow it
                // rather than being dropped.
                if ($renamedFrom !== null) {
                    Subdomains::rewriteApprovedSubdomainReferences($renamedFrom, $role->subdomain);
                }
            });
        } catch (QueryException $e) {
            // The uniqueness check in the request is a check-then-write; the index is the only
            // real authority. Surface the same message rather than a 500, and never the driver's.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                report($e);

                return redirect()->back()->withInput()->withErrors(['new_subdomain' => __('messages.subdomain_taken')]);
            }

            throw $e;
        }

        AuditService::log(
            AuditService::ADMIN_SCHEDULE_UPDATE,
            auth()->id(),
            'App\\Models\\Role',
            $role->id,
            $oldValues,
            [
                'name' => $role->name,
                'subdomain' => $role->subdomain,
                'email' => $role->email,
                'phone' => $role->phone,
            ],
            "Details updated for {$role->subdomain}",
        );

        return redirect()->route('admin.schedules.edit', ['role' => $role->encodeId()])
            ->with('success', __('messages.saved'));
    }

    /**
     * Manually mark a role's email as verified.
     */
    public function verifyScheduleEmail($roleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $decodedId = UrlUtils::decodeId($roleId);
        $role = Role::findOrFail($decodedId);

        if (! $role->hasVerifiedEmail()) {
            if ($role->markEmailAsVerified()) {
                event(new Verified($role));
            }

            AuditService::log(
                AuditService::ADMIN_EMAIL_VERIFY,
                auth()->id(),
                'App\\Models\\Role',
                $role->id,
                ['email_verified_at' => null],
                ['email_verified_at' => (string) $role->email_verified_at],
                "Email manually verified for {$role->subdomain}",
            );
        }

        return redirect()->route('admin.schedules.edit', ['role' => $role->encodeId()])
            ->with('success', 'Email verified for '.$role->name.'.');
    }

    /**
     * Manually mark a schedule's phone number as verified.
     */
    public function verifySchedulePhone($roleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $decodedId = UrlUtils::decodeId($roleId);
        $role = Role::findOrFail($decodedId);

        if (! $role->phone_verified_at) {
            $role->phone_verified_at = now();
            $role->save();

            AuditService::log(
                AuditService::ADMIN_PHONE_VERIFY,
                auth()->id(),
                'App\\Models\\Role',
                $role->id,
                ['phone_verified_at' => null],
                ['phone_verified_at' => (string) $role->phone_verified_at],
                "Phone manually verified for {$role->subdomain}",
            );
        }

        return redirect()->route('admin.schedules.edit', ['role' => $role->encodeId()])
            ->with('success', 'Phone verified for '.$role->name.'.');
    }
}
