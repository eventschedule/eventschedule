<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\Role;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which days a series falls on (App\Services\Events\Recurrence). The nights below are what the code
 * before 2026-12-31 answered, which asked a parsed date for every day; the new one was held against
 * it over some 28,000 days of 1,800 made-up series before it went in.
 */
class RecurrenceTest extends TestCase
{
    /** A series whose first night is $first at 18:30 in New York, on that weekday when nothing else is said. */
    private function series(string $first, array $rule = []): Event
    {
        $event = (new Event)->forceFill($rule + [
            'starts_at' => $first.' 23:30:00',
            'days_of_week' => substr_replace('0000000', '1', Carbon::parse($first)->dayOfWeek, 1),
            'recurring_frequency' => 'weekly',
        ]);

        return $event->setRelation('creatorRole', (new Role)->forceFill(['timezone' => 'America/New_York']));
    }

    #[DataProvider('rules')]
    public function test_the_next_four_nights(string $first, array $rule, string $from, array $nights): void
    {
        $event = $this->series($first, $rule);
        $found = [];

        while (count($found) < 4 && ($night = $event->nextOccurrenceFrom($from))) {
            $found[] = $night;
            $from = Carbon::parse($night)->addDay()->format('Y-m-d');
        }

        $this->assertSame($nights, $found);

        foreach ($nights as $night) {
            $this->assertTrue($event->matchesDate($night));
        }
    }

    public static function rules(): array
    {
        return [
            'every Thursday' => ['2026-10-01', [], '2026-12-31', ['2026-12-31', '2027-01-07', '2027-01-14', '2027-01-21']],
            'three days a week' => ['2026-10-01', ['days_of_week' => '0101010'], '2026-12-29', ['2026-12-30', '2027-01-01', '2027-01-04', '2027-01-06']],
            'every day' => ['2026-10-01', ['recurring_frequency' => 'daily', 'days_of_week' => '1111111'], '2026-12-30', ['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02']],
            'every second week' => ['2026-10-01', ['recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 2], '2026-12-20', ['2026-12-24', '2027-01-07', '2027-01-21', '2027-02-04']],
            'every third week, two days, begun on a Sunday' => ['2026-10-04', ['recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 3, 'days_of_week' => '1000001'], '2026-12-20', ['2026-12-27', '2027-01-02', '2027-01-17', '2027-01-23']],
            'the 31st of a month' => ['2026-10-31', ['recurring_frequency' => 'monthly_date', 'days_of_week' => '1111111'], '2026-12-31', ['2026-12-31', '2027-01-31', '2027-03-31', '2027-05-31']],
            'the second Tuesday' => ['2026-10-13', ['recurring_frequency' => 'monthly_weekday', 'days_of_week' => '1111111'], '2026-12-31', ['2027-01-12', '2027-02-09', '2027-03-09', '2027-04-13']],
            'the fifth Friday, in the months that have one' => ['2026-10-30', ['recurring_frequency' => 'monthly_weekday', 'days_of_week' => '1111111'], '2026-12-31', ['2027-01-29', '2027-04-30', '2027-07-30', '2027-10-29']],
            'every year' => ['2020-02-28', ['recurring_frequency' => 'yearly', 'days_of_week' => '1111111'], '2026-12-31', ['2027-02-28', '2028-02-28', '2029-02-28', '2030-02-28']],
            'every leap day' => ['2024-02-29', ['recurring_frequency' => 'yearly', 'days_of_week' => '1111111'], '2027-03-01', ['2028-02-29']],
            'no rhythm stored is weekly' => ['2026-10-01', ['recurring_frequency' => null], '2026-12-31', ['2026-12-31', '2027-01-07', '2027-01-14', '2027-01-21']],
            'no day chosen' => ['2026-10-01', ['days_of_week' => '0000000'], '2026-12-31', []],
            'no day chosen, but one put in' => ['2026-10-01', ['days_of_week' => '0000000', 'recurring_include_dates' => ['2027-01-05']], '2026-12-31', ['2027-01-05']],
            'not begun yet' => ['2027-02-04', [], '2026-12-31', ['2027-02-04', '2027-02-11', '2027-02-18', '2027-02-25']],
            'until a day' => ['2026-10-01', ['recurring_end_type' => 'on_date', 'recurring_end_value' => '2027-01-14'], '2026-12-31', ['2026-12-31', '2027-01-07', '2027-01-14']],
            'until a day, with one put in after it' => ['2026-10-01', ['recurring_end_type' => 'on_date', 'recurring_end_value' => '2027-01-07', 'recurring_include_dates' => ['2027-01-20']], '2026-12-31', ['2026-12-31', '2027-01-07', '2027-01-20']],
            'over' => ['2026-10-01', ['recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-12-01'], '2026-12-31', []],
            'fifteen nights' => ['2026-10-01', ['recurring_end_type' => 'after_events', 'recurring_end_value' => '15'], '2026-12-24', ['2026-12-24', '2026-12-31', '2027-01-07']],
            'fifteen nights, two of them taken out' => ['2026-10-01', ['recurring_end_type' => 'after_events', 'recurring_end_value' => '15', 'recurring_exclude_dates' => ['2026-10-08', '2027-01-07']], '2026-12-24', ['2026-12-24', '2026-12-31', '2027-01-14', '2027-01-21']],
            'fifteen nights, one of them put in' => ['2026-10-01', ['recurring_end_type' => 'after_events', 'recurring_end_value' => '15', 'recurring_include_dates' => ['2026-10-05', '2027-01-03']], '2026-12-24', ['2026-12-24', '2026-12-31', '2027-01-03']],
            'taken out and put in: taken out' => ['2026-10-01', ['recurring_exclude_dates' => ['2026-12-31'], 'recurring_include_dates' => ['2026-12-31']], '2026-12-30', ['2027-01-07', '2027-01-14', '2027-01-21', '2027-01-28']],
            'seventeen nights, two every second week' => ['2026-10-01', ['recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 2, 'days_of_week' => '0000110', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '17'], '2026-12-24', ['2026-12-24', '2026-12-25', '2027-01-07', '2027-01-08']],
            'ninety-four days' => ['2026-10-01', ['recurring_frequency' => 'daily', 'days_of_week' => '1111111', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '94'], '2026-12-31', ['2026-12-31', '2027-01-01', '2027-01-02']],
            'five of the 15th' => ['2026-10-15', ['recurring_frequency' => 'monthly_date', 'days_of_week' => '1111111', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '5'], '2026-12-31', ['2027-01-15', '2027-02-15']],
            'six steps of the 31st, which are four nights' => ['2026-10-31', ['recurring_frequency' => 'monthly_date', 'days_of_week' => '1111111', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '6'], '2026-12-31', ['2026-12-31', '2027-01-31', '2027-03-31']],
            'five second Tuesdays' => ['2026-10-13', ['recurring_frequency' => 'monthly_weekday', 'days_of_week' => '1111111', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '5'], '2026-12-31', ['2027-01-12', '2027-02-09']],
            'three fifth Fridays' => ['2026-10-30', ['recurring_frequency' => 'monthly_weekday', 'days_of_week' => '1111111', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '3'], '2026-12-31', ['2027-01-29', '2027-04-30']],
            'eight years' => ['2020-06-01', ['recurring_frequency' => 'yearly', 'days_of_week' => '1111111', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '8'], '2026-12-31', ['2027-06-01']],
        ];
    }

    public function test_a_night_is_looked_for_only_as_far_as_it_was_asked(): void
    {
        $event = $this->series('2026-10-01');

        $this->assertNull($event->nextOccurrenceFrom('2027-01-01', 5));
        $this->assertSame('2027-01-07', $event->nextOccurrenceFrom('2027-01-01', 6));
        $this->assertNull($this->series('2020-06-01', ['recurring_frequency' => 'yearly'])->nextOccurrenceFrom('2026-06-02', 60));
    }

    public function test_an_event_that_does_not_repeat_is_on_from_its_first_day_to_its_last(): void
    {
        $once = fn (?float $hours) => $this->series('2026-12-31', ['days_of_week' => null, 'duration' => $hours]);

        $this->assertSame('2026-12-31', $once(2)->nextOccurrenceFrom('2026-12-01'));
        $this->assertNull($once(2)->nextOccurrenceFrom('2026-12-01', 29));
        $this->assertNull($once(2)->nextOccurrenceFrom('2027-01-01'));
        // Past midnight, and still one day's event.
        $this->assertFalse($once(8)->matchesDate('2027-01-01'));
        $this->assertSame('2027-01-02', $once(48)->nextOccurrenceFrom('2027-01-02'));
        $this->assertNull($once(48)->nextOccurrenceFrom('2027-01-03'));
    }

    /**
     * A year is the year that is written. PHP's own date functions take 0 to 69 for 2000 to 2069 and 70
     * to 100 for 1970 to 2000, which made 0027-01-07, from an address or a form, a second name for a
     * night of 2027.
     */
    public function test_a_year_of_the_first_century_is_not_one_of_ours(): void
    {
        foreach (['daily', 'weekly', 'every_n_weeks', 'monthly_date', 'monthly_weekday', 'yearly'] as $frequency) {
            // One series the years 26 to 69 would fall into, and one that the years 70 to 100 would.
            foreach (['2026-03-04', '1969-03-05'] as $first) {
                $series = $this->series($first, ['recurring_frequency' => $frequency, 'recurring_interval' => 1]);

                foreach (['0000', '0001', '0026', '0027', '0069', '0070', '0099', '0100'] as $year) {
                    for ($day = Carbon::parse('2024-03-01'); $day->month === 3; $day->addDay()) {
                        $this->assertFalse($series->matchesDate($year.$day->format('-m-d')), "{$frequency} from {$first}: {$year}{$day->format('-m-d')}");
                    }

                    $this->assertNull($series->nextOccurrenceFrom($year.'-03-04'), "{$frequency} from {$first}, looked for from {$year}");
                }
            }
        }

        $weekly = ['recurring_exclude_dates' => ['2026-03-11', '0026-03-18'], 'recurring_end_type' => 'after_events', 'recurring_end_value' => '4'];
        $series = $this->series('2026-03-04', $weekly);
        $this->assertFalse($series->matchesDate('0026-03-11'), 'the night that was taken out, by its other name');
        $this->assertTrue($series->matchesDate('2026-03-18'), 'an excluded date of the year 26 takes out no night of 2026');
        $this->assertTrue($series->matchesDate('2026-04-01'), 'nor counts as one: this is the fourth');
        $this->assertFalse($series->matchesDate('2026-04-08'));

        $until = fn (string $end) => $this->series('2026-03-04', ['recurring_end_type' => 'on_date', 'recurring_end_value' => $end]);
        $this->assertFalse($until('0026-12-31')->matchesDate('2026-03-04'), 'over since the year 26');
        $this->assertTrue($until('2026-12-31')->matchesDate('2026-03-04'));
    }

    /** Its nights are not counted one by one, nor again for every day it is asked. */
    public function test_a_series_that_ended_long_ago_is_soon_answered(): void
    {
        $from = microtime(true);

        foreach (['daily', 'weekly', 'every_n_weeks', 'monthly_date', 'monthly_weekday', 'yearly'] as $frequency) {
            $this->assertNull($this->series('1930-01-31', [
                'recurring_frequency' => $frequency, 'recurring_end_type' => 'after_events', 'recurring_end_value' => '3',
            ])->nextOccurrenceFrom('2026-12-31'), $frequency);
        }

        $this->assertLessThan(2, microtime(true) - $from);
    }
}
