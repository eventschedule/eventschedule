<?php

namespace Tests\Support\RouteAccess;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * What one request changed: the rows of every table it wrote to, read before and after, and the
 * mail, notifications, jobs and outgoing calls it left. The request runs inside a savepoint that is
 * rolled back afterwards, which is how the rows as they were are read (after the rollback) and why
 * one fixture serves a whole walk. A raw savepoint, not DB::beginTransaction(): Laravel would hold
 * back everything written for "after the commit", and a mail sent there would go unseen.
 */
final class Changes
{
    /**
     * Written while refusing, or for anybody who opens a page, and nobody's business record.
     *
     * @var array<string, string>
     */
    private const BOOKKEEPING = [
        'audit_logs' => 'a refusal is written down',
        'user_active_days' => 'a signed-in person was here today',
    ];

    /** @var array<string, true> */
    private array $tables = [];

    private bool $listening = false;

    /** @var list<array{table: string, how: string, row: array<string, mixed>, columns: list<string>}> */
    public array $rows = [];

    /** @var list<string> */
    public array $sent = [];

    /** @var list<string> */
    private array $noted = [];

    /** @var list<string> what the last request left in storage/app/temp */
    private array $temporary = [];

    public function __construct()
    {
        DB::listen(function (QueryExecuted $query): void {
            if ($this->listening && ($table = self::written($query->sql)) !== null) {
                $this->tables[$table] = true;
            }
        });
    }

    /** The table a statement writes to, or null for one that only reads. */
    public static function written(string $sql): ?string
    {
        $pattern = '/^\s*(?:insert\s+(?:ignore\s+)?into|replace\s+into|update(?:\s+ignore)?|delete(?:\s+`?\w+`?)?\s+from|truncate(?:\s+table)?)\s+`?(\w+)`?/i';

        return preg_match($pattern, $sql, $match) ? $match[1] : null;
    }

    /**
     * Run $request with nothing of it kept, and remember what it did.
     *
     * @template T
     *
     * @param  callable(): T  $before
     * @param  callable(): T  $request
     * @return T
     */
    public function of(callable $before, callable $request): mixed
    {
        $this->tidy();
        $this->tables = $this->rows = $this->sent = $this->noted = [];
        $pdo = DB::connection()->getPdo();
        $level = DB::transactionLevel();
        $pdo->exec('SAVEPOINT route_access');

        try {
            $before();
            $files = $this->files();
            $pdo->exec('SAVEPOINT route_access_asked');
            $this->listening = true;

            try {
                $answer = $request();
            } finally {
                $this->listening = false;
            }

            $after = $this->read();
            $pdo->exec('ROLLBACK TO SAVEPOINT route_access_asked');
            $this->rows = $this->compare($this->read(), $after);
            $this->sent = array_merge($this->noted, $this->sent(), $this->filed($files, $this->files()));
        } finally {
            $pdo->exec('ROLLBACK TO SAVEPOINT route_access');

            if (DB::transactionLevel() !== $level) {
                throw new \LogicException('a request left a transaction open');
            }
        }

        return $answer;
    }

    public function tidy(): void
    {
        array_map(fn (string $path): bool => @unlink($path), $this->temporary);
        $this->temporary = [];
    }

    /** Something a fake the walk put in saw: a question to the AI, say. */
    public function note(string $what): void
    {
        if ($this->listening) {
            $this->noted[] = $what;
        }
    }

    /** @return array<string, ?string> the files on the disks the walk faked, with what is in them, and where uploads wait */
    private function files(): array
    {
        $files = array_fill_keys(array_map(fn (string $path): string => 'temp:'.$path, glob(storage_path('app/temp').'/*') ?: []), null);

        foreach (['local', 'public'] as $disk) {
            foreach (Storage::disk($disk)->allFiles() as $path) {
                $files["{$disk}:{$path}"] = Storage::disk($disk)->get($path);
            }
        }

        return $files;
    }

    /**
     * What came, went and changed on those disks, which are left as they were.
     *
     * @param  array<string, ?string>  $before
     * @param  array<string, ?string>  $after
     * @return list<string>
     */
    private function filed(array $before, array $after): array
    {
        $did = [];

        foreach (array_keys(array_diff_key($after, $before)) as $file) {
            [$disk, $path] = explode(':', $file, 2);
            // A download is read from there once the request is over (tidy()).
            $disk === 'temp' ? $this->temporary[] = $path : Storage::disk($disk)->delete($path);
            $did[] = "stored {$file}";
        }

        foreach ($before as $file => $held) {
            if (array_key_exists($file, $after) && $after[$file] === $held) {
                continue;
            }

            [$disk, $path] = explode(':', $file, 2);
            $did[] = (array_key_exists($file, $after) ? 'changed ' : 'deleted ').$file;

            if ($disk !== 'temp') {
                Storage::disk($disk)->put($path, (string) $held);
            }
        }

        return $did;
    }

    public function nothing(): bool
    {
        return $this->rows === [] && $this->sent === [];
    }

    public function describe(): string
    {
        $rows = array_map(fn (array $row): string => "{$row['how']} {$row['table']}".(isset($row['row']['id']) ? " #{$row['row']['id']}" : '')
            .($row['columns'] ? ' ('.implode(', ', array_slice($row['columns'], 0, 6)).')' : ''), $this->rows);

        return implode('; ', array_merge(array_slice($rows, 0, 8), array_slice($this->sent, 0, 5)));
    }

    /** @return array<string, array<int|string, array<string, mixed>>> */
    private function read(): array
    {
        $read = [];

        foreach (array_keys($this->tables) as $table) {
            if (isset(self::BOOKKEEPING[$table])) {
                continue;
            }

            foreach (DB::connection()->getPdo()->query("select * from `{$table}`")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $read[$table][$row['id'] ?? md5(serialize($row))] = $row;
            }
        }

        return $read;
    }

    /**
     * @param  array<string, array<int|string, array<string, mixed>>>  $before
     * @param  array<string, array<int|string, array<string, mixed>>>  $after
     * @return list<array{table: string, how: string, row: array<string, mixed>, columns: list<string>}>
     */
    private function compare(array $before, array $after): array
    {
        $changes = [];

        foreach (array_keys($this->tables) as $table) {
            $was = $before[$table] ?? [];
            $is = $after[$table] ?? [];

            foreach ($was as $key => $row) {
                if (! isset($is[$key])) {
                    $changes[] = ['table' => $table, 'how' => 'deleted', 'row' => $row, 'columns' => []];
                } elseif ($is[$key] !== $row) {
                    $changes[] = ['table' => $table, 'how' => 'changed', 'row' => $row, 'columns' => array_keys(array_diff_assoc(array_map(strval(...), $is[$key]), array_map(strval(...), $row)))];
                }
            }

            foreach (array_diff_key($is, $was) as $row) {
                $changes[] = ['table' => $table, 'how' => 'added', 'row' => $row, 'columns' => []];
            }
        }

        return $changes;
    }

    /** @return list<string> */
    private function sent(): array
    {
        $sent = [];

        foreach (Mail::sent(Mailable::class)->concat(Mail::queued(Mailable::class)) as $mail) {
            $sent[] = 'mailed '.class_basename($mail);
        }

        foreach (Notification::sentNotifications() as $byId) {
            foreach ($byId as $byClass) {
                foreach (array_keys($byClass) as $class) {
                    $sent[] = 'notified '.class_basename($class);
                }
            }
        }

        foreach (array_keys(Queue::pushedJobs()) as $job) {
            $sent[] = 'queued '.class_basename($job);
        }

        foreach (Http::recorded() as [$request]) {
            $sent[] = 'called '.$request->url();
        }

        return $sent;
    }
}
