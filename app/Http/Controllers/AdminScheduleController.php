<?php

namespace App\Http\Controllers;

use App\Exceptions\BillingCancellationException;
use App\Http\Requests\AdminPlanUpdateRequest;
use App\Http\Requests\AdminScheduleDetailsRequest;
use App\Models\Event;
use App\Models\Role;
use App\Services\AdminPlanCounts;
use App\Services\AuditService;
use App\Services\DemoService;
use App\Services\ScheduleDeletionService;
use App\Services\Schedules\SchedulePlan;
use App\Services\Schedules\Subdomains;
use App\Services\SubdomainUnavailableException;
use App\Utils\UrlUtils;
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

        // The two scopes the plan cards share, and their counts, are AdminPlanCounts'.
        $validSubscriptionScope = AdminPlanCounts::validSubscription();

        // Plan statistics (excluding demo roles) using actualPlanTier() for accurate counts
        $verifiedNonDemoScope = AdminPlanCounts::verifiedNonDemo();

        $totalRoleCount = Role::where($verifiedNonDemoScope)->count();

        $potentiallyPaidRoles = Role::where($verifiedNonDemoScope)
            ->where(function ($q) use ($validSubscriptionScope) {
                $q->whereHas('subscriptions', $validSubscriptionScope)
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('trial_ends_at')
                            ->where('trial_ends_at', '>', now());
                    })
                    ->orWhere(function ($q2) {
                        $q2->where('plan_type', '!=', 'free')
                            ->whereNotNull('plan_expires')
                            ->where('plan_expires', '>=', now()->format('Y-m-d'));
                    });
            })
            ->with('subscriptions')
            ->get();

        $enterpriseCount = 0;
        $proCount = 0;
        foreach ($potentiallyPaidRoles as $role) {
            $tier = (new SchedulePlan($role))->actualPlanTier();
            if ($tier === 'enterprise') {
                $enterpriseCount++;
            } elseif ($tier === 'pro') {
                $proCount++;
            }
        }
        $freeCount = $totalRoleCount - $proCount - $enterpriseCount;

        // Active Stripe subscriptions (verified, non-demo roles only)
        $stripePaidCount = Role::where($verifiedNonDemoScope)
            ->whereHas('subscriptions', $validSubscriptionScope)
            ->count();

        // Manually assigned paid plans (have plan_expires, not free, no active Stripe subscription)
        $manualPlanCount = AdminPlanCounts::manual();

        // Schedules currently on trial (verified, non-demo roles only)
        $trialCount = AdminPlanCounts::trial();

        // Expiring in 30 days (verified, non-demo roles only)
        $expiringSoon = Role::where($verifiedNonDemoScope)
            ->where('plan_type', '!=', 'free')
            ->whereNotNull('plan_expires')
            ->whereBetween('plan_expires', [now()->format('Y-m-d'), now()->addDays(30)->format('Y-m-d')])
            ->count();

        // The complement of the plan cards, which all use $verifiedNonDemoScope: free +
        // pro + enterprise + unverified is every live non-demo schedule with an owner, so the
        // top row adds up. Mirrors the list query below plus its verification=unverified
        // filter exactly, so the card and the page it links to can never disagree - which is
        // why the is_deleted filter below has to track the list's own default.
        // adminListable(), not a hand-copied whereNotNull('user_id') + demo pair: that copy said
        // "has a user_id" while the list says "has a real owner", and the two stopped agreeing the
        // moment ownership grew a definition. A venue ConvertsLocationToVenue invented carries the
        // curator's user_id with only a follower pivot, so it counted here and was absent there.
        $unverifiedCount = Role::adminListable()
            ->where('is_deleted', false)
            ->whereNull('email_verified_at')
            ->whereNull('phone_verified_at')
            ->count();

        // Build query for role list (excluding demo roles). The adminListable* scopes are the
        // shared definitions the search-subdomains autocomplete behind the filter box also uses,
        // so the picker can never offer a schedule this list is unable to return.
        //
        // Owner scope. Defaults to owned-only, which is what this page has always shown.
        // Widening it by default would put the count on the Unverified card (owner-only, and
        // pinned by AdminSchedulesUnverifiedCountTest) at odds with the list it links to, and
        // ownerless auto-created rows are the long tail - they would bury the paying customers
        // the page exists to manage. But they ARE reachable now, because a venue SaveEvent
        // auto-created while importing an event takes a subdomain like any other schedule and is
        // the likeliest squatter of a good name.
        $owner = $request->input('owner');
        $query = match ($owner) {
            'unclaimed' => Role::adminListableUnclaimed(),
            'any' => Role::adminListableAny(),
            default => Role::adminListable(),
        };

        $query->with(['user', 'subscriptions']);

        // Search filter
        if ($search = $request->input('search')) {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('subdomain', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // The plan, plan-status and source filters only mean something where there are plans. On
        // a plain selfhost the page does not offer them, and every schedule is enterprise
        // whatever plan_type says, so a stale query string must not narrow the list.
        $hosted = (bool) config('app.hosted');

        // Plan type filter
        if ($hosted && ($planType = $request->input('plan_type'))) {
            $query->where('plan_type', $planType);
        }

        // Deleted schedules are shown only when asked for. Until this filter existed they were
        // mixed into every view unbadged, while the autocomplete that feeds the box above
        // refused to offer them - so searching the dropdown for one found nothing and typing the
        // same name and pressing Filter found it. Excluding them by default is what makes the
        // picker and the table agree.
        $status = $request->input('status');

        if ($status === 'deleted') {
            $query->where('is_deleted', true);
        } else {
            $query->where('is_deleted', false);
        }

        // Status filter
        if ($hosted && $status && $status !== 'deleted') {
            if ($status === 'active') {
                $query->where(function ($q) use ($validSubscriptionScope) {
                    $q->where('plan_expires', '>=', now()->format('Y-m-d'))
                        ->orWhereHas('subscriptions', $validSubscriptionScope);
                });
            } elseif ($status === 'expired') {
                $query->where(function ($q) {
                    $q->where('plan_expires', '<', now()->format('Y-m-d'))
                        ->orWhereNull('plan_expires');
                })->whereDoesntHave('subscriptions', $validSubscriptionScope);
            } elseif ($status === 'trial') {
                $query->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '>', now());
            }
        }

        // Source filter
        if ($hosted && ($source = $request->input('source'))) {
            if ($source === 'stripe') {
                $query->whereHas('subscriptions', $validSubscriptionScope);
            } elseif ($source === 'manual') {
                $query->where('plan_type', '!=', 'free')
                    ->whereNotNull('plan_expires')
                    ->where('plan_expires', '>=', now()->format('Y-m-d'))
                    ->whereDoesntHave('subscriptions', $validSubscriptionScope)
                    ->whereNull('trial_ends_at');
            } elseif ($source === 'trial') {
                $query->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '>', now());
            }
        }

        // Verification filter
        if ($verification = $request->input('verification')) {
            if ($verification === 'verified') {
                $query->where(function ($q) {
                    $q->whereNotNull('email_verified_at')
                        ->orWhereNotNull('phone_verified_at');
                });
            } elseif ($verification === 'unverified') {
                $query->whereNull('email_verified_at')
                    ->whereNull('phone_verified_at');
            }
        }

        $roles = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        return view('admin.schedules', compact(
            'roles',
            'freeCount',
            'proCount',
            'enterpriseCount',
            'unverifiedCount',
            'stripePaidCount',
            'manualPlanCount',
            'trialCount',
            'expiringSoon'
        ));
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
            ],
            "Plan updated for {$role->subdomain}",
        );

        return redirect()->route('admin.schedules')->with('success', 'Plan updated successfully for '.$role->name.'.');
    }

    /**
     * Mark a schedule deleted and release its subdomain, so a newer schedule can take the name.
     *
     * Also the way to clear the backlog: rows that ApiScheduleController::destroy(),
     * RoleFollowController::unfollow(), bulkUnfollow() and performMerge() soft-deleted WITHOUT renaming
     * are already is_deleted and still hold their names, so the handler tolerates one and simply
     * releases it. The button reads "Release subdomain" in that case.
     *
     * There is deliberately no bulk backfill of that population. It would rename rows
     * performMerge() created, and the merge UI can still revive a merged-away venue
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
