<?php

namespace App\Http\Controllers;

use App\Actions\VendorMaps\ClaimSpot;
use App\Actions\VendorMaps\ClaimSpotInput;
use App\Http\Sessions\SignupVisit;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Services\Accounts\Blocklist;
use App\Services\Accounts\EmailedCodeInput;
use App\Services\Accounts\GuestAccountService;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\ScheduleAccess;
use App\Services\VendorMaps\VendorMapClaims;
use App\Services\VendorMaps\VendorMapImages;
use App\Services\VendorMaps\VendorMapKinds;
use App\Services\VendorMaps\VendorMapOccupancy;
use App\Services\VendorMaps\VendorSpots;
use App\Utils\HoneypotUtils;
use App\Utils\TurnstileUtils;
use App\View\VendorMaps\VendorSpotPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The vendor's side of a vendor map: the link the organizer sends on WhatsApp
 * (`/{schedule}/spot/{token}`) and the "Not coming" link in the approval mail.
 *
 * The person on the other end is a stallholder on a phone who has never heard of the app. So the
 * link asks "Is one of these you?" first, then what they sell, and only last for an account,
 * which is an emailed code or Google and never a password (GuestAccountService). Nothing here
 * says "schedule": their schedule is "your page".
 *
 * Everything that writes is a POST. A request is held server-side while the code is typed or
 * Google answers, and asked for only after the person is signed in: by the code step itself, or
 * by HomeController::home() for Google (completePending()), never by a GET that writes.
 *
 * Signed in with a stall for the season, the same link is the vendor's home: Not coming this
 * week, Change what you sell, Share my stall, Stop coming.
 */
class VendorSpotController extends Controller
{
    /** The request held while Google answers. Read by post_signup_redirect_url() and home(). */
    public const PENDING = 'pending_vendor_claim';

    /** The request held while the emailed code is typed. Not a marker: only the code step reads it. */
    private const CODE_PENDING = 'vendor_claim_code';

    /** Photos uploaded on this link and not yet sent with a request: opaque reference => private path. */
    private const PHOTOS = 'vendor_claim_photos';

    private const PENDING_MINUTES = 60;

    private const MAX_PHOTOS = 3;

    public function show(Request $request, $subdomain, $token)
    {
        // Signing in happens here, and a custom domain's session is that domain's alone: the
        // link goes on at the schedule's own address, as the guest submit form does.
        if ($request->attributes->get('custom_domain_host')) {
            return redirect(route('vendor_map.claim', ['subdomain' => $subdomain, 'token' => $token]));
        }

        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $this->useScheduleLanguage($role);
        $map = VendorSpots::mapFor($role, $token);

        $user = $request->user();

        // The vendor's home outlives the organizer closing the link to NEW vendors, as long as
        // the map is on and its event is still running.
        $home = $map && $user && VendorSpots::homeOpen($map) ? (new VendorSpotPage)->homeFor($map, $user) : null;

        if (! $home && (! $map || ! $map->takesClaims())) {
            return response()->view('vendor-map.claim-closed', ['role' => $role, 'map' => $map], 200);
        }

        $props = (new VendorSpotPage)->props($role, $map, $token, $user, $home, [
            'sent' => (bool) session('vendor_claim_sent'),
            'error' => session('vendor_claim_error'),
            'google' => $this->googleAvailable($request),
            'turnstile' => TurnstileUtils::isActiveForRequest() ? TurnstileUtils::getSiteKey() : null,
        ]);

        return response()->view('vendor-map.claim', [
            'role' => $role,
            'map' => $map,
            'props' => $props,
            'ogTitle' => VendorMapKinds::say($map->kind, 'share_title', ['name' => $role->translatedName()]),
            'ogImage' => $map->share_image_path ? ImageUtils::storedUrl($map->share_image_path) : null,
        ]);
    }

    /**
     * Ask for a spot. `action` is one of:
     *  - `claim`: signed in, ask now (with `page`: one of their pages, or `new`);
     *  - `send_code`: signed out, hold the request and mail a code to `email`;
     *  - `verify_code`: signed out, check `code`, sign in, ask;
     *  - `google`: signed out, hold the request and go to Google.
     * The honeypot and Turnstile are on the account step only.
     */
    public function submit(Request $request, $subdomain, $token): JsonResponse
    {
        // Never signs in on a custom domain (show() sends the link to the schedule's address).
        abort_if((bool) $request->attributes->get('custom_domain_host'), 404);

        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $this->useScheduleLanguage($role);
        $map = VendorSpots::mapFor($role, $token);

        if (! $map || ! $map->takesClaims()) {
            return $this->closedJson();
        }

        // The demo's visitors share one account; nothing is asked for from it.
        if (is_demo_mode()) {
            return response()->json(['message' => __('messages.not_authorized')], 403);
        }

        $action = (string) $request->input('action');
        $user = $request->user();

        if ($action === 'verify_code') {
            return $this->verifyCode($request, $role, $map, $token);
        }

        if (! in_array($action, ['claim', 'send_code', 'google'], true)) {
            return response()->json(['message' => __('messages.invalid_request')], 422);
        }

        if ($action !== 'claim' && HoneypotUtils::isTripped($request)) {
            return response()->json(['message' => __('messages.invalid_request')], 422);
        }

        $pending = $this->pendingFrom($request, $role, $map, $token, $user);

        if ($action === 'claim') {
            if (! $user) {
                return response()->json(['message' => __('messages.invalid_request')], 422);
            }

            $this->finishClaim($user, $pending);

            return response()->json(['waiting' => (new VendorSpotPage)->waitingFor($map, $user, true)]);
        }

        if ($user) {
            // Signed in since the page was drawn (another tab): ask now.
            $this->finishClaim($user, $pending);

            return response()->json(['waiting' => (new VendorSpotPage)->waitingFor($map, $user, true)]);
        }

        if ($action === 'google') {
            if (! $this->googleAvailable($request)) {
                return response()->json(['message' => __('messages.invalid_request')], 422);
            }

            session()->put(self::PENDING, $pending);

            return response()->json(['redirect' => app_url(route('auth.google', [], false))]);
        }

        // send_code
        if (TurnstileUtils::isActiveForRequest() && ! config('app.is_testing')
            && ! TurnstileUtils::verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages(['cf-turnstile-response' => [__('messages.turnstile_verification_failed')]]);
        }

        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = strtolower(trim((string) $request->input('email')));

        app(GuestAccountService::class)->sendSignInCode($email);

        session()->put(self::CODE_PENDING, $pending + ['email' => $email]);

        return response()->json(['sent' => true, 'email' => $email]);
    }

    /** A photo of the stall or what it sells, uploaded on pick and kept PRIVATE until approved. */
    public function photo(Request $request, $subdomain, $token): JsonResponse
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $this->useScheduleLanguage($role);
        $map = VendorSpots::mapFor($role, $token);

        if (! $map || (! $map->takesClaims() && ! ($request->user() && (new VendorSpotPage)->homeFor($map, $request->user())))) {
            return $this->closedJson();
        }

        $file = $request->file('photo');

        if (! $file || ! $file->isValid()) {
            throw ValidationException::withMessages(['photo' => [__('messages.vm_claim_photo_failed')]]);
        }

        $mime = strtolower((string) $file->getMimeType());
        $name = strtolower((string) $file->getClientOriginalName());

        if (str_contains($mime, 'heic') || str_contains($mime, 'heif') || str_ends_with($name, '.heic') || str_ends_with($name, '.heif')) {
            throw ValidationException::withMessages(['photo' => [__('messages.vm_claim_photo_heic')]]);
        }

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $file->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['photo' => [__('messages.vm_claim_photo_failed')]]);
        }

        $jpeg = VendorMapImages::shrink((string) file_get_contents($file->getRealPath()));
        if ($jpeg === null) {
            throw ValidationException::withMessages(['photo' => [__('messages.vm_claim_photo_failed')]]);
        }

        $path = VendorMapImages::storePrivate($jpeg, 'jpg');

        $photos = (array) session(self::PHOTOS, []);
        $ref = Str::random(32);
        $photos[$ref] = $path;

        // A phone that picks photo after photo keeps the last few; the rest are deleted now.
        while (count($photos) > self::MAX_PHOTOS) {
            VendorMapImages::deletePrivate(array_shift($photos));
        }

        session()->put(self::PHOTOS, $photos);

        return response()->json(['ref' => $ref]);
    }

    /** The vendor's home: Not coming on a date, I'm coming after all, Change what you sell, Stop coming. */
    public function home(Request $request, $subdomain, $token): JsonResponse
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $this->useScheduleLanguage($role);
        $map = VendorSpots::mapFor($role, $token);
        $user = $request->user();

        if (! $map || ! $user || ! VendorSpots::homeOpen($map)) {
            return $this->closedJson();
        }

        if (is_demo_mode()) {
            return response()->json(['message' => __('messages.not_authorized')], 403);
        }

        $season = VendorSpots::seasonFor($map, $user);
        if (! $season) {
            return $this->closedJson();
        }

        $action = (string) $request->input('action');

        switch ($action) {
            case 'absent':
                $date = VendorSpots::upcomingDate($map, $request->input('date'));
                VendorMapClaims::vendorAbsent($map, $season, [$date], $user);
                VendorMapClaims::stampVendorMark($map, $season, [$date]);
                break;

            case 'present':
                $date = VendorSpots::upcomingDate($map, $request->input('date'));
                VendorMapClaims::vendorPresent($map, $season, $date);
                break;

            case 'update':
                $data = $request->validate([
                    'sells' => ['nullable', 'string', 'max:200'],
                    'categories' => ['required', 'array', 'min:1', 'max:2'],
                    'categories.*' => ['string'],
                ]);
                $categories = array_values(array_unique(array_filter($data['categories'], fn ($c) => VendorMapKinds::isCategory($map->kind, $c))));
                if (! $categories) {
                    throw ValidationException::withMessages(['categories' => [__('messages.vm_claim_pick_category')]]);
                }
                $season->forceFill([
                    'sells' => mb_substr(trim((string) ($data['sells'] ?? '')), 0, 200) ?: null,
                    'categories' => $categories,
                ])->save();
                break;

            case 'stop':
                VendorMapClaims::stop($map, $season);

                return response()->json(['stopped' => true]);

            default:
                return response()->json(['message' => __('messages.invalid_request')], 422);
        }

        return response()->json(['home' => (new VendorSpotPage)->homeFor($map, $user)]);
    }

    /**
     * The "Not coming" link from the approval mail. No account: the link is the proof, an
     * occupant id and a hash of what that row says (VendorMapOccupant::stateHash()), so a link
     * about a stall the vendor no longer holds stops working rather than acting on a stranger.
     * This GET only shows; away() is the POST that marks.
     */
    public function awayForm(Request $request, $subdomain, $occupant, $hash)
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $this->useScheduleLanguage($role);
        [$map, $row] = VendorSpots::awayTarget($role, $occupant, $hash);

        if (! $row) {
            return response()->view('vendor-map.away-stale', ['role' => $role, 'map' => $map], 200);
        }

        return response()->view('vendor-map.away', (new VendorSpotPage)->awayData($role, $map, $row, $occupant, $hash));
    }

    public function away(Request $request, $subdomain, $occupant, $hash)
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $this->useScheduleLanguage($role);
        [$map, $row] = VendorSpots::awayTarget($role, $occupant, $hash);

        if (! $row) {
            return response()->view('vendor-map.away-stale', ['role' => $role, 'map' => $map], 200);
        }

        $back = redirect()->route('vendor_map.away', ['subdomain' => $role->subdomain, 'occupant' => $occupant, 'hash' => $hash]);

        if (HoneypotUtils::isTripped($request)) {
            return $back->with('error', __('messages.invalid_request'));
        }

        $offered = array_column(VendorMapOccupancy::nextDates($map, 4), 'date');
        $by = $row->vendor?->user_id ? User::find($row->vendor->user_id) : null;

        if (is_string($come = $request->input('come')) && in_array($come, $offered, true)) {
            try {
                VendorMapClaims::vendorPresent($map, $row, $come);
            } catch (ValidationException $e) {
                return $back->with('error', collect($e->errors())->flatten()->first());
            }

            return $back->with('vm_status', 'present');
        }

        $dates = array_values(array_intersect($offered, array_filter((array) $request->input('dates', []), 'is_string')));

        if (! $dates) {
            return $back->with('error', __('messages.vm_claim_pick_date'));
        }

        VendorMapClaims::vendorAbsent($map, $row, $dates, $by);
        VendorMapClaims::stampVendorMark($map, $row, $dates);

        return $back->with('vm_status', 'absent');
    }

    /**
     * Finish a request held while Google answered. Called by HomeController::home(), which every
     * social sign-in lands on (post_signup_redirect_url() keeps a new account out of the
     * new-schedule chooser while the marker is set). Sends the browser back to the link, which
     * shows "Sent to ..." or what went wrong.
     */
    public function completePending(Request $request)
    {
        $pending = session()->pull(self::PENDING);
        $user = $request->user();

        if (! is_array($pending) || ! isset($pending['subdomain'], $pending['token'])) {
            return redirect()->route('home');
        }

        $back = route('vendor_map.claim', ['subdomain' => $pending['subdomain'], 'token' => $pending['token']]);

        if (! $user || ($pending['at'] ?? 0) < now()->subMinutes(self::PENDING_MINUTES)->timestamp) {
            return redirect($back);
        }

        $role = Role::subdomain($pending['subdomain'])->first();
        if ($role) {
            $this->useScheduleLanguage($role);
        }

        try {
            $this->finishClaim($user, $pending);
            session()->flash('vendor_claim_sent', true);
        } catch (ValidationException $e) {
            session()->flash('vendor_claim_error', collect($e->errors())->flatten()->first());
        }

        return redirect($back);
    }

    /* ---------------------------------------------------------------------------------------- */

    private function verifyCode(Request $request, Role $role, VendorMap $map, string $token): JsonResponse
    {
        $pending = session(self::CODE_PENDING);

        if (! is_array($pending) || (int) ($pending['map'] ?? 0) !== (int) $map->id
            || ($pending['at'] ?? 0) < now()->subMinutes(self::PENDING_MINUTES)->timestamp) {
            throw ValidationException::withMessages(['code' => [__('messages.vm_claim_start_again')]]);
        }

        $request->validate(['code' => ['required', 'string']]);
        $code = preg_replace('/\D/', '', (string) $request->input('code'));

        $signedIn = app(GuestAccountService::class)->signInWithCode(new EmailedCodeInput(
            email: $pending['email'],
            code: $code,
            intent: 'vendor',
            name: (string) ($pending['details']['name'] ?? ''),
            timezone: $role->timezone,
            language: $role->language_code,
            ip: Blocklist::address($request),
            arrival: SignupVisit::read($request),
        ));
        $user = $signedIn->user;

        if ($signedIn->accountMade) {
            SignupVisit::forgetAttribution();
        }

        session()->forget(self::CODE_PENDING);

        try {
            $this->finishClaim($user, $pending);
        } catch (ValidationException $e) {
            // Signed in now, but somebody asked for the stall in the meantime (one WhatsApp
            // message reaches sixty vendors at once): back to the map, signed in, with the reason.
            return response()->json([
                'signedIn' => true,
                'error' => collect($e->errors())->flatten()->first() ?: __('messages.vm_claim_failed'),
                'back' => 'list',
            ]);
        }

        return response()->json(['waiting' => (new VendorSpotPage)->waitingFor($map, $user, true), 'signedIn' => true]);
    }

    /**
     * Validate what the vendor typed and hold it as the request to make. Nothing is written.
     *
     * @throws ValidationException
     */
    private function pendingFrom(Request $request, Role $role, VendorMap $map, string $token, ?User $user): array
    {
        $kind = $map->kind();

        $data = $request->validate([
            'spot' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'categories' => ['required', 'array', 'min:1', 'max:2'],
            'categories.*' => ['string', 'in:'.implode(',', VendorMapKinds::categoriesFor($kind))],
            'sells' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:32'],
            'photo' => ['nullable', 'string', 'max:64'],
            'every' => ['nullable', 'boolean'],
            'dates' => ['nullable', 'array', 'max:60'],
            'dates.*' => ['string', 'date_format:Y-m-d'],
            'page' => ['nullable', 'string', 'max:64'],
        ], [
            'categories.required' => __('messages.vm_claim_pick_category'),
            'categories.min' => __('messages.vm_claim_pick_category'),
        ]);

        $spot = VendorSpots::spotOf($map, (int) $data['spot']);
        VendorSpots::assertSpotOpen($map, $spot, $user);

        $dates = null;
        if (! $request->boolean('every', true)) {
            $dates = VendorMapClaims::validDates($map, $data['dates'] ?? []);
            if (! $dates) {
                throw ValidationException::withMessages(['dates' => [__('messages.vm_claim_pick_date')]]);
            }
        }

        $photoRef = $data['photo'] ?? null;
        $photoPath = $photoRef ? (((array) session(self::PHOTOS, []))[$photoRef] ?? null) : null;

        return [
            'map' => $map->id,
            'subdomain' => $role->subdomain,
            'token' => $token,
            'spot' => $spot->id,
            'page' => $data['page'] ?? null,
            'at' => now()->timestamp,
            'details' => [
                'name' => trim($data['name']),
                'categories' => array_values(array_unique($data['categories'])),
                'sells' => isset($data['sells']) ? trim($data['sells']) : null,
                'phone' => $data['phone'] ?? null,
                'dates' => $dates,
                'photo_path' => VendorMapImages::isPrivatePath($photoPath) ? $photoPath : null,
            ],
        ];
    }

    /**
     * Make the request for a signed-in person (ClaimSpot), from what was held of it.
     *
     * @throws ValidationException
     */
    private function finishClaim(User $user, array $pending): VendorMapOccupant
    {
        $details = (array) ($pending['details'] ?? []);
        // A photo picked long ago may have been cleaned up meanwhile (unsent files go after a
        // day): the request goes without it rather than pointing at nothing.
        if (! empty($details['photo_path']) && VendorMapImages::size($details['photo_path']) === 0) {
            $details['photo_path'] = null;
        }

        $row = app(ClaimSpot::class)->handle(new ClaimSpotInput(
            user: $user,
            mapId: (int) ($pending['map'] ?? 0),
            token: (string) ($pending['token'] ?? ''),
            spotId: (int) ($pending['spot'] ?? 0),
            page: $pending['page'] ?? null,
            details: $details,
        ));

        // The photo now belongs to the request: no longer an upload to tidy away.
        $photos = (array) session(self::PHOTOS, []);
        session()->put(self::PHOTOS, array_filter($photos, fn ($p) => $p !== ($details['photo_path'] ?? null)));

        return $row;
    }

    private function googleAvailable(Request $request): bool
    {
        // As the submit page's button: Google is configured, a new account could be made, and
        // the session is the app's (a custom domain's session is scoped to that origin, so the
        // callback on app. could not see the held request).
        return (bool) config('services.google.client_id')
            && public_registration_enabled()
            && ! $request->attributes->get('custom_domain_host');
    }

    private function useScheduleLanguage(Role $role): void
    {
        if (is_valid_language_code($role->language_code)) {
            app()->setLocale($role->language_code);
        }
    }

    private function closedJson(): JsonResponse
    {
        return response()->json(['message' => __('messages.vm_claim_link_closed'), 'closed' => true], 410);
    }
}
