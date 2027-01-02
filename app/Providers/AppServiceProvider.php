<?php

namespace App\Providers;

use App\Console\MigrateCommand;
use App\Http\Controllers\Api\SelfhostSupportController;
use App\Http\Middleware\StartSession;
use App\Listeners\MarkRealtimeAdminVisits;
use App\Listeners\VerifyApplicationHealth;
use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\CustomDomainSetting;
use App\Models\Event;
use App\Models\LegalDocument;
use App\Models\Role;
use App\Models\Sale;
use App\Policies\EventPolicy;
use App\Policies\RolePolicy;
use App\Queue\Worker;
use App\Services\Admin\AdminAlertService;
use App\Services\Analytics\GeoIpService;
use App\Services\AppUpdateService;
use App\Services\Growth\ReleaseHistory;
use App\Services\Marketing\GitHubUtils;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Plans\PlatformCurrency;
use App\Services\Plans\PlatformPricing;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Scheduler\ScheduledTaskRecorder;
use App\Services\Schedules\SchedulePlan;
use App\Services\Updates\PageVersionCheck;
use App\Support\BladeJson;
use App\Support\CurrentSetupGuide;
use App\Support\LocalDate;
use App\Support\PluralSelector;
use App\Support\RetryingRateLimiter;
use App\Support\SafeTranslationLoader;
use App\Support\SiteScheme;
use Carbon\Carbon;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Database\Console\Migrations\MigrateCommand as LaravelMigrateCommand;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Pagination\Paginator;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;
use URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GeoIpService::class);

        // The queue worker, asking for pcntl's FUNCTIONS and not only the extension: a shared host
        // that disables them crashed every queue run (App\Queue\Worker).
        $this->app->extend('queue.worker', fn ($worker) => Worker::from($worker));

        // Laravel's session middleware, in which a picture or a poll does not take the message a
        // refused save left for its page. Built as SessionServiceProvider builds Laravel's.
        $this->app->singleton(BaseStartSession::class, fn ($app) => new StartSession(
            $app->make(SessionManager::class),
            fn () => $app->make(CacheFactory::class),
        ));

        // Singleton so the driver instances and the config read behind
        // PaymentGatewayManager::all() are shared across a request. The sales table asks it about
        // every row on the page.
        $this->app->singleton(PaymentGatewayManager::class);

        // The override directory is operator-writable and the selfhost docs invite hand-edited
        // files into it, so a typo there would otherwise throw out of the bare require inside
        // FileLoader on the first __() of every request - including the admin translations page
        // that is the only way to fix the file. SafeTranslationLoader skips the unreadable file
        // instead. Extending rather than re-binding because 'translation.loader' is a DEFERRED
        // binding: TranslationServiceProvider registers it on demand and would overwrite a
        // straight bind(), while Container::dropStaleInstances() never clears extenders.
        $this->app->extend('translation.loader', function ($loader, $app) {
            return SafeTranslationLoader::wrap($loader, $app['files']);
        });

        // A deadlock on the database cache's limiter row is retried rather than thrown (see the
        // class). Extended for the same reason as the loader above: RateLimiter is a deferred
        // binding of CacheServiceProvider.
        $this->app->extend(\Illuminate\Cache\RateLimiter::class, function ($limiter) {
            return RetryingRateLimiter::wrap($limiter);
        });

        // `migrate` on an empty database makes the tables of a new install in one go. Extended for the
        // same reason: MigrationServiceProvider is deferred.
        $this->app->extend(LaravelMigrateCommand::class, fn ($command, $app) => MigrateCommand::wrap($command, $app['events']));

        $this->callAfterResolving('translator', function ($translator) {
            $translator->getLoader()->addPath(config('app.lang_overrides_path'));
        });
    }

    /**
     * Hosted mode spans multiple subdomains (app., schedule subdomains), so the
     * session cookie must cover the whole base domain. Default it when
     * SESSION_DOMAIN is not explicitly configured. ResolveCustomDomain overrides
     * this to null per-request for custom-domain requests.
     */
    public static function defaultHostedSessionDomain(): void
    {
        if (config('app.hosted')
            && config('app.env') !== 'local'
            && ! config('app.is_testing')
            && ! config('session.domain')
            && str_contains(_base_domain(), '.')
            && ! filter_var(_base_domain(), FILTER_VALIDATE_IP)) {
            config(['session.domain' => '.'._base_domain()]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // In this order: it is the order boot() registered everything in, and some of it is
        // order-sensitive (a Blade directive registered later wins, listeners run in order).
        $this->registerMacros();
        $this->usePluralRules();
        $this->configureInstall();
        $this->registerBladeDirectives();
        Paginator::defaultView('partials.pager');
        $this->registerPolicies();
        $this->bindUserRoles();
        $this->logQueriesForDusk();
        $this->registerPortalComposers();
        $this->flushMemosBetweenJobs();
        $this->registerRateLimiters();
        $this->registerListeners();
        $this->registerMarketingComposers();
    }

    /** Carbon's localDate() macro. */
    private function registerMacros(): void
    {
        // $date->localDate(): a date in the reader's own word order (App\Support\LocalDate).
        Carbon::macro('localDate', function (bool $withYear = true, bool $withWeekday = true, bool $shortMonth = false) {
            return LocalDate::format($this, $withYear, $withWeekday, $shortMonth);
        });
    }

    /** The translator's plural rules. */
    private function usePluralRules(): void
    {
        // Plural rules for a hyphenated regional locale (pt-PT), and exact forms beside a
        // language's own (Russian, Romanian); see RegionalMessageSelector and PluralSelector.
        $this->app->afterResolving('translator', fn ($translator) => $translator->setSelector(new PluralSelector));
        if ($this->app->resolved('translator')) {
            $this->app['translator']->setSelector(new PluralSelector);
        }
    }

    /** The app key a fresh selfhost install lacks, https, and the hosted session's domain. */
    private function configureInstall(): void
    {
        if (! config('app.hosted') && empty(config('app.key'))) {
            Artisan::call('key:generate', ['--force' => true]);
        }

        // A test runs in the console and makes web visits.
        if (SiteScheme::isHttps($this->app['request'], $this->app->runningInConsole() && ! $this->app->runningUnitTests())) {
            URL::forceScheme('https');
        }

        static::defaultHostedSessionDomain();
    }

    /** The Blade directives the app registers over Laravel's own (@json, @context). */
    private function registerBladeDirectives(): void
    {
        // Laravel's own @json splits on every comma; see BladeJson.
        Blade::directive('json', fn ($expression) => BladeJson::compile($expression));

        // Laravel 12's @context (Laravel's Context) would read every JSON-LD "@context" key in
        // the views as the opening of an `if` with no end. The app never uses the directive, so
        // the word is printed as written. A directive registered here is asked before Blade's own.
        Blade::directive('context', fn () => '@context');
    }

    /** The authorization policies, and the model Cashier bills. */
    private function registerPolicies(): void
    {
        // Register authorization policies
        Gate::policy(Event::class, EventPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        // Configure Cashier to use Role model for subscriptions
        Cashier::useCustomerModel(Role::class);
    }

    /** The signed-in person's schedules, shared by every view of a request. */
    private function bindUserRoles(): void
    {
        $this->app->singleton('userRoles', function () {
            if ($user = auth()->user()) {
                // Eager-load what the plan predicates read: isPro() walks subscriptions and
                // is_demo_role() walks user. The dashboard asks both per owned schedule, so without
                // this a 20-schedule account pays 40 lazy queries on every render.
                return $user->roles()->with(['subscriptions', 'user'])->get();
            }

            return collect();
        });
    }

    /** One line of query counts per request, for the app Dusk is served. */
    private function logQueriesForDusk(): void
    {
        // One line per request, for the app served to the Dusk job (CI uploads the file when a
        // journey fails). Not under PHPUnit: there the log ran from app boot to the end of a test, so
        // each line counted the test's own fixtures too, and the file grew past 500 MB. The suite's
        // per-request counts are tests/Support/QueryGuard.php.
        if (config('app.is_testing') && ! $this->app->runningInConsole()) {
            DB::enableQueryLog();

            $this->app->terminating(function () {
                $queries = DB::getQueryLog();
                $count = count($queries);
                $totalTime = array_sum(array_column($queries, 'time'));
                $method = request()->method();
                $url = request()->fullUrl();
                $timestamp = now()->format('Y-m-d H:i:s');

                $line = "[{$timestamp}] {$method} {$url} — {$count} queries ({$totalTime}ms)".PHP_EOL;
                file_put_contents(storage_path('logs/queries.log'), $line, FILE_APPEND);
            });
        }
    }

    /** What the admin portal's shell and navigation are given. */
    private function registerPortalComposers(): void
    {
        View::composer(['layouts.navigation', 'home'], function ($view) {
            $allRoles = app('userRoles');
            $view->with([
                'schedules' => $allRoles
                    ->where('type', 'talent')
                    ->whereIn('pivot.level', ['owner', 'admin', 'viewer']),
                'venues' => $allRoles
                    ->where('type', 'venue')
                    ->whereIn('pivot.level', ['owner', 'admin', 'viewer']),
                'curators' => $allRoles
                    ->where('type', 'curator')
                    ->whereIn('pivot.level', ['owner', 'admin', 'viewer']),
                // Newsletters is offered to the people its pages let in (ScopesNewsletterToSchedule):
                // whoever runs a schedule. A viewer was shown the link and met a 403 behind it.
                'runsNewsletters' => ($user = auth()->user()) && ($user->isAdmin() || $allRoles
                    ->whereIn('pivot.level', ['owner', 'admin'])
                    ->contains(fn ($role) => $user->planAllowsTeamAccess($role))),
                // Whether the sidebar offers Realtime. Asked on each of the sidebar's two renders
                // and not memoized here: what it reads is already cached (the settings map, and
                // manageableRoles() on the user), and a value kept on this provider would outlive
                // a request wherever one process serves several.
                // A selfhost shows the Tickets entry only to someone who holds a ticket. Hosted
                // shows it to everyone, so it does not ask.
                'hasTickets' => ! config('app.hosted') && auth()->check() && (function () {
                    if (session()->has('has_tickets')) {
                        return session('has_tickets');
                    }
                    $has = Sale::where('user_id', auth()->id())->where('is_deleted', false)->exists();
                    // Remembered only once true: a first ticket bought later must show the entry.
                    if ($has) {
                        session(['has_tickets' => true]);
                    }

                    return $has;
                })(),
                'hasCarpoolActivity' => auth()->check() && (function () {
                    if (session()->has('has_carpool_activity')) {
                        return session('has_carpool_activity');
                    }
                    $has = CarpoolOffer::where('user_id', auth()->id())->exists()
                        || CarpoolRequest::where('user_id', auth()->id())->exists();
                    session(['has_carpool_activity' => $has]);

                    return $has;
                })(),
            ]);
        });

        View::composer('layouts.app-admin', function ($view) {
            $allRoles = app('userRoles');
            $upgradeRole = $allRoles
                ->where('pivot.level', 'owner')
                ->first(fn ($role) => (new SchedulePlan($role))->actualPlanTier() === 'free');
            $view->with([
                'upgradeSubdomain' => $upgradeRole?->subdomain,
                'githubStars' => GitHubUtils::getStars(),
            ]);

            app(PageVersionCheck::class)->after(auth()->user());
            SiteScheme::remember(request(), auth()->user());

            // Where the setup guide is about to say "that worked" itself (arriving at the first
            // event form from the wizard, and the page a schedule goes live on), the success
            // toast would say it a second time, in the opposite corner. The flash is dropped
            // here, after the controller and the page body have run and before the shell that
            // renders toasts does, so anything asserting on the redirect still sees it.
            if (session()->has('message') && CurrentSetupGuide::of(request())->speaksForToast()) {
                session()->forget('message');
            }
        });

        // A release waiting for a selfhost install, on the sidebar's Admin link: everything inside
        // /admin that says so is behind it. From the cache alone.
        View::composer('layouts.navigation', function ($view) {
            $waiting = ! config('app.is_nexus') && auth()->user()?->isAdmin() && app(AppUpdateService::class)->isUpdateAvailable();

            $view->with('adminLinkBadge', $waiting ? ['count' => 1, 'color' => 'blue'] : null);
        });

        // Badge counts for every /admin queue waiting on an admin. The service gates
        // each count by install type (nexus / hosted) and memoizes for the request, so
        // the nav and the admin dashboard share one pass.
        View::composer('admin.partials._navigation', function ($view) {
            if (auth()->check() && auth()->user()->isAdmin()) {
                $view->with('adminAlertBadges', AdminAlertService::badges());
            }
        });
    }

    /** Process memos a queue worker must not keep from one job to the next. */
    private function flushMemosBetweenJobs(): void
    {
        // PlatformCurrency memoizes for the process. That is right for a web request, but a
        // queue worker lives for days: without this it would keep serving the currency that was
        // set when it booted, long after an admin changed it. Setting::set() clears the shared
        // cache across processes; only this static needs help.
        Queue::looping(function () {
            PlatformCurrency::flush();
            PlatformPricing::flush();
            LegalDocument::flush();
            CustomDomainSetting::flush();
        });
    }

    /** The named rate limiters routes throttle with. */
    private function registerRateLimiters(): void
    {
        // Unsubscribe limiters keyed on the TOKEN, not the IP.
        //
        // ThrottleRequests::resolveRequestSignature() falls back to sha1(domain|ip) for a guest, so
        // an unprefixed per-IP limit on an unsubscribe route counts the mail PROVIDER, not the
        // reader: RFC 8058 one-click unsubscribes are POSTed by Gmail's and Outlook's egress hosts,
        // so the nth reader to press Unsubscribe within the window got a 429. A 429 on an
        // unsubscribe is what produces a spam complaint, which is the exact outcome both routes'
        // own comments say to avoid.
        //
        // The token is single-purpose and already unguessable, so keying on it is both tighter
        // (one person cannot burn anyone else's budget) and looser where it matters (a shared
        // egress IP is no longer a shared budget). Kept generous: repeating your own unsubscribe
        // is not abuse, and the write is idempotent.
        foreach (['audience_unsubscribe', 'newsletter_unsubscribe', 'notification_email_unsubscribe'] as $limiter) {
            RateLimiter::for($limiter, function ($request) {
                return Limit::perMinutes(2, 10)->by((string) $request->route('token'));
            });
        }

        // The account-wide opt-out has no token; its signed link is the equivalent, and is keyed
        // for the same reason. Keyed on email AND sig, not the email alone: ?email= is only base64
        // of an address, so anyone who knew it could burn that person's budget with forged
        // requests and 429 their real unsubscribe. A forged sig now only spends its own bucket.
        // Covers the GET too, which only renders.
        RateLimiter::for('user_unsubscribe', function ($request) {
            $email = $request->query('email');
            $sig = $request->query('sig');

            $key = is_string($email) && is_string($sig) ? sha1($email.'|'.$sig) : $request->ip();

            return Limit::perMinutes(2, 10)->by('user_unsubscribe|'.$key);
        });

        // The subscriber manage page, keyed on its token for the same reason as the pair above: it
        // ships in an email footer, so a per-IP budget would be shared by everyone behind one
        // corporate gateway. Tighter than unsubscribe because the POST sends mail - and mail is
        // separately bounded by StubAccountUtils' per-address bucket, which this only fronts.
        RateLimiter::for('audience_manage', function ($request) {
            return Limit::perMinute(10)->by((string) $request->route('token'));
        });

        RateLimiter::for('audience_set_password', function ($request) {
            return Limit::perMinutes(10, 5)->by((string) $request->route('token'));
        });

        // The /admin/realtime beacon. Keyed on the visitor's real IP (RealtimeTracker::clientIp()),
        // which the default guest signature ignores: without it, everyone behind Cloudflare or on
        // one venue wifi would share a single budget and a busy event page would throttle itself.
        // HMAC'd rather than raw because Laravel stores limiter keys as an unsalted md5 in the cache,
        // and the file store never clears expired entries - a raw IP there would sit on disk,
        // reversible, which the privacy policy says never happens.
        RateLimiter::for('realtime', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            // Dated, so the key rotates daily like the visitor key the privacy policy describes.
            return Limit::perMinute(600)->by('realtime|'.hash_hmac('sha256', $ip.'|'.gmdate('Y-m-d'), (string) config('app.key')));
        });

        // POST /api/guest-count, the guest pages' three browser-side counts. Its own budget per
        // real visitor address, for the reasons the Realtime beacon's has: a positional throttle
        // would pool it with every unprefixed route and, on hosted, with every visitor. A page
        // sends three posts at most, so this is room for a household and no more.
        RateLimiter::for('guest_count', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            return Limit::perMinute(30)->by('guest-count|'.hash_hmac('sha256', $ip.'|'.gmdate('Y-m-d'), (string) config('app.key')));
        });

        // POST /api/guest-view, a guest page's own view: one post a page. Room for everybody behind
        // one address (a venue's wifi, a phone network); PageView::recordView() has the daily caps.
        RateLimiter::for('guest_view', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            return Limit::perMinute(300)->by('guest-view|'.hash_hmac('sha256', $ip.'|'.gmdate('Y-m-d'), (string) config('app.key')));
        });

        // POST /api/guest-view-one-second, the measurement beside it (OneSecondViews, and it goes with
        // that): a budget of its own, so it never takes one from a view that counts.
        RateLimiter::for('one_second_view', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            return Limit::perMinute(300)->by('one-second-view|'.hash_hmac('sha256', $ip.'|'.gmdate('Y-m-d'), (string) config('app.key')));
        });

        // POST /api/marketing-page, the marketing site's per-page counters (MarketingPageDaily).
        // Its own budget per real visitor address, for the same reasons. A page sends three posts
        // at most, and a visitor reading fast opens a few pages a minute.
        RateLimiter::for('marketing_page', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            return Limit::perMinute(60)->by('marketing-page|'.hash_hmac('sha256', $ip.'|'.gmdate('Y-m-d'), (string) config('app.key')));
        });

        // GET /ticket/status (a ticket waiting on its payment confirmation asks about eight times
        // in a minute and a half). Per visitor AND per ticket, for the same reasons as above.
        RateLimiter::for('ticket_status', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            return Limit::perMinute(30)->by('ticket-status|'.hash_hmac('sha256', $ip.'|'.$request->route('secret'), (string) config('app.key')));
        });

        // The selfhost support intake (Api\SelfhostSupportController), called by installs' servers.
        // Per sending address for the reasons above, an IPv6 address by its /64 (one host has a
        // whole /64 to rotate through); an install reads its thread every 30 seconds while its
        // admin has the page open, so the thread budget leaves room for a few installs on one
        // host. First contact is unsigned, so it gets far less.
        RateLimiter::for('selfhost_support', function ($request) {
            return Limit::perMinute(60)->by('selfhost-support|'.SelfhostSupportController::senderKey($request));
        });

        RateLimiter::for('selfhost_support_register', function ($request) {
            return Limit::perHour(10)->by('selfhost-support-register|'.SelfhostSupportController::senderKey($request));
        });

        // GET /api/internal/growth (app:pull-growth). Keyed on the real client IP for the same
        // reason as the beacon above: the positional `throttle:N,M,x` form keys on $request->ip(),
        // which on hosted is a Cloudflare edge address, so every caller in the world would share
        // one bucket and anyone could 429 the operator's pulls. The path is public (open source),
        // so that is a real lockout, not a theoretical one. Tight, because each pull is a full
        // build; GrowthDataController also refuses to run two builds at once.
        RateLimiter::for('growth_data', function ($request) {
            $ip = RealtimeTracker::clientIp($request);

            return Limit::perMinute(10)->by('growth_data|'.hash_hmac('sha256', $ip, (string) config('app.key')));
        });
    }

    /** The scheduler's, the health check's and the sign-in's listeners. */
    private function registerListeners(): void
    {
        // An update whose migrations did not run in the process that copied it is finished before
        // the tick's own tasks run, so they meet the new schema (AppUpdateService::finishUpdate(),
        // once per version; self-guarded, it never fails the tick).
        EventFacade::listen(CommandStarting::class, function (CommandStarting $event) {
            if ($event->command === 'schedule:run') {
                AppUpdateService::finishUpdate();
            }
        });

        // Scheduler heartbeat, read by AdminAlertService's scheduler_stalled row.
        //
        // CommandFinished rather than ScheduledTaskFinished: this has to tick even on the minutes
        // when nothing was due, or a quiet stretch would look identical to a dead scheduler. That
        // is the whole point of a dead-man's switch.
        //
        // A cache key rather than a Setting row because Setting::set() calls
        // Cache::forget('site_settings'), and busting the settings map once a minute to record a
        // liveness ping would cost far more than the ping is worth. It does mean the alert needs a
        // cache store shared between the worker and the web containers - CACHE_STORE=database on
        // hosted. On the file default the worker writes a key the web container cannot see, so the
        // alert would fire constantly; that is why the env var is a prerequisite, not a nicety.
        //
        // AppController::translateData() writes the same key, so an install on either rail - or
        // mid-cutover on both - feeds one signal.
        EventFacade::listen(CommandFinished::class, function (CommandFinished $event) {
            if ($event->command !== 'schedule:run') {
                return;
            }

            Cache::put('scheduler.last_run_at', now()->timestamp, now()->addDay());

            // A SECOND key, per rail, rather than adding a "via" to the one above.
            //
            // The aggregate answers "is anything running" and three readers already treat it as a
            // bare int, so its shape stays put. But during the cutover both rails tick every
            // minute, so a single "which rail was last" field would just flap - and if the worker
            // died while the HTTP cron kept going, the aggregate would stay green and the stall
            // alert would never fire. That is the exact blindness this is meant to remove, so each
            // rail has to age independently.
            //
            // A week, not a day: a rail retired last month should disappear from the card, but one
            // that died yesterday must still be visible AS stale rather than silently absent.
            Cache::put('scheduler.last_run_at.'.config('app.scheduler_rail', 'cron'), now()->timestamp, now()->addDays(7));

            // Which PHP the scheduler runs on, so a self-update never installs a release that
            // this PHP could not boot (AppUpdateService::PHP_SEEN_KEY).
            AppUpdateService::recordPhp('scheduler');

            // The first tick after a deploy dates the release (growth payload meta.releases).
            // Guarded: a heartbeat must never fail because a stamp could not be written.
            try {
                ReleaseHistory::touch();
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // Per-task health for /admin/queue. Every handler is internally guarded - see the
        // ScheduledTaskRecorder docblock: the starting event is dispatched outside
        // ScheduleRunCommand's try/catch, so a throw here would kill the whole minute's run.
        EventFacade::listen(ScheduledTaskStarting::class, [ScheduledTaskRecorder::class, 'starting']);
        EventFacade::listen(ScheduledTaskFinished::class, [ScheduledTaskRecorder::class, 'finished']);
        EventFacade::listen(ScheduledTaskFailed::class, [ScheduledTaskRecorder::class, 'failed']);
        EventFacade::listen(ScheduledTaskSkipped::class, [ScheduledTaskRecorder::class, 'skipped']);

        // Give GET /up something to actually verify. See VerifyApplicationHealth: it checks the
        // database and a cache round trip, and deliberately NOT the scheduler, because a failing
        // health check is grounds for App Platform to recycle the container.
        EventFacade::listen(DiagnosingHealth::class, [VerifyApplicationHealth::class, 'handle']);

        // Hide a site admin's own sign-in page views from /admin/realtime. See the listener.
        EventFacade::listen(Login::class, [MarkRealtimeAdminVisits::class, 'handle']);
    }

    /** What the marketing site's views are given. */
    private function registerMarketingComposers(): void
    {
        View::composer('marketing.daylight.header', function ($view) {
            $view->with('githubStars', GitHubUtils::getStars());
        });

        // Single source for every plan price the marketing site quotes. These used to be
        // hardcoded in ~140 places across 50-odd pages, so changing STRIPE_PRICE_*_AMOUNT
        // moved /pricing and left the rest of the site advertising the old number. The
        // guard test in tests/Feature/MarketingPriceTest.php keeps it that way.
        // PlatformPricing, not config: a super-admin sets these at /admin/settings now, and
        // reading config here would move the panel's number everywhere except this composer.
        // referral.index is here for the same reason: it is the one AP view that hardcoded
        // the credit values rather than reading config.
        View::composer(['marketing.*', 'referral.index'], function ($view) {
            $view->with(PlatformPricing::all());
        });
    }
}
