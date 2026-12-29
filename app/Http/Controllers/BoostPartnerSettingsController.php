<?php

namespace App\Http\Controllers;

use App\Actions\Promotions\CheckPartnerConnection;
use App\Actions\Promotions\ChoosePartnerAssets;
use App\Actions\Promotions\DisconnectPartner;
use App\Actions\Promotions\ForgetMetaUser;
use App\Actions\Promotions\OpenPartnerCardForm;
use App\Actions\Promotions\PartnerCheck;
use App\Actions\Promotions\PartnerConnectionRefused;
use App\Actions\Promotions\SavePartnerCard;
use App\Actions\Promotions\SharePartnerAssets;
use App\Actions\Promotions\TakePartnerLogin;
use App\Models\BoostPartner;
use App\Services\Promotions\FacebookPartnerLogin;
use App\Support\SiteAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The Boosts tab of a partner's settings: its Facebook Page and Meta ad account, how its
 * Businesses pay it, and the card the platform's monthly fee is charged to.
 *
 * Two ways to connect:
 *  - partner share: the partner shares its ad account and Page with the platform's Meta
 *    Business and enters the two IDs. We cannot tell which of our accounts shared an asset, so
 *    a platform admin confirms the IDs once before anything launches.
 *  - Facebook Login for Business: the partner approves on Facebook's own screen and picks from
 *    its own Pages and ad accounts. Offered only once META_LOGIN_CONFIG_ID is set (App Review).
 */
class BoostPartnerSettingsController extends Controller
{
    protected const SECTION = '#section-boost-account';

    public function saveShare(Request $request)
    {
        $partner = $this->partner();
        $request->validate([
            'page_id' => 'required|string|max:255',
            'ad_account_id' => 'required|string|max:255',
        ]);

        $pageId = self::digits($request->page_id);
        $adAccountId = self::digits($request->ad_account_id);
        if (! $pageId || ! $adAccountId) {
            return $this->back()->withErrors(['page_id' => __('messages.boost_partner_ids_invalid')])->withInput();
        }

        $result = app(SharePartnerAssets::class)->handle($partner, $adAccountId, $pageId, auth()->id());
        if ($result === PartnerConnectionRefused::HeldElsewhere) {
            return $this->back()->withErrors(['ad_account_id' => __('messages.boost_partner_ids_taken')])->withInput();
        }

        return $this->answer($result);
    }

    public function check(CheckPartnerConnection $check)
    {
        return $this->answer($check->handle($this->partner()));
    }

    public function disconnect(DisconnectPartner $disconnect)
    {
        $refused = $disconnect->handle($this->partner(), auth()->user());

        return $refused ? $this->answer($refused) : $this->back()->with('message', __('messages.boost_partner_disconnected'));
    }

    // -------------------------------------------------------------------------------------
    // Facebook Login for Business
    // -------------------------------------------------------------------------------------

    public function login(Request $request)
    {
        $this->partner();
        $configId = config('services.meta.login_config_id');
        if (! $configId || ! config('services.meta.app_id')) {
            abort(404);
        }

        $state = Str::random(40);
        $request->session()->put('boost_partner_oauth_state', $state);

        return redirect()->away(FacebookPartnerLogin::address($configId, $this->callbackAddress(), $state));
    }

    public function callback(Request $request)
    {
        $partner = $this->partner();
        $expected = $request->session()->pull('boost_partner_oauth_state');
        if (! $expected || ! hash_equals($expected, (string) $request->state) || ! $request->filled('code')) {
            return $this->back()->with('error', __('messages.boost_partner_login_failed'));
        }

        $login = FacebookPartnerLogin::exchange((string) $request->code, $this->callbackAddress());
        if (! $login) {
            return $this->back()->with('error', __('messages.boost_partner_login_failed'));
        }

        $result = app(TakePartnerLogin::class)->handle($partner, $login, auth()->id());
        if ($result === PartnerConnectionRefused::BoostsRunning) {
            return $this->answer($result);
        }

        // What the token reaches, offered to pick from (selectAssets()) once the login is taken.
        $request->session()->put('boost_partner_assets', ['pages' => $login->pages, 'ad_accounts' => $login->adAccounts]);

        return $result ? $this->answer($result) : $this->back()->with('message', __('messages.boost_partner_pick_assets'));
    }

    private function callbackAddress(): string
    {
        return SiteAddress::registeredUrl(route('boost.partner.settings.callback'), request());
    }

    public function selectAssets(Request $request)
    {
        $partner = $this->partner();
        $assets = $request->session()->get('boost_partner_assets', ['pages' => [], 'ad_accounts' => []]);

        $request->validate([
            'page_id' => 'required|string|in:'.implode(',', array_column($assets['pages'], 'id')),
            'ad_account_id' => 'required|string|in:'.implode(',', array_column($assets['ad_accounts'], 'id')),
        ]);

        $result = app(ChoosePartnerAssets::class)->handle($partner, (string) $request->ad_account_id, (string) $request->page_id);
        if (! in_array($result, [PartnerConnectionRefused::NoLogin, PartnerConnectionRefused::OtherCurrency, PartnerConnectionRefused::BoostsRunning], true)) {
            $request->session()->forget('boost_partner_assets');
        }

        return $this->answer($result);
    }

    // -------------------------------------------------------------------------------------
    // How Businesses pay, and the fee card
    // -------------------------------------------------------------------------------------

    public function saveInstructions(Request $request)
    {
        $partner = $this->partner();
        $request->validate(['payment_instructions' => 'nullable|string|max:500']);
        $partner->forceFill(['payment_instructions' => $request->payment_instructions ?: null])->save();

        return redirect()->to(route('profile.edit').self::SECTION)->with('message', __('messages.boost_partner_instructions_saved'));
    }

    public function cardIntent(OpenPartnerCardForm $openForm)
    {
        $partner = $this->partner();
        if (! config('services.stripe_platform.secret')) {
            return response()->json(['error' => __('messages.boost_partner_card_unavailable')], 422);
        }

        try {
            $intent = $openForm->handle($partner, auth()->user());
        } catch (\Exception $e) {
            report($e);

            return response()->json(['error' => __('messages.boost_partner_card_unavailable')], 422);
        }

        return response()->json(['client_secret' => $intent->client_secret, 'key' => config('services.stripe_platform.key')]);
    }

    public function saveCard(Request $request, SavePartnerCard $saveCard)
    {
        $partner = $this->partner();
        $request->validate(['setup_intent' => 'required|string|max:255']);

        try {
            $saved = $saveCard->handle($partner, $request->setup_intent);
        } catch (\Exception $e) {
            report($e);
            $saved = false;
        }

        return $saved
            ? response()->json(['ok' => true])
            : response()->json(['error' => __('messages.boost_partner_card_failed')], 422);
    }

    // -------------------------------------------------------------------------------------
    // Meta's callbacks for Facebook Login for Business (no session: Meta signs the request)
    // -------------------------------------------------------------------------------------

    public function deauthorize(Request $request)
    {
        $this->forgetMetaUser($request, andWho: false);

        return response()->json(['ok' => true]);
    }

    public function dataDeletion(Request $request)
    {
        $userId = $this->forgetMetaUser($request, andWho: true);
        $code = substr(hash('sha256', (string) $userId.config('app.key')), 0, 16);

        return response()->json([
            'url' => route('profile.edit').self::SECTION,
            'confirmation_code' => $code,
        ]);
    }

    /** Forget whoever Meta names in its signed request (ForgetMetaUser), and say who that was. */
    protected function forgetMetaUser(Request $request, bool $andWho): ?string
    {
        $signed = (string) $request->input('signed_request');
        $parts = explode('.', $signed, 2);
        $secret = (string) config('services.meta.app_secret');
        if (count($parts) !== 2 || ! $secret) {
            abort(400);
        }

        [$sig, $payload] = $parts;
        $decode = fn ($v) => base64_decode(strtr($v, '-_', '+/'));
        if (! hash_equals(hash_hmac('sha256', $payload, $secret, true), (string) $decode($sig))) {
            abort(400);
        }

        $userId = (string) (json_decode((string) $decode($payload), true)['user_id'] ?? '');
        if ($userId === '') {
            return null;
        }

        app(ForgetMetaUser::class)->handle($userId, $andWho);

        return $userId;
    }

    // -------------------------------------------------------------------------------------

    /** What a change or a check of the connection came to, in the settings page's words. */
    private function answer(PartnerCheck|PartnerConnectionRefused $result)
    {
        if ($result instanceof PartnerCheck) {
            return $this->back()
                ->with('boost_partner_checks', $result->checks)
                ->with($result->passed ? 'message' : 'error', $result->passed ? __('messages.boost_partner_checks_passed') : __('messages.boost_partner_check_failed'));
        }

        return $this->back()->with('error', match ($result) {
            PartnerConnectionRefused::HeldElsewhere => __('messages.boost_partner_ids_taken'),
            PartnerConnectionRefused::BoostsRunning => __('messages.boost_partner_disconnect_blocked'),
            PartnerConnectionRefused::OtherCurrency => __('messages.boost_partner_currency_locked'),
            PartnerConnectionRefused::NoLogin => __('messages.boost_partner_login_failed'),
            PartnerConnectionRefused::NotConfigured => __('messages.boost_partner_not_configured'),
        });
    }

    protected function partner(): BoostPartner
    {
        $partner = BoostPartner::forUser(auth()->user());
        if (! $partner) {
            abort(404);
        }

        return $partner;
    }

    protected function back()
    {
        return redirect()->to(route('profile.edit').self::SECTION);
    }

    /** Accepts 123, act_123, or a pasted Meta URL holding the id. */
    public static function digits(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/(?:act_)?(\d{5,25})/', $value, $m)) {
            return $m[1];
        }

        return null;
    }
}
