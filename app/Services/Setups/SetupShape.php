<?php

namespace App\Services\Setups;

/**
 * Whether data has exactly a shape: no key beyond it, and each value of its type or null. Written out
 * as nested arrays of key to type: string, bool, int, number, strings, ints, an array for an object, an
 * array of one array for a list of objects. gemini() says the same shape in the model's own terms, so
 * what is asked for and what is accepted cannot drift.
 */
final class SetupShape
{
    /** More rows than any list here could use: a longer one is not an honest answer. */
    private const MAX_ROWS = 200;

    /**
     * @param  array<string, mixed>  $shape
     *
     * @throws SetupFileRefused
     */
    public static function hold(mixed $data, array $shape, string $where): void
    {
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new SetupFileRefused($where, 'not an object');
        }
        if (array_diff(array_map(strval(...), array_keys($data)), array_keys($shape))) {
            throw new SetupFileRefused($where, 'unknown key');
        }

        foreach ($data as $key => $value) {
            if ($value !== null) {
                self::holdValue($value, $shape[$key], "$where.$key");
            }
        }
    }

    private static function holdValue(mixed $value, string|array $type, string $where): void
    {
        if (is_array($type)) {
            if (! array_is_list($type)) {
                self::hold($value, $type, $where);

                return;
            }
            foreach (self::rows($value, $where) as $at => $row) {
                self::hold($row, $type[0], "$where.$at");
            }

            return;
        }

        $fits = match ($type) {
            'string' => is_string($value),
            'bool' => is_bool($value),
            'int' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'strings' => array_filter(self::rows($value, $where), is_string(...)) === $value,
            'ints' => array_filter(self::rows($value, $where), is_int(...)) === $value,
            default => false,
        };
        if (! $fits) {
            throw new SetupFileRefused($where, 'not '.$type);
        }
    }

    /** @return list<mixed> */
    private static function rows(mixed $value, string $where): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX_ROWS) {
            throw new SetupFileRefused($where, 'not a list');
        }

        return $value;
    }

    /**
     * Every key has to be answered, null where there is nothing to say, and in the order of the shape: a
     * model that may leave keys out was seen to leave out all of them (2027-01-01, 7 of 13 requests).
     *
     * @param  array<string, mixed>  $shape
     * @param  array<string, list<string>>  $choices  a key's fixed answers
     * @param  list<string>  $without  keys a model is not asked for
     * @return array<string, mixed>
     */
    public static function gemini(array $shape, array $choices = [], array $without = []): array
    {
        $properties = [];
        foreach ($shape as $key => $type) {
            if (in_array($key, $without, true)) {
                continue;
            }
            $one = fn (string $name) => ['type' => $name] + ($name === 'STRING' && isset($choices[$key]) ? ['enum' => $choices[$key]] : []);
            $properties[$key] = match (true) {
                is_array($type) && array_is_list($type) => ['type' => 'ARRAY', 'items' => self::gemini($type[0], $choices, $without)],
                is_array($type) => self::gemini($type, $choices, $without) + ['nullable' => true],
                $type === 'strings' => ['type' => 'ARRAY', 'items' => $one('STRING')],
                $type === 'ints' => ['type' => 'ARRAY', 'items' => $one('INTEGER')],
                default => $one(['string' => 'STRING', 'bool' => 'BOOLEAN', 'int' => 'INTEGER', 'number' => 'NUMBER'][$type]) + ['nullable' => true],
            };
        }

        return ['type' => 'OBJECT', 'properties' => $properties, 'required' => array_keys($properties), 'propertyOrdering' => array_keys($properties)];
    }
}
