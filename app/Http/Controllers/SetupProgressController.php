<?php

namespace App\Http\Controllers;

use App\Actions\Setups\ChangeSetup;
use App\Actions\Setups\ConfirmSetup;
use App\Actions\Setups\PutLive;
use App\Actions\Setups\UndoSetupChange;
use App\Models\SetupRequest;
use App\Services\Setups\SetupCannotApply;
use App\Services\Setups\SetupKeys;
use App\Services\Setups\SetupLimits;
use App\Services\Setups\SetupLinks;
use App\Services\Setups\SetupTopics;
use App\View\Setups\SetupProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What is done on the page of a request once its address is confirmed (SetupRequestController::show()
 * draws it): watching, putting the schedule live, asking for a change, and a tick for a mail. Watching
 * is for whoever has the link; the rest only for the account whose address it is, and a link somebody
 * forwarded changes nothing.
 */
class SetupProgressController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];

    /** The state and the newest step, which the page asks for while the work goes on. */
    public function now(string $secret): JsonResponse
    {
        $setup = $this->find($secret);

        return response()->json(SetupProgress::now($setup), 200, self::HEADERS);
    }

    public function live(Request $request, string $secret, PutLive $putLive): RedirectResponse
    {
        $setup = $this->theirs($request, $secret);

        if (SetupProgress::state($setup) === 'ready') {
            try {
                $putLive->handle($setup);
            } catch (\Throwable $e) {
                report($e);

                return $this->back($setup)->withErrors(['live' => __('messages.describe_live_failed')]);
            }
        }

        return $this->back($setup);
    }

    public function change(Request $request, string $secret, ChangeSetup $change): RedirectResponse
    {
        $setup = $this->theirs($request, $secret);
        $words = $request->validate(['change' => ['required', 'string', 'max:1000']])['change'];

        if (SetupLimits::hasChangedEnough($setup)) {
            throw ValidationException::withMessages(['change' => [__('messages.describe_change_wait')]]);
        }
        if (SetupProgress::takesChanges($setup)) {
            SetupLimits::countChange($setup);
            try {
                $change->handle($setup, trim($words));
            } catch (SetupCannotApply $cannot) {
                // Closed since the page was drawn: the page says so itself.
                if ($cannot->why !== SetupCannotApply::CLOSED) {
                    throw ValidationException::withMessages(['change' => [__($cannot->why === SetupCannotApply::TOO_LONG ? 'messages.describe_change_no_room' : 'messages.describe_change_not')]]);
                }
            }
        }

        return $this->back($setup);
    }

    /** The last change taken back. One that cannot be leaves the page as it is, without the button. */
    public function undo(Request $request, string $secret, UndoSetupChange $undo): RedirectResponse
    {
        $setup = $this->theirs($request, $secret);

        return $undo->handle($setup) ? $this->back($setup) : $this->back($setup)->withErrors(['change' => __('messages.describe_live_failed')]);
    }

    /** "Email me if this is added", beside something the app does not do. */
    public function tell(Request $request, string $secret): RedirectResponse
    {
        $setup = $this->theirs($request, $secret);
        $topic = $request->validate(['topic' => ['required', Rule::in(SetupKeys::TOPICS)]])['topic'];

        SetupTopics::wantMail($setup, $topic, $request->boolean('wants'));

        return $this->back($setup);
    }

    private function find(string $secret): SetupRequest
    {
        $setup = SetupRequest::where('secret', $secret)->whereNotNull('email')->whereNotNull('confirmed_at')->firstOrFail();
        app()->setLocale($setup->language_code);

        return $setup;
    }

    private function theirs(Request $request, string $secret): SetupRequest
    {
        $setup = $this->find($secret);
        abort_unless(ConfirmSetup::isTheirs($setup, $request->user()), 403);

        return $setup;
    }

    private function back(SetupRequest $setup): RedirectResponse
    {
        return redirect()->to(SetupLinks::page($setup))->withHeaders(self::HEADERS);
    }
}
