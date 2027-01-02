<?php

namespace App\Http\Sessions;

use App\Http\Middleware\CaptureUtmParameters;
use App\Services\Accounts\SignupArrival;
use App\Services\Marketing\HeroExperiment;
use Illuminate\Http\Request;

/**
 * What a visit has kept for the account it may end in. A door reads it before it makes the account
 * and forgets it after, never when the account was refused: the visitor tries again with it.
 *
 * SocialAuthController and TicketCheckoutController read the same keys for themselves: neither
 * looks at the browser-written cookie, and checkout keeps the page's language.
 */
final class SignupVisit
{
    /** What every account a form makes has used up. */
    private const ATTRIBUTION = ['utm_params', 'utm_referrer_url', 'utm_landing_page', 'guest_language'];

    /** What only the sign-up form reads, and so only it uses up. */
    private const SIGN_UP = ['referral_code', 'signup_arrival_intent', HeroExperiment::SESSION_KEY, 'pending_follow_consent_dismissed', 'sms_token'];

    /** @param  string|null  $homepage  which homepage it was, where the visit itself does not say */
    public static function read(Request $request, ?string $homepage = null): SignupArrival
    {
        // The browser-written es_attribution cookie, always last. Marketing HTML is served from the
        // CDN for anonymous visitors, so on that path there is no server session and no consented
        // cookie to read - see CaptureUtmParameters::CLIENT_COOKIE.
        $client = CaptureUtmParameters::clientAttribution($request);
        $language = session('guest_language');
        // Kept as the sign-up page's address gave it.
        $smsToken = session('sms_token');

        return new SignupArrival(
            utm: self::tags($request) ?: $client['utm_params'],
            referrerUrl: session('utm_referrer_url') ?? $request->cookie('utm_referrer_url') ?? $client['utm_referrer_url'],
            landingPage: session('utm_landing_page') ?? $request->cookie('utm_landing_page') ?? $client['utm_landing_page'],
            language: is_valid_language_code($language) ? $language : null,
            heroVariant: CaptureUtmParameters::heroVariant($request) ?? $homepage,
            referralCode: session('referral_code') ?? $client['referral_code'],
            intent: signup_intent_from_session(),
            arrivalIntent: arrival_intent_from_session(),
            pendingSchedule: pending_schedule_from_session(),
            followConsentDismissed: (bool) session('pending_follow_consent_dismissed'),
            smsToken: is_string($smsToken) ? $smsToken : null,
        );
    }

    /** A form that makes an account beside what it is for has made one. */
    public static function forgetAttribution(): void
    {
        session()->forget(self::ATTRIBUTION);
    }

    /** The sign-up form has made an account. What the first schedule asks for stays. */
    public static function forget(): void
    {
        session()->forget([...self::ATTRIBUTION, ...self::SIGN_UP]);
    }

    /** The campaign tags of the session, or of the consented 30-day cookie when it has none. */
    private static function tags(Request $request): array
    {
        $tags = session('utm_params');

        if (empty($tags) && $request->cookie('utm_params')) {
            $tags = json_decode($request->cookie('utm_params'), true);
        }

        return is_array($tags) ? $tags : [];
    }
}
