<?php

namespace App\Console\Commands;

use App\Services\Analytics\OneSecondViews;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Growth\ActiveDays;
use App\Services\Media\YouTubeThumbnails;
use App\Services\Ticketing\BuyersMail;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Deletes personal data the app no longer needs (GDPR Art. 5(1)(e), storage limitation). The
 * periods are the ones the privacy policy states; change one and change the policy with it.
 *
 * Runs daily on both cron rails (routes/tasks.php).
 * Everything is deleted in batches, so a backlog on an install that has never run this cannot hold
 * a long lock on a busy table.
 */
class PrunePersonalData extends Command
{
    protected $signature = 'app:prune-personal-data';

    protected $description = 'Delete personal data past its retention period: failed jobs, expired reset tokens, unconfirmed sign-ups, old guest support chats, the error logs attached to selfhost support messages, waitlists and interest lists of past events, the buyer details on deleted sales, the days an account was used, stale cached video thumbnails, and the address an account signed up from';

    /** A failed job's payload is a serialized mail or task, addresses and all. */
    public const FAILED_JOB_DAYS = 30;

    /** A sign-up nobody confirmed. Long enough to find the email, nowhere near forever. */
    public const UNCONFIRMED_SUBSCRIBER_DAYS = 30;

    /** A support chat started from the marketing site by someone who never signed in. */
    public const GUEST_SUPPORT_CHAT_MONTHS = 12;

    /**
     * The error excerpt a selfhost admin attached to a support message: long enough to work the
     * question through, then emptied (the message itself stays with its conversation).
     */
    public const SUPPORT_LOG_DAYS = 30;

    /** Waitlists and "tell me when" lists exist for one occurrence; this long after it, they go. */
    public const AFTER_EVENT_DAYS = 30;

    /**
     * A sale the organiser deleted keeps its amounts for their books, and loses the buyer's name,
     * email, phone and answers this long after the delete (the grace is for an accidental delete).
     */
    public const DELETED_SALE_DAYS = 30;

    /**
     * Which days an account used the app (ActiveDays). The admin dashboard reads twelve weeks and a
     * month before that; the daily totals, which name nobody, are kept instead of the rows.
     */
    public const ACTIVE_DAY_DAYS = 120;

    /**
     * The rows seeded from the security log when the record began. They are that log under another
     * name, so they live exactly as long as it does (audit:prune).
     */
    public const SEEDED_ACTIVE_DAY_DAYS = 90;

    /**
     * The address an account was made from (users.signup_ip), which is what "also refuse sign-ups
     * from the address this account used" reads at /admin/blocked. As long as the security log
     * keeps an address. An account that is blocked keeps it while it is blocked: it is the record
     * of why a list entry exists.
     */
    public const SIGNUP_IP_DAYS = 90;

    private const BATCH = 1000;

    public function handle(): int
    {
        // Before anything is deleted: the totals are what outlives the rows. Guarded on its own,
        // because the scheduler can run this code while the web container is still migrating.
        try {
            ActiveDays::snapshot();
        } catch (\Throwable $e) {
            report($e);
        }

        $counts = [
            'failed jobs' => $this->deleteInBatches(
                DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(self::FAILED_JOB_DAYS))
            ),
            'expired password reset tokens' => DB::table('password_reset_tokens')
                ->where('created_at', '<', now()->subMinutes((int) config('auth.passwords.users.expire', 60)))
                ->delete(),
            // updated_at, not created_at: signing up again re-sends the email with a fresh token on
            // the same row, and that new link must not be pruned the next morning.
            // A deleted account's card fingerprints, kept as a one-way hash to recognise the same
            // card on a new account (AudienceMailGuard), for the months the privacy policy says.
            'hashed card fingerprints' => $this->deleteInBatches(
                DB::table('payment_fingerprints')
                    ->whereNull('user_id')
                    ->where('hashed_at', '<', now()->subMonths(AudienceMailGuard::HASHED_FINGERPRINT_MONTHS))
            ),
            'unconfirmed sign-ups' => $this->deleteInBatches(
                DB::table('role_subscribers')
                    ->whereNull('confirmed_at')
                    ->where('updated_at', '<', now()->subDays(self::UNCONFIRMED_SUBSCRIBER_DAYS))
            ),
            // support_messages cascade with their conversation.
            'guest support chats' => $this->deleteInBatches(
                DB::table('support_conversations')
                    ->whereNull('user_id')
                    ->where(fn ($query) => $query
                        ->where('last_message_at', '<', now()->subMonths(self::GUEST_SUPPORT_CHAT_MONTHS))
                        ->orWhere(fn ($inner) => $inner->whereNull('last_message_at')
                            ->where('created_at', '<', now()->subMonths(self::GUEST_SUPPORT_CHAT_MONTHS))))
            ),
            // A selfhosted install's thread is a conversation without an account too, so it goes
            // with the rule above; its attached logs go much sooner, and an install with no
            // conversation left is forgotten once it has not been heard from for as long.
            'selfhost support logs' => $this->forgetSupportLogs(),
            'selfhost support installs' => $this->forgetSupportInstalls(),
            // event_date is the occurrence's Y-m-d, so a string comparison orders it correctly. An
            // event with no date at all stores '' (EventInterestController::resolveDate()), which
            // sorts before every date: without the != '' it would empty those lists every day.
            'waitlist entries' => $this->deleteInBatches(
                DB::table('ticket_waitlists')
                    ->where('event_date', '!=', '')
                    ->where('event_date', '<', now()->subDays(self::AFTER_EVENT_DAYS)->format('Y-m-d'))
            ),
            'interest list addresses' => $this->deleteInBatches(
                DB::table('event_interests')
                    ->where('event_date', '!=', '')
                    ->where('event_date', '<', now()->subDays(self::AFTER_EVENT_DAYS)->format('Y-m-d'))
            ),
            'deleted sales' => $this->forgetDeletedBuyers(),
            // Not a word about anybody, only that a sale's mail went: kept while it can still be asked.
            'marks that a buyer was mailed' => app(BuyersMail::class)->prune(),
            // Totals that name nobody, here because this runs daily on both rails. Goes with OneSecondViews.
            'page loads of one second' => OneSecondViews::prune(),
            'days an account was used' => ActiveDays::prune(self::ACTIVE_DAY_DAYS, self::SEEDED_ACTIVE_DAY_DAYS),
            'cached video thumbnails' => $this->pruneThumbnailCache(),
            'sign-up addresses' => $this->forgetSignupAddresses(),
        ];

        foreach ($counts as $what => $count) {
            $this->line("{$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /**
     * In batches by id, as everything here is. Guarded: the scheduler can run this code while the
     * web container is still adding the column.
     */
    private function forgetSignupAddresses(): int
    {
        $total = 0;

        try {
            do {
                $ids = DB::table('users')
                    ->whereNotNull('signup_ip')
                    ->whereNull('blocked_at')
                    ->where('created_at', '<', now()->subDays(self::SIGNUP_IP_DAYS))
                    ->limit(self::BATCH)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    break;
                }

                $total += DB::table('users')->whereIn('id', $ids->all())->update(['signup_ip' => null]);
            } while ($ids->count() === self::BATCH);
        } catch (QueryException $e) {
            report($e);
        }

        return $total;
    }

    /** Guarded like forgetSignupAddresses(): the column may not be there yet mid-update. */
    private function forgetSupportLogs(): int
    {
        $total = 0;

        try {
            do {
                $ids = DB::table('support_messages')
                    ->whereNotNull('logs')
                    ->where('created_at', '<', now()->subDays(self::SUPPORT_LOG_DAYS))
                    ->limit(self::BATCH)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    break;
                }

                $total += DB::table('support_messages')->whereIn('id', $ids->all())->update(['logs' => null]);
            } while ($ids->count() === self::BATCH);
        } catch (QueryException $e) {
            report($e);
        }

        return $total;
    }

    private function forgetSupportInstalls(): int
    {
        try {
            return $this->deleteInBatches(
                // A blocked install stays: forgetting it would let it register again unblocked.
                DB::table('support_installs')
                    ->whereNull('blocked_at')
                    ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                        ->from('support_conversations')
                        ->whereColumn('support_conversations.support_install_id', 'support_installs.id'))
                    ->where(fn ($q) => $q->where('last_seen_at', '<', now()->subMonths(self::GUEST_SUPPORT_CHAT_MONTHS))
                        ->orWhere(fn ($inner) => $inner->whereNull('last_seen_at')
                            ->where('created_at', '<', now()->subMonths(self::GUEST_SUPPORT_CHAT_MONTHS))))
            );
        } catch (QueryException $e) {
            report($e);

            return 0;
        }
    }

    /**
     * name and email are NOT NULL, so they are blanked; the empty email is also what marks a row as
     * already done. The amounts, dates, ticket and payment references stay.
     */
    private function forgetDeletedBuyers(): int
    {
        $blank = ['name' => '', 'email' => '', 'phone' => null, 'guest_timezone' => null];
        $ticketBlank = [];

        for ($i = 1; $i <= 10; $i++) {
            $blank['custom_value'.$i] = null;
            $ticketBlank['custom_value'.$i] = null;
        }

        $total = 0;

        do {
            $ids = DB::table('sales')
                ->where('is_deleted', true)
                ->where('email', '!=', '')
                ->where('updated_at', '<', now()->subDays(self::DELETED_SALE_DAYS))
                ->limit(self::BATCH)
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                // Query builder on purpose: no saving hooks, and updated_at keeps the delete's date.
                // The per-ticket answers go first: the blanked email is what marks the sale done.
                DB::table('sale_tickets')->whereIn('sale_id', $ids)->update($ticketBlank);
                $total += DB::table('sales')->whereIn('id', $ids)->update($blank);
            }
        } while ($ids->count() === self::BATCH);

        return $total;
    }

    /**
     * YouTubeThumbnails caches each poster on local disk. A thumbnail is public,
     * but the cache would otherwise only ever grow.
     */
    private function pruneThumbnailCache(): int
    {
        $dir = storage_path('app/'.YouTubeThumbnails::CACHE_DIR);
        $cutoff = time() - YouTubeThumbnails::TTL_DAYS * 24 * 60 * 60;
        $deleted = 0;

        foreach (glob($dir.'/*') ?: [] as $file) {
            if (is_file($file) && @filemtime($file) < $cutoff && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function deleteInBatches(Builder $query): int
    {
        $total = 0;

        do {
            $deleted = (clone $query)->limit(self::BATCH)->delete();
            $total += $deleted;
        } while ($deleted === self::BATCH);

        return $total;
    }
}
