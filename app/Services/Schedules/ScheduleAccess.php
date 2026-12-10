<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Who may see, edit, claim and index a schedule, and whether an event attaching to it is accepted:
 * registration, the account a confirmed subscription mints, demo content (in PHP and in SQL),
 * placeholders that may be claimed, whom its guest routes answer, a verified contact and an
 * indexable host (in PHP and in SQL), edit rights, and event requests. hasRealOwner() (memoised on
 * an instance property) and isClaimed() stay on the model, as do the query scopes, which call the
 * static constrain*() methods here. Moved verbatim from App\Models\Role (REFACTOR_PLAN.md P-B);
 * callers build it with the schedule, or call its statics.
 */
final class ScheduleAccess
{
    public function __construct(private Role $role) {}

    public function isRegistered()
    {
        return $this->role->email || $this->role->phone;
    }

    /**
     * Whether confirming an audience subscription to this schedule will mint an account.
     *
     * The single definition of ConfirmSubscription's three refusals, because
     * the answer is also a SENTENCE shown to the visitor - "Confirming also sets up an account for
     * you" - on the subscribe panel, in the follow modal, on the confirm page and in the
     * confirmation email. Seven places asking the question, one place answering it: a promise that
     * drifts from the code keeping it is worse than no promise.
     *
     * - **Unclaimed is the security clause, not tidiness.** isEditableBy() ends with
     *   "! $this->role->isClaimed() && $user->isFollowing($this->role->subdomain)", and the same rule is
     *   repeated in RoleFollowController::following(), VenueUtils and EventParser's venue_is_editable. The
     *   bar for edit rights was "be signed in and press a button"; creating the account here would
     *   make it "type any address into a public form and click the link in the resulting email".
     *   Skipping costs nothing: an unclaimed schedule has no owner to write a newsletter, and
     *   SendEventAnnouncements::dueRoles() already requires a claimed one.
     * - **Registration** is the gate every other account-creating path in the app honours. Without
     *   it a selfhost install with ALLOW_REGISTRATION unset accrues one permanently unclaimable
     *   users row per confirmed subscriber.
     * - **Demo** matches RoleSubscriberController::store(), which abort(404)s a demo schedule
     *   outright. The Follow trigger does not: it gates on is_demo_mode(), which is about the
     *   signed-in demo USER, so a demo schedule's page really does offer a signed-out visitor a
     *   subscribe form that 404s. That is older than this method, but there is no reason for the
     *   modal to promise an account on top of it.
     */
    public function willCreateAccountOnConfirm(): bool
    {
        return public_registration_enabled() && $this->role->isClaimed() && ! is_demo_role($this->role);
    }

    /**
     * scopeDemoContent() for any query that has `roles` in it, not only a Role builder: the sitemap
     * applies it inside an event_role join. Columns are qualified for that reason.
     */
    public static function constrainDemoContent($query)
    {
        // Demo content only exists where DemoService does: hosted (and the test suite, which
        // exercises the hosted paths). A selfhost install has no demo, so a schedule of its own
        // that happens to be called "simpsons" must not be treated as one - the same gate
        // is_demo_role() applies.
        if (! self::demoContentApplies()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) {
            $q->whereRaw('roles.email <=> ?', [DemoService::DEMO_EMAIL])
                ->orWhereRaw('roles.subdomain <=> ?', [DemoService::DEMO_ROLE_SUBDOMAIN])
                // A correlated subquery rather than a join: these queries scan, and reading
                // $role->user per row would be an N+1 across every schedule in the database.
                ->orWhereExists(fn ($u) => $u->select(DB::raw(1))
                    ->from('users')
                    ->whereColumn('users.id', 'roles.user_id')
                    ->where('users.email', DemoService::DEMO_EMAIL));
        });
    }

    /**
     * In-memory mirror of scopeDemoContent(). Keep the two in sync: RoleIndexabilityPredicateTest
     * holds them to the same answer for every arm.
     *
     * $demoOwnerId is the demo user's id, for a caller that walks many schedules: it turns the
     * owner arm into an id comparison instead of a users query per row. Pass 0 when there is no
     * demo user, which matches no row. Null, the default, reads $this->role->user instead - one query,
     * the one is_demo_role() has always cost a guest page.
     */
    public function isDemoContent(?int $demoOwnerId = null): bool
    {
        if (! self::demoContentApplies()) {
            return false;
        }

        if (self::equalsAsCollated($this->role->email, DemoService::DEMO_EMAIL)
            || self::equalsAsCollated($this->role->subdomain, DemoService::DEMO_ROLE_SUBDOMAIN)) {
            return true;
        }

        if (! $this->role->user_id) {
            return false;
        }

        return $demoOwnerId !== null
            ? (int) $this->role->user_id === $demoOwnerId
            : self::equalsAsCollated($this->role->user?->email, DemoService::DEMO_EMAIL);
    }

    /**
     * Whether demo content can exist on this install at all: hosted, or the test suite. The same
     * gate as is_demo_role().
     */
    private static function demoContentApplies(): bool
    {
        return (bool) (config('app.hosted') || config('app.is_testing'));
    }

    /**
     * String equality the way the utf8mb4_unicode_ci columns compare, so the PHP predicates agree
     * with their SQL twins: case-insensitive, and blind to trailing spaces (a PAD SPACE collation).
     */
    private static function equalsAsCollated(?string $value, string $expected): bool
    {
        return $value !== null && strcasecmp(rtrim($value, ' '), $expected) === 0;
    }

    /**
     * In-memory mirror of scopeClaimable(). Keep in sync with it.
     *
     * The two used to disagree, and the gap was reachable: AdminScheduleController::verifyScheduleEmail()
     * stamps a verified address on whatever row it is handed, including an ownerless one, one
     * click from the ?owner=unclaimed list. getClaimUrl() only asked about ownership, so it kept
     * handing out a URL whose buttons then bounced off claimTarget() to the marketing home page.
     */
    public function isClaimable(): bool
    {
        return ! $this->role->is_deleted
            && ! $this->role->email_verified_at
            && ! $this->role->phone_verified_at
            // The SCOPE's demo predicate, not is_demo_role(). They are different questions:
            // is_demo_role() asks about the demo ACCOUNT (and answers false outright on selfhost),
            // while notDemoSchedule() excludes the subdomain shapes. cleanSubdomain() no longer
            // hands out a demo- name, but placeholders created before it reserved the prefix
            // still hold one ("Demo 2" was given demo-2), so an ordinary placeholder could pass
            // this and fail the scope - rendering a page whose two buttons then bounced off
            // claimTarget() to the marketing home, which is the exact bug this predicate exists to
            // prevent, in mirror image.
            && $this->role->subdomain !== DemoService::DEMO_ROLE_SUBDOMAIN
            && ! str_starts_with((string) $this->role->subdomain, 'demo-')
            // Last, because it is the only clause that can cost a query.
            && ! $this->role->hasRealOwner();
    }

    /**
     * Whether this schedule's guest routes answer this visitor at all. Where they do not, each one
     * answers exactly as it does for a subdomain that matches nothing (findForGuestOrFail()), so
     * the answer cannot confirm the schedule is there.
     *
     * - Deleted: nobody, its own people included, as viewGuest() answers.
     * - Unpublished (nobody has verified a contact, so not isClaimed(), and not a placeholder
     *   either): only its members and admins, who can do something about it.
     * - A placeholder (isClaimable()): everybody. Its "is this you?" page is public by design, and
     *   so is its existence.
     */
    public function isVisibleToGuest(?User $user): bool
    {
        if ($this->role->is_deleted) {
            return false;
        }

        if ($this->role->isClaimed() || $this->isClaimable()) {
            return true;
        }

        return $user !== null && ($user->isMember($this->role->subdomain) || $user->isAdmin());
    }

    /**
     * The schedule a guest route's {subdomain} names, for the signed-in visitor, or the
     * ModelNotFoundException firstOrFail() throws for a subdomain that matches nothing.
     *
     * Thrown where firstOrFail() threw, rather than by a route middleware. Several of these actions
     * check a honeypot or a form request before they look the schedule up, and a subdomain that
     * matches nothing is answered by those checks first; refusing a hidden schedule any earlier
     * would answer it differently, and the difference would give it away.
     */
    public static function findForGuestOrFail(string $subdomain): Role
    {
        $role = Role::subdomain($subdomain)->first();

        if (! $role || ! (new self($role))->isVisibleToGuest(auth()->user())) {
            throw (new ModelNotFoundException)->setModel(Role::class);
        }

        return $role;
    }

    /**
     * Whether the schedule has an owner and a contact channel that was both given and verified:
     * an email with email_verified_at, or a phone with phone_verified_at.
     *
     * Stricter than isClaimed(), which reads only the dates. A verified_at with no address beside
     * it is not a channel anybody can be reached on, and the guest layout has never indexed such a
     * page. This is that rule, lifted out of the layout so the sitemap asks the same question -
     * it used to ask isClaimed()'s, and submitted 31 event URLs whose pages answered noindex.
     * federationEligible() spells the same condition out for its own reasons.
     */
    public function hasVerifiedContact(): bool
    {
        return (bool) $this->role->user_id
            && ((filled($this->role->email) && $this->role->email_verified_at !== null)
                || (filled($this->role->phone) && $this->role->phone_verified_at !== null));
    }

    /**
     * hasVerifiedContact() in SQL, for any query with `roles` in it. `<> ''` because an empty
     * contact is no contact, which filled() also says.
     */
    public static function constrainVerifiedContact($query)
    {
        return $query->whereNotNull('roles.user_id')
            ->where(function ($q) {
                $q->where(fn ($e) => $e->whereNotNull('roles.email')
                    ->where('roles.email', '<>', '')
                    ->whereNotNull('roles.email_verified_at'))
                    ->orWhere(fn ($p) => $p->whereNotNull('roles.phone')
                        ->where('roles.phone', '<>', '')
                        ->whereNotNull('roles.phone_verified_at'));
            });
    }

    /**
     * Whether this schedule's guest pages may be indexed: the one rule the page's robots meta
     * (layouts/app-guest.blade.php) and both sitemaps apply, so the sitemap never submits a URL
     * the page then refuses. It exists, is not deleted, has a verified contact, and is not demo
     * content.
     *
     * Not is_demo_role(), which asks about the demo ACCOUNT and has ~70 call sites (free Pro, ad
     * suppression, suppressed email) - see scopeDemoContent() for why the two differ.
     *
     * $demoOwnerId: see isDemoContent().
     */
    public function isIndexableHost(?int $demoOwnerId = null): bool
    {
        return $this->role->exists
            && ! $this->role->is_deleted
            && $this->hasVerifiedContact()
            && ! $this->isDemoContent($demoOwnerId);
    }

    /**
     * isIndexableHost() in SQL, for any query with `roles` in it - including the event_role join
     * the sitemap binds it into, so it holds for the same pivot row as is_accepted. Keep the two
     * in sync: RoleIndexabilityPredicateTest holds them to the same answer.
     */
    public static function constrainIndexableHost($query)
    {
        return $query->where('roles.is_deleted', false)
            ->where(fn ($q) => self::constrainVerifiedContact($q))
            ->whereNot(fn ($q) => self::constrainDemoContent($q));
    }

    /**
     * Whether this schedule's own pages have nothing on them to index: no event it ever accepted
     * (past ones count) and no description. Such a page is the schedule's name over an empty
     * calendar, and many of them are a thin-content signal for the whole property (293 of 664
     * schedules had no listed event when the global sitemap began leaving them out).
     *
     * Only the schedule's own pages ask this (the robots meta in layouts/app-guest.blade.php, not
     * an event's page) and its own sitemap, which then has nothing to list. The global sitemap
     * already leaves out a schedule with no accepted event. One event, or a description, and the
     * page is indexed again. Read on a fully loaded row: a narrowed select reads the description
     * as empty.
     */
    public function hasNothingToIndex(): bool
    {
        if (! $this->role->exists || filled(trim((string) $this->role->description)) || filled(trim((string) $this->role->short_description))) {
            return false;
        }

        return ! DB::table('event_role')
            ->where('role_id', $this->role->id)
            ->where('is_accepted', true)
            ->exists();
    }

    public function isEditableBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isEditor($this->role->subdomain)) {
            return true;
        }

        // Unclaimed roles can be cleaned up by anyone who follows them.
        // Mirrors the rule already used in EventParser for venue_is_editable.
        //
        // "Unclaimed" here has to mean that NOBODY runs it. isClaimed() also asks for a verified
        // contact, and on hosted every change of email clears that stamp, so an owned schedule
        // read as a placeholder: a follower could edit it and merge it away.
        return ! $this->role->isClaimed() && ! $this->role->hasRealOwner() && $user->isFollowing($this->role->subdomain);
    }

    public function acceptEventRequests()
    {
        if ($this->role->isClaimed()) {
            return $this->role->accept_requests;
        }

        return true;
    }

    /**
     * Whether an event attaching to this schedule lands accepted (event_role.is_accepted =
     * true) rather than pending (null). Four ways acceptance is already implied, so no human
     * ever has to click Approve:
     *
     *  1. The submitter runs this schedule - approving your own event is a no-op.
     *  2. Nobody owns this schedule. It is a placeholder somebody invented while entering an
     *     event, so no member could ever accept on its behalf and a pending row here is
     *     permanent - it hides the event on the placeholder's own guest page forever.
     *  3. The owner turned Require approval off while still accepting requests.
     *  4. The submitting schedule is on this schedule's pre-approved list.
     *
     * Rule 2 keys on user_id, NOT isClaimed(), on purpose: a schedule whose owner merely has
     * an unverified email still HAS an owner watching the Requests tab, and the hosted
     * Role::updating hook nulls email_verified_at on every email change - under isClaimed()
     * each of those edits would quietly turn a moderated schedule into an auto-accepting one
     * until the verify link was clicked. Same predicate logoWallRoles() already reads as
     * consent. acceptEventRequests() is rightly laxer: it answers "may I submit at all".
     *
     * $actingUser must be the AUTHENTICATED submitter or null - never SaveEvent's
     * schedule-owner fallback, or every guest post auto-accepts onto its target schedule.
     */
    public function autoAcceptsEventFrom(?User $actingUser = null, ?Role $fromRole = null): bool
    {
        if ($actingUser && $actingUser->isMember($this->role->subdomain)) {
            return true;
        }

        if (! $this->role->user_id) {
            return true;
        }

        if ($this->acceptEventRequests() && ! $this->role->require_approval) {
            return true;
        }

        return (bool) ($fromRole
            && $this->role->approved_subdomains
            && in_array($fromRole->subdomain, $this->role->approved_subdomains));
    }
}
