<?php

namespace App\Utils;

/**
 * The old name of App\Services\Calendars\CalendarPrivacy, kept for the one migration that calls it
 * by this name (2026_11_27_000000_name_schedules_that_have_no_name): a migration is never edited.
 * Nothing else uses it.
 */
class_alias(\App\Services\Calendars\CalendarPrivacy::class, CalendarPrivacy::class);

if (false) {
    /** For Composer and an editor, which read a file and do not run it. */
    class CalendarPrivacy extends \App\Services\Calendars\CalendarPrivacy {}
}
