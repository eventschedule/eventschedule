<?php

namespace App\Console\Commands;

use App\Models\RoleSubscriber;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Audience\SubscriberConfirmation;
use App\Services\Mail\EmailService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One reminder to somebody who signed up for a schedule's emails and never pressed the button in
 * the confirmation. Dry by default like SendTicketReminders: --apply sends, and both rails pass it.
 *
 * What a later change could quietly break:
 *
 *   1. ONCE PER SIGN-UP, EVER. confirm_reminded_at is the claim, a conditional UPDATE taken before
 *      the dispatch (the two rails can reach a row together), and nothing clears it, signing up
 *      again included. The mail itself says nothing else will be sent.
 *
 *   2. ONCE A WEEK PER ADDRESS, whatever it was signed up to. Anybody can type somebody else's
 *      address into a public form, and without this a stranger signed up to twenty schedules would
 *      get twenty more messages.
 *
 *   3. WHO IS NOT REMINDED: a sign-up held for the owner's review (nothing was ever mailed for it),
 *      one with no live link (unsubscribed since, or imported), an address on the schedule's
 *      unsubscribe list, a deleted or demo schedule, an account whose mail is paused.
 *
 *   4. THE WINDOW HAS AN END. Older than a week is left alone: the person has moved on, and the
 *      first run after an update does not mail a month of old sign-ups. It is counted from
 *      updated_at, which is when the confirmation was last sent.
 */
class RemindUnconfirmedSubscribers extends Command
{
    private const AFTER_HOURS = 24;

    private const UNTIL_DAYS = 7;

    private const BATCH = 500;

    protected $signature = 'app:remind-unconfirmed-subscribers {--apply : Actually send}';

    protected $description = 'Remind people, once, to confirm the emails they signed up for';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        if (! config('app.hosted') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->info('Skipping: no mail transport configured.');

            return self::SUCCESS;
        }

        $due = $this->due();
        $reminded = $this->recentlyReminded($due);
        $sent = 0;

        foreach ($due as $subscriber) {
            $role = $subscriber->role;

            if (isset($reminded[$subscriber->email])
                || ! $role || $role->is_deleted || is_demo_role($role)
                || ! EmailService::canSendScheduleMail($role, true)
                || AudienceMailGuard::mailPausedForDisplay($role)) {
                continue;
            }

            if ($apply && ! $this->claim($subscriber)) {
                continue;
            }

            $reminded[$subscriber->email] = true;
            $sent++;

            if ($apply && ! SubscriberConfirmation::remind($role, $subscriber)) {
                DB::table('role_subscribers')->where('id', $subscriber->id)->update(['confirm_reminded_at' => null]);
                $sent--;
            }
        }

        $this->info(($apply ? 'Queued ' : '[dry] Would queue ').$sent.' confirmation reminders.');

        return self::SUCCESS;
    }

    /** @return Collection<int, RoleSubscriber> */
    private function due(): Collection
    {
        return RoleSubscriber::query()
            ->with('role.user')
            ->whereNull('confirmed_at')
            ->notHeld()
            ->whereNotNull('confirm_token')
            ->whereNull('confirm_reminded_at')
            ->whereBetween('updated_at', [now()->subDays(self::UNTIL_DAYS), now()->subHours(self::AFTER_HOURS)])
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('newsletter_unsubscribes')
                ->whereColumn('newsletter_unsubscribes.role_id', 'role_subscribers.role_id')
                ->whereColumn('newsletter_unsubscribes.email', 'role_subscribers.email'))
            // Newest first: what a full batch leaves behind is what is closest to the window's end.
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(self::BATCH)
            ->get();
    }

    /**
     * The addresses among these that had a reminder this week, from any schedule.
     *
     * @param  Collection<int, RoleSubscriber>  $due
     * @return array<string, true>
     */
    private function recentlyReminded(Collection $due): array
    {
        if ($due->isEmpty()) {
            return [];
        }

        return array_fill_keys(RoleSubscriber::query()
            ->whereIn('email', $due->pluck('email')->unique()->values()->all())
            ->where('confirm_reminded_at', '>=', now()->subDays(self::UNTIL_DAYS))
            ->pluck('email')
            ->all(), true);
    }

    /**
     * True for exactly one runner, and only while the row still waits. updated_at moves with it:
     * the retention rule is 30 days after the last confirmation email, and this is one.
     */
    private function claim(RoleSubscriber $subscriber): bool
    {
        return DB::table('role_subscribers')
            ->where('id', $subscriber->id)
            ->where('confirm_token', $subscriber->confirm_token)
            ->whereNull('confirmed_at')
            ->whereNull('held_at')
            ->whereNull('confirm_reminded_at')
            ->update(['confirm_reminded_at' => now(), 'updated_at' => now()]) > 0;
    }
}
