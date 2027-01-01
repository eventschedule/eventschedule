<?php

namespace App\Http\Controllers;

use App\Services\Admin\AuditService;
use App\Support\HomeSchedule;
use App\Support\SiteAddress;
use App\Support\SiteDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The address a selfhost install hands out (App\Support\SiteAddress): the answer that proves an
 * address is this install's, the admin's browser check, the dashboard card's Got it, and the
 * switch in Admin > Settings > Site address.
 */
class SiteAddressController extends Controller
{
    /**
     * This install's signature of the nonce and of the base path the request arrived with. Answers
     * anyone (a check cannot sign in), and can sign nothing else: its key is derived for this alone.
     */
    public function whoami(Request $request): JsonResponse
    {
        $nonce = $request->query('n');

        if (! HomeSchedule::available() || ! SiteAddress::validNonce($nonce)) {
            abort(404);
        }

        return response()
            ->json(['sig' => SiteAddress::signature($nonce, $request->getBaseUrl())])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * What the admin's browser got from the short address (the dashboard's check, or Check again
     * in the settings card), checked against the nonce this session was given. The card comes back
     * with it, so the dashboard shows it only once the address is settled.
     */
    public function browserCheck(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() || ! SiteAddress::eligible()) {
            abort(403);
        }

        $nonce = $request->session()->pull(SiteDefaults::NONCE);

        if (! SiteAddress::validNonce($nonce)) {
            return response()->json(['error' => __('messages.site_address_check_expired')], 422);
        }

        $failure = $request->input('error');
        $proves = SiteAddress::proves($request->input('sig'), $nonce);
        $file = $request->input('file');
        $result = match (true) {
            $proves && SiteAddress::servesFiles(is_string($file) ? $file : null, (int) $request->input('home')) => SiteAddress::OK,
            $proves => SiteAddress::NO_FILES,
            $failure === SiteAddress::TIMEOUT => SiteAddress::TIMEOUT,
            $request->filled('sig') => SiteAddress::OTHER_SITE,
            default => SiteAddress::NO_ANSWER,
        };

        if (! is_demo_mode()) {
            SiteAddress::record($result, 'browser');
            HomeSchedule::adoptIfAlone();
        }

        $card = SiteDefaults::card($request->user());

        return response()->json([
            'result' => (string) (SiteAddress::state()['result'] ?? $result),
            'in_use' => SiteAddress::inUse() !== null,
            'message' => $this->resultMessage((string) (SiteAddress::state()['result'] ?? $result)),
            'nonce' => $this->nextNonce($request),
            'card' => $card ? view('home._site-defaults', ['card' => $card])->render() : '',
        ]);
    }

    /** Got it on the dashboard card. */
    public function dismiss(Request $request): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            abort(403);
        }

        SiteDefaults::dismiss($request->user());

        return redirect()->back();
    }

    /** The Site address card's switch. */
    public function update(Request $request): RedirectResponse
    {
        if (! SiteAddress::eligible()) {
            return redirect()->route('admin.settings')->with('error', __('messages.not_authorized'));
        }

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        // A switch drawn disabled posts nothing: that is no answer, never "off".
        if (! $request->has('use_short_address')) {
            return redirect()->to(route('admin.settings').'#site-address');
        }

        $on = $request->boolean('use_short_address');
        $before = SiteAddress::state()['status'] ?? null;

        if (! SiteAddress::switchTo($on)) {
            return redirect()->to(route('admin.settings', ['card' => 'site-address']))
                ->with('error', __('messages.site_address_not_proved'));
        }

        if ($before !== (SiteAddress::state()['status'] ?? null)) {
            AuditService::log(
                AuditService::ADMIN_SETTINGS_UPDATE,
                auth()->id(),
                null,
                null,
                ['site_address' => $before],
                ['site_address' => $on ? SiteAddress::ON : SiteAddress::OFF],
                'Updated site address',
            );
        }

        return redirect()->to(route('admin.settings').'#site-address')->with('success', __('messages.settings_saved'));
    }

    /** A nonce for the next Check again on the same page. */
    private function nextNonce(Request $request): string
    {
        $nonce = SiteAddress::nonce();
        $request->session()->put(SiteDefaults::NONCE, $nonce);

        return $nonce;
    }

    private function resultMessage(string $result): string
    {
        $short = preg_replace('#^https?://#i', '', (string) SiteAddress::shortOf(SiteAddress::configured()));

        $message = match ($result) {
            SiteAddress::OK => SiteAddress::inUse() !== null
                ? __('messages.site_address_check_ok', ['short' => $short])
                : __('messages.site_address_check_ok_off', ['short' => $short]),
            SiteAddress::OTHER_SITE => __('messages.site_address_check_other_site', ['short' => $short]),
            SiteAddress::TIMEOUT => __('messages.site_address_check_timeout', ['short' => $short]),
            SiteAddress::NO_FILES => __('messages.site_address_check_no_files', ['short' => $short]),
            SiteAddress::BLOCKED => __('messages.site_address_check_blocked'),
            default => __('messages.site_address_check_no_answer', ['short' => $short]),
        };

        // Put on the page as text by its script: the same runs set apart by characters, not elements.
        return html_entity_decode(strtr((string) ltr_runs($message), ['<bdi dir="ltr">' => "\u{2066}", '</bdi>' => "\u{2069}"]), ENT_QUOTES);
    }
}
