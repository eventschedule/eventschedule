<?php

namespace App\Actions\Events\Save;

/** What EventPictures made ready for an event's row: the columns it changes, and the files behind them. */
final class PreparedPictures
{
    /** @var array<string, ?string> the event's columns as this save leaves them */
    public array $columns = [];

    /** @var list<string> the new files the columns name */
    public array $added = [];

    /** @var list<?string> the stored names the columns held and no longer do */
    public array $replaced = [];

    /** The AI-made flyer among the columns: its file was there before the save. */
    public ?string $aiFlyer = null;

    /** Whether a posted ai_flyer_image was ignored: not one issued to the schedule. */
    public bool $aiImageRejected = false;
}
