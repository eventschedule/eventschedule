<?php

namespace App\Http\Controllers;

use App\Http\Sessions\WaitingHandoff;
use App\Models\PageView;
use App\Services\Events\AgendaHandoff;
use App\Services\Events\FlyerHandoff;
use App\Services\Events\FlyerPage;
use App\Services\Events\ToolHandoff;
use App\Utils\HoneypotUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Publish as a live event" on the free tools: the agenda maker (AgendaHandoff) and the flyer
 * maker (FlyerHandoff), both through the shared hand-off (App\Services\Events\ToolHandoff).
 *
 * The publish actions are posted by the tool on the marketing site, whose cached page carries no
 * session and no CSRF token, so they are CSRF-exempt and stateless
 * (CacheableMarketingResponse::STATELESS_ROUTES): what they do is keep the work for two hours and
 * hand back an address, for anybody, which is why a honeypot, a size cap and a per-visitor limit
 * are their guard. start() is that address on the app. It changes nothing: a signed-in person is
 * sent to the event form with the token in its address, which only fills the form; a visitor is
 * sent to sign up with it.
 */
class ToolHandoffController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private'];

    public function publishAgenda(Request $request): JsonResponse
    {
        if (strlen((string) $request->getContent()) > AgendaHandoff::MAX_BYTES) {
            return response()->json(['message' => 'This agenda is too long to publish in one go.'], 413, self::NO_STORE);
        }

        if ($refused = $this->refuse($request, 'agenda', AgendaHandoff::PER_HOUR)) {
            return $refused;
        }

        $validated = $request->validate(AgendaHandoff::rules());

        if (! AgendaHandoff::hasNamedItem($validated)) {
            return response()->json(['message' => 'Give at least one item a name, then publish.'], 422, self::NO_STORE);
        }

        return $this->answer('/agenda-maker/start/', AgendaHandoff::store($validated));
    }

    /** The flyer's details and the flyer as a picture, sent together as a multipart form. */
    public function publishFlyer(Request $request): JsonResponse
    {
        // The length the browser declares, before PHP has kept the picture anywhere it is read from.
        if ((int) $request->server('CONTENT_LENGTH') > FlyerHandoff::MAX_BYTES) {
            return response()->json(['message' => 'This flyer is too large to publish. Try a smaller size.'], 413, self::NO_STORE);
        }

        if ($refused = $this->refuse($request, 'flyer', FlyerHandoff::PER_HOUR)) {
            return $refused;
        }

        $validated = $request->validate(FlyerHandoff::rules());

        $type = FlyerHandoff::imageType($request->file('image'));
        if (! $type) {
            return response()->json(['message' => 'The flyer could not be read as a picture. Try again.', 'errors' => ['image' => ['not a picture']]], 422, self::NO_STORE);
        }

        try {
            $token = FlyerHandoff::store($validated, $request->file('image'), $type);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Something went wrong. Try again in a moment.'], 503, self::NO_STORE);
        }

        return $this->answer('/flyer-maker/start/', $token);
    }

    /**
     * Where the address publish answered with leads, for the kind its route names. A token of
     * another kind is no token here.
     */
    public function start(Request $request, string $token, string $kind): RedirectResponse
    {
        $user = $request->user();

        if (! ToolHandoff::find($token, $kind)) {
            return $user
                ? redirect()->route('home')->with('error', __("messages.{$kind}_handoff_expired"))
                : redirect()->away(marketing_url(ToolHandoff::KINDS[$kind]['tool']));
        }

        $param = [ToolHandoff::KINDS[$kind]['param'] => $token];

        // A flyer from the homepage carries the page it was shown on: its name is the address the
        // first schedule asks for, in the design that page had (RegisteredUserController::keepWhatTheyChose()).
        $page = FlyerPage::find($token);

        if (! $user) {
            return redirect()->route('sign_up', $param + ($page ? array_filter(['schedule' => FlyerPage::slug($page), 'design' => $page['design'], 'type' => FlyerPage::scheduleType($page)]) : []));
        }

        if ($role = ToolHandoff::scheduleFor($user)) {
            return redirect()->route('event.create', ['subdomain' => $role->subdomain] + $param);
        }

        // Signed in and running no schedule yet: the event needs one, so it is made first, and
        // RoleController::store() brings the work to the event form after it.
        WaitingHandoff::keep($token);

        return redirect()->route('new', ['type' => FlyerPage::scheduleType($page)]);
    }

    /**
     * The flyer a hand-off is waiting with, for the event form's preview (event/partials/flyer).
     * The token is what opens it, as it opens the form; it is never kept by the browser.
     */
    public function flyerImage(Request $request, string $token): StreamedResponse
    {
        $path = FlyerHandoff::imagePath(FlyerHandoff::find($token));
        $stream = $path ? FlyerHandoff::readStream($path) : null;
        abort_unless($stream !== null, 404);

        $request->attributes->set('csp_override', "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The honeypot and the per-visitor limit (PageView::clientIp()), shared by both tools. */
    private function refuse(Request $request, string $kind, int $perHour): ?JsonResponse
    {
        if (HoneypotUtils::isTripped($request)) {
            return response()->json(['message' => __('messages.invalid_request')], 422, self::NO_STORE);
        }

        $limiterKey = $kind.'-maker-publish:'.PageView::clientIp($request);
        if (RateLimiter::tooManyAttempts($limiterKey, $perHour)) {
            return response()->json(['message' => 'Too many tries. Wait a few minutes and press Publish again.'], 429, self::NO_STORE);
        }
        RateLimiter::hit($limiterKey, 3600);

        return null;
    }

    private function answer(string $startPath, string $token): JsonResponse
    {
        return response()->json(['url' => app_url($startPath.$token)], 200, self::NO_STORE);
    }
}
