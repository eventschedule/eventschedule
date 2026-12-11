<?php

namespace App\Services\Updates;

use Illuminate\Support\Facades\Cache;

/**
 * How far an update has got: which step it is on, how much of the release has been downloaded, and
 * how it ended. Kept in the cache, where the page that is watching reads it (the update runs in
 * another process), and told to app:update as it happens. A step that could not be recorded never
 * stops an update.
 */
class UpdateProgress
{
    public const KEY = 'app_update.progress';

    /** How long how it ended is remembered, and how long a step may go on. */
    public const KEEP_SECONDS = 3600;

    /** In order. 'finishing': the files are in, and the next process runs the migrations. */
    public const STEPS = ['queued', 'checking', 'downloading', 'verifying', 'backing_up', 'copying', 'migrating', 'finishing'];

    /** @var array<string, mixed> */
    private array $state = [];

    private ?\Closure $listener = null;

    private float $downloadToldAt = 0.0;

    /** @param  \Closure(string, array): void|null  $listener  told each step as it starts, and 'downloaded' as it arrives */
    public function start(string $step, array $with = [], ?\Closure $listener = null): void
    {
        $this->state = ['started_at' => time()];
        $this->listener = $listener;
        $this->step($step, $with);
    }

    /** @param  array<string, mixed>  $with  'from' and 'to' (versions), kept from there on */
    public function step(string $step, array $with = []): void
    {
        $this->state = ['step' => $step, 'at' => time()] + $with + array_diff_key($this->state, ['done' => 0, 'total' => 0]);
        $this->store();

        if ($this->listener !== null) {
            ($this->listener)($step, $this->state);
        }
    }

    /** Still at work on the same step (a long backup): `at` moves on, and the listener is not told again. */
    public function heard(): void
    {
        if ($this->state === []) {
            return;
        }

        $this->state['at'] = time();
        $this->store();
    }

    /** Bytes of the release that have arrived: stored once a second, not for every few kilobytes. */
    public function downloaded(int $done, int $total): void
    {
        if (microtime(true) - $this->downloadToldAt < 1) {
            return;
        }

        $this->downloadToldAt = microtime(true);
        $this->state = ['done' => $done, 'total' => $total, 'at' => time()] + $this->state;
        $this->store();

        if ($this->listener !== null) {
            ($this->listener)('downloaded', $this->state);
        }
    }

    /** It ended: 'done', or 'failed' with the sentence that says why. */
    public function end(string $how, string $key = '', array $with = []): void
    {
        $this->step($how, ['key' => $key, 'with' => $with]);
    }

    public function clear(): void
    {
        $this->state = [];

        try {
            Cache::forget(self::KEY);
        } catch (\Throwable $e) {
        }
    }

    /**
     * @return array{step: string, at: int, started_at?: int, from?: string, to?: string, done?: int, total?: int, key?: string, with?: array<string, string>}|null
     */
    public function current(): ?array
    {
        try {
            $state = Cache::get(self::KEY);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($state) && is_string($state['step'] ?? null) ? $state + ['at' => 0] : null;
    }

    private function store(): void
    {
        try {
            Cache::put(self::KEY, $this->state, self::KEEP_SECONDS);
        } catch (\Throwable $e) {
        }
    }
}
