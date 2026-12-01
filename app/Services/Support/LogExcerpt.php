<?php

namespace App\Services\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What a selfhost admin may attach to a support message: a few lines about the install, then the
 * newest distinct errors from its log, scrubbed (LogScrubber). Built on request for the admin's
 * preview, which they edit or delete before anything is sent; it is never sent on its own.
 *
 * Reads at most READ_BYTES from the end of each of the newest two log files (laravel.log, or the
 * daily laravel-YYYY-MM-DD.log files), keeps entries at ERROR and above from the last DAYS days,
 * folds repeats of one error into one entry with a count, and keeps the newest MAX_ENTRIES of
 * those, each cut to MAX_ENTRY characters and MAX_FRAMES stack frames, MAX_TOTAL in all.
 */
class LogExcerpt
{
    public const READ_BYTES = 2 * 1024 * 1024;

    public const DAYS = 7;

    public const MAX_ENTRIES = 10;

    public const MAX_FRAMES = 12;

    public const MAX_ENTRY = 4000;

    public const MAX_LINE = 600;

    /** Beside the nexus's own cap on what it stores (Api\SelfhostSupportController::MAX_LOGS). */
    public const MAX_TOTAL = 19000;

    private const LEVELS = ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    public function __construct(private ?LogScrubber $scrubber = null, private ?string $directory = null)
    {
        $this->scrubber ??= new LogScrubber;
        $this->directory ??= storage_path('logs');
    }

    /**
     * @return array{text: string, errors: int}
     */
    public function build(): array
    {
        // Each part is scrubbed before anything is cut, so a cut can never fall inside a secret
        // and leave half of it unrecognised.
        $entries = $this->entries();
        $text = implode("\n\n", array_merge([$this->scrubber->scrub($this->details())], $entries));

        if (mb_strlen($text) > self::MAX_TOTAL) {
            $text = mb_substr($text, 0, self::MAX_TOTAL)."\n[cut]";
        }

        return ['text' => $text, 'errors' => count($entries)];
    }

    /** What a person answering needs to know about the install before reading any error. */
    public function details(): string
    {
        $lines = [
            'Event Schedule '.config('self-update.version_installed'),
            'PHP '.PHP_VERSION.', Laravel '.app()->version(),
            'Database: '.$this->databaseVersion(),
            'Install: '.(is_dir(base_path('.git')) ? 'git checkout' : 'release zip'),
            'Queue: '.config('queue.default').', cache: '.config('cache.default').', mail: '.config('mail.default'),
            'Scheduler last ran: '.$this->lastRun(),
            'Pending migrations: '.$this->pendingMigrations(),
            'Debug mode: '.(config('app.debug') ? 'on' : 'off'),
            'Timezone: '.config('app.timezone'),
        ];

        return "System details\n".implode("\n", $lines);
    }

    /** @return string[] newest first, each already scrubbed */
    public function entries(): array
    {
        $since = now()->subDays(self::DAYS);
        $groups = [];

        foreach ($this->files() as $file) {
            foreach ($this->read($file) as $raw) {
                if (! preg_match('/^\[(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2})[^\]]*\]\s+\S+\.(\w+):\s*(.*)$/s', $raw, $m)) {
                    continue;
                }

                $level = strtoupper($m[2]);
                if (! in_array($level, self::LEVELS, true)) {
                    continue;
                }

                try {
                    if (Carbon::parse($m[1])->lt($since)) {
                        continue;
                    }
                } catch (\Throwable $e) {
                    continue;
                }

                $key = $this->groupKey($m[3]);
                if (isset($groups[$key])) {
                    $groups[$key]['count']++;
                    $groups[$key]['first'] = $m[1];

                    continue;
                }

                if (count($groups) >= self::MAX_ENTRIES) {
                    continue;
                }

                $groups[$key] = ['at' => $m[1], 'first' => $m[1], 'level' => $level, 'body' => $m[3], 'count' => 1];
            }
        }

        return array_values(array_map(fn ($group) => $this->format($group), $groups));
    }

    /** The newest two log files, newest first. */
    private function files(): array
    {
        $files = glob(rtrim((string) $this->directory, '/').'/laravel*.log') ?: [];
        usort($files, fn ($a, $b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));

        return array_slice($files, 0, 2);
    }

    /** @return string[] entries, newest first */
    private function read(string $file): array
    {
        try {
            $size = @filesize($file);
            $handle = $size ? @fopen($file, 'r') : false;
            if (! $handle) {
                return [];
            }

            $from = max(0, $size - self::READ_BYTES);
            fseek($handle, $from);
            if ($from > 0) {
                fgets($handle);
            }
            $content = (string) fread($handle, self::READ_BYTES);
            fclose($handle);
        } catch (\Throwable $e) {
            return [];
        }

        $entries = preg_split('/(?=^\[\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2})/m', $content, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_reverse(array_map('trim', $entries));
    }

    /** One error however often it happened: its first line, without the numbers that vary. */
    private function groupKey(string $body): string
    {
        $first = strtok($body, "\n") ?: '';
        $first = (string) preg_replace('/\b[0-9a-f]{8,}\b/i', '#', $first);

        return mb_substr((string) preg_replace('/\d+/', '#', $first), 0, 200);
    }

    private function format(array $group): string
    {
        $lines = explode("\n", $group['body']);
        $message = [];
        $frames = [];
        $more = 0;
        $inTrace = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '[stacktrace]') {
                $inTrace = true;

                continue;
            }

            if (str_starts_with($trimmed, '[previous exception]')) {
                $message[] = $trimmed;
                $inTrace = true;

                continue;
            }

            if ($inTrace || preg_match('/^#\d+ /', $trimmed)) {
                $inTrace = true;
                if (preg_match('/^#\d+ /', $trimmed)) {
                    count($frames) < self::MAX_FRAMES ? $frames[] = $trimmed : $more++;
                }

                continue;
            }

            $message[] = $line;
        }

        $head = '['.$group['at'].'] '.$group['level'];
        if ($group['count'] > 1) {
            $head .= ' (seen '.$group['count'].' times since '.$group['first'].')';
        }

        $text = $head."\n".trim(implode("\n", $message));
        if ($frames) {
            $text .= "\n".implode("\n", $frames).($more ? "\n(".$more.' more frames)' : '');
        }

        // Scrubbed first, then each line held to MAX_LINE: a log line that carries a whole
        // response or payload says what failed in its first few hundred characters.
        $text = implode("\n", array_map(
            fn ($line) => mb_strlen($line) > self::MAX_LINE ? mb_substr($line, 0, self::MAX_LINE).' [cut]' : $line,
            explode("\n", $this->scrubber->scrub($text))
        ));

        return mb_strlen($text) > self::MAX_ENTRY ? mb_substr($text, 0, self::MAX_ENTRY)."\n[cut]" : $text;
    }

    private function databaseVersion(): string
    {
        try {
            $row = DB::selectOne('select version() as v');

            return DB::connection()->getDriverName().' '.($row->v ?? '?');
        } catch (\Throwable $e) {
            return 'unknown';
        }
    }

    private function lastRun(): string
    {
        try {
            $at = cache()->get('scheduler.last_run_at');

            return $at ? Carbon::createFromTimestamp((int) $at)->locale('en')->diffForHumans().' (cron: '.(cache()->get('scheduler.last_run_at.cron') ? 'yes' : 'no').', HTTP: '.(cache()->get('scheduler.last_run_at.http') ? 'yes' : 'no').')' : 'not in the last day';
        } catch (\Throwable $e) {
            return 'unknown';
        }
    }

    private function pendingMigrations(): string
    {
        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) {
                return 'unknown';
            }

            $files = $migrator->getMigrationFiles([database_path('migrations')]);
            $ran = $migrator->getRepository()->getRan();

            return (string) count(array_diff(array_keys($files), $ran));
        } catch (\Throwable $e) {
            return 'unknown';
        }
    }
}
