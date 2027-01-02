<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;
use App\Models\User;

/**
 * What the progress page prints of a request (setup_requests.result), all of it ours but the quotes,
 * which are the person's own words looked up in what they sent. A phrase is lit because the thing is in
 * the setup, never because a model says it is done.
 */
final class SetupResult
{
    /** Why a request ended with nothing made (result.why). */
    public const WHY = ['no_answer', 'nothing_read', 'schedule_limit', 'no_account', 'schedule_gone', 'error'];

    /** Notes that are true again or not each time a setup is checked; the others were about the first reading. */
    private const CHECKED_EACH_TIME = ['no_name', 'no_time', 'price_not_taken'];

    /** Adds what has just happened, with the time. Each is there once: a change does some of them again. */
    public static function step(SetupRequest $request, string $key, ?int $n = null): void
    {
        self::add($request, $key, $n);
        $request->save();
    }

    private static function add(SetupRequest $request, string $key, ?int $n = null): void
    {
        $result = (array) $request->result;
        $result['steps'] = [...self::steps($result, except: [$key]), ['key' => $key, 'at' => now()->toIso8601String()] + ($n === null ? [] : ['n' => $n])];
        $request->result = $result;
    }

    /**
     * @param  list<string>  $except
     * @return list<array<string, mixed>>
     */
    private static function steps(array $result, array $except): array
    {
        return array_values(array_filter($result['steps'] ?? [], fn (array $step) => ! in_array($step['key'], $except, true)));
    }

    /**
     * What the finished schedule has, a step for each, and what the page says about it. Left on the row
     * unsaved, for the one save that says it is ready. `changed` is true when it was a change.
     */
    public static function made(SetupRequest $request, User $owner, SetupReading $reading): void
    {
        $setup = $reading->file->toArray();
        $signUps = count(array_filter($setup['events'], SetupFile::takesSignUps(...)));
        $pictures = count(array_unique(array_filter([$setup['logo'], $setup['header'], $setup['photo'], ...array_column($setup['events'], 'picture')])));

        $made = array_slice(SetupKeys::STEPS, (int) array_search('schedule', SetupKeys::STEPS, true));
        $request->result = ['steps' => self::steps((array) $request->result, except: $made)] + (array) $request->result;
        self::add($request, 'schedule');
        foreach ([
            'look' => $setup['accent'] !== null || $setup['logo'] !== null || $setup['header'] !== null,
            'parts' => count($setup['parts']),
            'events' => count($setup['events']),
            'signup' => $signUps,
            'pictures' => $pictures,
            'requests' => $setup['requests'],
        ] as $key => $there) {
            if ($there) {
                self::add($request, $key, is_int($there) ? $there : null);
            }
        }

        $result = (array) $request->result;
        $now = self::of((string) $request->words, $reading->phrases, $reading->file, $owner->isStub() ? ['password'] : []);
        if (array_key_exists('changed', $result)) {
            $now['check'] = self::stillTrue($result['check'] ?? [], $now['check'], $setup);
            $now['you'] = SetupKeys::only([...$now['you'], ...($result['you'] ?? [])], SetupKeys::YOU);
            $now['changed'] = true;
            // What UndoSetupChange goes back to: the last change only.
            $now['undo'] = $result['before'] ?? null;
            $now += $request->isClosedToChanges() ? ['closed' => true] : [];
        }
        $request->result = array_diff_key($now + $result, ['waiting' => 1, 'why' => 1, 'change_from' => 1, 'before' => 1]);
    }

    /** @return list<array{key: string, ref: string, value: string|int|null}> */
    private static function stillTrue(array $before, array $now, array $setup): array
    {
        $events = array_column($setup['events'], null, 'n');
        $kept = array_filter($before, function (array $note) use ($events, $setup): bool {
            $event = str_starts_with($note['ref'], 'event:') ? ($events[(int) substr($note['ref'], 6)] ?? false) : null;

            return match (true) {
                in_array($note['key'], self::CHECKED_EACH_TIME, true), $event === false => false,
                $note['key'] === 'timezone' => $note['value'] === $setup['timezone'],
                $note['key'] === 'currency' => $note['value'] === ($event['currency'] ?? null),
                $note['key'] === 'no_currency' => ($event['price'] ?? null) === null,
                default => true,
            };
        });

        return array_values(array_unique([...$kept, ...$now], SORT_REGULAR));
    }

    /**
     * @param  list<array{quote: string, ref: string}>  $phrases
     * @param  list<string>  $you  what only they can do, beside what the setup says
     * @return array{phrases: list<array{quote: string, state: string, ref: string}>, check: list<array{key: string, ref: string, value: string|int|null}>, you: list<string>, topics: list<string>}
     */
    public static function of(string $words, array $phrases, SetupFile $file, array $you = []): array
    {
        $setup = $file->toArray();
        $has = self::has($setup);
        $priced = array_filter(array_column($setup['events'], 'price')) !== [];
        if ($priced && ! $has['signup']) {
            // Places that cost something are tickets, which are theirs to sell.
            $phrases = array_map(fn (array $piece) => $piece['ref'] === 'signup' ? ['ref' => 'payments'] + $piece : $piece, $phrases);
        }
        $lit = [];
        foreach (SetupPhrases::inOrder($words, array_values(array_filter($phrases, fn (array $piece) => self::stateOf($piece['ref'], $has) !== null))) as $piece) {
            $lit[] = ['quote' => $piece['quote'], 'state' => (string) self::stateOf($piece['ref'], $has), 'ref' => $piece['ref']];
        }

        $refs = array_column($phrases, 'ref');
        if ($priced) {
            $you[] = 'payments';
        }

        return [
            'phrases' => $lit,
            'check' => $file->notes(),
            'you' => SetupKeys::only([...$you, ...$setup['only_you'], ...$refs], SetupKeys::YOU),
            'topics' => SetupKeys::only([...$setup['missing'], ...$refs], SetupKeys::TOPICS),
        ];
    }

    /** @param  array<string, bool>  $has */
    private static function stateOf(string $ref, array $has): ?string
    {
        return match (true) {
            $has[$ref] ?? false => SetupKeys::PHRASE_DONE,
            in_array($ref, SetupKeys::YOU, true) => SetupKeys::PHRASE_YOU,
            in_array($ref, SetupKeys::TOPICS, true) => SetupKeys::PHRASE_NOT_YET,
            default => null,
        };
    }

    /** @return array<string, bool> by SetupKeys::DONE: what there is, in the setup that is made */
    private static function has(array $setup): array
    {
        $events = collect($setup['events']);
        $any = fn (string $key) => $events->contains(fn (array $event) => $event[$key] !== null && $event[$key] !== false);

        return [
            'name' => $setup['name'] !== null,
            'about' => $setup['about'] !== null || $setup['line'] !== null,
            'place' => $setup['place'] !== null || $any('place'),
            'look' => $setup['accent'] !== null,
            'events' => $events->isNotEmpty(),
            'times' => $any('time') || $any('repeats'),
            'signup' => $events->contains(SetupFile::takesSignUps(...)),
            'places' => $any('places'),
            'price' => $any('price'),
            'parts' => $setup['parts'] !== [],
            'requests' => $setup['requests'],
            'logo' => $setup['logo'] !== null,
            'photo' => ($setup['header'] ?? $setup['photo']) !== null,
            'flyer' => $any('picture'),
        ];
    }
}
