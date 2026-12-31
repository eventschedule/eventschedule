<?php

namespace App\Services\Ticketing;

use App\Models\Sale;
use App\Support\LostTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The mark on a paid sale that its buyer's mail was put in the queue (table `sale_mails`).
 *
 * What follows a payment runs after it is stored, and a process stopped in between used to leave a
 * paid sale that nobody mails: the gateway's next notice is answered "already paid". So the sale says
 * that it owes a mail in the SAME transaction that makes it paid (owe()), whoever sends that mail
 * takes the mark first (once()), and a sale still owing after a few minutes is mailed by the sweep
 * (App\Actions\Ticketing\QueueOwedMail).
 *
 * Only what is owed is swept, so a sale with no row is never mailed by it: everything paid before the
 * table existed or by the version before it, an attendee import, the box office, a sale recorded
 * through the API, a restored one, and an order marked paid by hand, whose owner is looking at it.
 * A new door that makes a sale paid says here whether it owes a mail (BuyersMailMarkTest lists them).
 *
 * The table may not be there yet (files copied and the migration still to come): then nothing is owed
 * and nothing is marked, and a sale is paid and mailed as it was before.
 */
final class BuyersMail
{
    public const TABLE = 'sale_mails';

    /** Runs of the sweep that may try one sale. */
    public const MAX_TRIES = 5;

    /**
     * Days a row is kept (app:prune-personal-data). Long, because a mark is still read when the rest of
     * an order is paid, months later on an instalment plan: a leg paid by hand at the start would then be
     * mailed again.
     */
    public const KEEP_DAYS = 400;

    private const BATCH = 1000;

    /** MySQL's and MariaDB's "no such table". */
    private const NO_SUCH_TABLE = 1146;

    /**
     * These sales owe their buyer a mail. Called inside the transaction that makes them paid, under
     * the lock on their rows: `sales` first and this table second, here and everywhere, so nobody
     * waits in a circle. One that is marked already (a leg paid by hand before the rest of its order)
     * stays as it is.
     *
     * @param  iterable<int>  $saleIds
     */
    public function owe(iterable $saleIds): void
    {
        $rows = collect($saleIds)->unique()->sort()->values()
            ->map(fn (int $id) => ['sale_id' => $id, 'owed_at' => now()])->all();

        if ($rows) {
            $this->whereThereIsATable(fn () => DB::table(self::TABLE)->insertOrIgnore($rows));
        }
    }

    /** Whether the sale owes a mail that nobody has queued. */
    public function isOwed(int $saleId): bool
    {
        return $this->whereThereIsATable(
            fn () => DB::table(self::TABLE)->where('sale_id', $saleId)->whereNull('done_at')->exists()
        ) ?? false;
    }

    /**
     * Take the mark and queue the mail, or do nothing because somebody else has.
     *
     * With the queue in this same database the mark and the jobs are one transaction ($together): there
     * is no moment in which one is stored and the other is not, and a mail that cannot be queued gives
     * the mark back, for the sweep to try again. $send is then told so, and throws rather than leave a
     * mail out. With any other queue (Redis, or none: the mail is sent here and now) the two cannot be
     * one, so the mark comes FIRST: a process stopped between them loses that mail, as it always did,
     * and nobody is mailed twice.
     *
     * @param  callable(bool $together): mixed  $send
     * @param  bool  $atomic  false to mark first whatever the queue is, so one mail that will never go cannot hold the others back
     * @param  (callable(Sale): bool)|null  $when  asked of the sale as it is now, under its lock, with the mark: do nothing unless it says yes
     * @return bool whether this call was the one to send
     */
    public function once(Sale $sale, callable $send, bool $atomic = true, ?callable $when = null): bool
    {
        if (! $atomic || ! $this->queueIsInThisDatabase()) {
            if (! $this->take($sale->id, $when)) {
                return false;
            }
            $send(false);

            return true;
        }

        return LostTransaction::again(function () use ($sale, $send, $when) {
            if (! $this->take($sale->id, $when)) {
                return false;
            }
            $send(true);

            return true;
        });
    }

    /**
     * The sales whose mail is owed since between $from and $until, oldest first.
     *
     * @return Collection<int, int> their ids
     */
    public function owedBetween(\DateTimeInterface $from, \DateTimeInterface $until, int $limit): Collection
    {
        return $this->whereThereIsATable(
            fn () => DB::table(self::TABLE)->whereNull('done_at')->whereBetween('owed_at', [$from, $until])
                ->where('tries', '<', self::MAX_TRIES)->orderBy('owed_at')->limit($limit)->pluck('sale_id')
        ) ?? collect();
    }

    /** One more try at this sale: which one it is, or null when its mail is no longer owed. */
    public function countTry(int $saleId): ?int
    {
        $owed = DB::table(self::TABLE)->where('sale_id', $saleId)->whereNull('done_at');

        return (clone $owed)->where('tries', '<', self::MAX_TRIES)->increment('tries') ? (int) $owed->value('tries') : null;
    }

    /** Nobody is to be mailed for this sale any more: refunded, cancelled, its schedule gone. */
    public function giveUp(int $saleId): void
    {
        DB::table(self::TABLE)->where('sale_id', $saleId)->update(['tries' => self::MAX_TRIES]);
    }

    /** These events are about to go with their sales (AccountDeletionService), so their rows go too. */
    public function forgetEvents(array $eventIds): void
    {
        foreach (array_chunk($eventIds, self::BATCH) as $ids) {
            $this->whereThereIsATable(
                fn () => DB::table(self::TABLE)->whereIn('sale_id', DB::table('sales')->whereIn('event_id', $ids)->pluck('id'))->delete()
            );
        }
    }

    /** Rows past KEEP_DAYS, and rows whose sale is gone. How many went. */
    public function prune(): int
    {
        $before = now()->subDays(self::KEEP_DAYS);

        return $this->pruneWhere(fn ($rows) => $rows->where('done_at', '<', $before))
            + $this->pruneWhere(fn ($rows) => $rows->whereNull('done_at')->where('owed_at', '<', $before))
            + $this->pruneWhere(fn ($rows) => $rows->whereNotExists(
                fn ($sale) => $sale->select(DB::raw(1))->from('sales')->whereColumn('sales.id', self::TABLE.'.sale_id')
            ));
    }

    /** Found first and deleted by number: a delete that asked `sales` itself would lock what it read there. */
    private function pruneWhere(callable $which): int
    {
        $total = 0;

        do {
            $ids = $this->whereThereIsATable(fn () => $which(DB::table(self::TABLE))->limit(self::BATCH)->pluck('sale_id')) ?? collect();
            $total += $ids->isEmpty() ? 0 : DB::table(self::TABLE)->whereIn('sale_id', $ids)->delete();
        } while ($ids->count() === self::BATCH);

        return $total;
    }

    /**
     * The mark itself: true for exactly one caller, for good.
     *
     * One conditional update. A sale that owed nothing (paid by hand, an import) has no row, and gets
     * one that is done already, so that settling the rest of its order later does not mail it again.
     * Looked for first, with no lock: an update that finds no row locks the gap the next sale's row
     * goes into, and two of those wait for each other.
     */
    private function take(int $saleId, ?callable $when = null): bool
    {
        if ($when) {
            // Under the sale's lock, which a refund, a cancellation and AppointmentService::confirm() take
            // as well: each of them is stored before the mark, and seen here, or comes after the mail.
            return DB::transaction(function () use ($saleId, $when) {
                $sale = Sale::whereKey($saleId)->lockForUpdate()->first();

                return $sale && $when($sale) && $this->take($saleId);
            });
        }

        return $this->whereThereIsATable(function () use ($saleId) {
            $row = DB::table(self::TABLE)->where('sale_id', $saleId);

            if ($row->exists()) {
                return $row->whereNull('done_at')->update(['done_at' => now()]) > 0;
            }

            return DB::table(self::TABLE)->insertOrIgnore(['sale_id' => $saleId, 'owed_at' => now(), 'done_at' => now()]) > 0;
        }) ?? true;
    }

    /** Whether a job is a row in the database, and on the connection, that the sales are in. */
    private function queueIsInThisDatabase(): bool
    {
        $queue = config('queue.connections.'.config('queue.default'));

        return ($queue['driver'] ?? null) === 'database'
            && (($queue['connection'] ?? null) ?: DB::getDefaultConnection()) === DB::getDefaultConnection();
    }

    /**
     * What $ask answers, or null while the table is not there. Only that error, of this table: MySQL
     * undoes the one statement and leaves an open transaction as it was, so the payment around it still
     * commits. Anything else (a deadlock, a lock waited for too long) may have undone the transaction,
     * so it goes up like any failure of the payment itself, and the gateway asks again.
     */
    private function whereThereIsATable(callable $ask): mixed
    {
        try {
            return $ask();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== self::NO_SUCH_TABLE || ! str_contains((string) ($e->errorInfo[2] ?? ''), self::TABLE)) {
                throw $e;
            }

            return null;
        }
    }
}
