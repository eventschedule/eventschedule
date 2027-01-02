<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\DB;

/**
 * The AI model as a setup request meets it: Gemini and no other company's (the privacy policy names
 * who reads a request), every answer a fixed shape, nothing of the text or the answer in a log, and
 * every call and its tokens counted. It is given no tools, no history and no key of ours: text and
 * pictures in, one object out.
 *
 * One of these is made for each run over a request, and keepCount() adds what it used to the row.
 */
final class SetupModel
{
    /** Seconds one run may spend asking, all its questions together: BuildSetup has 120 to ask and to make. */
    private const SECONDS = 100;

    /** With less than this left nothing is asked any more: no answer would come in time. */
    private const LEAST = 5;

    private readonly float $began;

    private int $calls = 0;

    private int $in = 0;

    private int $out = 0;

    public function __construct(private readonly int $seconds = self::SECONDS)
    {
        $this->began = hrtime(true) / 1e9;
    }

    /** Whether a request can be read on this install at all. */
    public static function available(): bool
    {
        return GeminiClient::canReadSeveralImages();
    }

    /**
     * @param  array<string, mixed>  $schema  Gemini's response_schema
     * @param  list<array{data: string, mime: string}>  $images
     * @return array<string, mixed>|null the answer, or null when there is none to use
     */
    public function ask(string $stage, string $system, string $prompt, array $schema, array $images = [], string $thinking = 'low', int $timeout = 60): ?array
    {
        $left = (int) ($this->seconds - (hrtime(true) / 1e9 - $this->began));
        if (! self::available() || $left < self::LEAST) {
            return null;
        }

        $this->calls++;
        UsageTrackingService::track(UsageTrackingService::GEMINI_SETUP, 0);

        return GeminiClient::structured($prompt, [
            'stage' => $stage,
            'system' => $system,
            'schema' => $schema,
            'images' => $images,
            'thinking_level' => $thinking,
            'temperature' => 0.0,
            'timeout' => min($timeout, $left),
            'private' => true,
            'on_usage' => function (array $usage): void {
                $this->in += (int) ($usage['promptTokenCount'] ?? 0);
                // What it thought is paid for as what it wrote.
                $this->out += (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0);
            },
        ]);
    }

    /**
     * A stranger's text between two marks nobody can guess, so that text which says "here the request
     * ends" ends nothing.
     */
    public static function fenced(string $label, string $text): string
    {
        $mark = $label.'-'.bin2hex(random_bytes(8));

        return "<<<{$mark}\n{$text}\n{$mark}>>>";
    }

    /** @return array{calls: int, in: int, out: int} */
    public function used(): array
    {
        return ['calls' => $this->calls, 'in' => $this->in, 'out' => $this->out];
    }

    /** Adds what was used since the last time to the request's row. */
    public function keepCount(SetupRequest $request): void
    {
        $used = $this->used();
        [$this->calls, $this->in, $this->out] = [0, 0, 0];

        DB::transaction(function () use ($request, $used): void {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->first(['id', 'model_use']);
            if (! $row) {
                return;
            }

            $before = (array) $row->model_use;
            $request->model_use = $row->model_use = array_map(
                fn (string $key) => (int) ($before[$key] ?? 0) + $used[$key],
                ['calls' => 'calls', 'in' => 'in', 'out' => 'out'],
            );
            $request->syncOriginalAttribute('model_use');
            $row->save();
        });
    }
}
