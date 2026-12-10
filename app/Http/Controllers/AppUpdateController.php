<?php

namespace App\Http\Controllers;

use App\Services\AppUpdateService;
use App\Services\Updates\AutomaticUpdates;
use App\Services\Updates\UpdateMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What a selfhost install's App Update panel does, on both pages that have it
 * (App\View\AppUpdatePanel): run the update, say how it is going, check again. Each answer goes back
 * to the page it was pressed on and is said there, inside the panel (SAID, REFUSED).
 *
 * Every action is for whoever may update, asked here (can_self_update(): never on the nexus) and not
 * when the routes are registered, so a route-cached install cannot freeze a stale registration and
 * the panel stays renderable under phpunit, which pins IS_NEXUS=true.
 */
class AppUpdateController extends Controller
{
    /** The session keys of the panel's own answers, which the layout does not toast as well. */
    public const SAID = 'app_update_said';

    public const REFUSED = 'app_update_refused';

    /** Update, pressed. */
    public function run(Request $request, AppUpdateService $updates): JsonResponse|RedirectResponse
    {
        $this->assertMayUpdate();

        if (is_demo_mode()) {
            return $this->back($request)->with(self::REFUSED, __('messages.demo_mode_restriction'));
        }

        $result = $updates->startUpdate();

        // The page that is watching asks how it is going (status()), and loads again when it ends.
        if ($request->expectsJson()) {
            // An error it has no record of (one is already running, a lock that cannot be taken).
            if ($result['status'] === 'error' && $updates->progressForPage() === null) {
                session()->flash(self::REFUSED, $result['message']);
            }

            return response()->json(['status' => $result['status']]);
        }

        // Files it cannot write: the panel says so, with the commands, in place of the button.
        return isset($result['blocked'])
            ? $this->back($request)->with(AppUpdateService::BLOCKED_FLASH, $result['blocked'])
            : $this->back($request)->with(in_array($result['status'], ['updated', 'queued'], true) ? self::SAID : self::REFUSED, $result['message']);
    }

    /**
     * Check for updates: asks GitHub now. Throttled at its routes, because unauthenticated GitHub
     * allows only 60 calls an hour for the whole install.
     */
    public function check(Request $request, AppUpdateService $updates): RedirectResponse
    {
        $this->assertMayUpdate();

        return $updates->versionAvailable(true) === null
            ? $this->back($request)->with(self::REFUSED, __('messages.version_check_failed'))
            : $this->back($request)->with(self::SAID, __('messages.version_checked'));
    }

    /**
     * How the update is going, for whichever page is watching it. It changes nothing but what
     * opening the page would: an update whose files are in is finished (finishUpdate()).
     */
    public function status(AppUpdateService $updates): JsonResponse
    {
        $this->assertMayUpdate();

        // The watcher loads the page again when there is nothing left to watch: what run() flashed
        // is for that page, and this request between the two would use it up.
        session()->keep([self::SAID, self::REFUSED]);

        $updates->readNewFiles();
        $status = $updates->progressForPage();

        if (($status['step'] ?? null) === 'finishing') {
            AppUpdateService::finishUpdate(fromPage: true);
            $status = $updates->progressForPage();
        }

        return response()->json(['status' => $status === null ? null : array_intersect_key($status, array_flip(['active', 'label', 'detail', 'percent']))]);
    }

    /**
     * Check again: forget the panel's walk of the files, so a fix made on the server shows now and
     * not when the walk runs out.
     */
    public function checkFiles(Request $request, AppUpdateService $updates): RedirectResponse
    {
        $this->assertMayUpdate();

        $updates->forgetFilesCheck();

        return $this->back($request);
    }

    /**
     * The dashboard's update card, hidden by this person for the version it showed: only that
     * version, and only while it is the one waiting, so a release that came out after the page was
     * drawn is still announced.
     */
    public function hideCard(Request $request, AppUpdateService $updates): RedirectResponse
    {
        $this->assertMayUpdate();

        $version = (string) $request->input('version');

        if ($updates->isUpdateAvailable() && $version === (string) $updates->cachedVersionAvailable()) {
            $updates->hideCardFor($request->user(), $version);
        }

        return redirect()->route('home');
    }

    /** Email me when an update is available, switched on or off: an admin's own choice. */
    public function mail(Request $request, UpdateMail $mail): RedirectResponse
    {
        $this->assertMayUpdate();
        abort_unless($request->user()->isAdmin(), 404);

        $mail->want($request->user(), $request->boolean('email_updates'));

        return $this->back($request)->with(self::SAID, __('messages.settings_saved'));
    }

    /** Install updates automatically, switched on or off: the install's, set by one of its admins. */
    public function automatic(Request $request, AutomaticUpdates $automatic): RedirectResponse
    {
        $this->assertMayUpdate();
        abort_unless($request->user()->isAdmin() && AutomaticUpdates::possible(), 404);

        $automatic->set($request->boolean('automatic_updates'));

        return $this->back($request)->with(self::SAID, __('messages.settings_saved'));
    }

    private function assertMayUpdate(): void
    {
        abort_unless(can_self_update(), 404);
    }

    /** The page it was pressed on: an admin who started in /admin is not thrown out to their settings. */
    private function back(Request $request): RedirectResponse
    {
        $fromAdmin = $request->routeIs('admin.*') || $request->input('from') === 'admin';

        return $fromAdmin && $request->user()->isAdmin()
            ? redirect()->route('admin.app_update')
            : redirect()->to(route('profile.edit').'#section-app');
    }
}
