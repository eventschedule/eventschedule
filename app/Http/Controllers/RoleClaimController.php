<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Services\Admin\AuditService;
use App\Services\Schedules\ScheduleDeletionService;
use App\Utils\PhoneUtils;
use Illuminate\Http\Request;

/**
 * "Claim this page" and "this is not me" on a schedule the app made for somebody. Moved verbatim
 * out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleClaimController extends Controller
{
    /**
     * The schedule a claim or takedown request is about, or null if this is not one of those rows.
     *
     * claimable() rather than a bare ownerless(), so neither door can ever be pointed at a real
     * customer's schedule whose owner pivot has drifted.
     */
    private function claimTarget(string $subdomain): ?Role
    {
        return Role::subdomain($subdomain)->claimable()->first();
    }

    /**
     * Mask a contact so it can be named to a signed-in claimant without publishing it.
     *
     * The address was typed by one third party about another and this is reached from a public
     * page, so the full value never appears. Enough survives for the person who actually holds the
     * mailbox to recognise it, which is all the hint has to do.
     */
    private function maskContact(string $value): string
    {
        if (str_contains($value, '@')) {
            [$local, $domain] = explode('@', $value, 2);
            $head = mb_substr($domain, 0, 1);

            return mb_substr($local, 0, 1).str_repeat('*', 3).'@'.$head.str_repeat('*', 3)
                .(str_contains($domain, '.') ? mb_substr($domain, mb_strrpos($domain, '.')) : '');
        }

        // The tail is capped at a third of the value, so a short one cannot come back unmasked:
        // without this, anything three characters or fewer was returned verbatim.
        $keep = min(3, (int) floor(mb_strlen($value) / 3));

        return str_repeat('*', max(0, mb_strlen($value) - $keep)).($keep > 0 ? mb_substr($value, -$keep) : '');
    }

    /**
     * "Claim this page".
     *
     * The proof is owning the account the schedule's contact address belongs to, which is the same
     * standard VerifyEmailController has always used and the same one registration now applies -
     * so a claim that arrives this way is settled by AccountClaims::claimSchedule() and there is no
     * separate code to issue. A visitor whose account carries a different address is told, in
     * masked form, which one this page answers to; that hint is behind the sign-in wall because
     * the page it sits on is public.
     */
    public function claimStart(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);

        $user = $request->user();

        if (! $role) {
            // The commonest way to arrive here is success: registering with the matching address
            // already handed the schedule over, so by the time home() forwards the pending marker
            // there is nothing left to claim. Say so, rather than dropping them on the marketing
            // home page wondering whether it worked.
            $redirect = redirect(app_url());

            return $user && $user->isMember($subdomain)
                ? $redirect->with('message', __('messages.claim_done'))
                : $redirect;
        }

        if (! $user) {
            return redirect_with_pending_action(
                app_url(route('sign_up', [], false)),
                ['pending_claim' => $role->subdomain]
            );
        }

        // Nothing on the row to prove control of, so there is no claim to offer and no address to
        // name. The strip already hides the button in this case, but the URL is public and
        // guessable, and role/claim.blade.php's whole content is the masked address - rendering it
        // with an empty one produces "... is registered to . Sign in with that address".
        if (! $role->email && ! $role->phone) {
            return redirect($role->getClaimUrl() ?: app_url());
        }

        // This GET only ever RENDERS. Taking ownership moves user_id, mints an owner pivot, stamps
        // a verified contact, sets default_role_id and rewrites approved_subdomains, and none of
        // that may happen because something fetched a URL: a link prefetcher, a mail scanner or an
        // <img src> on any third-party page would otherwise have done it. It also means the act can
        // read the page before deciding. claimConfirm() below is the POST that acts.
        return response()->view('role.claim', [
            'role' => $role,
            'fonts' => array_values(array_filter([$role->font_family])),
            'holdsContact' => $this->userHoldsContactFor($user, $role),
            'maskedContact' => $this->maskContact((string) ($role->email ?: $role->phone)),
        ]);
    }

    /** Take ownership. The POST half of claimStart(). */
    public function claimConfirm(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);
        $user = $request->user();

        if (! $role || ! $user || ! $this->userHoldsContactFor($user, $role)) {
            return redirect(app_url())->with('error', __('messages.invalid_request'));
        }

        $channel = $role->email && strcasecmp((string) $role->email, (string) $user->email) === 0 ? 'email' : 'phone';

        if (! (new AccountClaims($user))->claimSchedule($role, $channel)) {
            return redirect(app_url())->with('error', __('messages.invalid_request'));
        }

        return redirect(app_url(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'], false)))
            ->with('message', __('messages.claim_done'));
    }

    /** Whether this account already proves control of the contact on the row. */
    private function userHoldsContactFor(User $user, Role $role): bool
    {
        if ($role->email && $user->hasVerifiedEmail() && strcasecmp((string) $role->email, (string) $user->email) === 0) {
            return true;
        }

        return $role->phone && $user->hasVerifiedPhone()
            && PhoneUtils::normalize((string) $role->phone) === PhoneUtils::normalize((string) $user->phone);
    }

    /** "This is not me". */
    public function claimNotMe(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);

        if (! $role) {
            return redirect(app_url());
        }

        return response()->view('role.claim-not-me', [
            'role' => $role,
            'fonts' => array_values(array_filter([$role->font_family])),
        ]);
    }

    /**
     * Act on "this is not me".
     *
     * Signed in, always: this takes a public page down, so it cannot be a button a passer-by can
     * point at a competitor, and whoever asks has to be nameable in the audit log afterwards.
     *
     * Proving control of the contact on the row removes the page outright, by the same standard
     * that would have handed it over. Everything else is recorded and sent to the schedule that
     * created the row - they typed the name, they know whether it is right, and they can already
     * edit and remove the row - with an audit entry so an admin can see a pattern forming.
     */
    public function claimNotMeSubmit(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);

        if (! $role) {
            return redirect(app_url());
        }

        $user = $request->user();

        if (! $user) {
            return redirect_with_pending_action(
                app_url(route('sign_up', [], false)),
                ['pending_claim' => $role->subdomain]
            );
        }

        if ($this->userHoldsContactFor($user, $role)) {
            // Through the service, not a bare is_deleted write. Role.php keeps subdomain,
            // is_deleted and subdomain_before_delete out of $fillable precisely so this is the only
            // thing that moves them as a set, and only it releases the name. Setting the flag by
            // hand left the tombstone holding the act's own subdomain forever, so the person who
            // had just asked us to take their page down could never register that name.
            app(ScheduleDeletionService::class)->markDeleted($role, $user->id, AuditService::SCHEDULE_TAKEDOWN);

            return redirect(app_url())->with('message', __('messages.claim_not_me_removed'));
        }

        // Recorded, and that is all - deliberately. There is no notification behind this yet, so
        // the copy says "recorded" and not "passed on"; an admin reads it in the audit log.
        // Role::class, matching what ScheduleDeletionService writes for the granted half. The
        // two outcomes of one action should be filterable together.
        AuditService::log(AuditService::SCHEDULE_TAKEDOWN_REQUESTED, $user->id, Role::class, $role->id);

        return redirect(app_url())->with('message', __('messages.claim_not_me_reported'));
    }
}
