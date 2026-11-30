<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Jobs\SendQueuedEmail;
use App\Mail\SetPassword;
use App\Notifications\VerifyEmail as CustomVerifyEmail;
use App\Services\AppointmentHostService;
use App\Services\AuditService;
use App\Services\DemoService;
use App\Utils\PhoneUtils;
use Google\Service\Calendar;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    /**
     * Why an organizer came to sign up, from the link they pressed (users.arrival_intent,
     * arrival_intent_from_session()). Our own fixed vocabulary, exported as signups.arrival_intent.
     * `example` is the bar on a demo schedule's own pages (partials/example-schedule-bar).
     */
    public const ARRIVAL_INTENTS = ['sell', 'pro', 'enterprise', 'guest_page', 'example'];

    /** The arrival intents that mean "came to sell tickets" (arrivedToSell()). */
    public const SELLER_INTENTS = ['sell', 'pro', 'enterprise'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
        'language_code',
        'stripe_account_id',
        'api_key',
        'api_key_hash',
        'invoiceninja_api_key',
        'invoiceninja_api_url',
        'invoiceninja_webhook_secret',
        'invoiceninja_mode',
        'payment_url',
        'payment_secret',
        'payfast_merchant_id',
        'payfast_merchant_key',
        'payfast_passphrase',
        'payfast_sandbox',
        'payfast_payment_types',
        'paypal_client_id',
        'paypal_client_secret',
        'paypal_sandbox',
        'is_subscribed',
        // Note: is_admin intentionally NOT in $fillable to prevent mass assignment attacks
        // Admin status should only be set explicitly via $user->is_admin = true
        'google_id',
        'google_oauth_id',
        'google_token',
        'google_refresh_token',
        'google_token_expires_at',
        'microsoft_id',
        'microsoft_token',
        'microsoft_refresh_token',
        'microsoft_token_expires_at',
        'facebook_id',
        'facebook_token',
        'facebook_token_expires_at',
        'phone',
        'phone_verified_at',
        'email_verified_at',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'referrer_url',
        'landing_page',
        'hero_variant',
        'signup_intent',
        'arrival_intent',
        'pending_schedule_type',
        'pending_schedule_name',
        'referral_code',
        'referred_by_user_id',
        'use_24_hour_time',
        'two_factor_confirmed_at',
        'admin_newsletter_unsubscribed_at',
        'default_role_id',
        'dashboard_config',
        'carpool_agreed_at',
        'carpool_notifications_enabled',
        'follow_consent_dismissed',
        'federation_prompt_dismissed',
        'push_settings',
    ];

    /**
     * The attributes that are guarded from mass assignment.
     *
     * @var array<int, string>
     */
    protected $guarded = [
        'is_admin', // Prevent privilege escalation via mass assignment
        'blocked_at', // Set only by AccountBlockService
        'signup_ip', // Set only where an account is made (Blocklist::address())
        'two_factor_secret', // Set explicitly in TwoFactorController only
        'two_factor_recovery_codes', // Set explicitly in TwoFactorController only
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'signup_ip',
        'stripe_account_id',
        'invoiceninja_api_key',
        'invoiceninja_api_url',
        'invoiceninja_webhook_secret',
        'api_key',
        'api_key_hash',
        'payment_secret',
        'payfast_merchant_id',
        'payfast_merchant_key',
        'payfast_passphrase',
        'paypal_client_id',
        'paypal_client_secret',
        'paypal_webhook_id',
        'razorpay_key_id',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'google_token',
        'google_refresh_token',
        'google_token_expires_at',
        'google_token_scopes',
        'microsoft_token',
        'microsoft_refresh_token',
        'microsoft_token_expires_at',
        'facebook_id',
        'facebook_token',
        'facebook_token_expires_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            $model->email = strtolower($model->email);
            if ($model->phone) {
                $model->phone = PhoneUtils::normalize($model->phone);
            }
            if (! config('app.hosted') && $model->isDirty('phone')) {
                $model->phone_verified_at = $model->phone ? now() : null;
            }
        });

        static::updating(function ($user) {
            if ($user->isDirty('email') && (config('app.hosted'))) {
                $user->email_verified_at = null;
                $user->sendEmailVerificationNotification();
            }

            if ($user->isDirty('phone') && config('app.hosted')) {
                $user->phone_verified_at = null;
            }
        });

        // A cancellation comment is free text someone wrote about leaving. It outlives the
        // account otherwise (subscription_cancellations.user_id has no foreign key, so the row
        // stays for the churn count), so the words go with the person. The row and its reason
        // are kept: they are counts, not personal data.
        static::deleted(function ($user) {
            SubscriptionCancellation::where('user_id', $user->id)->update(['comment' => null]);
        });
    }

    public function sendEmailVerificationNotification()
    {
        // Don't send if email is already verified
        if ($this->hasVerifiedEmail()) {
            return;
        }

        // Only send verification email if user is subscribed
        if ($this->is_subscribed !== false) {
            $this->notify(new CustomVerifyEmail('user'));
        }
    }

    /**
     * Reword the reset mail for an account that has never had a password.
     *
     * Several paths mint a passwordless stub - a confirmed newsletter subscription, an owner's
     * newsletter import, a team invite - and every one leaves somebody with an account and no
     * credential. Telling that person to "reset" a password they never set reads like phishing, and
     * it is the copy all three later doors (login, forgot-password, the subscriber manage page)
     * would otherwise send.
     *
     * Same token and same route('password.reset') URL either way, so NewPasswordController handles
     * both and no second token type exists.
     */
    public function sendPasswordResetNotification($token)
    {
        if (! $this->isStub()) {
            parent::sendPasswordResetNotification($token);

            return;
        }

        $url = app_url(route('password.reset', [
            'token' => $token,
            'email' => $this->email,
        ], false));

        // Dispatched through SendQueuedEmail rather than notify(): it takes an explicit locale, and
        // the account's own language_code is the only locale signal here - the request that
        // triggered this may be a signed-out stranger typing an address into the login form.
        SendQueuedEmail::dispatch(
            new SetPassword($url, $this->email),
            $this->email,
            // No roleId: this is a platform credential mail, not a schedule's, so it must not be
            // sent through a schedule's custom SMTP or counted against its allowance.
            null,
            is_valid_language_code($this->language_code) ? $this->language_code : 'en',
        );
    }

    /**
     * '' for an account with no password (made by Google or Facebook, or waiting for one to be
     * set). Laravel 12 checks a remember-me cookie's third part against this with hash_equals(),
     * which throws on null: every page answered 500 for such an account once its session expired.
     * '' matches no typed password (the hasher refuses an empty hash), and reads as "none" to
     * AuthenticateSession and SessionGuard::login() as null did. Ask `password` itself, never
     * this, whether an account has one. RememberCookieAcrossUpgradeTest holds it.
     */
    public function getAuthPassword(): string
    {
        return (string) $this->password;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'blocked_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'google_token_expires_at' => 'datetime',
            'microsoft_token_expires_at' => 'datetime',
            'facebook_token_expires_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'use_24_hour_time' => 'boolean',
            'invoiceninja_api_key' => EncryptedString::class,
            'invoiceninja_webhook_secret' => EncryptedString::class,
            'google_token' => EncryptedString::class,
            'google_refresh_token' => EncryptedString::class,
            'microsoft_token' => EncryptedString::class,
            'microsoft_refresh_token' => EncryptedString::class,
            'facebook_token' => EncryptedString::class,
            'payment_secret' => EncryptedString::class,
            'payfast_merchant_key' => EncryptedString::class,
            'payfast_passphrase' => EncryptedString::class,
            'payfast_sandbox' => 'boolean',
            'paypal_client_secret' => EncryptedString::class,
            'paypal_sandbox' => 'boolean',
            'razorpay_key_secret' => EncryptedString::class,
            'razorpay_webhook_secret' => EncryptedString::class,
            'api_key_expires_at' => 'datetime',
            'two_factor_secret' => EncryptedString::class,
            'two_factor_recovery_codes' => EncryptedString::class,
            'two_factor_confirmed_at' => 'datetime',
            'admin_newsletter_unsubscribed_at' => 'datetime',
            'dashboard_config' => 'array',
            'carpool_agreed_at' => 'datetime',
            'carpool_notifications_enabled' => 'boolean',
            'follow_consent_dismissed' => 'boolean',
            'federation_prompt_dismissed' => 'boolean',
            // The network invitation's clock (FederationService::inviteDue()). Not fillable:
            // written only by its own conditional updates.
            'federation_invite_at' => 'datetime',
            'federation_invite_count' => 'integer',
            'federation_live_seen_at' => 'datetime',
            'push_settings' => 'array',
            'schedule_form_viewed_at' => 'datetime',
            'event_form_viewed_at' => 'datetime',
            'subscribe_form_viewed_at' => 'datetime',
            'ticket_paywall_viewed_at' => 'datetime',
            'ticket_trial_used_at' => 'datetime',
            'trial_used_at' => 'datetime',
            'onboarding_nudge_sent_at' => 'datetime',
            // App\Utils\SetupGuide. Deliberately NOT fillable: it is written only by that class.
            'setup_guide' => 'array',
            // The "Turn off suggestions" switch. Not fillable either: SetupGuide::suggest() is
            // its one writer.
            'suggestions_off_at' => 'datetime',
            // App\Services\AudienceMailGuard. None is fillable: written there and nowhere else.
            'newsletter_trusted_at' => 'datetime',
            'mail_disabled_at' => 'datetime',
            'mail_access_requested_at' => 'datetime',
            'mail_cleared_at' => 'datetime',
            'mail_flagged_at' => 'datetime',
        ];
    }

    /**
     * Whether this person still wants to be suggested things in the app: the setup guide, the
     * dashboard's next steps and a schedule's "List on the network" prompt. Off only by their own
     * choice (SetupGuide::suggest()). It says nothing about email: the reminder emails that ask
     * the same things follow is_subscribed ("Email updates"), not this.
     */
    public function wantsSuggestions(): bool
    {
        return empty($this->suggestions_off_at);
    }

    /**
     * Whether this person signed up from a page about selling (a ticketing, comparison or
     * pricing page: arrival_intent sell, pro or enterprise). They get the seller fast lane: the
     * first event form opens on Tickets with Sell tickets chosen, and the setup guide asks for
     * tickets straight after the first event. Nobody else's first session changes.
     */
    public function arrivedToSell(): bool
    {
        return in_array($this->arrival_intent, self::SELLER_INTENTS, true);
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class)
            ->withTimestamps()
            ->withPivot('level')
            ->where('is_deleted', false)
            ->orderBy('name');
    }

    public function defaultRole()
    {
        return $this->belongsTo(Role::class, 'default_role_id');
    }

    /**
     * Schedules this user created/owns directly (roles.user_id), as counted by the
     * admin schedules metric. Distinct from roles() which is the role_user membership pivot.
     */
    public function createdRoles()
    {
        return $this->hasMany(Role::class, 'user_id');
    }

    /**
     * Events this user created (events.user_id). Used by the onboarding funnel.
     */
    public function createdEvents()
    {
        return $this->hasMany(Event::class, 'user_id');
    }

    public function countRoles()
    {
        return count($this->roles()->get());
    }

    public function owner()
    {
        return $this->roles()->wherePivotIn('level', ['owner']);
    }

    public function member()
    {
        return $this->roles()->wherePivotIn('level', ['owner', 'admin', 'viewer']);
    }

    public function editor()
    {
        return $this->roles()->wherePivotIn('level', ['owner', 'admin']);
    }

    public function following()
    {
        return $this->roles()->wherePivot('level', 'follower');
    }

    /**
     * Schedules whose ticketing LISTS this user may read: the ones they own or administer.
     *
     * On hosted this mirrors RoleAdminController::viewAdmin() - a team member only reaches somebody
     * else's schedule while it is Enterprise - so a downgrade empties the Sales page, and a
     * previous owner whom ScheduleTransferService demoted to 'admin' stops reading the new
     * owner's sales on a Pro schedule.
     *
     * Scoped claim on purpose: this closes the PAGES, not the endpoints. /sales/action/{id} and
     * the /api/sales routes authorize through canViewEventData(), which carries no Enterprise
     * clause, so a downgraded team member who still holds a sale id can act on it. That gap
     * predates this method (canEditEvent never filtered either). The /analytics page lists and
     * totals through this set as well (AnalyticsController, AnalyticsService::getUserRoleIds()).
     *
     * Keys on roles.user_id exactly like viewAdmin(); CheckData::checkRoleOwnership() repairs
     * drift from the pivot.
     *
     * Memoized for the request - the Sales page asks six separate getters for this set.
     */
    public function manageableRoles(): EloquentCollection
    {
        return once(fn () => $this->filterTeamRoles($this->editor()));
    }

    /**
     * Schedules this user may scan tickets for. Same as manageableRoles() plus viewers, matching
     * canScanEvent() - a viewer is exactly the person you hand the door to.
     */
    public function scannableRoles(): EloquentCollection
    {
        return once(fn () => $this->filterTeamRoles($this->member()));
    }

    /**
     * Schedules this user helps run that the plan filter is currently closing them out of.
     *
     * The complement of filterTeamRoles() over the same set, resolved through the SAME predicate
     * so the two cannot drift. That matters more than it looks: this is what the Sales, /scan and
     * /checkin pages say instead of "No sales found. Create events to start selling tickets.",
     * and a notice that disagreed with the list it is explaining would be worse than none.
     *
     * Keyed on member() rather than editor() because a viewer loses the /scan picker to the same
     * gate and deserves the same sentence.
     */
    public function planBlockedRoles(): EloquentCollection
    {
        return once(function () {
            if (! config('app.hosted')) {
                return new EloquentCollection;
            }

            return $this->member()->with('subscriptions')->get()
                ->reject(fn (Role $role) => $this->planAllowsTeamAccess($role))
                ->values();
        });
    }

    /**
     * Whether this schedule's plan lets the user read its ticketing data as a team member.
     *
     * Mirrors RoleAdminController::viewAdmin(): your own schedule always, somebody else's only while
     * it is Enterprise. Keys on roles.user_id exactly like viewAdmin() does.
     */
    public function planAllowsTeamAccess(Role $role): bool
    {
        return (int) $this->id === (int) $role->user_id || $role->isEnterprise();
    }

    private function filterTeamRoles(BelongsToMany $relation): EloquentCollection
    {
        // Selfhost has no plan to check (isEnterprise() is unconditionally true there), so it must
        // not pay for the relation either.
        if (! config('app.hosted')) {
            return $relation->get();
        }

        // Load-bearing eager load, not decoration: isEnterprise() reads subscription('default'),
        // so without it every role fires its own query.
        return $relation->with('subscriptions')->get()
            ->filter(fn (Role $role) => $this->planAllowsTeamAccess($role))
            ->values();
    }

    public function carpoolOffers()
    {
        return $this->hasMany(CarpoolOffer::class);
    }

    public function carpoolRequests()
    {
        return $this->hasMany(CarpoolRequest::class);
    }

    public function supportConversation()
    {
        return $this->hasOne(SupportConversation::class);
    }

    public function hasAgreedToCarpool()
    {
        return $this->carpool_agreed_at !== null;
    }

    public function carpoolRating()
    {
        return once(fn () => CarpoolReview::where('reviewed_user_id', $this->id)->avg('rating'));
    }

    public function carpoolReviewCount()
    {
        return once(fn () => CarpoolReview::where('reviewed_user_id', $this->id)->count());
    }

    public function venues()
    {
        return $this->editor()->type('venue');
    }

    public function talents()
    {
        return $this->editor()->type('talent');
    }

    public function curators()
    {
        return $this->editor()->type('curator');
    }

    public function allCurators()
    {
        return $this->roles()
            ->where('type', 'curator')
            ->where(function ($query) {
                $query->whereIn('roles.id', function ($subquery) {
                    $subquery->select('role_id')
                        ->from('role_user')
                        ->where('user_id', $this->id)
                        ->whereIn('level', ['owner', 'admin']);
                })
                    ->orWhere(function ($q) {
                        $q->whereIn('roles.id', function ($subquery) {
                            $subquery->select('role_id')
                                ->from('role_user')
                                ->where('user_id', $this->id)
                                ->where('level', 'follower');
                        })
                            ->where('accept_requests', true);
                    });
            })
            ->orderBy('name')
            ->get();
    }

    public function availableEventSchedules()
    {
        return $this->roles()
            ->whereNotNull('roles.user_id')
            ->where(function ($q) {
                $q->whereNotNull('roles.email_verified_at')
                    ->orWhereNotNull('roles.phone_verified_at');
            })
            ->where(function ($query) {
                $query->whereIn('roles.id', function ($subquery) {
                    $subquery->select('role_id')
                        ->from('role_user')
                        ->where('user_id', $this->id)
                        ->whereIn('level', ['owner', 'admin', 'viewer']);
                })
                    ->orWhere(function ($q) {
                        $q->whereIn('roles.id', function ($subquery) {
                            $subquery->select('role_id')
                                ->from('role_user')
                                ->where('user_id', $this->id)
                                ->where('level', 'follower');
                        })
                            ->where('accept_requests', true);
                    });
            })
            ->orderBy('name')
            ->get();
    }

    public function tickets()
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Whether this person holds a ticket, which is what makes them an attendee rather than
     * somebody new. A deleted sale is no ticket: the dashboard (HomeDashboard::attendee()) never
     * counted one, while the onboarding chooser's bounce (HomeController::gettingStarted()) did,
     * so somebody whose only sale was deleted was shown the chooser on the dashboard and sent
     * back to the dashboard by its Continue. Every one of those questions asks this.
     */
    public function holdsTickets(): bool
    {
        return $this->tickets()->where('is_deleted', false)->exists();
    }

    public function webhooks()
    {
        return $this->hasMany(Webhook::class);
    }

    /**
     * Adopt every ownerless schedule carrying this account's verified email address.
     *
     * This logic is not new - VerifyEmailController has run it since schedules could be
     * auto-created - but it was only ever reachable from the email-verification LINK, and
     * the sign-up (Actions\Accounts\RegisterUser) marks a new account verified inline the moment the six-digit code
     * checks out. That guard condition is `(hosted && !testing) || !hosted || testing`, which is
     * true for every combination, so every signup takes the inline path and the link is never
     * sent. The claim therefore never ran for the one person it was written for: the act clicking
     * the ClaimRole invitation we mailed them. The phone twin below IS wired into registration,
     * which is why the SMS invitation works and the email one does not.
     *
     * Deliberately NOT bounded to schedules created in the last year, unlike claimRolesByPhone().
     * The backlog of placeholders is years deep and reaching it is the point; a stale row here is
     * a page nobody has ever been able to see, not a stale credential.
     *
     * Callers do not pass an address. The only address this may ever act on is the account's own,
     * already-verified one - a parameter would be a way to get that wrong.
     */
    public function claimRolesByEmail(): bool
    {
        if (! $this->email || ! $this->hasVerifiedEmail()) {
            return false;
        }

        // Full SELECT, deliberately: Role::saving recomputes description_html and its three
        // siblings from in-memory attributes on every save, so narrowing the columns here to the
        // ones a claim touches would write NULL over the placeholder's description.
        $claimed = false;

        foreach (Role::whereEmail($this->email)->claimable()->get() as $role) {
            $claimed = $this->claimSchedule($role) || $claimed;
        }

        return $claimed;
    }

    /**
     * Take ownership of one placeholder. The single definition of what claiming writes.
     *
     * $channel names the contact that was proved, and therefore which stamp to set. Proving it is
     * the CALLER's job and the bar differs by door: registration and email verification prove the
     * address by owning the account it belongs to, while the claim page proves it with a code sent
     * to the address on the ROW. What must never differ is the writes, which is why they live here
     * rather than in a fourth copy.
     *
     * Re-reads claimable() inside the lock instead of trusting what the caller saw. Two people can
     * hold a valid code for the same page at the same moment, and the second has to lose rather
     * than overwrite user_id.
     */
    /**
     * Keep the schedules that were already listing this act listing it.
     *
     * Without this, claiming silently breaks the relationship that produced the claim.
     * autoAcceptsEventFrom() short-circuits to true while user_id is null, so everything a
     * promoter adds to a placeholder is accepted; the moment it has an owner that stops, and for a
     * TALENT schedule getRequireApprovalAttribute() forces require_approval true regardless of the
     * column, so the pre-approved list is the only route back. role/edit.blade.php hides both that
     * toggle and this list from talent, so the new owner cannot even switch it on: they would
     * simply find the promoter's next date sitting in a request queue with no explanation, and the
     * promoter would see nothing at all.
     *
     * Only schedules that ALREADY had an accepted event here are added, so this preserves what the
     * page did yesterday rather than granting anything new. Anyone else still has to ask.
     */
    private function preserveExistingListers(Role $role): void
    {
        $subdomains = Role::query()
            ->whereIn('id', $role->events()->wherePivot('is_accepted', true)->pluck('events.creator_role_id')->filter()->unique())
            ->where('id', '!=', $role->id)
            ->pluck('subdomain')
            ->all();

        if (! $subdomains) {
            return;
        }

        $role->approved_subdomains = array_values(array_unique(array_merge($role->approved_subdomains ?: [], $subdomains)));
        $role->saveQuietly();
    }

    public function claimSchedule(Role $role, string $channel = 'email'): bool
    {
        $claimed = false;

        DB::transaction(function () use ($role, $channel, &$claimed) {
            $fresh = Role::whereKey($role->id)->claimable()->lockForUpdate()->first();

            if (! $fresh) {
                return;
            }

            $fresh->user_id = $this->id;
            $fresh->save();

            if ($channel === 'phone') {
                $fresh->phone_verified_at = now();
                $fresh->saveQuietly();
            } elseif ($fresh->markEmailAsVerified()) {
                event(new Verified($fresh));
            }

            // syncWithoutDetaching, not attach: the claimant may already follow this schedule
            // (SaveEvent attaches the creating user as a follower, and the follow-to-edit path put
            // strangers there before it was closed) and role_user is unique on (user_id, role_id).
            $this->roles()->syncWithoutDetaching([$fresh->id => ['level' => 'owner', 'created_at' => now()]]);

            $this->preserveExistingListers($fresh);

            $claimed = true;
        });

        if (! $claimed) {
            return false;
        }

        // users is written AFTER the roles transaction commits, never inside it.
        // claimRolesByPhone() locks users first and roles second; doing the reverse here would give
        // the pair a deadlock cycle, the failure ScheduleTransferService's docblock records as a
        // live 1213.
        if (! $this->default_role_id) {
            $this->default_role_id = $role->id;
            $this->saveQuietly();
        }

        AuditService::log(AuditService::SCHEDULE_CLAIM, $this->id, 'Role', $role->id);

        return true;
    }

    /**
     * Link past guest purchases made with this account's verified address.
     *
     * Extracted from VerifyEmailController alongside claimRolesByEmail() and for the same reason:
     * it sat in the same unreachable block, so somebody who bought a ticket as a guest and later
     * created an account never saw that ticket under Tickets.
     */
    public function claimSalesByEmail(): bool
    {
        if (! $this->email || ! $this->hasVerifiedEmail()) {
            return false;
        }

        $claimed = false;

        foreach (Sale::whereEmail($this->email)->whereNull('user_id')->get() as $sale) {
            $sale->user_id = $this->id;
            $sale->save();
            $claimed = true;
        }

        return $claimed;
    }

    public function claimRolesByPhone(string $phone): bool
    {
        $phone = PhoneUtils::normalize($phone);
        if (! $phone) {
            return false;
        }

        $claimed = false;

        DB::transaction(function () use ($phone, &$claimed) {
            // Clear phone from other users first to maintain uniqueness
            $phoneMatchUsers = User::where('phone', $phone)
                ->where('id', '!=', $this->id)
                ->whereNull('password')
                ->whereNull('google_id')
                ->whereNull('google_oauth_id')
                ->whereNull('facebook_id')
                ->lockForUpdate()
                ->get();

            // The query above already filters for stub users (all auth fields null),
            // so every user in this collection is guaranteed to be a stub
            foreach ($phoneMatchUsers as $phoneUser) {
                foreach ($phoneUser->roles()->withPivot('level')->get() as $role) {
                    if (! $this->roles()->where('roles.id', $role->id)->exists()) {
                        $this->roles()->attach($role->id, ['level' => $role->pivot->level, 'created_at' => now()]);
                        $claimed = true;
                    }
                }
                $phoneUser->roles()->detach();

                // A type the stub hosted, and the bookings made with it, are this person's where
                // they can host it (an owner or admin there now). Anywhere else the stub has left
                // as a host leaving a team does: the type is switched off and the owner told
                // (releaseHost()). Left on the stub, it dropped off its booking page while it read
                // Active, and nobody was told.
                $hostedOn = AppointmentType::where('host_user_id', $phoneUser->id)->distinct()->pluck('role_id');
                foreach ($hostedOn as $hostedRoleId) {
                    if (AppointmentHostService::isEligible((int) $hostedRoleId, (int) $this->id)) {
                        AppointmentType::where('role_id', $hostedRoleId)->where('host_user_id', $phoneUser->id)->update(['host_user_id' => $this->id]);
                        Event::where('creator_role_id', $hostedRoleId)->where('appointment_host_user_id', $phoneUser->id)->update(['appointment_host_user_id' => $this->id]);
                    } elseif ($hostedRole = Role::find($hostedRoleId)) {
                        app(AppointmentHostService::class)->releaseHost($hostedRole, (int) $phoneUser->id);
                    }
                }

                $phoneUser->default_role_id = null;
                $phoneUser->password = null;
                $phoneUser->phone = null;
                $phoneUser->phone_verified_at = null;
                $phoneUser->saveQuietly();
            }

            // Use saveQuietly to bypass boot hooks that null phone_verified_at when phone changes
            // Skip if user already has a different verified phone to avoid silent overwrite
            if ($this->phone && $this->phone !== $phone && $this->hasVerifiedPhone()) {
                // Keep existing phone, still claim roles below
            } else {
                try {
                    $this->phone = $phone;
                    $this->phone_verified_at = now();
                    $this->saveQuietly();
                } catch (QueryException $e) {
                    // Phone uniqueness conflict - skip setting phone but continue claiming roles
                    report($e);
                    $this->refresh();
                }
            }

            // Claim unclaimed schedules (Role records) with this phone
            $phoneClaims = Role::where('phone', $phone)
                ->whereNull('user_id')
                ->where('created_at', '>=', now()->subYear())
                ->lockForUpdate()
                ->get();

            foreach ($phoneClaims as $claimRole) {
                $claimRole->user_id = $this->id;
                $claimRole->phone_verified_at = now();
                $claimRole->save();

                $this->roles()->syncWithoutDetaching([$claimRole->id => ['level' => 'owner', 'created_at' => now()]]);

                if (! $this->default_role_id) {
                    $this->default_role_id = $claimRole->id;
                    $this->saveQuietly();
                }

                $claimed = true;
            }
        });

        return $claimed;
    }

    public function isMember($subdomain): bool
    {
        return $this->member()->where('subdomain', $subdomain)->exists();
    }

    public function isEditor($subdomain): bool
    {
        $role = $this->editor()->where('subdomain', $subdomain)->first();

        // One rule for pages and saves. On hosted a team belongs to the Enterprise plan, and the
        // schedule's tab page already turned a team admin away after a downgrade while every save
        // behind this check still went through.
        return $role !== null && $this->planAllowsTeamAccess($role);
    }

    public function isViewer($subdomain): bool
    {
        return $this->roles()->where('subdomain', $subdomain)->wherePivot('level', 'viewer')->exists();
    }

    public function isFollowing($subdomain): bool
    {
        return $this->following()->where('subdomain', $subdomain)->exists();
    }

    public function isConnected($subdomain): bool
    {
        return $this->roles()->where('subdomain', $subdomain)->exists();
    }

    public function paymentUrlHost()
    {
        $host = parse_url($this->payment_url, PHP_URL_HOST);

        $host = str_replace('www.', '', $host);

        return $host;
    }

    public function paymentUrlMobileOnly()
    {
        $host = $this->paymentUrlHost();

        $mobileOnly = [
            'venmo.com',
            'cash.app',
            'paytm.me',
            'phon.pe',
            'bitpay.co.il',
            'payboxapp.com',
            'qr.alipay.com',
            'tikkie.me',
        ];

        return in_array($host, $mobileOnly);
    }

    public function canEditEvent($event)
    {
        $owning = $this->owningScheduleId($event);

        if ($this->madeAndStillRuns($event, $owning)) {
            return true;
        }

        // Check if user has owner or admin role level for any role associated with this event
        // (not just any member - followers should not be able to edit)
        foreach ($event->roles as $role) {
            // Listing an event is not running it. Any curator can put a public event on its own
            // list (EventController::curate(), or by naming a schedule as a source), so a
            // curator's link carries rights over the event only where the curator is the event's
            // own schedule.
            if ($role->isCurator() && (int) $role->id !== $owning) {
                continue;
            }

            // A schedule that said no to the event has no say over it.
            if ((int) $role->id !== $owning && self::declined($role)) {
                continue;
            }

            $pivot = $this->roles()
                ->where('roles.id', $role->id)
                ->wherePivotIn('level', ['owner', 'admin'])
                ->first();

            if ($pivot && $this->planAllowsTeamAccess($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whose event it is: whoever made it, or an owner or admin of the schedule that owns it.
     *
     * Narrower than canEditEvent(), which reaches the venue and the performers an event is on.
     * Deleting an event, cancelling it (which can mail every buyer) and restoring it are for the
     * event's own people; a schedule the event is merely on can take it off its own list.
     */
    public function runsEvent($event): bool
    {
        $owning = $this->owningScheduleId($event);

        if ($this->madeAndStillRuns($event, $owning)) {
            return true;
        }

        return $owning !== null && $this->runsSchedule($owning);
    }

    /**
     * The schedule an event belongs to. An event from before events.creator_role_id has none on
     * record, and the schedule it was first put on stands in for it.
     */
    /**
     * Whether the schedule turned the event down. The link stays, at is_accepted = false, and
     * EventRole does not cast that column: it comes back as 0, never as false, and null is
     * "not answered yet", which is not a refusal.
     */
    private static function declined($role): bool
    {
        $answer = $role->pivot->is_accepted ?? null;

        return $answer !== null && ! $answer;
    }

    /**
     * "I made it" counts while the person is still one of the people who run the event's
     * schedule. It used to count for good: somebody removed from a team went on editing the
     * events they had made there, cancelling them with a note mailed to buyers, refunding sales
     * and reading who bought. An event with no schedule of its own stays its maker's.
     */
    private function madeAndStillRuns($event, ?int $owning): bool
    {
        if ($this->id != $event->user_id) {
            return false;
        }

        return $owning === null || $this->runsSchedule($owning);
    }

    /** An owner or admin of the schedule, on a plan that lets a team member act there. */
    private function runsSchedule(int $roleId): bool
    {
        $role = $this->roles()
            ->where('roles.id', $roleId)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        return $role !== null && $this->planAllowsTeamAccess($role);
    }

    private function owningScheduleId($event): ?int
    {
        if ($event->creator_role_id) {
            return (int) $event->creator_role_id;
        }

        $first = DB::table('event_role')->where('event_id', $event->id)->orderBy('id')->value('role_id');

        return $first ? (int) $first : null;
    }

    public function canScanEvent($event)
    {
        if ($this->canEditEvent($event)) {
            return true;
        }

        // Viewers can also scan tickets
        foreach ($event->roles as $role) {
            $pivot = $this->roles()
                ->where('roles.id', $role->id)
                ->wherePivot('level', 'viewer')
                ->first();

            if ($pivot && $this->planAllowsTeamAccess($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Events whose PRIVATE data (revenue, sales, buyers, check-ins) this user may read.
     *
     * Owner/admin on any schedule attached to the event grants access, EXCEPT a curator schedule
     * that did not create the event: curators that only list/promote an event don't own the
     * creator's private data. Read by BoxOfficeController, CheckInController, Api\ApiSaleController,
     * SaleAdminController, SaleImportController and the analytics revenue/check-ins tabs, so do not widen it.
     */
    public function canViewEventData(Event $event): bool
    {
        return $this->hasEventRoleAccess($event, skipUnownedCurators: true);
    }

    /**
     * Events whose PAGE TRAFFIC this user may read: the same rule minus the curator exception.
     *
     * A curator that lists an event serves the page view itself, and PageView::recordView() writes
     * analytics_events_daily keyed on event_id alone with no schedule dimension, so a schedule that
     * shows an event has a real claim on the view count. AnalyticsService::getTopEvents() already
     * puts that count on the curator's own analytics page.
     *
     * Strictly WIDER than canViewEventData(), never narrower, which is why the two share a body:
     * the analytics web tab may authorize on this, and nothing that reads money may.
     */
    public function canViewEventTraffic(Event $event): bool
    {
        return $this->hasEventRoleAccess($event, skipUnownedCurators: false);
    }

    private function hasEventRoleAccess(Event $event, bool $skipUnownedCurators): bool
    {
        if ($this->madeAndStillRuns($event, $this->owningScheduleId($event))) {
            return true;
        }

        // planAllowsTeamAccess() asks each schedule's plan, which only hosted reads from billing.
        if (config('app.hosted')) {
            $event->roles->loadMissing('subscriptions');
        }

        foreach ($event->roles as $role) {
            if ($event->creator_role_id != $role->id) {
                // Private data: a curator that only lists an event never owns the creator's money.
                if ($role->isCurator() && $skipUnownedCurators) {
                    continue;
                }

                // Somebody else's event counts only once this schedule ACCEPTED it. A decline
                // leaves the row at false rather than detaching, and an invitation waits at null:
                // until 2026-11 only the decline was turned away here, so a venue or talent that
                // had merely been invited could read the buyers and mark paid, cancel or delete
                // another organizer's sales (GHSA-4pvq-gfvr-g847). Event::scopeManagedBy(), which
                // lists the Sales page, has always asked for the accept. For a curator's traffic it
                // is the same rule: acceptance is what put the event on the curator's page and made
                // the view its own (syncCuratorSources() attaches at null without anyone agreeing).
                // An appointment booking waiting for approval sits at null on the schedule's OWN
                // event, which the condition above exempts. Loose truthiness on purpose: EventRole
                // casts is_auto_sourced but NOT is_accepted, so the pivot hands back 1/0/null.
                if (! $role->pivot->is_accepted) {
                    continue;
                }
            }

            $pivot = $this->roles()
                ->where('roles.id', $role->id)
                ->wherePivotIn('level', ['owner', 'admin'])
                ->first();

            if ($pivot && $this->planAllowsTeamAccess($role)) {
                return true;
            }
        }

        return false;
    }

    public function getProfileImageUrlAttribute($value)
    {
        if (! $value) {
            return '';
        }

        if (str_starts_with($value, 'http')) {
            return $value;
        }

        if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
            return 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$value;
        } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
            return url('/storage/'.$value);
        } else {
            return $value;
        }
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    /**
     * An operator has shut this account out (/admin/blocked). Asked on every request by
     * EnsureAccountNotBlocked and ApiAuthentication; written only by AccountBlockService.
     */
    public function isBlocked(): bool
    {
        return ! is_null($this->blocked_at);
    }

    public function accountBlock()
    {
        return $this->hasOne(AccountBlock::class);
    }

    public function hasVerifiedPhone(): bool
    {
        return ! is_null($this->phone_verified_at);
    }

    public function isStub(): bool
    {
        return is_null($this->password)
            && is_null($this->google_id)
            && is_null($this->google_oauth_id)
            && is_null($this->facebook_id);
    }

    /**
     * Whether an emailed set-password link may also verify this address and sign the person in.
     *
     * The link is proof of mailbox possession, the same proof RoleSubscriberController::claimAccount()
     * already accepts on /sub/done, and without it a converted subscriber lands on the verification
     * wall needing a second email - EnsureEmailIsVerified is appended to the whole web middleware
     * group in bootstrap/app.php, not merely aliased, so it is every authenticated page.
     *
     * The privilege tests are what keep that narrow. PasswordResetLinkController has no stub filter,
     * so anyone can have a token minted for any stub - including a TEAM INVITE sitting at admin
     * level. For a privileged account "proved the mailbox twice" is worth keeping, so those keep
     * today's behaviour: password set, then sign in, then verify. A subscriber stub has exactly one
     * pivot, at follower, and is not an instance admin, so it always qualifies.
     *
     * There are TWO privilege axes and they are unrelated. Checking only the pivot was wrong:
     * users.is_admin is set on an existing account, by email, with no password requirement at all -
     * app:make-admin does it (and warns when the account has no password, so this is an anticipated
     * state, not a hypothetical), and 2026_07_01_000008_ensure_selfhost_admin promotes the lowest-id
     * user whenever a selfhost install has no admin, whoever that turns out to be. Such a user has
     * no pivot above follower, so the pivot test alone handed whoever could read that mailbox a
     * verified, signed-in INSTANCE ADMIN session in one click.
     *
     * roles.user_id is not a third axis: every writer (User::claimSchedule(), ScheduleTransferService)
     * sets the owner pivot alongside it, so the pivot test already covers it.
     */
    public function mayClaimByEmailLink(): bool
    {
        if (! $this->isStub() || $this->isAdmin()) {
            return false;
        }

        // The raw pivot, not roles(): that relation filters is_deleted and sorts by name, and this
        // is a privilege question. Erring towards "does not qualify" is the safe direction, so a
        // pivot on a deleted schedule still counts.
        return ! DB::table('role_user')
            ->where('user_id', $this->id)
            ->where('level', '!=', 'follower')
            ->exists();
    }

    /**
     * Get the user's first name
     */
    public function firstName(): string
    {
        if (! $this->name) {
            return 'there';
        }

        $nameParts = explode(' ', trim($this->name));

        return $nameParts[0] ?: 'there';
    }

    /**
     * The first name to greet this user by, or null when there is none worth using.
     *
     * firstName() falls back to the English word "there", which reads "Hola there," in a
     * translated email, and returns a whole address when someone typed their email as their
     * name. A greeting that has no name should just be "Hello,".
     */
    public function greetingName(): ?string
    {
        $name = trim((string) $this->name);

        if ($name === '' || str_contains($name, '@')) {
            return null;
        }

        return explode(' ', $name)[0];
    }

    /**
     * Check if user has Google Calendar connected
     */
    public function hasGoogleCalendarConnected(): bool
    {
        return ! is_null($this->google_token) && ! is_null($this->google_refresh_token);
    }

    /**
     * Whether users.google_token_scopes is there yet. A deploy serves new code for a moment
     * before its migration has run, and an UPDATE naming a column that does not exist fails as
     * a whole, taking the token it was written with along. Asked each time: it is one small
     * query on a connect or a disconnect, and an answer remembered from too early would be
     * wrong for as long as the process lives.
     */
    public static function googleScopesColumnReady(): bool
    {
        return Schema::hasColumn('users', 'google_token_scopes');
    }

    /**
     * Whether the Google connection may add, change and remove events in the person's calendar.
     * A connection made from the import page is read-only; one made before the grant was
     * recorded (NULL) asked for everything, as every connection then did.
     */
    public function googleCanWrite(): bool
    {
        if (is_null($this->google_token)) {
            return false;
        }

        if (is_null($this->google_token_scopes)) {
            return true;
        }

        $granted = preg_split('/\s+/', trim($this->google_token_scopes)) ?: [];

        return in_array(Calendar::CALENDAR_EVENTS, $granted, true)
            || in_array(Calendar::CALENDAR, $granted, true);
    }

    /**
     * Check if user has two-factor authentication enabled and confirmed.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return ! is_null($this->two_factor_secret) && ! is_null($this->two_factor_confirmed_at);
    }

    /**
     * Check if user has a password set (vs Google-only OAuth user)
     */
    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * Whether unlinking this social provider still leaves a way to sign in: a password, or the
     * other provider. Removing the last one would lock the account.
     *
     * A Facebook link only counts while Facebook login is configured: once the install unsets it
     * the auth.facebook* routes 404, so a stored facebook_id is no way in at all.
     */
    public function canDisconnectSocialLogin(string $provider): bool
    {
        if ($this->hasPassword()) {
            return true;
        }

        return $provider === 'google'
            ? facebook_login_enabled() && ! is_null($this->facebook_id)
            : ! is_null($this->google_oauth_id);
    }

    /**
     * Check if user's language is RTL (right-to-left)
     */
    public function isRtl(): bool
    {
        $languageCode = $this->language_code;

        if (DemoService::isDemoUser($this) && session()->has('demo_language')) {
            $languageCode = session('demo_language');
        }

        return in_array($languageCode, ['ar', 'he']);
    }

    /**
     * Check if user can accept Stripe payments
     * In hosted mode: requires Stripe Connect completed
     * In self-hosted mode: requires platform Stripe keys configured
     */
    public function canAcceptStripePayments(): bool
    {
        if (config('app.hosted')) {
            return (bool) $this->stripe_completed_at;
        }

        return (bool) config('services.stripe_platform.secret');
    }

    public function referrals()
    {
        return $this->hasMany(Referral::class, 'referrer_user_id');
    }

    public function referredBy()
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function getOrCreateReferralCode(): string
    {
        if ($this->referral_code) {
            return $this->referral_code;
        }

        do {
            $code = strtolower(substr(str_replace(['/', '+', '='], '', base64_encode(random_bytes(6))), 0, 8));
        } while (self::where('referral_code', $code)->exists());

        $this->referral_code = $code;
        $this->save();

        return $code;
    }

    public function referralUrl(): string
    {
        return url('/?ref='.$this->getOrCreateReferralCode());
    }
}
