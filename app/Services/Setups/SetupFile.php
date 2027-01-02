<?php

namespace App\Services\Setups;

use App\Utils\MoneyUtils;
use App\Utils\TimezoneUtils;

/**
 * The setup of one schedule, as data: the only thing between what a stranger wrote and what is made.
 * A model fills in the shape and fixed code decides everything here, so a model that was talked into
 * anything still has nowhere to put it. There is no key for an address, a link, a contact, an account,
 * a schedule, a plan, a style sheet, an instruction or a setting that sends anything.
 *
 * Shape first (SetupShape): a key that is not in SHAPE, or a value of another type, refuses the whole
 * file, because an answer that invents keys is not an answer to trust the rest of. Then values: every
 * text is cleaned (SetupCopy), every choice is held to a list, every day is worked out (SetupDays).
 * What is left out or guessed is said in notes().
 *
 * from() on a stored setup gives the same setup, so a stored one is checked again before it is used.
 */
final class SetupFile
{
    public const MAX_EVENTS = 20;

    public const MAX_PARTS = 8;

    public const MAX_PLACES = 12;

    public const TYPES = ['talent', 'venue', 'curator'];

    private const PLACE = ['name' => 'string', 'address' => 'string', 'city' => 'string'];

    private const EVENT = [
        'n' => 'int', 'name' => 'string', 'line' => 'string', 'about' => 'string',
        'date' => 'string', 'time' => 'string', 'minutes' => 'int',
        'repeats' => 'string', 'every' => 'int', 'days' => 'ints', 'week' => 'int', 'until' => 'string',
        'place' => self::PLACE, 'price' => 'number', 'currency' => 'string',
        'signup' => 'bool', 'places' => 'int', 'part' => 'string', 'category' => 'int', 'picture' => 'int',
    ];

    public const SHAPE = [
        'type' => 'string', 'name' => 'string', 'line' => 'string', 'about' => 'string',
        'language' => 'string', 'timezone' => 'string', 'country' => 'string', 'accent' => 'string', 'clock' => 'int',
        'place' => self::PLACE, 'logo' => 'int', 'header' => 'int', 'requests' => 'bool',
        // Ours, and never asked of a model: the photo that is too small for the top (SetupGround::$small).
        'photo' => 'int',
        'parts' => 'strings', 'events' => [self::EVENT],
        'only_you' => 'strings', 'missing' => 'strings',
    ];

    /** @var list<array{key: string, ref: string, value: string|int|null}> */
    private array $notes = [];

    /** @var array<string, mixed> */
    private array $data = [];

    private SetupDays $days;

    /** @param  array<int, array<string, mixed>>  $standing  by number */
    private function __construct(private readonly SetupGround $ground, private readonly array $standing) {}

    /**
     * @param  array<mixed>  $answer  what a model answered, or a stored setup
     * @param  list<array<string, mixed>>  $standing  the events of the setup that was made, when this is a change to
     *                                                it: one that is the same stays as it is, and so does the day of one whose day was not
     *                                                changed, or a season later every series would be moved and every past event taken away
     *
     * @throws SetupFileRefused
     */
    public static function from(array $answer, SetupGround $ground, array $standing = []): self
    {
        SetupShape::hold($answer, self::SHAPE, 'setup');

        $file = new self($ground, array_column($standing, null, 'n'));
        $file->data = $file->schedule($answer);
        $file->data['events'] = $file->eventRows($answer['events'] ?? []);
        $file->data['only_you'] = SetupKeys::only($answer['only_you'] ?? [], SetupKeys::YOU);
        $file->data['missing'] = SetupKeys::only($answer['missing'] ?? [], SetupKeys::TOPICS);

        return $file;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /** @return list<array<string, mixed>> */
    public function events(): array
    {
        return $this->data['events'];
    }

    public function hash(): string
    {
        return hash('sha256', (string) json_encode($this->data, JSON_UNESCAPED_UNICODE));
    }

    /** @return list<array{key: string, ref: string, value: string|int|null}> */
    public function notes(): array
    {
        return $this->notes;
    }

    /** Whether there is anything to make: a schedule with no name, no words and no event is an empty page. */
    public function saysSomething(): bool
    {
        return $this->data['name'] !== null || $this->data['about'] !== null || $this->data['events'] !== [];
    }

    /** Every name on it, for the spam list, which reads names. @return list<string> */
    public function names(): array
    {
        return array_values(array_filter([$this->data['name'], ...$this->data['parts'], ...array_column($this->events(), 'name')]));
    }

    /** Every word somebody will read on it, a line each. */
    public function words(): string
    {
        $words = [];
        array_walk_recursive($this->data, function (mixed $value, string|int $key) use (&$words): void {
            if (is_string($value) && in_array($key, ['name', 'line', 'about', 'address', 'city', 'part'], true)) {
                $words[] = $value;
            }
        });

        return implode("\n", array_unique([...$words, ...$this->data['parts']]));
    }

    /** @return array<string, mixed> */
    private function schedule(array $sent): array
    {
        $language = (string) ($sent['language'] ?? '');
        $timezone = TimezoneUtils::canonicalize($sent['timezone'] ?? null);
        $country = strtolower((string) ($sent['country'] ?? ''));
        $accent = strtoupper((string) ($sent['accent'] ?? ''));
        $name = SetupCopy::name($sent['name'] ?? null, 80);
        if ($name === null) {
            $this->note('no_name', 'name');
        }
        if ($timezone === null) {
            $this->note('timezone', 'times', $this->ground->timezone);
        }
        $this->days = new SetupDays($timezone ?? $this->ground->timezone);
        $header = $this->picture($sent['header'] ?? null);
        $isSmall = in_array($header, $this->ground->small, true);

        return [
            'type' => in_array($sent['type'] ?? null, self::TYPES, true) ? $sent['type'] : 'talent',
            'name' => $name,
            'line' => SetupCopy::name($sent['line'] ?? null, 160),
            'about' => $this->text($sent['about'] ?? null, 2000, 'about'),
            'language' => array_key_exists($language, config('app.supported_languages')) ? $language : $this->ground->language,
            'timezone' => $timezone ?? $this->ground->timezone,
            'country' => preg_match('/^[a-z]{2}$/D', $country) ? $country : null,
            'accent' => preg_match('/^#[0-9A-F]{6}$/D', $accent) ? $accent : null,
            'clock' => $this->ground->clock ?? (in_array($sent['clock'] ?? null, [12, 24], true) ? $sent['clock'] : null),
            'place' => self::place($sent['place'] ?? null),
            'logo' => $this->picture($sent['logo'] ?? null),
            'header' => $isSmall ? null : $header,
            'photo' => $isSmall ? $header : $this->picture($sent['photo'] ?? null),
            'requests' => (bool) ($sent['requests'] ?? false),
            'parts' => $this->parts($sent['parts'] ?? []),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function eventRows(array $sent): array
    {
        $events = [];
        $places = [];
        $past = [];

        foreach (array_slice($sent, 0, self::MAX_EVENTS) as $row) {
            $event = $this->event($row, $this->number($row['n'] ?? null, $events, $sent));
            if (! $event) {
                continue;
            }

            // A venue is made for each place, so there are a few at the most.
            $place = $event['place'] ? json_encode($event['place']) : null;
            if ($place && ! in_array($place, $places, true)) {
                if (count($places) < self::MAX_PLACES) {
                    $places[] = $place;
                } else {
                    $past[] = array_values(array_filter($event['place']))[0];
                    $event['place'] = null;
                }
            }
            $events[] = $event;
        }

        if (count($sent) > self::MAX_EVENTS) {
            $this->note('too_many_events', 'events', count($sent) - self::MAX_EVENTS);
        }
        $this->notePast('too_many_places', 'events', $past);

        return $events;
    }

    /** An event keeps its number for life (its external_id is made of it); a new one takes the next free one. */
    private function number(?int $own, array $events, array $sent): int
    {
        $taken = array_column($events, 'n');
        if ($own >= 1 && $own <= 999 && ! in_array($own, $taken, true)) {
            return $own;
        }

        // Nor the number of one that this change takes away, or the new one would be written over it.
        return max([0, ...$taken, ...array_keys($this->standing), ...array_map(fn ($row) => min(999, (int) ($row['n'] ?? 0)), $sent)]) + 1;
    }

    /** @return array<string, mixed>|null */
    private function event(array $sent, int $n): ?array
    {
        $ref = "event:$n";
        $name = SetupCopy::name($sent['name'] ?? null, 120);
        if ($name === null) {
            $this->note('name_left_out', 'events');

            return null;
        }

        $was = $this->standing[$n] ?? null;
        $when = $was && self::sameDays($was, $sent)
            ? array_intersect_key($was, array_flip(SetupDays::KEYS)) + ['notes' => $was['time'] === null ? ['no_time'] : []]
            : $this->days->of($sent);
        foreach ($when['notes'] as $note) {
            // An event that is left out has no number to point at.
            $this->note($note, $when['date'] === null ? 'events' : $ref, $name);
        }
        unset($when['notes']);
        if ($when['date'] === null) {
            return null;
        }

        $price = $this->price($sent, $ref);
        $signup = (bool) ($sent['signup'] ?? false);
        if ($signup && $price['price'] > 0) {
            $this->note('price_not_taken', $ref, $name);
        }

        return [
            'n' => $n,
            'name' => $name,
            'line' => SetupCopy::name($sent['line'] ?? null, 160),
            'about' => $this->text($sent['about'] ?? null, 1500, $ref),
            ...$when,
            'place' => $this->data['type'] === 'venue' ? null : self::place($sent['place'] ?? null),
            ...$price,
            'signup' => $signup,
            'places' => ($signup || $price['price'] > 0) && ($sent['places'] ?? 0) > 0 ? min(100000, $sent['places']) : null,
            'part' => in_array($sent['part'] ?? null, $this->data['parts'], true) ? $sent['part'] : null,
            'category' => array_key_exists($sent['category'] ?? 0, config('app.event_categories')) ? $sent['category'] : null,
            'picture' => $this->picture($sent['picture'] ?? null),
        ];
    }

    /**
     * The picture an event is given: its own flyer, or the photo that was too small for the top of the page.
     *
     * @param  array<string, mixed>  $setup
     */
    public static function pictureOf(array $event, array $setup): ?int
    {
        return $event['picture'] ?? $setup['photo'] ?? null;
    }

    /**
     * Whether people can sign up for it on the page. The app prints "Free entry" on every event that
     * takes sign-ups, so one with a price of theirs is never one: its price and places are in its text.
     */
    public static function takesSignUps(array $event): bool
    {
        return $event['signup'] && ! ($event['price'] > 0);
    }

    private static function sameDays(array $was, array $sent): bool
    {
        foreach (SetupDays::KEYS as $key) {
            if (($sent[$key] ?? null) != $was[$key]) {
                return false;
            }
        }

        return true;
    }

    /** @return array{price: int|float|null, currency: ?string} */
    private function price(array $sent, string $ref): array
    {
        $price = $sent['price'] ?? null;
        if ($price === null || ! is_finite((float) $price) || $price < 0 || $price > 100000) {
            return ['price' => null, 'currency' => null];
        }

        $price = round((float) $price, 2);
        $price = $price == (int) $price ? (int) $price : $price;
        if ($price == 0) {
            return ['price' => 0, 'currency' => null];
        }

        $currency = strtoupper((string) ($sent['currency'] ?? ''));
        // Ten dinars are not ten dollars: one the app cannot print costs the price and not the truth.
        if (preg_match('/^[A-Z]{3}$/D', $currency) && ! in_array($currency, MoneyUtils::currencyCodes(), true)) {
            $this->note('no_currency', $ref, $currency);

            return ['price' => null, 'currency' => null];
        }
        if (! in_array($currency, MoneyUtils::currencyCodes(), true)) {
            $currency = MoneyUtils::getCurrencyForCountry(strtoupper((string) $this->data['country'])) ?: 'USD';
            $this->note('currency', $ref, $currency);
        }

        return ['price' => $price, 'currency' => $currency];
    }

    /** @return array{name: ?string, address: ?string, city: ?string}|null */
    private static function place(?array $sent): ?array
    {
        $place = [
            'name' => SetupCopy::name($sent['name'] ?? null, 120),
            'address' => SetupCopy::name($sent['address'] ?? null, 160),
            'city' => SetupCopy::name($sent['city'] ?? null, 80),
        ];

        return array_filter($place) ? $place : null;
    }

    /** @return list<string> */
    private function parts(array $sent): array
    {
        $parts = [];
        $past = [];
        foreach ($sent as $part) {
            $part = SetupCopy::name($part, 60);
            if ($part === null) {
                $this->note('name_left_out', 'parts');
            } elseif (! in_array(mb_strtolower($part), array_map(mb_strtolower(...), $parts), true)) {
                count($parts) < self::MAX_PARTS ? $parts[] = $part : $past[] = $part;
            }
        }
        $this->notePast('too_many_parts', 'parts', $past);

        return $parts;
    }

    private function text(?string $sent, int $max, string $ref): ?string
    {
        [$text, $left] = SetupCopy::text($sent, $max);
        if ($left) {
            $this->note('left_out', $ref);
        }

        return $text;
    }

    /** A picture by its place among those that came, counted from 1. */
    private function picture(?int $at): ?int
    {
        return $at !== null && $at >= 1 && $at <= $this->ground->pictures ? $at : null;
    }

    /** @param  list<string>  $names  what there was no room for, each named once */
    private function notePast(string $key, string $ref, array $names): void
    {
        if ($names !== []) {
            $this->note($key, $ref, mb_strimwidth(implode(', ', array_unique($names)), 0, 300, '...'));
        }
    }

    private function note(string $key, string $ref, string|int|null $value = null): void
    {
        $this->notes[] = ['key' => $key, 'ref' => $ref, 'value' => $value];
    }
}
