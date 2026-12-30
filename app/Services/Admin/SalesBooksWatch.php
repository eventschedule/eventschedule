<?php

namespace App\Services\Admin;

use App\Models\Setting;
use App\Queries\Ticketing\SalesBooks;
use App\Queries\Ticketing\SalesBooksDifference;

/**
 * The nightly look at the counts an event keeps beside its sales, kept for the platform's admin: a row
 * on the dashboard (AdminAlertService) and a card on /admin/queue that lists them.
 *
 * It asks for less than app:check-data does by hand, because a row nobody can act on is a row nobody
 * reads: tickets and registrations for a date that has passed are left out, and revenue is compared
 * from the day the first look was taken. Until 2026-12-30 a refund could be taken off the wrong day
 * (BookedRevenue), so every install that ever refunded one would have woken up to a difference that
 * says nothing about today.
 */
final class SalesBooksWatch
{
    /** What the last look found, as JSON. */
    public const FOUND = 'sales_books_found';

    /** The day of the first look. */
    public const SINCE = 'sales_books_since';

    private const SHOWN = 20;

    public function __construct(private readonly SalesBooks $books) {}

    /**
     * Compare, and keep what was found.
     *
     * @param  list<string>  $checks  of SalesBooks::CHECKS
     * @return list<SalesBooksDifference>
     */
    public function look(array $checks): array
    {
        Setting::setOnce(self::SINCE, now()->toDateString());
        $since = (string) Setting::get(self::SINCE, now()->toDateString());
        // A day's grace: the date is the event's own, wherever in the world that is.
        $passed = now()->subDays(2)->toDateString();
        $found = [];

        foreach ($checks as $check) {
            $differences = $this->books->differences($check, $check === SalesBooks::REVENUE ? $since : $passed);
            self::keep($check, $differences);
            array_push($found, ...$differences);
        }

        return $found;
    }

    /** @param  list<SalesBooksDifference>  $differences */
    private static function keep(string $check, array $differences): void
    {
        $kept = self::found();
        unset($kept[$check]);

        if ($differences) {
            $kept[$check] = [
                'count' => count($differences),
                'lines' => array_map(fn (SalesBooksDifference $difference) => $difference->message, array_slice($differences, 0, self::SHOWN)),
            ];
        }

        Setting::set(self::FOUND, $kept ? json_encode($kept) : null);
    }

    /** Corrected, so it is not shown until the next look finds it again. */
    public static function forget(string $check): void
    {
        if (isset(self::found()[$check])) {
            self::keep($check, []);
        }
    }

    /** @return array<string, array{count: int, lines: list<string>}> by check, the ones with a difference */
    public static function found(): array
    {
        $found = json_decode((string) Setting::get(self::FOUND), true);

        return is_array($found) ? $found : [];
    }
}
