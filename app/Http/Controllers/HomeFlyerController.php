<?php

namespace App\Http\Controllers;

use App\Services\Accounts\Blocklist;
use App\Services\Events\FlyerHandoff;
use App\Services\Events\FlyerPage;
use App\Services\Events\FlyerReads;
use App\Utils\HoneypotUtils;
use App\Utils\TurnstileUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Drop your flyer here" on the homepage. read() answers with what the flyer says, and keeps
 * nothing; keep() is the button that makes the page real: the flyer, as the visitor left it,
 * waits privately for two hours under a token (FlyerHandoff), and the address answered with leads
 * to sign-up and from there to their schedule with the event on it (App\Actions\Events\PublishFlyer).
 *
 * Both are posted by a page kept at the edge, which has no session and no CSRF token to send, so
 * they are CSRF-exempt and in CacheableMarketingResponse::STATELESS_ROUTES. Anybody may ask, so
 * each asks who from (the blocklist, a honeypot, a limit per visitor), and the reading, which costs
 * money, also asks for the captcha where there is one and has a limit for everybody together
 * (FlyerReads). A refused reading is not an error to the visitor: the page works without it.
 */
class HomeFlyerController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private'];

    public function read(Request $request): JsonResponse
    {
        if ($this->isUnwelcome($request)) {
            return $this->refuse(422);
        }

        $request->validate(['image' => ['required', 'file', 'max:'.FlyerReads::MAX_KB]]);
        if (! $this->passesCaptcha($request)) {
            return $this->refuse(422);
        }

        $image = $request->file('image');
        if (! FlyerHandoff::imageType($image) || ! FlyerReads::fits($image->getRealPath())) {
            return $this->refuse(422);
        }
        if (! FlyerReads::allows(Blocklist::address($request))) {
            return $this->refuse(429);
        }

        $fields = FlyerReads::read($image->getRealPath());

        return $fields === null ? $this->refuse(503) : response()->json(['flyer' => $fields], 200, self::NO_STORE);
    }

    public function keep(Request $request): JsonResponse
    {
        if ($this->isUnwelcome($request)) {
            return $this->refuse(422);
        }

        $address = Blocklist::address($request);
        $limiter = 'home-flyer:keep:'.(Blocklist::visitorRange($address) ?? $address ?? 'unknown');
        if (RateLimiter::tooManyAttempts($limiter, FlyerHandoff::PER_HOUR)) {
            return $this->refuse(429, 'Too many tries. Wait a few minutes and press it again.');
        }
        RateLimiter::hit($limiter, 3600);

        $validated = $request->validate(FlyerPage::rules());
        $type = FlyerHandoff::imageType($request->file('image'));
        if (! $type) {
            return $this->refuse(422, 'That picture could not be opened. Try a JPG or a PNG.');
        }

        try {
            $token = FlyerHandoff::store($validated, $request->file('image'), $type, FlyerPage::toKeep($validated));
        } catch (\Throwable $e) {
            report($e);

            return $this->refuse(503);
        }

        return response()->json(['url' => app_url('/flyer-maker/start/'.$token)], 200, self::NO_STORE);
    }

    /** A bot in the hidden field, another site's page posting here, a blocked network, or far too much. */
    private function isUnwelcome(Request $request): bool
    {
        return HoneypotUtils::isTripped($request)
            || ! in_array($request->header('Sec-Fetch-Site', 'same-origin'), ['same-origin', 'same-site'], true)
            || (int) $request->server('CONTENT_LENGTH') > FlyerHandoff::MAX_BYTES
            || Blocklist::postRefusal('', $request) !== null;
    }

    private function passesCaptcha(Request $request): bool
    {
        return ! TurnstileUtils::isEnabled() || config('app.is_testing')
            || TurnstileUtils::verify($request->string('cf-turnstile-response')->toString());
    }

    private function refuse(int $status, string $message = 'Something went wrong. Try again in a moment.'): JsonResponse
    {
        return response()->json(['message' => $message], $status, self::NO_STORE);
    }
}
