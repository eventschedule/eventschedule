<?php

namespace App\Actions\Schedules;

/** Why SaveGraphicSettings saved nothing. The door words it as an error on the field. */
final readonly class SaveGraphicSettingsRefused
{
    /** The scheduled email is on and nobody can receive it. */
    public const EMAIL_REQUIRED = 'email_required';

    /** The scheduled email goes weekly and on no day. */
    public const SEND_DAYS_REQUIRED = 'send_days_required';

    public function __construct(public string $code) {}
}
