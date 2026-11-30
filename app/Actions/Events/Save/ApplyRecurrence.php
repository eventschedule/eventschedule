<?php

namespace App\Actions\Events\Save;

use App\Models\Event;

/**
 * Whether an event repeats and how: its frequency, weekdays, end, and the dates it adds and
 * skips, or none of it for a one-time event (a step of App\Actions\Events\SaveEvent). It reads a
 * RecurrenceChoice, which a save takes from the request it was handed. Until 2026-11-30 the
 * section asked the global request() whether the event repeats and on which weekdays, so a caller
 * that built its own request got those two from whatever request was running (landmine L1); the
 * owner approved reading all of it from the handed request.
 */
final class ApplyRecurrence
{
    public function handle(RecurrenceChoice $choice, Event $event): void
    {
        // Handle recurring frequency and days_of_week
        if ($choice->schedule_type == 'recurring') {
            $frequency = $choice->input('recurring_frequency', 'weekly');
            $event->recurring_frequency = $frequency;

            if ($frequency === 'every_n_weeks') {
                $event->recurring_interval = max(2, (int) $choice->input('recurring_interval', 2));
            } else {
                $event->recurring_interval = null;
            }

            if (in_array($frequency, ['weekly', 'every_n_weeks'])) {
                // Build days_of_week from checkboxes
                $days_of_week = '';
                $days = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
                foreach ($days as $index => $day) {
                    $days_of_week .= $choice->has('days_of_week_'.$index) ? '1' : '0';
                }
                $event->days_of_week = $days_of_week;
            } else {
                // daily, monthly_date, monthly_weekday, yearly - set all days for query compatibility
                $event->days_of_week = '1111111';
            }
        } else {
            $event->days_of_week = null;
            $event->recurring_frequency = null;
            $event->recurring_interval = null;
        }

        // Handle recurring end configuration (only for recurring events)
        if ($choice->schedule_type == 'recurring') {
            $event->recurring_end_type = $choice->input('recurring_end_type', 'never');
            $event->recurring_end_value = $choice->input('recurring_end_value');

            // Validate and clean up recurring_end_value based on type
            if ($event->recurring_end_type === 'never') {
                $event->recurring_end_value = null;
            } elseif ($event->recurring_end_type === 'on_date') {
                // Ensure it's a valid date format (YYYY-MM-DD)
                if ($event->recurring_end_value && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $event->recurring_end_value)) {
                    $event->recurring_end_value = null;
                }
            } elseif ($event->recurring_end_type === 'after_events') {
                // Ensure it's a positive integer
                $event->recurring_end_value = $event->recurring_end_value && is_numeric($event->recurring_end_value) && (int) $event->recurring_end_value > 0
                    ? (string) (int) $event->recurring_end_value
                    : null;
            }
        } else {
            // Clear recurring end fields for non-recurring events
            $event->recurring_end_type = 'never';
            $event->recurring_end_value = null;
        }

        // Handle recurring include/exclude dates
        if ($choice->schedule_type == 'recurring') {
            $includeDates = array_filter(
                array_unique($choice->input('recurring_include_dates', [])),
                fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)
            );
            sort($includeDates);
            $event->recurring_include_dates = ! empty($includeDates) ? array_values($includeDates) : null;

            $excludeDates = array_filter(
                array_unique($choice->input('recurring_exclude_dates', [])),
                fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)
            );
            sort($excludeDates);
            $event->recurring_exclude_dates = ! empty($excludeDates) ? array_values($excludeDates) : null;
        } else {
            $event->recurring_include_dates = null;
            $event->recurring_exclude_dates = null;
        }
    }
}
