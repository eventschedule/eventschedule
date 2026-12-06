<?php

namespace App\Services;

/**
 * The old name of App\Services\Accounts\SpamWatch, kept for the one migration that calls it by this
 * name (2026_11_26_000000_widen_spam_watch_and_drop_edge_blocks): a migration is never edited.
 * Nothing else uses it.
 */
class_alias(Accounts\SpamWatch::class, SpamWatch::class);

if (false) {
    /** For Composer and an editor, which read a file and do not run it. */
    class SpamWatch extends Accounts\SpamWatch {}
}
