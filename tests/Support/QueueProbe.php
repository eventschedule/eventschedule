<?php

namespace Tests\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A job that says it ran, for the tests that ask in which order a worker takes what is waiting. */
class QueueProbe implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<string> */
    public static array $ran = [];

    /**
     * @param  string|null  $then  Another probe this one puts on $thenOn while it runs.
     * @param  bool  $fails  Once: it is false again for whoever runs it next.
     */
    public function __construct(public string $name, public ?string $then = null, public ?string $thenOn = null, public bool $fails = false) {}

    public function handle(): void
    {
        if ($this->fails && ! in_array($this->name.' failed', self::$ran, true)) {
            self::$ran[] = $this->name.' failed';

            throw new \RuntimeException('planned');
        }

        self::$ran[] = $this->name;

        if ($this->then) {
            self::dispatch($this->then)->onQueue($this->thenOn);
        }
    }
}
