<?php

namespace App\Services\Events\Api;

/** Why a flyer given by its address was not taken, in the words the API promises. */
final readonly class FlyerRefused
{
    /** @param  bool  $ours  the fault is this server's, not the address's */
    public function __construct(public string $message, public bool $ours = false) {}
}
