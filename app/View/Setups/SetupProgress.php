<?php

namespace App\View\Setups;

use App\Actions\Setups\UndoSetupChange;
use App\Models\Event;
use App\Models\SetupRequest;
use App\Services\Setups\SetupKeys;
use App\Services\Setups\SetupTopics;
use App\Utils\UrlUtils;
use Illuminate\Support\HtmlString;

/**
 * What became of a request whose address is confirmed, for its page (setup.progress): their words
 * with each part that is real, the schedule as it stands beside them, and what is left to check or to
 * do. Read from what is stored on every view, so the page never says a thing that is not so.
 */
final class SetupProgress
{
    /** Past this it says so and offers the ordinary ways, whatever has become of the work. */
    public const SLOW_MINUTES = 10;

    private const MOST_CHECKS = 8;

    /** @return array<string, mixed> */
    public static function of(SetupRequest $request): array
    {
        $preview = SetupPreview::of($request);
        $state = self::state($request);
        $facts = $preview?->facts() ?? [];
        $shows = $preview !== null && in_array($state, ['work', 'ready', 'live'], true);

        $rows = $shows ? $preview->data() : null;
        $isEmpty = $rows !== null && $facts['events'] === 0;

        return self::title($request, $state, $isEmpty) + [
            'isEmpty' => $isEmpty,
            'state' => $state,
            'closed' => ! self::takesChanges($request),
            'url' => $preview ? SetupPreview::url($request->role) : '',
            'form' => $preview ? app_url(route('role.edit', ['subdomain' => $request->role->subdomain], false)) : '',
            'role' => $preview ? $request->role : null,
            'line' => self::line($request),
            'next' => $shows && $state === 'live' ? SetupNext::of($request->role) : null,
            'played' => self::played($request),
            'sentence' => SetupSentence::pieces($request, $facts),
            'given' => SetupSentence::pictures($request, $facts),
            'site' => $rows,
            'hint' => self::hint($rows['rows'] ?? []),
            'checks' => $shows ? self::checks($request, $preview) : [],
            'yours' => $yours = $shows ? self::yours($request) : [],
            'plans' => SetupSays::plans(array_column($yours, 'key')),
            'topics' => $shows ? self::topics($request) : [],
            'notDone' => ($request->result['changed'] ?? null) === false,
            'canUndo' => UndoSetupChange::canBeUndone($request),
        ];
    }

    /** @return array{tab: ?string, title: string, lead: string|HtmlString} */
    private static function title(SetupRequest $request, string $state, bool $isEmpty): array
    {
        $changing = $state === 'work' && $request->role_id !== null;
        // Set apart, or a Latin name turns a Hebrew sentence around.
        $name = "\u{2068}{$request->role?->name}\u{2069}";

        return [
            'tab' => $state === 'ready' ? __('messages.describe_ready_tab', ['name' => $name]) : null,
            'title' => $changing ? __('messages.describe_changing_title') : ($state === 'ready' && $isEmpty ? __('messages.describe_ready_title_empty') : __("messages.describe_{$state}_title", ['name' => $name])),
            'lead' => $changing ? __('messages.describe_changing_lead') : self::withAddress(__("messages.describe_{$state}_lead"), $request),
        ];
    }

    /** An address is read from left to right in every language, and breaks only where it must. */
    private static function withAddress(string $sentence, SetupRequest $request): HtmlString
    {
        $address = $request->role ? SetupPreview::shortUrl($request->role) : '';

        return new HtmlString(str_replace(':address', '<bdi class="addr" dir="ltr">'.e($address).'</bdi>', e($sentence)));
    }

    /** An example of a change that is about their own page, or of something to add where there is nothing. */
    private static function hint(array $rows): string
    {
        $first = collect($rows)->first(fn (array $row) => $row['time'] !== null && ! in_array($row['time'], ['10:00 AM', '10:00'], true));

        return $first ? __('messages.describe_change_hint', ['name' => $first['name']]) : __('messages.describe_change_hint_add');
    }

    /** Not while one is being made, and not after several that could not be taken (ChangeSetup). */
    public static function takesChanges(SetupRequest $request): bool
    {
        return in_array(self::state($request), ['ready', 'live'], true) && ($request->result['closed'] ?? null) !== true;
    }

    /** What the page's script asks for every few seconds while the work goes on. */
    public static function now(SetupRequest $request): array
    {
        return ['state' => self::state($request), 'line' => self::line($request)];
    }

    /** What is being done now, by the last step that is over. Until their words are read the page says that by itself. */
    private static function line(SetupRequest $request): ?string
    {
        $steps = $request->result['steps'] ?? [];
        $last = end($steps) ?: [];
        // A change starts with the steps of the first time still on the row.
        if ($request->role_id !== null && ($request->started_at === null || ($last['at'] ?? '') < $request->started_at->toIso8601String())) {
            return null;
        }

        return match ($last['key'] ?? null) {
            null, 'screened' => null,
            'read' => __('messages.describe_wait_dates'),
            default => SetupSays::step($last),
        };
    }

    /** One of: other, work, slow, held, ready, live. */
    public static function state(SetupRequest $request): string
    {
        return match ($request->status) {
            SetupRequest::REFUSED, SetupRequest::FAILED => 'other',
            SetupRequest::HELD => 'held',
            SetupRequest::LIVE => 'live',
            SetupRequest::READY => $request->live_at ? 'live' : 'ready',
            // From its start, or since it was queued: a change begins again with neither.
            default => ($request->started_at ?? $request->updated_at)->lt(now()->subMinutes(self::SLOW_MINUTES)) ? 'slow' : 'work',
        };
    }

    /** The steps in turn, each with the parts that came with it, which is how the script lights them. */
    private static function played(SetupRequest $request): array
    {
        $parts = [
            'schedule' => ['name', 'about', 'place'], 'look' => ['look'], 'parts' => ['parts'], 'events' => ['events', 'times', 'flyer', 'price', 'places'],
            'signup' => ['signup'], 'pictures' => ['logo', 'photo'], 'requests' => ['requests'],
        ];
        $played = [];
        foreach ($request->result['steps'] ?? [] as $step) {
            if (isset($parts[$step['key'] ?? ''])) {
                $played[] = ['line' => SetupSays::step($step), 'refs' => $parts[$step['key']]];
            }
        }

        return $played;
    }

    /** @return list<array<string, string>> our guesses, each with the form that changes it, and first of all what nobody can do yet */
    private static function checks(SetupRequest $request, SetupPreview $preview): array
    {
        $checks = [];
        $unbookable = $preview->unbookable();
        if ($unbookable) {
            $checks[''] = [
                'ref' => 'places', 'title' => __('messages.describe_check_no_booking'), 'text' => __('messages.describe_check_no_booking_line'),
                'does' => __('messages.describe_turn_on_tickets'), 'url' => self::fixes($request, 'no_booking', $unbookable).'#section-tickets',
            ];
        }
        // An address made from a name in other letters is a guess, and it ends up on posters.
        if (self::state($request) === 'ready' && ! preg_match('/\p{Latin}/u', (string) $request->role->name)) {
            $checks['address'] = ['text' => __('messages.describe_check_address', ['value' => "\u{2066}".SetupPreview::shortUrl($request->role)."\u{2069}"]), 'url' => self::fixes($request, 'address', null).'#section-address'];
        }
        foreach ($request->result['check'] ?? [] as $check) {
            if ($unbookable && ($check['key'] ?? null) === 'price_not_taken') {
                continue;
            }
            $event = $preview->event($check['ref'] ?? null);
            $text = SetupSays::check($check['key'] ?? null, $check['value'] ?? $event?->name);
            // One that reads the same for every event is said once.
            if ($text && ! isset($checks[$text]) && count($checks) < self::MOST_CHECKS) {
                $checks[$text] = ['text' => $text, 'url' => self::fixes($request, $check['key'], $event)];
            }
        }

        return array_values($checks);
    }

    private static function fixes(SetupRequest $request, string $key, ?Event $event): string
    {
        $subdomain = $request->role->subdomain;

        return app_url(match (true) {
            $event !== null && $key !== 'price_not_taken' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)], false),
            in_array($key, ['no_date', 'past', 'too_many_events'], true) => route('event.create', ['subdomain' => $subdomain], false),
            $key === 'too_many_places' => route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'], false),
            default => route('role.edit', ['subdomain' => $subdomain], false),
        });
    }

    /** @return list<array<string, string>> what their own words point to, and a password last: nothing they never spoke of */
    private static function yours(SetupRequest $request): array
    {
        $result = (array) $request->result;
        $said = array_column(array_filter($result['phrases'] ?? [], fn (array $phrase) => ($phrase['state'] ?? null) === 'you'), 'ref');
        $keys = array_values(array_intersect(SetupKeys::YOU, $result['you'] ?? [], [...$said, 'password']));

        return array_map(
            fn (string $key) => ['key' => $key, 'url' => SetupSays::youUrl($key, $request->role)] + SetupSays::you($key),
            [...array_diff($keys, ['password']), ...array_intersect($keys, ['password'])],
        );
    }

    /** @return list<array<string, mixed>> */
    private static function topics(SetupRequest $request): array
    {
        $wanted = SetupTopics::wantedBy($request);

        return array_map(
            fn (string $key) => ['key' => $key, 'wanted' => in_array($key, $wanted, true)] + SetupSays::topic($key),
            array_values(array_intersect($request->result['topics'] ?? [], SetupKeys::TOPICS)),
        );
    }
}
