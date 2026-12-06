<?php

namespace App\Services\Updates;

/**
 * An update that stopped before it finished, with the sentence for whoever pressed Update (a
 * language key) and the detail for the console and the log. Nothing of the install has changed
 * when one is thrown, unless the sentence says so.
 */
final class UpdateStopped extends \RuntimeException
{
    /** @param  array<string, string>  $with  what the sentence names */
    public function __construct(public readonly string $key, string $detail, public readonly array $with = [])
    {
        parent::__construct($detail);
    }
}
