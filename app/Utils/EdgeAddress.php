<?php

namespace App\Utils;

/**
 * The old name of App\Services\Accounts\EdgeAddress, kept for the one migration that calls it by
 * this name (2026_11_26_000000_widen_spam_watch_and_drop_edge_blocks): a migration is never edited.
 * Nothing else uses it.
 */
class_alias(\App\Services\Accounts\EdgeAddress::class, EdgeAddress::class);

if (false) {
    /** For Composer and an editor, which read a file and do not run it. */
    class EdgeAddress extends \App\Services\Accounts\EdgeAddress {}
}
