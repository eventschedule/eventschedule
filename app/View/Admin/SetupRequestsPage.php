<?php

namespace App\View\Admin;

use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Services\Setups\SetupKeys;
use App\Services\Setups\SetupTopics;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * What /admin/setups shows: how the last seven days went, the requests that wait for the operator,
 * what people ask for that the app does not do, and the requests themselves, of one topic when one is
 * open. The counts by topic come from setup_topics and stay when the words are gone.
 */
final class SetupRequestsPage
{
    private const PER_PAGE = 25;

    /** @return array<string, mixed> */
    public static function data(?string $topic): array
    {
        $topic = in_array($topic, SetupKeys::TOPICS, true) ? $topic : null;

        return [
            'week' => self::week(),
            'held' => self::held(),
            'topics' => self::topics(),
            'topic' => $topic,
            'decided' => $topic ? SetupTopics::decided($topic) : null,
            'waiting' => $topic ? SetupTopics::waitingFor($topic)->distinct()->count('user_id') : 0,
            'requests' => self::requests($topic),
        ];
    }

    /** @return array<string, int> */
    private static function week(): array
    {
        $row = SetupRequest::where('created_at', '>=', now()->subDays(7))->toBase()
            ->selectRaw("COUNT(*) AS sent, COUNT(confirmed_at) AS confirmed, SUM(status IN ('ready', 'live')) AS made, COUNT(live_at) AS live, SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(model_use, '$.calls')) AS UNSIGNED)) AS calls")
            ->first();

        return array_map(intval(...), (array) $row);
    }

    /** The oldest first: it is the next to end by itself (EndSetup::HELD_DAYS). */
    private static function held(): Collection
    {
        return SetupRequest::where('status', SetupRequest::HELD)->oldest('updated_at')->limit(50)->get();
    }

    /** @return list<array{topic: string, week: int, month: int, all: int, mail: int, state: string}> */
    private static function topics(): array
    {
        $rows = SetupTopic::query()->toBase()->groupBy('topic')
            ->selectRaw('topic, COUNT(*) AS all_time, SUM(created_at >= ?) AS month, SUM(created_at >= ?) AS week, SUM(wants_mail) AS mail', [now()->subDays(30), now()->subDays(7)])
            ->orderByDesc('all_time')->orderBy('topic')->get();

        return $rows->whereIn('topic', SetupKeys::TOPICS)->map(fn (object $row) => [
            'topic' => $row->topic, 'week' => (int) $row->week, 'month' => (int) $row->month, 'all' => (int) $row->all_time,
            'mail' => (int) $row->mail, 'state' => SetupTopics::decided($row->topic)['state'],
        ])->values()->all();
    }

    private static function requests(?string $topic): LengthAwarePaginator
    {
        return SetupRequest::query()
            ->when($topic, fn ($query) => $query->whereIn('id', SetupTopic::where('topic', $topic)->select('setup_request_id')))
            ->with('role:id,name,subdomain,is_deleted')->latest('id')->paginate(self::PER_PAGE)->withQueryString();
    }
}
