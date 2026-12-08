<?php

namespace Tests\Feature;

use App\Support\LocalDate;
use App\Utils\DateUtils;
use Carbon\Carbon;
use ReflectionProperty;
use Tests\TestCase;

/**
 * A server whose ICU holds English alone (Alpine's, so our Docker image's) answers every language in
 * English: a German event page said "Tue, Dec 8" (issue #145). The words are Carbon's there.
 */
class LocalDateTest extends TestCase
{
    private function icuHolds(?array $languages): void
    {
        (new ReflectionProperty(LocalDate::class, 'icuLocales'))->setValue(null, $languages === null ? null : array_flip($languages));
    }

    protected function tearDown(): void
    {
        $this->icuHolds(null);
        parent::tearDown();
    }

    public function test_a_language_icu_holds_is_in_its_own_order(): void
    {
        if (! class_exists(\IntlDatePatternGenerator::class)) {
            $this->markTestSkipped('No intl.');
        }

        $day = Carbon::parse('2026-12-08 20:00', 'Europe/Berlin');
        $this->icuHolds(['en', 'de', 'pt']);

        $this->assertSame('Di., 8. Dez.', DateUtils::short($day, 'MMMEd', 'D, M j', 'de'));
        $this->assertNotNull(LocalDate::icu($day, 'MMMEd', 'pt-PT'), 'a region is its language\'s');
    }

    public function test_a_language_icu_does_not_hold_is_still_in_that_language(): void
    {
        $day = Carbon::parse('2026-12-08 20:00', 'Europe/Berlin');
        $this->icuHolds(['en', 'en_US']);

        $this->assertNull(LocalDate::icu($day, 'MMMEd', 'de'));

        foreach ([DateUtils::short($day, 'MMMEd', 'D, M j', 'de'), DateUtils::dayLabel($day, 'de'), LocalDate::format($day, locale: 'de')] as $text) {
            $this->assertStringStartsWith('Di', $text);
            $this->assertStringContainsString('Dez', $text);
        }

        $this->assertSame('en', $day->locale, 'the caller\'s date keeps its own language');

        app()->setLocale('he');
        $this->assertStringContainsString('דצמ', DateUtils::short($day, 'MMMd', 'M j'));
    }
}
