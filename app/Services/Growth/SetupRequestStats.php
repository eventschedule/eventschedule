<?php

namespace App\Services\Growth;

use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Services\Setups\SetupKeys;
use Illuminate\Support\Facades\DB;

/**
 * "Describe it" in numbers for the growth payload: how far the requests of each door and month came,
 * and what people ask for that the app does not do. Counts and our own keys only, never a word, an
 * address or an account (docs/GROWTH_DATA.md, `setup_requests`).
 */
final class SetupRequestStats
{
    private const MONTHS = 12;

    /** @return array{by_month: list<array<string, int|string>>, topics: list<array<string, int|string>>} */
    public static function all(): array
    {
        return ['by_month' => self::byMonth(), 'topics' => self::topics()];
    }

    private static function byMonth(): array
    {
        $month = "DATE_FORMAT(created_at, '%Y-%m')";

        return SetupRequest::query()->toBase()
            ->where('created_at', '>=', now()->startOfMonth()->subMonths(self::MONTHS - 1))
            ->groupBy(DB::raw($month), 'door')->orderByRaw($month)->orderBy('door')
            ->selectRaw("{$month} AS month, door, COUNT(*) AS sent, COUNT(confirmed_at) AS confirmed, SUM(status IN (?, ?)) AS ready, COUNT(live_at) AS live, SUM(status = ?) AS held, SUM(status = ?) AS refused, SUM(status = ?) AS failed",
                [SetupRequest::READY, SetupRequest::LIVE, SetupRequest::HELD, SetupRequest::REFUSED, SetupRequest::FAILED])
            ->get()->map(fn (object $row) => array_map(fn ($value) => is_numeric($value) ? (int) $value : $value, (array) $row))->all();
    }

    private static function topics(): array
    {
        return SetupTopic::query()->toBase()->whereIn('topic', SetupKeys::TOPICS)->groupBy('topic')
            ->selectRaw('topic, COUNT(*) AS requests, SUM(created_at >= ?) AS requests_30d, SUM(wants_mail) AS want_mail', [now()->subDays(30)])
            ->orderByDesc('requests')->orderBy('topic')->get()
            ->map(fn (object $row) => ['topic' => $row->topic, 'requests' => (int) $row->requests, 'requests_30d' => (int) $row->requests_30d, 'want_mail' => (int) $row->want_mail])->all();
    }
}
