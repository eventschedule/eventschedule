<?php

namespace App\Console\Commands;

use App\Actions\Setups\ForgetSetup;
use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Services\Setups\SetupUploads;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lets go of what people sent to have a schedule set up, after the times the privacy policy states;
 * change one and change the policy with it. What stays is numbers (App\Actions\Setups\ForgetSetup).
 *
 * Hourly on both cron rails (routes/tasks.php).
 */
class PruneSetups extends Command
{
    protected $signature = 'app:prune-setups';

    protected $description = 'Delete the words, pictures and addresses of setup requests past their time';

    /** A request whose address was never confirmed: long enough to find the mail. */
    public const UNCONFIRMED_DAYS = 3;

    /** One that made nothing. */
    public const NOT_MADE_DAYS = 7;

    /** The pictures of one that did: the schedule has its own copies. */
    public const PICTURE_DAYS = 30;

    /** All the rest, after the last time it was worked on. */
    public const REQUEST_DAYS = 90;

    /** How long a tick beside "email me if this is added" holds. */
    public const WISH_MONTHS = 12;

    public function handle(): int
    {
        $before = fn (int $days) => now()->subDays($days);
        $kept = fn () => SetupRequest::whereNotNull('email');

        $gone = $this->forget($kept()->where('status', SetupRequest::SENT)->where('created_at', '<', $before(self::UNCONFIRMED_DAYS)))
            + $this->forget($kept()->whereIn('status', [SetupRequest::REFUSED, SetupRequest::FAILED])->where('finished_at', '<', $before(self::NOT_MADE_DAYS)))
            + $this->forget($kept()->whereIn('status', [SetupRequest::READY, SetupRequest::LIVE])->where('finished_at', '<', $before(self::REQUEST_DAYS)))
            // Whatever state it is in by then.
            + $this->forget($kept()->where('created_at', '<', $before(self::REQUEST_DAYS))->whereNull('finished_at'));

        $kept()->whereIn('status', [SetupRequest::READY, SetupRequest::LIVE])->where('finished_at', '<', $before(self::PICTURE_DAYS))
            ->whereNotNull('pictures->[0]->path')
            ->chunkById(200, fn ($rows) => $rows->each(ForgetSetup::pictures(...)));

        SetupTopic::whereNotNull('user_id')->where('created_at', '<', now()->subMonths(self::WISH_MONTHS))->update(['user_id' => null]);

        $this->info("Emptied {$gone} setup requests and deleted {$this->strays()} pictures of none.");

        return self::SUCCESS;
    }

    /** @param  Builder<SetupRequest>  $requests */
    private function forget(Builder $requests): int
    {
        $count = 0;
        $requests->chunkById(200, function ($rows) use (&$count) {
            $rows->each(ForgetSetup::everything(...));
            $count += $rows->count();
        });

        return $count;
    }

    /** A picture whose request was never stored, or is gone. A day old, so one that is being sent is safe. */
    private function strays(): int
    {
        $disk = SetupUploads::disk();
        $used = SetupRequest::whereNotNull('pictures')->pluck('pictures')->flatten(1)->pluck('path')->filter()->flip();
        $deleted = 0;
        foreach ($disk->files(SetupUploads::DIR) as $path) {
            if (! isset($used[$path]) && rescue(fn () => $disk->lastModified($path), PHP_INT_MAX, false) < now()->subDay()->getTimestamp()) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }
}
