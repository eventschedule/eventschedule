<?php

use App\Services\Accounts\EdgeAddress;

/**
 * The name App\Services\Accounts\EdgeAddress had, for a past migration
 * (2026_11_26_000000_widen_spam_watch_and_drop_edge_blocks) in the
 * process of an update from before v1.0.150. It has no class of this name, and no
 * App\Support\OldClassNames, which answers for the old names everywhere else.
 */
if (! class_exists('App\\Utils\\EdgeAddress', false)) {
    class_alias(EdgeAddress::class, 'App\\Utils\\EdgeAddress');
}
