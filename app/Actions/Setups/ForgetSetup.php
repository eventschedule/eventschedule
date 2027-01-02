<?php

namespace App\Actions\Setups;

use App\Models\SetupRequest;
use App\Services\Setups\SetupUploads;

/**
 * Lets go of what somebody sent: their pictures first, then all of it. The row stays with its numbers
 * (how far it came, when, through which door, what the model used), which is what /admin/setups counts,
 * and its page is gone. The schedule it became is theirs and is not touched, and what was asked for
 * that the app does not do is counted in setup_topics, without them.
 */
final class ForgetSetup
{
    /**
     * The files only. Which picture was used for what stays: a later change counts them by number.
     */
    public static function pictures(SetupRequest $request): void
    {
        SetupUploads::forget($request->pictures);

        $request->forceFill(['pictures' => array_map(fn (array $picture) => ['path' => null] + $picture, $request->pictures ?? [])])->saveQuietly();
    }

    public static function everything(SetupRequest $request): void
    {
        SetupUploads::forget($request->pictures);

        $request->forceFill(array_fill_keys([
            'email', 'words', 'refused_words', 'pictures', 'setup', 'setup_hash', 'result', 'address', 'role_id', 'user_id',
        ], null))->saveQuietly();
    }
}
