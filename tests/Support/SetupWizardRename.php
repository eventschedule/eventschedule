<?php

namespace App\Http\Controllers\Auth;

/**
 * rename(), as RegisteredUserController's unqualified call finds it, so SignUpDoorCharacterizationTest
 * can have it fail the way it does on a .env that is mounted into a container by itself: false, and a
 * warning. Loaded with that test file, which is before the wizard is first run: PHP looks a function
 * up once for each place it is called from.
 */
final class SetupWizardRename
{
    public static bool $busy = false;
}

function rename(string $from, string $to): bool
{
    if (! SetupWizardRename::$busy) {
        return \rename($from, $to);
    }

    trigger_error("rename({$from},{$to}): Device or resource busy", E_USER_WARNING);

    return false;
}
