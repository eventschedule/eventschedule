<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Publish as a live event" on the free agenda maker (/event-agenda-maker): the agenda a visitor
 * made in their browser, carried to the event form of the app.
 *
 * The marketing site and the app are two origins, so the browser's own storage cannot carry it.
 * The tool posts the agenda (AgendaMakerController::publish()), it is kept here in the cache for
 * TTL_MINUTES under a random token, and only the token travels: in the address of the app's
 * start page, through sign-up and the first schedule in the session (`pending_agenda`), and to the
 * event form as `?agenda=`. The form reads it and fills a NEW event's fields (fillNewEvent());
 * nothing is saved until the person presses Save, so a stale, foreign or made-up token is a form
 * that opens blank, never a write.
 *
 * The rows are stored as the tool keeps them (a start time or a length that follows on from the
 * row above, on day 1 to MAX_DAYS) and their times are worked out here, as
 * resources/js/agenda-maker/agenda.js resolve() works them out in the browser.
 */
final class AgendaHandoff
{
    public const TTL_MINUTES = 120;

    /** The whole request, before it is read: an honest agenda of 150 full rows is well under it. */
    public const MAX_BYTES = 200_000;

    public const MAX_ITEMS = 150;

    public const MAX_DAYS = 14;

    /** Publishes a visitor may make in an hour, per address (PageView::clientIp()). */
    public const PER_HOUR = 20;

    public const SESSION_KEY = 'pending_agenda';

    private const CACHE_PREFIX = 'agenda_handoff:';

    public static function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:200'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            'layout' => ['nullable', 'string', 'in:agenda,itinerary,runofshow'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.day' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            'items.*.start' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'items.*.duration' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'items.*.title' => ['nullable', 'string', 'max:200'],
            'items.*.who' => ['nullable', 'string', 'max:200'],
            'items.*.where' => ['nullable', 'string', 'max:200'],
            'items.*.note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function isToken(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1;
    }

    /**
     * Keeps a validated agenda and hands back its token. Only the fields named in rules() are
     * kept, trimmed.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function store(array $validated): string
    {
        $days = (int) $validated['days'];
        $items = [];
        foreach ($validated['items'] as $item) {
            $row = [
                'day' => min($days, max(1, (int) ($item['day'] ?? 1))),
                'start' => (string) ($item['start'] ?? ''),
                'duration' => (int) ($item['duration'] ?? 0),
                'title' => trim((string) ($item['title'] ?? '')),
                'who' => trim((string) ($item['who'] ?? '')),
                'where' => trim((string) ($item['where'] ?? '')),
                'note' => trim((string) ($item['note'] ?? '')),
            ];
            // Every row, an empty one too: in the tool an empty row ends the run of times above
            // it, so dropping it here would move the rows under it. resolve() leaves it out.
            $items[] = $row;
        }

        $token = Str::random(40);
        Cache::put(self::CACHE_PREFIX.$token, [
            'name' => trim((string) ($validated['name'] ?? '')),
            'date' => (string) ($validated['date'] ?? ''),
            'days' => $days,
            'items' => $items,
        ], now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /** Whether the validated agenda has an item worth an agenda part (one with a name). */
    public static function hasNamedItem(array $validated): bool
    {
        foreach ($validated['items'] ?? [] as $item) {
            if (trim((string) ($item['title'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /** The agenda a token stands for, or null for anything else (expired, made up, not a token). */
    public static function find(mixed $token): ?array
    {
        if (! self::isToken($token)) {
            return null;
        }

        $agenda = Cache::get(self::CACHE_PREFIX.$token);

        return is_array($agenda) && isset($agenda['items']) && is_array($agenda['items']) ? $agenda : null;
    }

    /**
     * Which of a signed-in person's schedules the event is made on: their default schedule, or the
     * only one they run, or the newest they own, or else the first they edit. Null when they run
     * none, and they make one first.
     */
    public static function scheduleFor(User $user): ?Role
    {
        $editable = $user->editor()->get()
            ->filter(fn (Role $role) => $role->isClaimed() && $user->planAllowsTeamAccess($role))
            ->values();

        if ($editable->isEmpty()) {
            return null;
        }

        return $editable->firstWhere('id', $user->default_role_id)
            ?? ($editable->count() === 1 ? $editable->first() : null)
            ?? $editable->where('pivot.level', 'owner')->sortByDesc('id')->first()
            ?? $editable->first();
    }

    /**
     * Fills a new event's name, start and length from the agenda, in the schedule's time zone (the
     * times were typed as the event's own clock), and hands back the agenda's parts for the form
     * and the words the form's short guide says about them.
     *
     * One event for the whole agenda. Agenda parts have a time and no date, so on an agenda of
     * several days the event runs from the first item to the last, and each part's name starts with
     * its day ("Day 2: ...") in the order of the days: said in the guide, so nobody is surprised.
     *
     * @return array{parts: array<int, array<string, string>>, guide: array<string, mixed>}
     */
    public static function fillNewEvent(Event $event, array $agenda, Role $role): array
    {
        $rows = self::resolve($agenda);
        $days = array_values(array_unique(array_column($rows, 'day')));
        $severalDays = count($days) > 1;

        $parts = [];
        foreach ($rows as $row) {
            // A part needs a name: the item's own, or else who leads it or where it is. What is
            // not the name is the line under it, with the note after.
            $named = array_values(array_filter([$row['title'], $row['who'], $row['where']], fn ($text) => $text !== ''));
            if (! $named) {
                continue;
            }
            $name = array_shift($named);
            if ($severalDays) {
                $name = __('messages.agenda_handoff_day_item', ['day' => $row['day'], 'name' => $name]);
            }
            $detail = implode(', ', $named);
            $parts[] = [
                'id' => '',
                'name' => mb_substr($name, 0, 255),
                'description' => trim($detail."\n\n".$row['note']),
                'start_time' => self::clock($row['startMin']),
                'end_time' => self::clock($row['endMin']),
            ];
        }

        $name = $agenda['name'] ?? '';
        if (is_string($name) && $name !== '') {
            $event->name = mb_substr($name, 0, 255);
        }

        [$startsAt, $endsAt, $spansDays] = self::span($rows, (string) ($agenda['date'] ?? ''), $role->captureTimezone());
        if ($startsAt) {
            $event->starts_at = $startsAt->copy()->utc()->format('Y-m-d H:i:s');
            $minutes = $endsAt ? $startsAt->diffInMinutes($endsAt, false) : 0;
            if ($minutes > 0) {
                $event->duration = round($minutes / 60, 2);
            }
        }

        $firstDay = $days ? min($days) : 1;
        $lastDay = $days ? max($days) : 1;
        $date = self::dayOne((string) ($agenda['date'] ?? ''), $role->captureTimezone());

        return [
            'parts' => $parts,
            'guide' => [
                'items' => count($parts),
                'days' => count($days),
                'has_date' => $date !== null,
                'from' => $date ? $date->copy()->addDays($firstDay - 1)->translatedFormat('l, F j') : '',
                'to' => $date ? $date->copy()->addDays($lastDay - 1)->translatedFormat('l, F j') : '',
                // The form's Multi-day switch: on when the first and the last times are on two of
                // the agenda's days, which a night that runs past midnight on one day is not.
                'multi_day' => $spansDays && $event->duration !== null,
            ],
        ];
    }

    /**
     * Every row with its times in minutes after midnight of its own day, grouped by day in day
     * order and in the order they were typed within a day. A row with no start time begins when
     * the row above it on the same day ends.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function resolve(array $agenda): array
    {
        $byDay = [];
        $cursor = [];
        foreach ($agenda['items'] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $day = max(1, min(self::MAX_DAYS, (int) ($item['day'] ?? 1)));
            $typed = self::minutes((string) ($item['start'] ?? ''));
            $start = $typed ?? ($cursor[$day] ?? null);
            $length = max(0, (int) ($item['duration'] ?? 0));
            $end = $start !== null && $length > 0 ? $start + $length : null;
            $cursor[$day] = $end;

            $byDay[$day][] = [
                'day' => $day,
                'startMin' => $start,
                'endMin' => $end,
                'title' => trim((string) ($item['title'] ?? '')),
                'who' => trim((string) ($item['who'] ?? '')),
                'where' => trim((string) ($item['where'] ?? '')),
                'note' => trim((string) ($item['note'] ?? '')),
            ];
        }
        ksort($byDay);

        $rows = [];
        foreach ($byDay as $dayRows) {
            foreach ($dayRows as $row) {
                if ($row['title'] !== '' || $row['who'] !== '' || $row['where'] !== '' || $row['note'] !== '') {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * When the event starts (the earliest start on the first day that has one) and ends (the
     * latest end on the last day that has one, or else its latest start), as local times on the
     * agenda's dates, and whether those are two of its days. Nulls without a date or without a
     * single time.
     *
     * @return array{0: ?Carbon, 1: ?Carbon, 2: bool}
     */
    private static function span(array $rows, string $date, string $timezone): array
    {
        $dayOne = self::dayOne($date, $timezone);
        $timed = array_values(array_filter($rows, fn ($row) => $row['startMin'] !== null));
        if (! $dayOne || ! $timed) {
            return [null, null, false];
        }

        $firstDay = min(array_column($timed, 'day'));
        $startMin = min(array_column(array_filter($timed, fn ($row) => $row['day'] === $firstDay), 'startMin'));
        $startsAt = $dayOne->copy()->addDays($firstDay - 1)->addMinutes($startMin);

        $lastDay = max(array_column($timed, 'day'));
        $lastRows = array_filter($timed, fn ($row) => $row['day'] === $lastDay);
        $ends = array_filter(array_column($lastRows, 'endMin'), fn ($end) => $end !== null);
        $endMin = $ends ? max($ends) : max(array_column($lastRows, 'startMin'));
        $endsAt = $dayOne->copy()->addDays($lastDay - 1)->addMinutes($endMin);

        return [$startsAt, $endsAt, $lastDay > $firstDay];
    }

    private static function dayOne(string $date, string $timezone): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $date.' 00:00:00', $timezone);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function minutes(string $time): ?int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** A part's time as the form keeps it ("19:45"); a run of show past midnight wraps round. */
    private static function clock(?int $minutes): string
    {
        if ($minutes === null) {
            return '';
        }
        $inDay = (($minutes % 1440) + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($inDay, 60), $inDay % 60);
    }
}
