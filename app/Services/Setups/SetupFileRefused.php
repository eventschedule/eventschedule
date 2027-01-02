<?php

namespace App\Services\Setups;

/**
 * A setup that is not the shape a setup has. `where` is a path of our own key names (never a name that
 * was sent), so it can be stored and logged.
 */
final class SetupFileRefused extends \InvalidArgumentException
{
    public function __construct(public readonly string $where, public readonly string $why)
    {
        parent::__construct("Setup refused at {$where}: {$why}");
    }
}
