<?php

namespace App\View\Setups;

use App\Actions\Setups\ConfirmSetup;
use App\Models\SetupRequest;
use App\Models\User;

/**
 * Which page a request shows, and what is on it (SetupRequestController::show()). Everything of the
 * visitor's goes out as text.
 *
 * Opened from the first mail ($fromMail) it says nothing of what was sent until the address is
 * confirmed: whoever reads that mail may be somebody else, and the words anybody's.
 */
final class SetupPage
{
    /** @return array{0: string, 1: array<string, mixed>} the view and its data */
    public static function for(SetupRequest $request, ?User $user, bool $fromMail = false): array
    {
        $isTheirs = ConfirmSetup::isTheirs($request, $user);
        $shared = [
            'secret' => $request->secret,
            'isTheirs' => $isTheirs,
            'isOther' => $user !== null && ! $isTheirs,
            'words' => (string) $request->words,
            'pictures' => array_column($request->pictures ?? [], 'id'),
        ];

        // A schedule they deleted since leaves the two ways that are always there.
        if (in_array(SetupProgress::state($request), ['ready', 'live'], true) && ! SetupPreview::of($request)) {
            return ['setup.other', $shared];
        }

        return match ($request->status) {
            SetupRequest::SENT => ['setup.confirm', $shared + ['email' => (string) $request->email, 'showsSent' => ! $fromMail]],
            SetupRequest::REFUSED, SetupRequest::FAILED => ['setup.other', $shared],
            default => ['setup.progress', $shared + SetupProgress::of($request)],
        };
    }
}
