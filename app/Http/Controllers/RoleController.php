<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\UpdateSchedule;
use App\Actions\Schedules\UpdateScheduleRefused;
use App\Exceptions\BillingCancellationException;
use App\Http\Requests\RoleCreateRequest;
use App\Http\Requests\RoleUpdateRequest;
use App\Models\AnalyticsAppearancesDaily;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AnalyticsSocialClicksDaily;
use App\Models\AuroraSetting;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\Sale;
use App\Notifications\DeletedRoleNotification;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\BoostPartnerService;
use App\Services\DigitalOceanService;
use App\Services\GeocodingService;
use App\Services\GoogleCalendarService;
use App\Services\InstallmentService;
use App\Services\MetaAdsService;
use App\Services\MicrosoftCalendarService;
use App\Services\OneSignalService;
use App\Services\Schedules\ScheduleCalendarSync;
use App\Services\Schedules\ScheduleFormFields;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\VendorMaps\VendorMapKinds;
use App\Utils\Aurora;
use App\Utils\ColorUtils;
use App\Utils\GeminiUtils;
use App\Utils\ImageUtils;
use App\Utils\SetupGuide;
use App\Utils\SlugPatternUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;

class RoleController extends Controller
{
    public function deleteImage(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('update', $role);

        if ($request->image_type == 'profile') {
            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $role->profile_image_url = null;

                $role->save();
            }
        } elseif ($request->image_type == 'background') {
            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $role->background_image_url = null;

                $role->save();
            }
        } elseif ($request->image_type == 'header') {
            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $role->header_image_url = null;

                $role->save();
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('messages.deleted_image')]);
        }

        return redirect(route('role.edit', ['subdomain' => $subdomain]))
            ->with('message', __('messages.deleted_image'));
    }

    public function delete(Request $request, $subdomain)
    {
        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();
        $type = $role->type;

        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        if ($user->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // First, before any teardown. The subscription belongs to this row and has no foreign
        // key, so once $role->delete() runs nothing can reach it and Stripe renews it forever.
        // A Stripe failure aborts with the schedule intact.
        try {
            $role->cancelBillingForDeletion($user->id);
        } catch (BillingCancellationException $e) {
            report($e);

            return redirect()->back()->with('error', __('messages.delete_subscription_cancel_failed'));
        }

        if ($role->profile_image_url) {
            $path = $role->getAttributes()['profile_image_url'];
            if (config('filesystems.default') == 'local') {
                $path = 'public/'.$path;
            }
            Storage::delete($path);
        }

        if ($role->header_image_url) {
            $path = $role->getAttributes()['header_image_url'];
            if (config('filesystems.default') == 'local') {
                $path = 'public/'.$path;
            }
            Storage::delete($path);
        }

        if ($role->background_image_url) {
            $path = $role->getAttributes()['background_image_url'];
            if (config('filesystems.default') == 'local') {
                $path = 'public/'.$path;
            }
            Storage::delete($path);
        }

        if ($role->sponsor_logos) {
            $sponsors = json_decode($role->sponsor_logos, true) ?: [];
            foreach ($sponsors as $sponsor) {
                if (! empty($sponsor['logo'])) {
                    $path = $sponsor['logo'];
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }
            }
        }

        $emails = $role->members()->pluck('email');

        // Clean up custom domain from DigitalOcean before deleting role.
        //
        // syncDomains() reports failure by RETURNING FALSE, not by throwing, so the catch here
        // never fired for the ordinary failures. Deleting the schedule regardless is still the
        // right call - the user asked for it, and the row is going away either way - but a
        // failure has to be loud, because it strands the hostname in the DO app spec with
        // nothing left in the database to retry from.
        if ($role->custom_domain_mode === 'direct' && $role->custom_domain_host) {
            try {
                $doService = app(DigitalOceanService::class);
                if ($doService->isConfigured()) {
                    if (! $doService->removeDomain($role->custom_domain_host)) {
                        \Log::error('Custom domain left in the DO app spec after a schedule delete', [
                            'role_id' => $role->id,
                            'hostname' => $role->custom_domain_host,
                            'error' => $doService->lastError(),
                        ]);
                    }

                    Cache::forget("custom_domain:{$role->custom_domain_host}");
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up custom domain during role deletion', [
                    'role_id' => $role->id,
                    'hostname' => $role->custom_domain_host,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Clean up Google Calendar webhook before deleting role
        if ($role->google_webhook_id && $role->google_webhook_resource_id) {
            try {
                $googleUser = $role->users()->first();
                if ($googleUser && $googleUser->google_token) {
                    $googleCalendarService = app(GoogleCalendarService::class);

                    // Ensure user has valid token before deleting webhook
                    if ($googleCalendarService->ensureValidToken($googleUser)) {
                        $googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                    }
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up webhook during role deletion', [
                    'role_id' => $role->id,
                    'webhook_id' => $role->google_webhook_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Clean up the Outlook / Microsoft Graph subscription before deleting role
        if ($role->microsoft_webhook_id) {
            try {
                $microsoftUser = $role->user;
                if ($microsoftUser && $microsoftUser->microsoft_token) {
                    app(MicrosoftCalendarService::class)
                        ->deleteSubscription($microsoftUser, $role->microsoft_webhook_id);
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up Outlook subscription during role deletion', [
                    'role_id' => $role->id,
                    'subscription_id' => $role->microsoft_webhook_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Prevent orphaned events
        if ($role->isTalent()) {
            $events = $role->events()->with('roles')->get();
            foreach ($events as $event) {
                if ($event->members()->count() == 1) {
                    $event->delete();
                }
            }
        }

        // Delete analytics data
        AnalyticsDaily::where('role_id', $role->id)->delete();
        AnalyticsReferrersDaily::where('role_id', $role->id)->delete();
        AnalyticsAppearancesDaily::where('role_id', $role->id)->delete();

        AuditService::log(AuditService::SCHEDULE_DELETE, $user->id, 'Role', $role->id, null, null, $role->name);

        // Cancel active boost campaigns before deletion (prevents orphaned Meta campaigns)
        $activeCampaigns = BoostCampaign::where('role_id', $role->id)
            ->unsettled()
            ->get();

        foreach ($activeCampaigns as $campaign) {
            // A partner boost is stopped, never deleted at Meta and never refunded: the platform
            // holds none of its money, and its spend must stay readable for the statement.
            if ($campaign->isPartner()) {
                BoostPartnerService::stopInCascade($campaign);

                continue;
            }

            try {
                $cancelled = \DB::transaction(function () use ($campaign) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if (! $campaign || ! $campaign->canBeCancelled()) {
                        return false;
                    }
                    $campaign->update([
                        'status' => 'cancelled',
                        'meta_status' => $campaign->meta_campaign_id ? 'DELETED' : null,
                    ]);

                    return true;
                });

                if ($cancelled) {
                    if ($campaign->meta_campaign_id) {
                        (new MetaAdsService)->deleteCampaign($campaign);
                    }

                    // Gate the STRIPE call, not the refund. settlePayment()'s credit branch
                    // debits boost_credit regardless of mode, so gating the whole block meant
                    // deleting on selfhost destroyed the advertiser's wallet balance outright.
                    // refundOnCancellation() reaches Stripe only when there is an intent, which
                    // a selfhost campaign never has.
                    $campaign->refresh();
                    if (! in_array($campaign->billing_status, ['refunded', 'partially_refunded'])) {
                        $billingService = new BoostBillingService;
                        if ($campaign->billing_status === 'pending') {
                            if (config('app.hosted') && ! config('app.is_testing') && $campaign->stripe_payment_intent_id) {
                                $billingService->cancelPaymentIntent($campaign);
                            }
                        } else {
                            $billingService->refundOnCancellation($campaign);
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to cancel boost campaign during schedule deletion', [
                    'campaign_id' => $campaign->id,
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Stop off-session installment charges before the schedule goes away.
        //
        // Only a TALENT schedule's single-member events are deleted above, so a venue's or
        // curator's events and sales outlive $role->delete() with their plans intact - and the
        // owner can no longer even see them to stop the charges. Same discipline as the boost
        // loop directly above: unwind live money before deleting.
        try {
            $saleIds = Sale::whereIn('event_id', $role->events()->pluck('events.id'))
                ->where('is_deleted', false)
                ->pluck('id');

            $cancelledPlans = app(InstallmentService::class)
                ->cancelPlansForSales($saleIds, 'schedule_deleted');

            if ($cancelledPlans) {
                \Log::info('Cancelled installment plans during schedule deletion', [
                    'role_id' => $role->id,
                    'plans' => $cancelledPlans,
                ]);
            }
        } catch (\Exception $e) {
            report($e);
            \Log::error('Failed to cancel installment plans during schedule deletion', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
        }

        $role->delete();

        try {
            Notification::route('mail', $emails)->notify(new DeletedRoleNotification($role, $user));
        } catch (\Exception $e) {
            \Log::warning('Failed to send deletion notification', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
        }

        OneSignalService::pushToUser($user, [
            'title_key' => 'messages.push_role_deleted_title',
            'body_key' => 'messages.push_role_deleted_body',
            'body_params' => ['name' => $role->name],
            'url' => route('home'),
            'options' => ['icon' => $role->profile_image_url],
        ], $role);

        return redirect(route('home'))
            ->with('message', __('messages.deleted_schedule'));
    }

    public function create($type)
    {
        restore_pending_action();

        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.hosted') && auth()->user()->owner()->count() >= 50) {
            return redirect()->route('home')->with('error', __('messages.schedule_limit'));
        }

        // Onboarding funnel stage 4 ("reached the new-schedule step"). First-touch stamp.
        // Base query builder + whereNull writes at most once and does not bump users.updated_at
        // (which the admin active-users metric keys off).
        DB::table('users')
            ->where('id', auth()->id())
            ->whereNull('schedule_form_viewed_at')
            ->update(['schedule_form_viewed_at' => now()]);

        $firstSchedule = ! auth()->user()->owner()->exists();

        // The schedule they are setting up, kept on the account so the onboarding email can send
        // them back to this form rather than to the type chooser, and so the claimed name survives
        // /login (which clears the session copy). The latest pick wins; a name is never replaced
        // by an absent one. Same base-query write as above, for the same updated_at reason.
        if ($firstSchedule) {
            DB::table('users')
                ->where('id', auth()->id())
                ->update(array_filter([
                    'pending_schedule_type' => $type,
                    'pending_schedule_name' => pending_schedule_from_session()['pending_schedule_name'],
                ]));
        }

        $role = new Role;
        $role->type = $type;
        $role->require_account = $type === 'curator';
        // Match the roles.event_layout column default. Without this the form's radio falls back to
        // eventLayout()'s null default of 'calendar' and store()'s fill() persists that, so no
        // schedule created through the UI ever got the list layout the column default asks for.
        // Set here rather than in eventLayout(), whose fallback also serves existing rows.
        $role->event_layout = 'list';
        // Match the roles.announce_new_events column default, for exactly the reason above.
        // The Notifications tab is not gated on $role->exists, so its <x-toggle> renders on this
        // page too - and a toggle reading a null attribute paints OFF while still submitting its
        // companion hidden input at 0. store()'s fill() then persists that over the column's
        // default(true), so no schedule created through the UI would ever announce a new event,
        // silently breaking the promise the subscribe panel makes to every guest who signs up.
        $role->announce_new_events = true;
        // Same again for roles.show_subscribe_panel (Engagement > Mailing list, also rendered here), or
        // every schedule made through the UI would start with its sign-up panel hidden. Its
        // sibling show_event_interest defaults to false, which is what a missing attribute paints.
        $role->show_subscribe_panel = true;
        // And for roles.show_sponsors: its switch is drawn only once a sponsor exists, but a model
        // that reads as off would hide the first sponsor a new schedule adds.
        $role->show_sponsors = true;
        $role->font_family = 'Roboto';
        $role->font_color = '#ffffff';
        // A new schedule's page is an Aurora, on a random palette whose accent the buttons take,
        // so the two match (Aurora::randomStart()). The gradient and the built-in picture are
        // still chosen, so switching the type later lands on something. role/partials/create-form
        // carries all of these, the accent included, as hidden fields.
        $auroraStart = Aurora::randomStart();
        $role->accent_color = $auroraStart['accent'];
        $role->background = 'aurora';
        $role->setRelation('auroraSetting', new AuroraSetting(['palette' => $auroraStart['palette'], 'colors' => null, 'seed' => $auroraStart['seed'], 'motion' => true]));
        $role->background_color = '#888888';
        $role->background_colors = ColorUtils::randomGradient();
        $role->background_image = ColorUtils::randomBackgroundImage();
        $role->background_rotation = rand(0, 359);
        $role->timezone = auth()->user()->timezone;
        $role->language_code = auth()->user()->language_code;
        $role->use_24_hour_time = auth()->user()->use_24_hour_time;

        if (config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        if (auth()->user()->phone && auth()->user()->hasVerifiedPhone()) {
            $role->phone = auth()->user()->phone;
        }

        if ($role->type == 'talent') {
            $role->name = auth()->user()->name;
        }

        // The name typed into the homepage's "your-name.eventschedule.com" box, carried through
        // sign-up by RegisteredUserController::create(): "blue-room" is shown as "Blue Room", and
        // store() turns it back into the blue-room subdomain while the name is left as is. Read,
        // not pulled, so going back to the type chooser keeps it; only a FIRST schedule gets it,
        // and the first visit here after one exists discards it.
        //
        // When the session copy is gone (they logged in again, or came back from an onboarding
        // email in another browser), the one kept on the account stands in for it.
        if (session()->has('signup_schedule_name')) {
            if (! $firstSchedule) {
                session()->forget('signup_schedule_name');
            } else {
                $role->name = Str::headline(session('signup_schedule_name'));
            }
        } elseif ($firstSchedule && auth()->user()->pending_schedule_name) {
            $role->name = Str::headline(auth()->user()->pending_schedule_name);
        }

        // Header images
        $headers = file_get_contents(base_path('storage/headers.json'));
        $headers = json_decode($headers);

        $headerOptions = [];
        foreach ($headers as $header) {
            $headerOptions[$header->name] = str_replace('_', ' ', $header->name);
        }

        asort($headerOptions);

        $headerOptions = [
            '' => __('messages.custom'),
        ] + $headerOptions;

        // Background images
        $backgrounds = file_get_contents(base_path('storage/backgrounds.json'));
        $backgrounds = json_decode($backgrounds);

        $backgroundOptions = [];
        foreach ($backgrounds as $background) {
            $backgroundOptions[$background->name] = str_replace('_', ' ', $background->name);
        }

        asort($backgroundOptions);

        $backgroundOptions = [
            '' => __('messages.custom'),
        ] + $backgroundOptions;

        // Background gradients
        $gradients = file_get_contents(base_path('storage/gradients.json'));
        $gradients = json_decode($gradients);

        $gradientOptions = [];
        foreach ($gradients as $gradient) {
            $gradientOptions[implode(', ', $gradient->colors)] = $gradient->name;
        }

        asort($gradientOptions);

        $gradientOptions = [
            '' => __('messages.custom'),
        ] + $gradientOptions;

        $fonts = file_get_contents(base_path('storage/fonts.json'));
        $fonts = json_decode($fonts);

        $data = [
            'role' => $role,
            'user' => auth()->user(),
            'title' => __('messages.new_schedule'),
            'gradients' => $gradientOptions,
            'backgrounds' => $backgroundOptions,
            'headers' => $headerOptions,
            'fonts' => $fonts,
            // The links section is gated on $role->exists so this is never read here, but the
            // view must not depend on that gate staying put.
            'socialClickTotals' => [],
        ];

        // A first-run form, not the 9,680-line settings page. See role/create.blade.php for why
        // the hidden inputs it carries are load-bearing; $data is unchanged so the two views stay
        // interchangeable if this is ever reverted.
        return view('role/create', $data);
    }

    public function store(RoleCreateRequest $request): RedirectResponse
    {
        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();

        if (config('app.hosted') && $user->owner()->count() >= 50) {
            return redirect()->back()->with('error', __('messages.schedule_limit'));
        }

        $role = new Role;
        // Not the columns only the server writes: see SERVER_OWNED_FIELDS. Nor two lists that are
        // fillable and that update() rebuilds for itself. No form posts sponsor_logos: a file name
        // stored from the request is deleted as an orphan the next time the schedule is saved or
        // removed, and it can be the name of another schedule's logo. The default curators are
        // held, below, to the ones the picker offered the person making the schedule.
        // A custom domain is set on the schedule's own form, where the plan and the address are checked.
        $role->fill($request->except([...ScheduleSaveGuard::SERVER_OWNED_FIELDS, 'sponsor_logos', 'default_curator_ids', 'custom_domain', 'custom_domain_mode']));
        ScheduleFormFields::applyListWording($role, $request);
        // sync_direction is fillable: hold it to what the person's Google connection may do.
        $role->sync_direction = ScheduleCalendarSync::googleDirectionFor($request->user(), $request->input('sync_direction'));

        // The "offer a second language" toggle maps onto the target column: when it is off (or the
        // submitted target is blank), the target equals the authored language = "no translation".
        // Mirrors update(); without it the create form's <select> submits a bogus first option.
        // Fall back to 'en' so a request that also omits language_code can't null this NOT NULL column.
        if (! $request->boolean('translation_enabled') || ! $role->translation_language_code) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }

        $role->subdomain = Role::generateSubdomain($request->name);

        // The address the homepage's claim box promised ("blue-room.eventschedule.com"), while the
        // name still spells it. generateSubdomain() hands out the shortest free prefix, so "Blue
        // Room" would get "blue" - not what the visitor typed. Compared as slugs, not as the exact
        // prefill: create() can only guess the casing and punctuation ("Dj Mc", "Oreillys Bar"),
        // and fixing that ("DJ MC", "O'Reilly's Bar") is the likeliest edit anyone makes - it must
        // not cost them the address, while a real rename ("Green Hall") does drop the claim. A
        // claim that is taken, reserved or too short keeps the generated one.
        //
        // The copy kept on the account (users.pending_schedule_name) stands in when the session one
        // is gone, but only for a FIRST schedule, checked here before the owner pivot below exists.
        // The session copy is safe without that check because create() drops it for an existing
        // owner; the column is not dropped until a first schedule is saved, so without the guard a
        // second schedule that happened to share the name would inherit the address.
        $firstSchedule = ! $user->owner()->exists();
        $claimed = session('signup_schedule_name') ?? ($firstSchedule ? $user->pending_schedule_name : null);
        if (is_string($claimed)
            && Str::slug((string) $request->name) === $claimed
            && Role::isCleanSubdomain($claimed)
            && ! Role::where('subdomain', $claimed)->exists()) {
            $role->subdomain = $claimed;
        }

        $role->user_id = $user->id;

        if (! config('app.hosted')) {
            $role->email_verified_at = now();
            if ($role->phone) {
                $role->phone_verified_at = now();
            }
        } elseif ($role->email == $user->email) {
            $role->email_verified_at = $user->email_verified_at;
        }

        if (config('app.hosted') && $role->phone && $user->phone === $role->phone && $user->hasVerifiedPhone()) {
            $role->phone_verified_at = now();
        }

        // As in update(): "Custom" is an empty select with two colours beside it, and the short
        // form a first schedule is made on shows none of the three. It used to store ", ".
        if (! $request->background_colors && ($request->has('background_colors') || $request->has('custom_color1'))) {
            $role->background_colors = $request->custom_color1.', '.$request->custom_color2;
        }

        // The curators a new schedule sends its events to: only ones the picker offered this
        // person, and none for a curator schedule, as update() holds them. A posted id was stored
        // as it came, and every new event then went to that curator as a request.
        if ($request->has('default_curator_ids') && ! $role->isCurator()) {
            $offeredCuratorIds = $user->allCurators()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $chosenCuratorIds = array_values(array_intersect(
                array_unique(array_filter(array_map('intval', (array) $request->input('default_curator_ids', [])))),
                $offeredCuratorIds
            ));
            $role->default_curator_ids = $chosenCuratorIds ?: null;
        }

        if ($request->has('import_urls') || $request->has('import_cities')) {
            $importConfig = $role->import_config;
            $importUrls = array_map('strtolower', array_filter(array_map('trim', $request->input('import_urls', []))));
            foreach ($importUrls as $importUrl) {
                if (! UrlUtils::isUrlSafe($importUrl)) {
                    return redirect()->back()->withInput()->withErrors(['import_urls' => __('messages.invalid_url')]);
                }
            }
            $importConfig['urls'] = $importUrls;
            $importConfig['cities'] = array_map('strtolower', array_filter(array_map('trim', $request->input('import_cities', []))));
            $role->import_config = $importConfig;
        }

        // The new-schedule page renders both of these sections too, so saving has to read them
        // here as well as in update() - the import toggles used to be dropped on create.
        ScheduleFormFields::applyImportFormFields($request, $role);
        ScheduleFormFields::applyBookingFormConfig($request, $role);

        if (config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        $role->save();

        // Attach owner with calendar ID before handling sync
        $user->roles()->attach($role->id, [
            'created_at' => now(),
            'level' => 'owner',
            'google_calendar_id' => $request->input('google_calendar_id'),
            'microsoft_calendar_id' => $request->input('microsoft_calendar_id'),
        ]);

        AuditService::log(AuditService::SCHEDULE_CREATE, $user->id, 'Role', $role->id, null, null, $role->name);

        // The schedule they were setting up now exists. Base query, so updated_at is untouched.
        if ($firstSchedule && ($user->pending_schedule_type || $user->pending_schedule_name)) {
            DB::table('users')->where('id', $user->id)->update([
                'pending_schedule_type' => null,
                'pending_schedule_name' => null,
            ]);
        }

        // A first own schedule saved here is what starts the setup guide, and the only thing
        // that does. Not in the guest-submit flow: that visitor came to send an event to
        // somebody else's schedule, and keeps the step band that flow has always shown.
        if ($firstSchedule && ! session('pending_request')) {
            SetupGuide::start($user, $role);
        }

        // Handle sync direction and calendar setup for new role
        $syncDirection = ScheduleCalendarSync::googleDirectionFor($request->user(), $request->input('sync_direction'));
        $calendarId = $request->input('google_calendar_id');
        if ($syncDirection || $calendarId) {
            ScheduleCalendarSync::handleSyncAndCalendarChanges($role, $syncDirection, null, $calendarId, null);
        }

        // Handle Outlook / Microsoft sync direction and calendar setup for new role
        $microsoftSyncDirection = $request->input('microsoft_sync_direction');
        $microsoftCalendarId = $request->input('microsoft_calendar_id');
        if ($microsoftSyncDirection || $microsoftCalendarId) {
            ScheduleCalendarSync::handleMicrosoftSyncAndCalendarChanges($role, $microsoftSyncDirection, null, $microsoftCalendarId, null);
        }

        // Save groups
        if ($request->has('groups')) {
            $groupsData = $request->input('groups', []);
            $groupNames = [];

            // Collect all group names for translation if needed
            foreach ($groupsData as $groupData) {
                if (! empty($groupData['name'])) {
                    $groupNames[] = $groupData['name'];
                }
            }

            // Translate names if role is not in English
            $translations = [];
            if (! empty($groupNames) && $role->language_code !== $role->translation_language_code) {
                try {
                    $translations = GeminiUtils::translateGroupNames($groupNames, $role->language_code, $role->translation_language_code);
                } catch (\Exception $e) {
                    \Log::error('Failed to translate group names: '.$e->getMessage());
                    // Continue without translations if API fails
                }
            }

            // Create groups with translations
            foreach ($groupsData as $groupData) {
                if (! empty($groupData['name'])) {
                    $groupCreateData = ['name' => $groupData['name']];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $groupCreateData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $groupCreateData['name_en'] = $translations[$groupData['name']];
                    }

                    // Prefers the English name, then the original, then romanizes - never "".
                    $groupCreateData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $groupCreateData['name_en'] ?? null
                    );

                    $role->groups()->create($groupCreateData);
                }
            }
        }

        if (! $user->default_role_id) {
            $user->default_role_id = $role->id;
            $user->save();
        }

        if ($request->hasFile('profile_image')) {
            $file = $request->file('profile_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['profile_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('profile_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->profile_image_url = $filename;

            $role->save();
        }

        if ($request->hasFile('header_image')) {
            $file = $request->file('header_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['header_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('header_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->header_image_url = $filename;

            $role->save();
        }

        if ($role->background == 'image' && $request->background_image) {
            $role->background_image = $request->background_image;
            $role->save();
        } elseif ($role->background == 'image' && $request->hasFile('background_image_url')) {
            $file = $request->file('background_image_url');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['background_image_url' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('background_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->background_image_url = $filename;

            $role->save();
        }

        // Aurora's own settings, which live beside the schedule (aurora_settings) and need its id.
        // The first-schedule form posts a random palette and arrangement as hidden fields
        // (role/partials/create-form); the full form posts what its Background row shows.
        if ($request->boolean('aurora_submitted')) {
            Aurora::saveFromRequest($role, $request);
        }

        if (! $role->email_verified_at) {
            $role->sendEmailVerificationNotification();
        }

        $message = __('messages.created_schedule');

        // "Running a market, fair or expo?": the map is made now and the schedule opens on its
        // Vendor map tab, where "When is the market?" makes the market's event.
        $vendorMapKind = $request->input('vendor_map');
        if (in_array($vendorMapKind, VendorMapKinds::KINDS, true) && $role->isVenue()) {
            return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'vendor-map']).'?kind='.$vendorMapKind)
                ->with('message', $message);
        }

        // On to the event form: for a pending request as before, and now also for a first
        // schedule. A schedule with nothing in it is not what anybody came for, and 91% of the
        // people who ever create one do it within an hour of signing up - so the next step has to
        // be in front of them while they are still here, rather than behind a dashboard.
        //
        // owner() has just gained this schedule, so a count of one means it is their first.
        $isFirstSchedule = $user->owner()->count() === 1;

        if (session('pending_request') || $isFirstSchedule) {
            // Somebody who came to sell lands on the form's Tickets tab, where create() has
            // already chosen Sell tickets for a first event (the seller fast lane). The fragment
            // is the form's own way of opening a tab (resolveEventSectionHash()).
            $sellerLane = $isFirstSchedule && ! session('pending_request') && $user->arrivedToSell();
            $redirect = redirect(route('event.create', ['subdomain' => $role->subdomain]).($sellerLane ? '#section-tickets' : ''))
                ->with('message', $message);

            // The flash tells EventController::create() not to stamp event_form_viewed_at for a
            // visit it did not choose. Without it, sending every new organizer to the event form
            // makes the funnel's reached_event stage identical to saved_schedule by construction.
            //
            // Only for the FIRST-SCHEDULE redirect. The pending_request one predates this change
            // and has always stamped; suppressing it too would move a number for a reason nothing
            // in this commit is about.
            // Both conditions, because a guest-submit visitor who signs up and then creates a
            // schedule has BOTH flags set - that is the common shape of the pending_request path -
            // so guarding on $isFirstSchedule alone suppressed the stamp for them too, which is
            // exactly what the comment above says it does not do.
            if ($isFirstSchedule && ! session('pending_request')) {
                $redirect->with('onboarding_event_redirect', true);
            }

            return $redirect;
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))->with('message', $message);
    }

    public function edit($subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::with('groups')->subdomain($subdomain)->firstOrFail();

        // Header images
        $headers = file_get_contents(base_path('storage/headers.json'));
        $headers = json_decode($headers);

        $headerOptions = [];
        foreach ($headers as $header) {
            $headerOptions[$header->name] = str_replace('_', ' ', $header->name);
        }

        asort($headerOptions);

        $headerOptions = [
            '' => __('messages.custom'),
        ] + $headerOptions;

        // Background images
        $backgrounds = file_get_contents(base_path('storage/backgrounds.json'));
        $backgrounds = json_decode($backgrounds);

        $backgroundOptions = [];
        foreach ($backgrounds as $background) {
            $backgroundOptions[$background->name] = str_replace('_', ' ', $background->name);
        }

        asort($backgroundOptions);

        $backgroundOptions = [
            '' => __('messages.custom'),
        ] + $backgroundOptions;

        // Background gradients
        $gradients = file_get_contents(base_path('storage/gradients.json'));
        $gradients = json_decode($gradients);

        $gradientOptions = [];
        foreach ($gradients as $gradient) {
            $gradientOptions[implode(', ', $gradient->colors)] = $gradient->name;
        }

        asort($gradientOptions);

        $gradientOptions = [
            '' => __('messages.custom'),
        ] + $gradientOptions;

        $fonts = file_get_contents(base_path('storage/fonts.json'));
        $fonts = json_decode($fonts);

        $approvedSubdomainNames = [];
        if ($role->approved_subdomains) {
            $approvedSubdomainNames = Role::whereIn('subdomain', $role->approved_subdomains)
                ->pluck('name', 'subdomain')
                ->toArray();
        }

        $availableCurators = collect();
        if (! $role->isCurator()) {
            $availableCurators = auth()->user()->allCurators();
        }

        // Event sources: the talent/venue schedules this curator pulls events from.
        $sourceSchedules = collect();
        $suggestedSources = collect();
        $sourceEventCounts = [];
        if ($role->exists && $role->isCurator()) {
            $sourceSchedules = $role->sources()
                ->with('sourceRole')
                ->get()
                ->filter(fn ($source) => $source->sourceRole !== null)
                ->sortBy(fn ($source) => $source->sourceRole->name)
                ->values();

            // How many of each source's events are on this curator's calendar right now.
            //
            // Coverage, not provenance: filtering on is_auto_sourced here would read zero for a
            // venue that already fans its events across through default_curator_ids and is ALSO
            // listed as a source, because linkMissing() never overwrites the row the push side
            // wrote first, so no auto-sourced row is ever created. A working source reporting
            // "none" is worse than showing no number at all.
            //
            // er.is_accepted drops an event the curator removed by hand - that leaves an
            // is_accepted = false tombstone which unlinkStale() deliberately keeps - and
            // src.is_accepted stops a source that has not accepted the event onto its own
            // schedule from taking credit for it.
            //
            // event_role records no provenance, so an event covered by two sources counts under
            // both and these do not sum to the curator's event total.
            if ($sourceSchedules->isNotEmpty()) {
                $landed = DB::table('event_role as src')
                    ->join('event_role as er', function ($join) use ($role) {
                        $join->on('er.event_id', '=', 'src.event_id')
                            ->where('er.role_id', '=', $role->id)
                            ->where('er.is_accepted', '=', true);
                    })
                    ->whereIn('src.role_id', $sourceSchedules->pluck('source_role_id')->all())
                    ->where('src.is_accepted', true)
                    ->groupBy('src.role_id')
                    ->select('src.role_id', DB::raw('COUNT(DISTINCT src.event_id) as event_count'))
                    ->pluck('event_count', 'src.role_id');

                // Keyed by subdomain: that is all the view's row list carries, since it can be
                // rebuilt from old() input after a failed save.
                $sourceEventCounts = $sourceSchedules
                    ->mapWithKeys(fn ($source) => [
                        $source->sourceRole->subdomain => (int) ($landed[$source->source_role_id] ?? 0),
                    ])
                    ->all();
            }

            // Schedules this curator has already shared events with, minus the ones it
            // already pulls from. Same event_role self-join the AI import venue list uses.
            $alreadySourced = $sourceSchedules->pluck('source_role_id')->all();
            $connectedIds = $role->connectedRoleIds('venue')
                ->merge($role->connectedRoleIds('talent'))
                ->reject(fn ($id) => in_array($id, $alreadySourced));

            // The twelve it shares the most events with, and never one with no name: ordered by
            // name, the nameless placeholders a calendar import leaves (a random subdomain and a
            // null name) sorted first and filled every slot with an empty "+" (a curator with 410
            // connected schedules, 19 of them nameless, 2026-11-22). Those are named after their
            // address now, and withOwnName() still leaves them out.
            if ($connectedIds->isNotEmpty()) {
                $shared = DB::table('event_role as mine')
                    ->join('event_role as theirs', 'theirs.event_id', '=', 'mine.event_id')
                    ->where('mine.role_id', $role->id)
                    ->whereIn('theirs.role_id', $connectedIds)
                    ->groupBy('theirs.role_id')
                    ->selectRaw('theirs.role_id, COUNT(DISTINCT mine.event_id) AS n')
                    ->pluck('n', 'theirs.role_id');

                $suggestedSources = Role::whereIn('id', $connectedIds)
                    ->withOwnName()
                    ->get(['id', 'subdomain', 'name'])
                    ->sortBy([fn ($a, $b) => ($shared[$b->id] ?? 0) <=> ($shared[$a->id] ?? 0), fn ($a, $b) => strcmp($a->name, $b->name)])
                    ->take(12)
                    ->values();
            }
        }

        $pivot = $role->users()->where('user_id', auth()->id())->first()?->pivot;
        $notificationSettings = array_merge(
            ['new_sale' => false, 'new_request' => true, 'new_fan_content' => false, 'new_feedback' => false, 'new_poll_option' => false, 'installment_due' => true, 'weekly_digest' => true, 'feed' => true],
            json_decode($pivot?->notification_settings ?? '{}', true)
        );

        $eventCategoryCounts = $role->events()
            ->select('category_id', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->pluck('cnt', 'category_id')
            ->all();

        // Merge candidates: other venues the user is an editor of, surfaced
        // when the source venue is mergeable (unclaimed). canMergeRoles also
        // accepts follower-of-unclaimed targets, but the venue-settings picker
        // stays editor-only to keep the list focused on venues the user owns.
        $mergeCandidates = collect();
        $mergeSuggestion = null;
        if ($role->isVenue() && ! $role->isClaimed()) {
            $candidateIds = auth()->user()
                ->editor()
                ->where('roles.id', '!=', $role->id)
                ->where('roles.type', 'venue')
                ->where('roles.is_deleted', false)
                ->pluck('roles.id');

            $mergeCandidates = Role::whereIn('id', $candidateIds)
                ->orderBy('name')
                ->get(['id', 'subdomain', 'name', 'city', 'country_code']);

            $normName = GeminiUtils::normalizeForMatch($role->name);
            $normCity = GeminiUtils::normalizeForMatch($role->city);
            $roleCountry = $role->country_code ? strtolower($role->country_code) : null;

            if ($normName !== '') {
                $mergeSuggestion = $mergeCandidates->first(function ($candidate) use ($normName, $normCity, $roleCountry) {
                    if (GeminiUtils::normalizeForMatch($candidate->name) !== $normName) {
                        return false;
                    }
                    if ($normCity !== '' && GeminiUtils::normalizeForMatch($candidate->city) !== $normCity) {
                        return false;
                    }
                    if ($roleCountry && $candidate->country_code && strtolower($candidate->country_code) !== $roleCountry) {
                        return false;
                    }

                    return true;
                });
            }
        }

        $data = [
            'user' => auth()->user(),
            'role' => $role,
            'title' => __('messages.edit_schedule'),
            'gradients' => $gradientOptions,
            'backgrounds' => $backgroundOptions,
            'headers' => $headerOptions,
            'fonts' => $fonts,
            'approvedSubdomainNames' => $approvedSubdomainNames,
            'availableCurators' => $availableCurators,
            'sourceSchedules' => $sourceSchedules,
            'suggestedSources' => $suggestedSources,
            'sourceEventCounts' => $sourceEventCounts,
            'notificationSettings' => $notificationSettings,
            'notificationEmailSettings' => $role->notificationEmailSettings(),
            'userCalendarId' => $pivot?->google_calendar_id,
            'userMicrosoftCalendarId' => $pivot?->microsoft_calendar_id,
            'event_category_counts' => $eventCategoryCounts,
            'mergeCandidates' => $mergeCandidates,
            'mergeSuggestion' => $mergeSuggestion,
            'socialClickTotals' => $this->socialClickTotals($role),
            'listAnimationPreviewEvents' => $this->listAnimationPreviewEvents($role),
        ];

        return view('role/edit', $data);
    }

    public function update(RoleUpdateRequest $request, $subdomain, UpdateSchedule $updateSchedule): RedirectResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // The CalDAV connection, the direction it syncs in and what a deleted calendar event does
        // are the owner's: ScheduleSaveGuard holds them for anyone else, with the rest of what this
        // save may not change.
        $isOwner = (int) auth()->id() === (int) $role->user_id;

        $result = $updateSchedule->handle($request->toInput($role, $isOwner));

        // What a step asked to tell the member, flashed before the response's own, as the steps
        // flashed it before the redirect was built.
        foreach ($result->notices as [$key, $message]) {
            session()->flash($key, $message);
        }

        if ($result instanceof UpdateScheduleRefused) {
            $back = redirect()->back();

            // The post as sent, not as ScheduleSaveGuard left it: withInput() reads the app's own
            // request, which the guard never touched (RoleUpdateDoorCharacterizationTest).
            return ($result->withInput ? $back->withInput() : $back)->withErrors($result->errors);
        }

        $redirect = redirect(route('role.view_admin', ['subdomain' => $result->role->subdomain, 'tab' => 'schedule']));
        foreach ($result->with as $key => $value) {
            $redirect->with($key, $value);
        }

        return $redirect->with($result->flashKey, $result->flashMessage);
    }

    public function previewLink(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate(['url' => 'required|string|url|max:1000']);

        // A link to Instagram, Facebook, LinkedIn or X keeps what makes it an account and loses
        // what the app it was copied from added ("instagram.com/band/?igsh=...").
        $urlInfo = UrlUtils::getUrlInfo(UrlUtils::tidyAskedLink($request->url));
        if ($urlInfo === null) {
            return response()->json(['error' => __('messages.invalid_url')], 422);
        }

        $urlInfo->brand = UrlUtils::getBrand($urlInfo->url);
        $urlInfo->clean_url = UrlUtils::clean($urlInfo->url);
        $urlInfo->platform = UrlUtils::detectPlatform($urlInfo->url);
        // Which of the four networks the setup guide asks for this is an account on, if any: the
        // form's buttons for those networks hide by it.
        $urlInfo->asked_platform = UrlUtils::askedAccountPlatform($urlInfo->url);

        $role = Role::subdomain($subdomain)->first();
        $taken = $role ? $this->takenSlugs($role) : [];

        // The slug this link gets for free the moment it is saved - the same answer
        // Role::shortLinkSlugs() will give it, computed against everything already spoken for.
        // The AP renders it as the row's live address, so the two must not disagree.
        $urlInfo->auto_slug = UrlUtils::shortLinkSlugs([['url' => $urlInfo->url]], $taken)[0] ?? '';

        // Offered as a placeholder for the editor, never stored on the owner's behalf. Numbered
        // ("promee-2") where auto_slug gives up, so accepting it cannot fail the validation it is
        // about to be checked against.
        $urlInfo->suggested_slug = UrlUtils::suggestLinkSlug($urlInfo->url, $taken);

        return response()->json($urlInfo);
    }

    /**
     * Every first path segment already spoken for on this schedule: sub-schedule slugs, live
     * short links, and the literal routes registered ahead of the /{slug} catch-all.
     *
     * @return array<int, string>
     */
    private function takenSlugs(Role $role): array
    {
        $taken = array_merge(
            $role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->all(),
            UrlUtils::reservedPathSlugs(),
            array_filter($role->shortLinkSlugs()),
        );

        return array_values(array_unique($taken));
    }

    /**
     * Up to four of the schedule's own events for the event-animation preview on the edit page,
     * so an owner watches THEIR lineup arrive rather than grey bars: the next upcoming ones,
     * topped up with the most recent past ones for a schedule with little ahead of it. Drafts are
     * left out, so the preview shows what guests see.
     *
     * getStartDateTime(null, true), not the bare call: without $locale it returns UTC, and an
     * evening show in the Americas lands on the next day. creatorRole is what resolves the
     * schedule's zone, and roles feeds the image fallback, so both are eager loaded.
     *
     * @return array<int, array{name: string, image: string|null, month: string, day: string, weekday: string, time: string, date: string}>
     */
    private function listAnimationPreviewEvents(Role $role): array
    {
        $query = fn () => $role->events()
            ->wherePivot('is_accepted', true)
            ->where('is_draft', false)
            ->with(['creatorRole', 'roles']);

        $upcoming = $query()
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(4)
            ->get();

        $events = $upcoming->count() < 4
            ? $upcoming->concat($query()
                ->where('starts_at', '<', now())
                ->orderByDesc('starts_at')
                ->limit(4 - $upcoming->count())
                ->get())
            : $upcoming;

        return $events->map(function (Event $event) use ($role) {
            $start = $event->getStartDateTime(null, true);

            return [
                'name' => (string) $event->name,
                'image' => $event->getImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
                'month' => $start->locale(app()->getLocale())->translatedFormat('M'),
                'day' => $start->format('j'),
                // The weekday over the day, as the public list's date tile has it.
                'weekday' => $start->locale(app()->getLocale())->translatedFormat('D'),
                // The clock time, where the preview's cards used to draw grey bars.
                'time' => $start->format($role->use_24_hour_time ? 'G:i' : 'g:i A'),
                // The day itself, for the Style tab's preview, which draws the month an event is in.
                'date' => $start->format('Y-m-d'),
            ];
        })->values()->all();
    }

    /**
     * All-time click totals per analytics key, for the short-link rows in the AP.
     *
     * Keyed the same way recordSocialClick() writes them, so a link carrying both /facebook and a
     * custom /fb reports one combined figure rather than a split one. Answers "is this link
     * used", which is why there is no date window.
     *
     * @return array<string, int>
     */
    private function socialClickTotals(Role $role): array
    {
        return AnalyticsSocialClicksDaily::forRoles([$role->id])
            ->selectRaw('platform, SUM(clicks) as clicks')
            ->groupBy('platform')
            ->pluck('clicks', 'platform')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    public function validateAddress(Request $request)
    {
        $role = new Role;
        $role->fill($request->all());

        if ($address = $role->fullAddress()) {
            // Through the shared cache, like the saving hook, so an address already resolved is
            // not paid for twice. Anything but a hit is asked again: someone is waiting on this.
            $geocode = GeocodingService::lookup($address, fresh: true);

            if ($geocode['status'] === GeocodingService::NOT_CONFIGURED) {
                return response()->json(['error' => 'Geocoding service not configured'], 500);
            }

            // Only Google saying "no such address" is a verdict on what was typed. A timeout, an
            // exhausted quota or a rejected key is ours, and must not read as a wrong address.
            if (GeocodingService::isDefinitiveMiss($geocode)) {
                return response()->json(['error' => 'Address validation failed'], 400);
            }

            if (! GeocodingService::isResolved($geocode)) {
                return response()->json(['error' => 'Failed to validate address'], 500);
            }

            $addressComponents = $geocode['address_components'];

            $addressParts = [
                'street_number' => '',
                'route' => '',
                'sublocality_level_1' => '',
                'locality' => '',
                'administrative_area_level_1' => '',
                'postal_code' => '',
                'country' => '',
            ];

            foreach ($addressComponents as $component) {
                foreach ($component['types'] as $type) {
                    if (array_key_exists($type, $addressParts)) {
                        $addressParts[$type] = $type == 'country' ? $component['short_name'] : $component['long_name'];
                    }
                }
            }

            $address1 = trim($addressParts['street_number'].' '.$addressParts['route']);
            $address2 = $addressParts['sublocality_level_1'];
            $city = $addressParts['locality'] ?: $addressParts['sublocality_level_1'];
            $state = $addressParts['administrative_area_level_1'];
            $postal_code = $addressParts['postal_code'];
            $country = $addressParts['country'];

            return response()->json([
                'success' => true,
                'data' => [
                    'address1' => $address1,
                    'address2' => $address2,
                    'city' => $city,
                    'state' => $state,
                    'postal_code' => $postal_code,
                    'country' => $country,
                    'formatted_address' => $address1.' '.$city.' '.$state.' '.$postal_code,
                    'lat' => $geocode['lat'],
                    'lng' => $geocode['lng'],
                ],
            ]);
        }

        return response()->json(['error' => 'No address provided'], 400);
    }

    public function changePlan($subdomain, $plan_type)
    {
        if ($plan_type !== 'free') {
            abort(422);
        }

        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (auth()->user()->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.unauthorized'));
        }

        if ($role->hasActiveSubscription() || $role->onGracePeriod()) {
            return redirect()->back()->with('error', __('messages.cancel_subscription_first'));
        }

        $role->plan_type = $plan_type;
        $role->plan_expires = null;
        // Back on the free tier, so there is no granted plan left to attribute.
        $role->plan_source = null;
        $role->save();

        return redirect()->back()->with('message', __('messages.plan_changed'));
    }

    public function updateAllSlugs(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $pattern = $request->input('slug_pattern', '');

        // Save the pattern to the role so future events use it too
        $role->slug_pattern = $pattern;
        $role->save();

        // Its own events: a schedule an event is merely linked to does not rename that event's address.
        $events = $role->ownEvents()->with('roles')->get();
        $count = 0;
        $usedSlugs = [];

        foreach ($events as $event) {
            $venue = $event->venue;
            $newSlug = SlugPatternUtils::generateSlug(
                $pattern,
                $event->name,
                $event->name_en,
                $event,
                $role,
                $venue
            );

            // Ensure slug uniqueness within this role
            if (isset($usedSlugs[$newSlug])) {
                $suffix = 2;
                while (isset($usedSlugs[$newSlug.'-'.$suffix])) {
                    $suffix++;
                }
                $newSlug = $newSlug.'-'.$suffix;
            }
            $usedSlugs[$newSlug] = true;

            if ($newSlug !== $event->slug) {
                $event->slug = $newSlug;
                $event->save();
                $count++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => __('messages.events_slugs_updated', ['count' => $count]),
        ]);
    }

    public function updateAllCategories(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $categoryId = (int) $request->input('category_id');
        $validCategories = collect($role->getEventCategories())->pluck('id')->all();

        if (! in_array($categoryId, $validCategories, true)) {
            return response()->json(['success' => false, 'message' => __('messages.invalid_value')], 422);
        }

        $categoryName = $role->getCategoryName($categoryId);
        $eventIds = $role->ownEvents()->pluck('events.id');
        $count = Event::whereIn('id', $eventIds)->update([
            'category_id' => $categoryId,
            'category_name' => $categoryName,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('messages.events_category_updated', ['count' => $count]),
        ]);
    }

    public function testImport(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $roleId = $role->id;

        if (! $roleId) {
            return response()->json(['success' => false, 'message' => __('messages.role_id_required')]);
        }

        // Ensure roleId is properly formatted
        if (! is_numeric($roleId)) {
            $roleId = UrlUtils::decodeId($roleId);
        }

        try {
            // Get URLs and cities from the request
            $urls = $request->input('urls', []);
            $cities = $request->input('cities', []);

            // Filter out empty values
            $urls = array_filter(array_map('trim', $urls));
            $cities = array_filter(array_map('trim', $cities));

            // Validate URLs against SSRF
            foreach ($urls as $url) {
                if (! UrlUtils::isUrlSafe($url)) {
                    return response()->json([
                        'success' => false,
                        'message' => __('messages.invalid_url'),
                    ]);
                }
            }

            if (empty($urls) && empty($cities)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.please_enter_urls_or_cities'),
                ]);
            }

            // Capture output using BufferedOutput
            $output = new BufferedOutput;

            $artisanParams = [
                '--role_id' => (string) $roleId,
                '--test' => null,
            ];

            // Add URLs and cities as command line arguments
            foreach ($urls as $url) {
                $artisanParams['--urls'][] = $url;
            }
            foreach ($cities as $city) {
                $artisanParams['--cities'][] = $city;
            }

            $exitCode = \Artisan::call('app:import-curator-events', $artisanParams, $output);

            $outputText = $output->fetch();

            // Strip file paths from output to avoid leaking server internals
            $outputText = preg_replace('#(/[a-zA-Z0-9._-]+){3,}#', '[path]', $outputText);

            // Check if the command was successful - look for completion message or successful processing
            $isSuccessful = strpos($outputText, 'Import completed') !== false ||
                           strpos($outputText, 'Import test successful') !== false ||
                           $exitCode === 0;

            // If no events were processed but the command ran successfully, that's still a success
            if ($isSuccessful) {
                return response()->json([
                    'success' => true,
                    'message' => __('messages.import_test_success'),
                    'output' => $outputText,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.import_test_error'),
                    'output' => $outputText,
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('messages.import_test_error'),
            ]);
        }
    }
}
