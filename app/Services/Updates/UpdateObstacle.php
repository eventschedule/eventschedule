<?php

namespace App\Services\Updates;

/** Something that stands in the way of an update, and what to do about it (UpdatePreflight). */
final class UpdateObstacle
{
    /** The line of .env that has an install updated from the page, whatever it was made from. */
    public const BUTTON_SETTING = 'SELF_UPDATER_FINISH_UPDATES=true';

    /** @param  array<string, string>  $with  what the sentence names */
    public function __construct(
        /** 'docker', 'git', 'php', 'zip' or 'room'. */
        public readonly string $kind,
        /** The sentence for the page, and the detail for the console and the log. */
        public readonly string $key,
        public readonly string $detail,
        public readonly array $with = [],
        /** A command to copy, where one is the way round it. */
        public readonly ?string $command = null,
        /** The sentence after it, where there is another way; its :setting is BUTTON_SETTING. */
        public readonly ?string $hint = null,
    ) {}
}
