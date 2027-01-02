<?php

namespace App\View\Setups;

use App\Models\SetupRequest;

/**
 * Their own words, cut at the parts that became something (result.phrases), for the page that lights
 * them. The cutting is done here, in code, on the words as they were typed: a part that does not stand
 * in them, in its turn, is left as plain text and never guessed. Every piece is printed escaped.
 */
final class SetupSentence
{
    /** From here on it is drawn smaller and scrolls in itself. */
    public const LONG = 400;

    /**
     * @param  array{address?: string, events?: int}  $facts
     * @return list<array<string, string>> {text} for plain words, or {start, end, state, ref, title, line}
     */
    public static function pieces(SetupRequest $request, array $facts): array
    {
        $words = (string) $request->words;
        $pieces = [];
        $at = 0;

        foreach ($request->result['phrases'] ?? [] as $phrase) {
            $quote = (string) ($phrase['quote'] ?? '');
            // How many can come is on the page, and is no limit on anything until they sell tickets.
            if (($phrase['ref'] ?? '') === 'places' && ! empty($facts['unbookable'])) {
                $phrase['state'] = 'you';
            }
            $says = SetupSays::phrase((string) ($phrase['state'] ?? ''), (string) ($phrase['ref'] ?? ''), $facts);
            $found = $says && trim($quote) !== '' ? mb_strpos($words, $quote, $at) : false;
            if ($found === false) {
                continue;
            }

            $pieces[] = ['text' => mb_substr($words, $at, $found - $at)];
            $pieces[] = self::cut($quote) + ['state' => $phrase['state'], 'ref' => $phrase['ref']] + $says;
            $at = $found + mb_strlen($quote);
        }
        $pieces[] = ['text' => mb_substr($words, $at)];

        return array_values(array_filter($pieces, fn (array $piece) => ($piece['text'] ?? 'x') !== ''));
    }

    /** The last word apart, because the mark hangs on it and may not stand alone on a line. */
    private static function cut(string $quote): array
    {
        preg_match('/^(.*\s)?(\S+\s*)$/us', $quote, $parts);

        return ['start' => $parts[1] ?? '', 'end' => $parts[2] ?? $quote];
    }

    /**
     * The pictures that came with it and what each was used for.
     *
     * @param  array{address?: string, events?: int}  $facts
     * @return list<array<string, string>>
     */
    public static function pictures(SetupRequest $request, array $facts): array
    {
        $ready = $request->result !== null;
        $refs = ['logo' => 'logo', 'photo' => 'photo', 'timetable' => 'events', 'flyer' => 'flyer', 'prices' => 'price'];

        return array_map(function (array $picture) use ($ready, $refs, $facts): array {
            $use = $picture['used_as'] ?? null;
            // A picture that did not get onto the schedule, or that they took off it since, is only what they sent.
            $ref = in_array($use, ['logo', 'photo'], true) && empty($facts[$use]) ? '' : ($refs[$use] ?? '');

            return ['id' => (string) $picture['id'], 'ref' => $ref, 'state' => 'done', 'label' => match (true) {
                $ref !== '' => __("messages.describe_pic_{$use}"),
                $ready => __('messages.describe_pic_none'),
                default => '',
            }] + ($ref !== '' ? SetupSays::phrase('done', $ref, $facts) : []);
        }, array_values(array_filter($request->pictures ?? [], fn (array $picture) => filled($picture['path'] ?? null))));
    }
}
