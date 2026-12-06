<?php

namespace App\Services;

/**
 * The old name of App\Services\Promotions\BoostPartnerAdminNotifier, kept for mail it queued before
 * an update and the new version sends after it: the notifier queues a closure, and a queued closure
 * carries the name of the class it was written in. Nothing else uses this name.
 */
class_alias(Promotions\BoostPartnerAdminNotifier::class, BoostPartnerAdminNotifier::class);

if (false) {
    /** For Composer and an editor, which read a file and do not run it. */
    class BoostPartnerAdminNotifier extends Promotions\BoostPartnerAdminNotifier {}
}
