<?php

namespace App\Services\Imports;

use Illuminate\Support\Str;

/**
 * One sitting on a schedule's import page, so the events it adds can be counted and undone
 * together (events.import_batch): how long it goes on, and how long it can be taken back.
 *
 * Where it is kept between requests is App\Http\Sessions\ImportRunSession.
 */
final readonly class ImportRun
{
    /** A run left open this long is over: the next visit to the page starts a new one. */
    public const OPEN_MINUTES = 60;

    /** How long a finished run can still be undone. */
    public const UNDO_HOURS = 24;

    private function __construct(
        public ?string $batch,
        private int $startedAt = 0,
        private int $finishedAt = 0,
    ) {}

    public static function start(): self
    {
        return new self(strtolower(Str::random(12)), startedAt: now()->getTimestamp());
    }

    /** What was stored (toArray()), or null for anything else. */
    public static function fromStored(mixed $run): ?self
    {
        return is_array($run)
            ? new self($run['batch'] ?? null, (int) ($run['started_at'] ?? 0), (int) ($run['finished_at'] ?? 0))
            : null;
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return ['batch' => $this->batch] + array_filter(['started_at' => $this->startedAt, 'finished_at' => $this->finishedAt]);
    }

    /** Nobody has closed it. A page can outlive the hour, and what it saves is still this run's. */
    public function isOpen(): bool
    {
        return $this->finishedAt === 0;
    }

    /** Whether a visit to the page now is the same sitting. */
    public function goesOn(): bool
    {
        return $this->batch && $this->isOpen()
            && $this->startedAt > now()->subMinutes(self::OPEN_MINUTES)->getTimestamp();
    }

    public function finish(): self
    {
        return new self($this->batch, finishedAt: now()->getTimestamp());
    }

    /** Whether a finished run can still be taken back. */
    public function canBeUndone(): bool
    {
        return $this->batch && $this->finishedAt > now()->subHours(self::UNDO_HOURS)->getTimestamp();
    }
}
