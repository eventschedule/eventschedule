<?php

namespace App\Actions\Events\Save;

/**
 * The recurrence part of a SaveEventInput: schedule_type, the frequency and its interval, the
 * weekday boxes (days_of_week_0 to days_of_week_6), the end, and the dates added and skipped. Read
 * by ApplyRecurrence.
 *
 * It answers what the handed request answered for these keys: the magic read, input() with its
 * default, and has(). fromFields() takes each answer from the fields it was handed (Save\EventFields).
 */
final readonly class RecurrenceChoice
{
    public const KEYS = [
        'schedule_type', 'recurring_frequency', 'recurring_interval', 'recurring_end_type', 'recurring_end_value',
        'recurring_include_dates', 'recurring_exclude_dates',
        'days_of_week_0', 'days_of_week_1', 'days_of_week_2', 'days_of_week_3', 'days_of_week_4', 'days_of_week_5', 'days_of_week_6',
    ];

    /**
     * @param  array<string, mixed>  $reads  key => the request's magic read
     * @param  array<string, mixed>  $sent  key => input(), for the keys input() found
     * @param  array<string, bool>  $present  key => has()
     */
    public function __construct(
        private array $reads,
        private array $sent,
        private array $present,
    ) {}

    public static function fromFields(EventFields $fields): self
    {
        $absent = new \stdClass;
        $reads = $sent = $present = [];
        foreach (self::KEYS as $key) {
            $reads[$key] = $fields->{$key};
            $value = $fields->input($key, $absent);
            if ($value !== $absent) {
                $sent[$key] = $value;
            }
            $present[$key] = $fields->has($key);
        }

        return new self($reads, $sent, $present);
    }

    public function __get(string $key): mixed
    {
        return $this->reads[$key] ?? null;
    }

    public function __isset(string $key): bool
    {
        return isset($this->reads[$key]);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->sent) ? $this->sent[$key] : $default;
    }

    public function has(string $key): bool
    {
        return $this->present[$key] ?? false;
    }
}
