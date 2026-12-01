<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\Occurrences;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * When an event happens and how its date reads, called directly, where the planted breaks of the
 * nets for moving the occurrence methods out of the model found nothing holding them
 * (REFACTOR_PLAN.md P-B). The models are built in memory: none of this reads the database.
 */
class EventOccurrencesCharacterizationTest extends TestCase
{
    /** A 9:00 PM show on the schedule's clock (UTC, so the stored time is the clock time). */
    private function show(string $startsAt = '2026-07-10 21:00:00', float $duration = 2, array $schedule = []): Event
    {
        $event = new Event;
        $event->name = 'Show';
        $event->starts_at = $startsAt;
        $event->duration = $duration;
        $event->setRelation('creatorRole', new Role(['timezone' => 'UTC']));
        $role = new Role;
        foreach ($schedule + ['subdomain' => 'the-hall'] as $key => $value) {
            $role->{$key} = $value;
        }
        $event->setRelation('roles', collect([$role]));

        return $event;
    }

    private function onSchedulePage(): void
    {
        request()->merge(['subdomain' => 'the-hall']);
    }

    private function asUser(?bool $use24): void
    {
        $user = new User;
        $user->use_24_hour_time = $use24;
        Auth::setUser($user);
    }

    public function test_the_clock_format_is_the_schedules_then_the_viewers_then_the_callers(): void
    {
        $this->assertSame('Fri, Jul 10th • 9:00 PM', $this->show()->localStartsAt(true));

        $this->onSchedulePage();
        $this->assertSame('Fri, Jul 10th • 21:00', $this->show(schedule: ['use_24_hour_time' => true])->localStartsAt(true), 'the schedule whose page this is');
        $this->assertSame('Fri, Jul 10th • 9:00 PM', $this->show(schedule: ['use_24_hour_time' => false])->localStartsAt(true));

        $this->asUser(true);
        $this->assertSame('Fri, Jul 10th • 21:00', $this->show(schedule: ['use_24_hour_time' => false])->localStartsAt(true), 'the viewer wins over the schedule');
        $this->asUser(false);
        $this->assertSame('Fri, Jul 10th • 9:00 PM', $this->show(schedule: ['use_24_hour_time' => true])->localStartsAt(true));
        $this->asUser(null);
        $this->assertSame('Fri, Jul 10th • 21:00', $this->show(schedule: ['use_24_hour_time' => true])->localStartsAt(true), 'a viewer with no choice leaves the schedule\'s');

        $this->asUser(true);
        $this->assertSame('Fri, Jul 10th • 9:00 PM', $this->show()->localStartsAt(true, null, false, null, null, false), 'the caller wins over the viewer');
        Auth::logout();
        $this->assertSame('Fri, Jul 10th • 21:00', $this->show()->localStartsAt(true, null, false, null, null, true));
    }

    public function test_the_language_is_the_callers_then_the_schedules(): void
    {
        $this->assertSame('Friday, 10 July • 9:00 PM', $this->show()->localStartsAt(true, null, false, null, 'en'));
        $this->assertSame('Freitag, 10 Juli • 21:00', $this->show()->localStartsAt(true, null, false, null, 'de', true));

        $this->onSchedulePage();
        $this->assertSame('Freitag, 10 Juli • 9:00 PM', $this->show(schedule: ['language_code' => 'de'])->localStartsAt(true), 'the schedule whose page this is');
        $this->assertSame('Friday, 10 July • 9:00 PM', $this->show(schedule: ['language_code' => 'de'])->localStartsAt(true, null, false, null, 'en'), 'the caller wins');
        $this->assertSame('2026-07-10 21:00:00', $this->show(schedule: ['language_code' => 'de'])->localStartsAt(false), 'not pretty: no language');
    }

    public function test_a_multi_day_event_reads_as_a_range(): void
    {
        $this->assertSame('Jul 10 - 12, 2026', $this->show(duration: 48)->localStartsAt(true));
        $this->assertSame('Jul 30 - Aug 1, 2026', $this->show('2026-07-30 21:00:00', 48)->localStartsAt(true));
        $this->assertSame('Dec 31, 2026 - Jan 2, 2027', $this->show('2026-12-31 21:00:00', 48)->localStartsAt(true));

        $this->assertSame('Juli 10 - 12, 2026', $this->show(duration: 48)->localStartsAt(true, null, false, null, 'de'));
        $this->assertSame('Juli 30 - August 1, 2026', $this->show('2026-07-30 21:00:00', 48)->localStartsAt(true, null, false, null, 'de'));
        $this->assertSame('Dezember 31, 2026 - Januar 2, 2027', $this->show('2026-12-31 21:00:00', 48)->localStartsAt(true, null, false, null, 'de'));

        $this->assertSame('2026-07-10 21:00:00', $this->show(duration: 48)->localStartsAt(false), 'not pretty: the start');
    }

    public function test_the_end_time_is_added_only_for_an_event_with_a_length(): void
    {
        $this->assertSame('2026-07-10 21:00:00 To 11:00 PM', $this->show()->localStartsAt(false, null, true));
        $this->assertSame('2026-07-10 21:00:00 To 23:00', $this->show()->localStartsAt(false, null, true, null, null, true));
        $this->assertSame('2026-07-10 21:00:00', $this->show(duration: 0)->localStartsAt(false, null, true));
        $this->assertSame('2026-07-10 21:00:00', $this->show()->localStartsAt(false, null, false));

        $this->assertSame('2026-07-10 21:00:00<br/>To<br/>2026-07-11 02:00:00', $this->show(duration: 5)->localStartsAt(false, null, true));
        $this->assertSame('Fri, Jul 10th • 9:00 PM<br/>To<br/>Sat, Jul 11th • 2:00 AM', $this->show(duration: 5)->localStartsAt(true, null, true));
        // The word between follows the app's locale, the dates the language asked for.
        $this->assertSame('Freitag, 10 Juli • 21:00<br/>To<br/>Samstag, 11 Juli • 02:00', $this->show(duration: 5)->localStartsAt(true, null, true, null, 'de', true));
    }

    public function test_an_event_with_no_start_reads_as_nothing(): void
    {
        $event = $this->show();
        $event->starts_at = null;

        $this->assertSame('', $event->localStartsAt(true, null, true));
    }

    public function test_an_instant_reads_on_the_schedules_clock_in_its_format(): void
    {
        $instant = Carbon::parse('2026-07-10 21:00:00', 'UTC');
        $event = $this->show();

        $this->assertSame('Jul 10, 2026 9:00 PM', (new Occurrences($event))->localizedInstantLabel($instant));

        $event->creatorRole->use_24_hour_time = true;
        $this->assertSame('Jul 10, 2026 21:00', (new Occurrences($event))->localizedInstantLabel($instant), 'the schedule\'s 24-hour clock');

        $this->asUser(false);
        $this->assertSame('Jul 10, 2026 9:00 PM', (new Occurrences($event))->localizedInstantLabel($instant), 'the viewer\'s choice wins');
    }

    public function test_an_occurrence_date_is_a_real_day_in_exactly_that_shape(): void
    {
        $this->assertTrue(Event::isOccurrenceDate('2026-07-10'));
        $this->assertFalse(Event::isOccurrenceDate('2026-07-10 21:00:00'));
        $this->assertFalse(Event::isOccurrenceDate('2026-07-10x'));
        $this->assertFalse(Event::isOccurrenceDate('x2026-07-10'));
        $this->assertFalse(Event::isOccurrenceDate('2026-02-30'));
        $this->assertFalse(Event::isOccurrenceDate(['2026-07-10']));
        $this->assertFalse(Event::isOccurrenceDate(null));
    }

    public function test_a_series_with_no_start_has_no_admin_dates(): void
    {
        $event = $this->show();
        $event->starts_at = null;
        $event->days_of_week = '1111111';

        $this->assertSame([], (new Occurrences($event))->adminOccurrenceDates());
    }

    private function nightly(string $startsAt = '2026-01-01 21:00:00', array $attributes = []): Event
    {
        $event = $this->show($startsAt);
        $event->days_of_week = '1111111';
        foreach ($attributes as $key => $value) {
            $event->{$key} = $value;
        }

        return $event;
    }

    public function test_the_admin_dates_reach_back_and_forward_within_a_limit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00', 'UTC'));

        $this->assertSame(['2026-07-10'], (new Occurrences($this->show()))->adminOccurrenceDates(), 'a one-off event is its own date');
        $this->assertSame(
            ['2026-07-12', '2026-07-13', '2026-07-14', '2026-07-15', '2026-07-16', '2026-07-17'],
            (new Occurrences($this->nightly()))->adminOccurrenceDates(3, 2)
        );
        $this->assertSame(['2026-07-12', '2026-07-13'], (new Occurrences($this->nightly()))->adminOccurrenceDates(3, 2, 2));
        $this->assertSame(['2026-07-14', '2026-07-15', '2026-07-16'], (new Occurrences($this->nightly('2026-07-14 21:00:00')))->adminOccurrenceDates(30, 1));
        $this->assertSame(['2026-07-15', '2026-07-16'], (new Occurrences($this->nightly()))->adminOccurrenceDates(-5, 1), 'never forward of today');
    }

    public function test_the_admin_screens_open_on_tonight_then_the_last_night_then_the_anchor(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00', 'UTC'));

        $this->assertSame('2026-07-15', (new Occurrences($this->nightly()))->defaultAdminOccurrenceDate());
        $this->assertSame('2026-07-01', (new Occurrences($this->nightly(attributes: ['recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-07-01'])))->defaultAdminOccurrenceDate());
        $this->assertSame('2028-01-01', (new Occurrences($this->nightly('2028-01-01 21:00:00')))->defaultAdminOccurrenceDate());
        $this->assertSame('2026-07-10', (new Occurrences($this->show()))->defaultAdminOccurrenceDate());
    }

    /** @param  array<string, bool>  $dates */
    private function assertFallsOn(Event $event, array $dates, string $label): void
    {
        foreach ($dates as $date => $expected) {
            $this->assertSame($expected, (bool) $event->matchesDate($date, 'UTC'), "{$label}: {$date}");
        }
    }

    public function test_a_series_that_ends_after_a_number_of_events_counts_them_by_its_rhythm(): void
    {
        $after = fn (string $frequency, string $startsAt, string $days, array $extra = []) => $this->nightly($startsAt, $extra + [
            'days_of_week' => $days,
            'recurring_frequency' => $frequency,
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => $extra['recurring_end_value'] ?? '3',
        ]);

        $this->assertFallsOn($after('daily', '2026-07-10 21:00:00', '1111111'),
            ['2026-07-10' => true, '2026-07-12' => true, '2026-07-13' => false], 'daily, three');
        $this->assertFallsOn($after('monthly_date', '2026-07-10 21:00:00', '1111111', ['recurring_end_value' => '2']),
            ['2026-08-10' => true, '2026-09-10' => false], 'monthly by date, two');
        $this->assertFallsOn($after('yearly', '2026-07-10 21:00:00', '1111111', ['recurring_end_value' => '2']),
            ['2027-07-10' => true, '2028-07-10' => false], 'yearly, two');
        $this->assertFallsOn($after('monthly_weekday', '2026-07-14 21:00:00', '0010000', ['recurring_end_value' => '2']),
            ['2026-08-11' => true, '2026-09-08' => false], 'the second Tuesday, two');
        $this->assertFallsOn($after('every_n_weeks', '2026-07-14 21:00:00', '0010000', ['recurring_end_value' => '2', 'recurring_interval' => 2]),
            ['2026-07-21' => false, '2026-07-28' => true, '2026-08-11' => false], 'every other Tuesday, two');
        $this->assertFallsOn($after('weekly', '2026-07-14 21:00:00', '0010000', ['recurring_end_value' => '2']),
            ['2026-07-21' => true, '2026-07-28' => false], 'weekly on Tuesday, two');
        $this->assertFallsOn($after('weekly', '2026-07-14 21:00:00', '0010000', ['recurring_end_value' => '2', 'recurring_include_dates' => ['2026-07-16']]),
            ['2026-07-16' => true, '2026-07-21' => false], 'an added date counts as one of them');
        $this->assertFallsOn($after('weekly', '2026-07-14 21:00:00', '0010000', ['recurring_end_value' => '2', 'recurring_exclude_dates' => ['2026-07-21']]),
            ['2026-07-21' => false, '2026-07-28' => true, '2026-08-04' => false], 'a skipped date does not');
    }

    public function test_an_occurrence_starts_at_the_series_time_on_its_own_date(): void
    {
        $this->assertSame('2026-07-12 21:00:00', $this->nightly()->occurrenceStartUtc('2026-07-12')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-10 21:00:00', $this->nightly('2026-07-10 21:00:00')->occurrenceStartUtc('not-a-date')->format('Y-m-d H:i:s'), 'a malformed date is the anchor');
        $this->assertSame('2026-07-12 00:00:00', $this->nightly('2026-07-10')->occurrenceStartUtc('2026-07-12')->format('Y-m-d H:i:s'), 'a date-only start is midnight');
        // A zone the caller names: the series began in January at 16:00 there, and 16:00 in July is 20:00 UTC.
        $this->assertSame('2026-07-12 20:00:00', $this->nightly()->occurrenceStartUtc('2026-07-12', 'America/New_York')->format('Y-m-d H:i:s'));

        $window = (new Occurrences($this->nightly()))->checkInWindow('2026-07-12');
        $this->assertSame(['2026-07-11 21:00:00', '2026-07-12 21:00:00', '2026-07-12 23:00:00'], array_map(fn ($at) => $at->format('Y-m-d H:i:s'), array_values($window)));
        $this->assertSame(['opens', 'start', 'end'], array_keys($window));

        $untimed = $this->nightly(attributes: ['duration' => 0]);
        $this->assertSame('2026-07-12 23:00:00', (new Occurrences($untimed))->checkInWindow('2026-07-12')['end']->format('Y-m-d H:i:s'), 'no length is two hours');
    }

    public function test_the_door_is_on_the_night_in_progress_then_the_next_one_open(): void
    {
        $at = fn (string $now) => Carbon::parse($now, 'UTC');

        $this->assertSame([], (new Occurrences($this->show()))->doorOccurrenceDates($at('2026-07-10 21:30:00')), 'a one-off event has no night to choose');

        // A daily market from 10:00 to midnight: at 23:00 tomorrow's door is open too, and tonight wins.
        $market = $this->nightly('2026-07-01 10:00:00', ['duration' => 14]);
        $this->assertSame(['2026-07-10'], (new Occurrences($market))->doorOccurrenceDates($at('2026-07-10 23:00:00')));
        $this->assertSame(['2026-07-11'], (new Occurrences($market))->doorOccurrenceDates($at('2026-07-11 09:00:00')), 'before the doors open, the next night');

        // A weekend that runs two days is still in progress on the Sunday.
        $weekend = $this->nightly('2026-07-03 21:00:00', ['duration' => 48, 'days_of_week' => '0000010']);
        $this->assertSame(['2026-07-10'], (new Occurrences($weekend))->doorOccurrenceDates($at('2026-07-12 20:00:00')));
        $this->assertSame([], (new Occurrences($weekend))->doorOccurrenceDates($at('2026-07-12 22:00:00')));
    }

    public function test_the_door_says_the_time_today_and_the_date_otherwise(): void
    {
        $now = Carbon::parse('2026-07-10 22:00:00', 'UTC');

        $this->assertSame('9:00 PM', (new Occurrences($this->show()))->doorClockLabel(Carbon::parse('2026-07-10 21:00:00', 'UTC'), $now));
        $this->assertSame('Jul 9, 2026 9:00 PM', (new Occurrences($this->show()))->doorClockLabel(Carbon::parse('2026-07-09 21:00:00', 'UTC'), $now));
    }

    public function test_a_one_off_event_falls_on_every_day_it_runs(): void
    {
        $this->assertFallsOn($this->show(duration: 48), [
            '2026-07-09' => false, '2026-07-10' => true, '2026-07-11' => true, '2026-07-12' => true, '2026-07-13' => false,
        ], 'two days from Friday night');
        $this->assertFallsOn($this->show(duration: 5), ['2026-07-10' => true, '2026-07-11' => false], 'a night past midnight is its start day');
    }

    public function test_a_yearly_series_offers_one_next_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-14 12:00:00', 'UTC'));

        $yearly = $this->nightly('2025-07-15 21:00:00', ['recurring_frequency' => 'yearly']);
        $this->assertSame(['2026-07-15'], (new Occurrences($yearly))->occurrencesAfter());

        $weekly = $this->nightly('2026-07-01 21:00:00', ['days_of_week' => '0010000']);
        $this->assertSame(['2026-07-14', '2026-07-21', '2026-07-28'], (new Occurrences($weekly))->occurrencesAfter(), 'tonight has not started yet');
    }

    public function test_the_next_occurrence_counts_from_the_schedules_today_within_a_window(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-10 20:00:00', 'UTC'));

        $tokyo = $this->nightly('2026-07-01 12:00:00');
        $tokyo->setRelation('creatorRole', new Role(['timezone' => 'Asia/Tokyo']));
        $this->assertSame('2026-07-11', $tokyo->nextOccurrenceFrom(), 'it is already the 11th in Tokyo');

        $this->assertSame('2026-07-10', $this->show()->nextOccurrenceFrom('2026-07-01', 9), 'the last day of the window counts');
        $this->assertNull($this->show()->nextOccurrenceFrom('2026-07-01', 8));
    }

    public function test_the_summary_lists_days_from_the_schedules_first_day_and_says_the_interval(): void
    {
        $event = $this->nightly(attributes: ['days_of_week' => '1100000']);
        $this->assertSame(['Sunday', 'Monday'], (new Occurrences($event))->recurrenceSummary()['days']);
        $event->creatorRole->first_day_of_week = 1;
        $this->assertSame(['Monday', 'Sunday'], (new Occurrences($event))->recurrenceSummary()['days']);

        $every3 = $this->nightly(attributes: ['days_of_week' => '0010000', 'recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 3]);
        $this->assertSame('Every 3 weeks', (new Occurrences($every3))->recurrenceSummary()['label']);
    }

    public function test_a_date_only_start_is_its_own_day_in_any_zone(): void
    {
        $event = $this->show('2026-07-10', 0);
        $event->setRelation('creatorRole', new Role(['timezone' => 'America/New_York']));

        $this->assertTrue((bool) $event->matchesDate('2026-07-10'));
        $this->assertFalse((bool) $event->matchesDate('2026-07-09'));
    }

    public function test_the_start_reads_on_the_schedules_clock_or_one_the_caller_names(): void
    {
        $event = $this->show('2026-07-11 01:00:00');
        $event->setRelation('creatorRole', new Role(['timezone' => 'America/New_York']));

        $this->assertSame('2026-07-11 01:00:00 UTC', $event->getStartDateTime()->format('Y-m-d H:i:s T'), 'not localized: UTC');
        $this->assertSame('2026-07-10 21:00:00', $event->getStartDateTime(null, true)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-11 10:00:00', $event->getStartDateTime(null, true, 'Asia/Tokyo')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-17 21:00:00', $event->getStartDateTime('2026-07-17', true)->format('Y-m-d H:i:s'), 'an occurrence date is the schedule\'s calendar date');
        $this->assertSame('2026-07-10 21:00:00', $event->getStartDateTime('2026-07-17 extra', true)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-10 00:00:00 UTC', $this->show('2026-07-10')->getStartDateTime()->format('Y-m-d H:i:s T'), 'a date-only start is midnight');

        $event->creatorRole->timezone = '';
        config(['app.timezone' => 'Europe/Berlin']);
        $this->assertSame('2026-07-11 03:00:00', $event->getStartDateTime(null, true)->format('Y-m-d H:i:s'), 'no schedule zone: the app\'s');

        $this->assertFalse((bool) $this->show()->setAttribute('starts_at', null)->matchesDate('2026-07-10'));
    }

    public function test_the_start_and_end_time_and_the_ranges(): void
    {
        $this->assertSame('9:00 PM - 11:00 PM', $this->show()->getStartEndTime());
        $this->assertSame('21:00 - 23:00', $this->show()->getStartEndTime(null, true));
        $this->assertSame('9:00 PM', $this->show(duration: 0)->getStartEndTime());
        $this->assertSame('9:00 PM', $this->show(duration: 48)->getStartEndTime(), 'a multi-day event shows its start');

        $this->assertSame('July 10 - 12, 2026', $this->show(duration: 48)->getDateRangeDisplay());
        $this->assertSame('July 30 - August 1, 2026', $this->show('2026-07-30 21:00:00', 48)->getDateRangeDisplay());
        $this->assertSame('December 31, 2026 - January 2, 2027', $this->show('2026-12-31 21:00:00', 48)->getDateRangeDisplay());

        $this->assertSame('Jul 10 - 12, 2026', $this->show(duration: 48)->getShortDateRangeDisplay());
        $this->assertSame('Jul 30 - Aug 1, 2026', $this->show('2026-07-30 21:00:00', 48)->getShortDateRangeDisplay());
        $this->assertSame('Dec 31, 2026 - Jan 2, 2027', $this->show('2026-12-31 21:00:00', 48)->getShortDateRangeDisplay());
        $this->assertSame('Jul 10, 2026', $this->show()->getShortDateRangeDisplay());
        $this->assertSame('Fri 10', $this->show()->getShortDateRangeDisplay('D j'));
        $this->assertSame('Jul 17, 2026', $this->show()->getShortDateRangeDisplay('M j, Y', '2026-07-17'));
        $this->assertSame('', $this->show()->setAttribute('starts_at', null)->getShortDateRangeDisplay());
    }

    public function test_the_end_the_sale_date_and_the_utc_end(): void
    {
        $this->assertSame('2026-07-10 23:00:00', $this->show(duration: 0)->getEndDateTime(null, true)->format('Y-m-d H:i:s'), 'no length is two hours');
        $this->assertSame('2026-07-11 02:00:00', $this->show(duration: 5)->getEndDateTime(null, true)->format('Y-m-d H:i:s'));

        $event = $this->show('2026-07-11 01:00:00');
        $event->setRelation('creatorRole', new Role(['timezone' => 'America/New_York']));
        $this->assertSame('2026-07-10', $event->saleEventDateFromStartsAt());
        $this->assertSame('2026-07-12', (new Occurrences($event))->saleEventDateFor('2026-07-12'));
        $this->assertNull((new Occurrences($event))->saleEventDateFor(null));

        $this->assertSame('2026-07-10 22:30:00', (new Occurrences($this->show(duration: 1.5)))->endsAtUtc());
        $this->assertNull((new Occurrences($this->show(duration: 0)))->endsAtUtc());
        $this->assertNull((new Occurrences($this->show()->setAttribute('starts_at', null)))->endsAtUtc());
    }

    public function test_the_zone_an_event_was_written_in_and_whether_it_is_off(): void
    {
        $event = $this->show();
        $event->timezone = 'Asia/Tokyo';
        $this->assertSame('Asia/Tokyo', (new Occurrences($event))->getEffectiveTimezone());

        $event->timezone = null;
        $owner = new User;
        $owner->timezone = 'Europe/Paris';
        $event->setRelation('user', $owner);
        $this->assertSame('Europe/Paris', (new Occurrences($event))->getEffectiveTimezone(), 'the creator\'s account for an older row');

        $event->setRelation('user', null);
        config(['app.timezone' => 'Europe/Berlin']);
        $this->assertSame('Europe/Berlin', (new Occurrences($event))->getEffectiveTimezone());

        $event->timezone = 'Asia/Tokyo';
        $this->assertTrue((new Occurrences($event))->isOffTimezoneFor(new Role(['timezone' => 'UTC'])));
        $this->assertFalse((new Occurrences($event))->isOffTimezoneFor(new Role(['timezone' => 'Asia/Tokyo'])));
        $this->assertFalse((new Occurrences($event))->isOffTimezoneFor(new Role(['timezone' => ''])), 'no schedule zone');
        $event->starts_at = '2026-07-10';
        $this->assertFalse((new Occurrences($event))->isOffTimezoneFor(new Role(['timezone' => 'UTC'])), 'a date-only event');
    }

    public function test_the_24_hour_clock_is_the_viewers_then_the_schedules(): void
    {
        $event = $this->show();
        $this->assertFalse((bool) (new Occurrences($event))->use24HourTime());
        $event->creatorRole->use_24_hour_time = true;
        $this->assertTrue((bool) (new Occurrences($event))->use24HourTime());
        $this->asUser(false);
        $this->assertFalse((new Occurrences($event))->use24HourTime());
        $event->creatorRole->use_24_hour_time = false;
        $this->asUser(true);
        $this->assertTrue((new Occurrences($event))->use24HourTime());
    }

    public function test_the_venues_todays_are_listed_once_each(): void
    {
        $now = Carbon::parse('2026-07-10 23:30:00', 'UTC');
        $a = $this->show();
        $b = $this->show();
        $c = $this->show();
        $c->setRelation('creatorRole', new Role(['timezone' => 'Asia/Tokyo']));

        $this->assertSame(['2026-07-10', '2026-07-11'], Occurrences::scheduleTodayDates(collect([$a, $b, $c]), $now));
    }
}
