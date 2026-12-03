<?php

namespace Tests\Feature\Concerns;

/**
 * For a test double of AppUpdateService: the check before a download walks every file of the
 * install, which in the checkout the tests run in is some 65,000 files and seconds a test. Skipped
 * there; a test about the check runs it on a scratch install of its own, where it is real.
 */
trait SkipsCheckoutWalk
{
    protected function firstUnwritablePath(string $directory, ?float $until = null): ?string
    {
        return realpath($directory) === realpath(dirname(__DIR__, 3)) ? null : parent::firstUnwritablePath($directory, $until);
    }
}
