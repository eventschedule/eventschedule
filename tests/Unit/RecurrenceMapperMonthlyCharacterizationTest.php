<?php

namespace Tests\Unit;

use App\Services\Imports\RecurrenceMapper;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins how RecurrenceMapper::fromRule() reads a MONTHLY rule, ahead of that case becoming a step of
 * its own (the size baseline, docs/REFACTOR_PLAN.md A9): every way a monthly rule says more than
 * "the start's day of the month" or "the start's nth weekday" is refused, and the two ways an
 * ordinal may be written are both read. tests/Feature/RecurrenceMapperTest.php holds the rules the
 * app can express, by the dates each one falls on.
 */
class RecurrenceMapperMonthlyCharacterizationTest extends TestCase
{
    public static function refused(): array
    {
        // 2026-10-13 is the second Tuesday of October, 2026-10-06 the first.
        return [
            'a month named' => ['FREQ=MONTHLY;BYMONTH=10', '2026-10-15 19:00'],
            'two weekdays' => ['FREQ=MONTHLY;BYDAY=2TU,2WE', '2026-10-13 19:00'],
            'a weekday and a day of the month' => ['FREQ=MONTHLY;BYDAY=2TU;BYMONTHDAY=13', '2026-10-13 19:00'],
            'a weekday code with more after it' => ['FREQ=MONTHLY;BYDAY=2TUE', '2026-10-13 19:00'],
            'every Tuesday, starting on the first' => ['FREQ=MONTHLY;BYDAY=TU', '2026-10-06 19:00'],
            'an ordinal said twice' => ['FREQ=MONTHLY;BYDAY=2TU;BYSETPOS=2', '2026-10-13 19:00'],
            'two set positions' => ['FREQ=MONTHLY;BYDAY=TU;BYSETPOS=2,3', '2026-10-13 19:00'],
            'another weekday than the start' => ['FREQ=MONTHLY;BYDAY=2WE', '2026-10-13 19:00'],
            'a set position on a day of the month' => ['FREQ=MONTHLY;BYSETPOS=1', '2026-10-15 19:00'],
        ];
    }

    #[DataProvider('refused')]
    public function test_a_monthly_rule_that_says_more_is_refused(string $rule, string $startsAt): void
    {
        $this->assertNull(RecurrenceMapper::fromRule($rule, Carbon::parse($startsAt, 'America/New_York')));
    }

    public function test_an_ordinal_written_with_a_plus_is_read(): void
    {
        $mapped = RecurrenceMapper::fromRule('FREQ=MONTHLY;BYDAY=+2TU', Carbon::parse('2026-10-13 19:00', 'America/New_York'));

        $this->assertSame('monthly_weekday', $mapped['frequency'] ?? null);
        $this->assertSame([], $mapped['days']);
        $this->assertNull($mapped['interval']);
    }
}
