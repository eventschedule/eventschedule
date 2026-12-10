<?php

namespace App\Http\Controllers;

use App\Models\PageView;
use App\Services\Events\AgendaHandoff;
use App\Utils\HoneypotUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Publish as a live event" on the free agenda maker (App\Services\Events\AgendaHandoff).
 *
 * publish() is posted by the tool on the marketing site, whose cached page carries no session and
 * no CSRF token, so it is CSRF-exempt and stateless (CacheableMarketingResponse::STATELESS_ROUTES):
 * what it does is keep a blob for two hours and hand back an address, for anybody, which is why a
 * honeypot, a size cap and a per-visitor limit are its guard. start() is that address on the app.
 * It changes nothing: a signed-in person is sent to the event form with the token in its address,
 * which only fills the form; a visitor is sent to sign up with it.
 */
class AgendaMakerController extends Controller
{
    public function publish(Request $request): JsonResponse
    {
        $noStore = ['Cache-Control' => 'no-store, private'];

        if (strlen((string) $request->getContent()) > AgendaHandoff::MAX_BYTES) {
            return response()->json(['message' => 'This agenda is too long to publish in one go.'], 413, $noStore);
        }

        if (HoneypotUtils::isTripped($request)) {
            return response()->json(['message' => __('messages.invalid_request')], 422, $noStore);
        }

        $limiterKey = 'agenda-maker-publish:'.PageView::clientIp($request);
        if (RateLimiter::tooManyAttempts($limiterKey, AgendaHandoff::PER_HOUR)) {
            return response()->json(['message' => 'Too many tries. Wait a few minutes and press Publish again.'], 429, $noStore);
        }
        RateLimiter::hit($limiterKey, 3600);

        $validated = $request->validate(AgendaHandoff::rules());

        if (! AgendaHandoff::hasNamedItem($validated)) {
            return response()->json(['message' => 'Give at least one item a name, then publish.'], 422, $noStore);
        }

        $token = AgendaHandoff::store($validated);

        return response()->json(['url' => app_url('/agenda-maker/start/'.$token)], 200, $noStore);
    }

    public function start(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();

        if (! AgendaHandoff::find($token)) {
            return $user
                ? redirect()->route('home')->with('error', __('messages.agenda_handoff_expired'))
                : redirect()->away(marketing_url('/event-agenda-maker'));
        }

        if (! $user) {
            return redirect()->route('sign_up', ['agenda' => $token]);
        }

        if ($role = AgendaHandoff::scheduleFor($user)) {
            return redirect()->route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]);
        }

        // Signed in and running no schedule yet: the event needs one, so it is made first, and
        // RoleController::store() brings the agenda to the event form after it.
        session([AgendaHandoff::SESSION_KEY => $token]);

        return redirect()->route('new', ['type' => 'talent']);
    }
}
