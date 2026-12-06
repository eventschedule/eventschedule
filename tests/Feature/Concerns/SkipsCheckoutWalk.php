<?php

namespace Tests\Feature\Concerns;

/**
 * For a test double of AppUpdateService that runs with the checkout as its install. The check before
 * a download walks every file there is, some 65,000 here and seconds a test, so it is skipped; and
 * nothing is ever copied over the checkout: the copy is written down instead. A test about either
 * runs it on a scratch install of its own, where both are real.
 */
trait SkipsCheckoutWalk
{
    /** The versions that would have been copied in. */
    public array $copiedIn = [];

    /** Set, the copy is refused for a file it may not write. */
    public bool $copyRefused = false;

    protected function firstUnwritablePath(string $directory, ?float $until = null): ?string
    {
        return $this->isTheCheckout($directory) ? null : parent::firstUnwritablePath($directory, $until);
    }

    protected function installRelease(string $folder, string $version, bool $forConsole, \Closure $makeRoom): ?array
    {
        if (! $this->isTheCheckout(base_path())) {
            return parent::installRelease($folder, $version, $forConsole, $makeRoom);
        }

        $this->copiedIn[] = $version;

        return $this->copyRefused ? $this->refusedAt(base_path('artisan'), $forConsole) : null;
    }

    private function isTheCheckout(string $folder): bool
    {
        return realpath($folder) === realpath(dirname(__DIR__, 3));
    }
}
