<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Setting;
use App\Services\AdsService;
use App\Services\AuditService;
use App\Services\FederationService;
use App\Services\Stay22Service;
use App\Support\HomeSchedule;
use App\Utils\HomeQuotes;
use App\Utils\MoneyUtils;
use App\Utils\PlatformCurrency;
use App\Utils\PlatformPricing;
use App\Utils\UrlUtils;
use App\View\Admin\SettingsPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminSettingsController extends Controller
{
    /**
     * Show the global site settings form (custom header/footer code).
     */
    public function settings(Request $request): View|RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Links that have to survive the admin password confirm (the adoption prompt, the
        // docs) ask for the network card with a query string: intended() keeps it, where it
        // drops a #fragment. Browsers do keep a fragment from a Location header, so turn it
        // back into the anchor here.
        if (in_array($request->query('card'), ['federation', 'home-schedule', 'site-address'], true)) {
            // From the dashboard's invitation to join the network: the card is marked and says
            // what happens next, once (admin/settings).
            $redirect = redirect()->to(route('admin.settings').'#'.$request->query('card'));

            return $request->query('card') === 'federation' && $request->query('from') === 'invite'
                ? $redirect->with('federation_from_invite', true)
                : $redirect;
        }

        $admin = auth()->user();

        return view('admin.settings', (new SettingsPage)->load($admin, session('federation_from_invite'), is_demo_mode()));
    }

    /**
     * Persist the monetization settings (AdSense + native promotions network).
     *
     * Deliberately a separate endpoint from updateSettings(). The cards that share that
     * action each have to carry every other card's values through as hidden inputs, which
     * grows quadratically and fails silently - saving one card wipes another. Owning only
     * the ads_* keys means this card needs no pass-through and can clobber nothing.
     */
    public function updateAdsSettings(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Same three conditions as the card's own visibility, so a POST cannot store settings
        // for a deployment that can never act on them.
        if (! AdsService::isEnabled() || ! config('app.hosted') || config('app.is_nexus')) {
            return redirect()->route('admin.settings')->with('error', __('messages.not_authorized'));
        }

        $request->validate([
            'ads_adsense_enabled' => ['nullable', 'boolean'],
            // Both of these are interpolated into a <script src> URL, so they are validated
            // rather than trusted just because a super-admin typed them.
            'ads_adsense_client_id' => ['nullable', 'string', 'max:64', 'regex:/^ca-pub-\d{10,20}$/'],
            'ads_adsense_slot_id' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/'],
            'ads_personalized' => ['nullable', 'boolean'],
            'ads_native_enabled' => ['nullable', 'boolean'],
            'ads_native_priority' => ['nullable', 'boolean'],
            'ads_native_cpm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'ads_native_cpc' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $flags = ['adsense_enabled', 'personalized', 'native_enabled', 'native_priority'];
        $values = ['adsense_client_id', 'adsense_slot_id', 'native_cpm', 'native_cpc'];

        $old = [];
        $new = [];

        // Booleans are stored as '1'/'0', never '1'/null. A null read falls through to the
        // config/env default in AdsService::setting(), so storing null for "off" would make
        // the switch silently mean "on" wherever the matching env var is set.
        foreach ($flags as $flag) {
            $old['ads_'.$flag] = Setting::get('ads_'.$flag);
            $new['ads_'.$flag] = $request->boolean('ads_'.$flag) ? '1' : '0';
            Setting::set('ads_'.$flag, $new['ads_'.$flag]);
        }

        foreach ($values as $value) {
            $old['ads_'.$value] = Setting::get('ads_'.$value);
            $new['ads_'.$value] = $request->input('ads_'.$value);
            Setting::set('ads_'.$value, $new['ads_'.$value]);
        }

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            auth()->id(),
            null,
            null,
            $old,
            $new,
            'Updated monetization settings',
        );

        return redirect()->route('admin.settings')->with('success', __('messages.settings_saved'));
    }

    /**
     * Which schedule a selfhost install shows at its own address, if any (App\Support\HomeSchedule).
     * Its own endpoint, like the other cards: a shared one would have to carry this through.
     */
    public function updateHomeSchedule(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin() || ! HomeSchedule::available()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Only from the set the card offers, by encoded id like every id the page prints.
        $offered = HomeSchedule::choices()
            ->mapWithKeys(fn ($role) => [UrlUtils::encodeId($role->id) => $role->id]);

        $request->validate([
            'home_schedule' => ['nullable', 'string', Rule::in($offered->keys()->all())],
        ]);

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $old = ['home_schedule_id' => HomeSchedule::id()];
        $new = ['home_schedule_id' => $request->filled('home_schedule') ? $offered[$request->input('home_schedule')] : null];

        // Whatever is saved here is somebody's choice, not the update's default any more.
        if (Setting::get(HomeSchedule::ADOPTED) !== null) {
            Setting::set(HomeSchedule::ADOPTED, null);
        }

        // A save is a choice even when it leaves things as they were: "None" saved over nothing used
        // to leave no row, and an update's default (HomeSchedule::adoptIfAlone()) would have
        // overridden it. Written directly when unchanged, so it re-sends nothing and logs nothing.
        if ($old === $new && ! Setting::query()->where('key', HomeSchedule::SETTING)->exists()) {
            Setting::set(HomeSchedule::SETTING, $new['home_schedule_id'] ? (string) $new['home_schedule_id'] : null);
        }

        if ($old !== $new) {
            HomeSchedule::set($new['home_schedule_id']);

            AuditService::log(
                AuditService::ADMIN_SETTINGS_UPDATE,
                auth()->id(),
                null,
                null,
                $old,
                $new,
                'Updated home schedule',
            );
        }

        return redirect()->to(route('admin.settings').'#home-schedule')->with('success', __('messages.settings_saved'));
    }

    /**
     * Persist the installation's own currency.
     *
     * Display only: what a customer is actually charged comes from the Stripe Price the
     * matching Price ID points at, exactly as with STRIPE_PRICE_*_AMOUNT. This decides
     * the symbol the app prints beside those amounts, and the fallback currency for a new
     * event whose schedule has no country set.
     */
    public function updateCurrencySettings(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $request->validate([
            // Against the list the pickers actually offer, not just size:3. Nothing else in
            // the app validates a currency code, so a typo here would otherwise render as a
            // bare three-letter suffix on every price the platform quotes.
            'platform_currency' => ['required', 'string', Rule::in(MoneyUtils::currencyCodes())],
        ]);

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $code = strtoupper((string) $request->input('platform_currency'));

        $old = ['platform_currency' => Setting::get('platform_currency')];
        $new = ['platform_currency' => $code];

        Setting::set('platform_currency', $code);

        // The redirect below re-renders the settings page in the same process, and
        // PlatformCurrency memoizes for the request.
        PlatformCurrency::flush();

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            auth()->id(),
            null,
            null,
            $old,
            $new,
            'Updated platform currency',
        );

        return redirect()->route('admin.settings')->with('success', __('messages.settings_saved'));
    }

    /**
     * Persist what this installation ADVERTISES its plans at.
     *
     * A label, not a price. What a customer is charged comes from the Stripe Price the matching
     * price ID points at, and nothing reconciles the two - so a real price change is three edits
     * (Stripe, the price ID, then this form) and doing only the last one makes the site advertise
     * a figure it will not bill.
     *
     * Blank clears the override and falls back to STRIPE_PRICE_*_AMOUNT. Revenue reporting
     * deliberately keeps reading that env value: see PlanPriceUtils::amountFor().
     */
    public function updatePlanPricingSettings(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Same condition as the card's own visibility ('planPricingAvailable' in settings()), as
        // updateAdsSettings() does, so a POST cannot store prices nothing on this install renders.
        if (! config('app.hosted') && ! config('app.is_nexus')) {
            return redirect()->route('admin.settings')->with('error', __('messages.not_authorized'));
        }

        // nullable, so clearing a field is how an operator reverts to .env - there is no other
        // reset affordance. gt:0 rather than min:0 because a paid plan priced at zero renders
        // "0/month" across ~60 marketing pages and the JSON-LD offers Google reads; an operator
        // who does not sell a tier leaves it blank instead. decimal:0,2 because plan amounts are
        // money, and max bounds a fat-finger before it reaches structured data.
        $rules = ['nullable', 'numeric', 'gt:0', 'max:99999', 'decimal:0,2'];

        $request->validate([
            'plan_price_pro_monthly' => $rules,
            'plan_price_pro_yearly' => $rules,
            'plan_price_enterprise_monthly' => $rules,
            'plan_price_enterprise_yearly' => $rules,
        ]);

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $old = [];
        $new = [];

        foreach (PlatformPricing::settingKeys() as $key) {
            $old[$key] = Setting::get($key);
            $new[$key] = $request->filled($key) ? (string) $request->input($key) : null;

            Setting::set($key, $new[$key]);
        }

        // Setting::set() already forgot the shared cache; this drops the per-request memo so the
        // redirect below re-renders the new prices rather than the ones this request started with.
        PlatformPricing::flush();

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            auth()->id(),
            null,
            null,
            $old,
            $new,
            'Updated plan pricing',
        );

        return redirect()->route('admin.settings')->with('success', __('messages.settings_saved'));
    }

    /**
     * Persist the operator's fallback Stay22 affiliate ID.
     *
     * Its own endpoint rather than part of updateAdsSettings(), which refuses the request
     * unless ADS_ENABLED && hosted && ! nexus - conditions that do not apply here and would
     * make the field unreachable exactly where it is wanted. Also its own Setting key,
     * without the `ads_` prefix, because AdsService::setting() short-circuits on the ads
     * master switch and would make the value unreadable whenever ADS_ENABLED is false.
     */
    public function updateStay22Settings(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Same condition as the card's own visibility, so a POST cannot store a setting for
        // a deployment that can never act on it.
        if (! Stay22Service::isEnabled()) {
            return redirect()->route('admin.settings')->with('error', __('messages.not_authorized'));
        }

        $request->validate([
            // Interpolated into the embed URL as the first query parameter, so it is validated
            // rather than trusted just because a super-admin typed it.
            'stay22_aid' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
        ]);

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $aid = trim((string) $request->input('stay22_aid'));

        $old = ['stay22_aid' => Setting::get('stay22_aid')];
        $new = ['stay22_aid' => $aid === '' ? null : $aid];

        Setting::set('stay22_aid', $new['stay22_aid']);

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            auth()->id(),
            null,
            null,
            $old,
            $new,
            'Updated Stay22 accommodation settings',
        );

        return redirect()->route('admin.settings')->with('success', __('messages.settings_saved'));
    }

    /**
     * Store the homepage's quotes (App\Utils\HomeQuotes). Each row names a schedule by its
     * subdomain, which is kept as the schedule's id, so a later rename carries over. The person's
     * name is optional and is the operator's to enter with their permission; it stays in the
     * Setting and out of the audit row.
     */
    public function updateHomeQuotes(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (! config('app.is_nexus')) {
            abort(404);
        }

        $text = fn ($value) => is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
        // Only a stored quote whose schedule is down may keep it with no subdomain: emptying the
        // subdomain of a quote on a live schedule is asking for a schedule, and says so.
        $storedIds = array_column(HomeQuotes::stored(), 'role_id');
        $storedIds = array_values(array_diff($storedIds, Role::whereIn('id', $storedIds ?: [0])->where('is_deleted', false)->pluck('id')->map(fn ($id) => (int) $id)->all()));

        $rows = [];
        foreach (array_slice((array) $request->input('quotes', []), 0, HomeQuotes::MAX) as $i => $row) {
            $row = is_array($row) ? $row : [];
            $rows[(int) $i] = [
                'subdomain' => strtolower($text($row['subdomain'] ?? '')),
                'quote' => $text($row['quote'] ?? ''),
                'title' => $text($row['title'] ?? ''),
                'name' => $text($row['name'] ?? ''),
                // A stored quote whose schedule is down shows with an empty subdomain; posted back
                // that way it keeps its schedule (HomeQuotes leaves it off the page meanwhile).
                'keep' => is_numeric($row['role_id'] ?? null) && in_array((int) $row['role_id'], $storedIds, true) ? (int) $row['role_id'] : null,
            ];
        }

        $roles = [];
        $validator = Validator::make(['quotes' => $rows], [
            'quotes' => ['array', 'max:'.HomeQuotes::MAX],
            'quotes.*.subdomain' => ['nullable', 'string', 'max:63'],
            'quotes.*.quote' => ['nullable', 'string', 'max:'.HomeQuotes::QUOTE_MAX],
            'quotes.*.title' => ['nullable', 'string', 'max:'.HomeQuotes::TITLE_MAX],
            'quotes.*.name' => ['nullable', 'string', 'max:'.HomeQuotes::NAME_MAX],
        ]);
        $validator->after(function ($validator) use ($rows, &$roles) {
            foreach ($rows as $i => $row) {
                if ($row['subdomain'] === '' && $row['quote'] === '' && $row['title'] === '' && $row['name'] === '') {
                    continue;
                }
                foreach (['quote', 'title', 'name'] as $field) {
                    if (str_contains($row[$field], "\u{2014}")) {
                        $validator->errors()->add("quotes.{$i}.{$field}", __('messages.home_quotes_no_em_dash'));
                    }
                }
                if ($row['subdomain'] === '' && $row['keep'] !== null && $row['quote'] !== '') {
                    $roles[$i] = $row['keep'];

                    continue;
                }
                if ($row['subdomain'] === '' || $row['quote'] === '') {
                    $validator->errors()->add("quotes.{$i}.".($row['quote'] === '' ? 'quote' : 'subdomain'), __('messages.home_quotes_needs_both'));

                    continue;
                }
                $role = Role::where('subdomain', $row['subdomain'])->where('is_deleted', false)->first();
                if (! $role) {
                    $validator->errors()->add("quotes.{$i}.subdomain", __('messages.home_quotes_unknown_schedule'));

                    continue;
                }
                $roles[$i] = $role->id;
            }
        });
        $validator->validate();

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $quotes = [];
        foreach ($rows as $i => $row) {
            if (isset($roles[$i])) {
                $quotes[] = ['role_id' => $roles[$i], 'quote' => $row['quote'], 'title' => $row['title'], 'name' => $row['name']];
            }
        }

        $before = count(HomeQuotes::stored());
        HomeQuotes::save($quotes);

        // The count only: the words are the operator's to keep in the setting, not to copy into
        // every audit row.
        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            auth()->id(),
            null,
            null,
            ['home_quotes' => $before],
            ['home_quotes' => count($quotes)],
            'Updated the homepage quotes',
        );

        return redirect()->to(route('admin.settings').'#home-quotes')->with('success', __('messages.settings_saved'));
    }

    /**
     * Persist the global site settings (custom header/footer code).
     *
     * Operator-only (super-admin) data, injected raw into public guest pages,
     * so there is no sanitization step - see Setting / app-guest injection.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $request->validate([
            'custom_header_code' => ['nullable', 'string', 'max:65535'],
            'custom_footer_code' => ['nullable', 'string', 'max:65535'],
            'federation_settings_submitted' => ['nullable', 'boolean'],
            'federation_enabled' => ['nullable', 'boolean'],
            'federation_contact_email' => ['nullable', 'email', 'max:191'],
            'list_schedules' => ['nullable', 'array', 'max:1000'],
            'list_schedules.*' => ['string'],
        ]);

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        // Only when the federation form was the one submitted. Both cards on this page
        // post to this endpoint, and an unchecked toggle is indistinguishable from an
        // absent field - so without this marker, saving the header/footer card would
        // silently disable federation and wipe the contact email. Same guard idea as
        // event_categories_submitted in RoleController::update(). And the reverse: the
        // network card does not carry the header/footer code, so it leaves that alone
        // rather than writing back whatever an older copy of the page held.
        if (! config('app.is_nexus') && $request->boolean('federation_settings_submitted')) {
            $federation = app(FederationService::class);
            $wasEnabled = (bool) Setting::get('federation_enabled');
            $nowEnabled = $request->boolean('federation_enabled');
            $newEmail = trim((string) $request->input('federation_contact_email'));
            $statusBefore = $federation->status();

            Setting::set('federation_enabled', $nowEnabled ? '1' : null);
            Setting::set('federation_contact_email', $request->input('federation_contact_email'));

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
            if ($nowEnabled && ! is_demo_mode()) {
                $offered = $federation->ownedUndecidedSchedules(auth()->user())->pluck('id')->flip();
                $ticked = collect($request->input('list_schedules', []))
                    ->map(fn ($hash) => (int) UrlUtils::decodeId($hash))
                    ->filter(fn ($id) => $id && isset($offered[$id]))
                    ->values()
                    ->all();

                $listed = $federation->listSchedulesFor(auth()->user(), $ticked);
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
                auth()->id(),
                null,
                null,
                ['federation_enabled' => $wasEnabled],
                ['federation_enabled' => $nowEnabled, 'listed_schedules' => $listed->count()],
                'Updated network sharing settings',
            );

            // Back to the card, not the top of the page, with a toast: `success` is not a
            // toast key, and the header/footer card sits above this one.
            $redirect = redirect()->to(route('admin.settings').'#federation');

            $listedClause = $listed->isEmpty() ? '' : ' '.trans_choice('messages.federation_saved_listed', $listed->count(), [
                'count' => $listed->count(),
                'name' => $listed->first()->name,
            ]);

            // A re-registration from a different address sends an approved install back for
            // review. That is the one outcome here the operator must not miss.
            if ($statusBefore === 'approved' && $federation->status() !== 'approved') {
                return $redirect->with('warning', __('messages.federation_rereview_warning').$listedClause);
            }

            if ($nowEnabled && ! $wasEnabled) {
                // Decided after register(), which reports where the install stands: switching an
                // approved install back on is not a new review, and nothing is emailed for it.
                $message = match ($federation->status()) {
                    'approved' => __('messages.federation_saved_enabled_approved'),
                    'suspended' => __('messages.federation_state_suspended'),
                    default => $newEmail !== ''
                        ? __('messages.federation_saved_enabled', ['email' => $newEmail])
                        : __('messages.federation_saved_enabled_no_email'),
                };
            } elseif ($wasEnabled && ! $nowEnabled) {
                $message = __('messages.federation_saved_disabled');
            } else {
                $message = __('messages.settings_saved');
            }

            return $redirect->with('message', $message.$listedClause);
        }

        $old = [
            'custom_header_code' => Setting::get('custom_header_code'),
            'custom_footer_code' => Setting::get('custom_footer_code'),
        ];
        $new = [
            'custom_header_code' => $request->input('custom_header_code'),
            'custom_footer_code' => $request->input('custom_footer_code'),
        ];

        Setting::set('custom_header_code', $new['custom_header_code']);
        Setting::set('custom_footer_code', $new['custom_footer_code']);

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            auth()->id(),
            null,
            null,
            $old,
            $new,
            'Updated site header/footer code',
        );

        return redirect()->route('admin.settings')->with('success', __('messages.settings_saved'));
    }
}
