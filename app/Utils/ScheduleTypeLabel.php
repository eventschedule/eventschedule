<?php

use App\Services\Schedules\ScheduleTypeLabel;

/**
 * The name App\Services\Schedules\ScheduleTypeLabel had, for a past migration
 * (2026_11_27_000000_name_schedules_that_have_no_name) in the process of an update
 * from before v1.0.147. It has no class of this name, and no App\Support\OldClassNames, which
 * answers for the old names everywhere else.
 */
if (! class_exists('App\\Utils\\ScheduleTypeLabel', false)) {
    class_alias(ScheduleTypeLabel::class, 'App\\Utils\\ScheduleTypeLabel');
}
