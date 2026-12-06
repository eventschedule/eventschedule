<?php

namespace App\Console\Commands;

use App\Jobs\GenerateFederatedImageVariants;
use App\Models\FederatedEvent;
use App\Models\FederatedInstance;
use App\Services\Federation\FederationAddressService;
use App\Services\Media\ImageUtils;
use App\Services\Outbound\SafeFetch;
use Illuminate\Console\Command;

/**
 * Nexus-side upkeep for federated listings: confirm installs that moved, fetch their
 * images, drop what has expired, and stop holding files nothing references.
 */
class FederationMaintenance extends Command
{
    protected $signature = 'federation:maintain {--limit=100 : Images to fetch in one run}';

    protected $description = 'Fetch federated listing images and prune expired federated content';

    /** An instance that has not checked in for this long is treated as gone. */
    public const STALE_INSTANCE_DAYS = 60;

    /**
     * A pending registration that never pushed a single event is dropped this quickly, so junk
     * cannot hold a place in the review queue for two months - provided it has ALSO gone quiet
     * (see ABANDONED_REGISTRATION_QUIET_DAYS).
     */
    public const ABANDONED_REGISTRATION_DAYS = 7;

    /**
     * How long a never-pushed registration must have been silent before that rule applies.
     *
     * Every schedule on an install starts undecided, so a real operator can easily go a week
     * without sending anything while still checking in every hour (the hourly reconcile always
     * makes a request). Deleting that install used to leave it with a 403 on every sync. A junk
     * registration never calls again, so its last_seen_at - stamped at registration - ages out.
     */
    public const ABANDONED_REGISTRATION_QUIET_DAYS = 3;

    /** Blocked rows are kept as tombstones, but not forever. */
    public const TOMBSTONE_DAYS = 180;

    /**
     * Rows removed per prune per run. Deleting a listing also deletes its stored image and its
     * two light copies, which on the hosted nexus are three calls to object storage - and this
     * command runs inside the cron request, so an unbounded sweep could starve everything
     * scheduled after it.
     */
    public const PRUNE_LIMIT = 200;

    /**
     * Listings whose light copies are queued per run. The copies are made by queued jobs, never
     * here, so this bounds only how much one run hands the queue.
     */
    public const VARIANT_LIMIT = 20;

    public function handle(): int
    {
        if (! config('app.is_nexus')) {
            $this->info('Not the nexus; nothing to maintain.');

            return self::SUCCESS;
        }

        // Ahead of the images: an install whose move is confirmed here sends everything again
        // on its next push, with images at its new address.
        $this->info('Confirmed '.app(FederationAddressService::class)->verifyByRedirect().' moved address(es).');
        $this->info('Fetched '.$this->fetchImages((int) $this->option('limit')).' image(s).');
        $this->info('Queued light copies for '.$this->queueImageVariants().' image(s).');
        $this->info('Pruned '.$this->pruneExpired().' expired listing(s).');
        $this->info('Pruned '.$this->pruneTombstones().' tombstone(s).');
        $this->info('Pruned '.$this->pruneStaleInstances().' stale instance(s).');
        $this->info('Purged '.$this->purgeQuietSuspendedListings().' listing(s) of quiet suspended instance(s).');

        return self::SUCCESS;
    }

    /**
     * Download and store advertised images locally.
     *
     * Deliberately out of band rather than on the intake request: the URL is
     * attacker-supplied, so the fetch goes through SafeFetch::safeHttpGet(), which is
     * GET-only, pins the resolved IP, re-validates every redirect hop and caps the
     * body size. Hotlinking instead would leak visitor IPs to arbitrary hosts and
     * force img-src open.
     */
    public function fetchImages(int $limit = 100): int
    {
        // Rows with no image yet, PLUS rows whose source has since advertised a
        // different URL. Without the second case a replaced flyer would never reach the
        // listing, because the row already has an image_path and would never be
        // revisited.
        $rows = FederatedEvent::whereNotNull('image_url')
            ->whereNull('blocked_at')
            // Approved instances only. A listing is not renderable before approval
            // (scopeListable() requires it), so fetching earlier buys nothing - while
            // letting anyone who can register spend our storage on images we may never
            // show. Nothing reclaims them either: pruneStaleInstances() skips instances
            // that have pushed, and every push refreshes last_seen_at.
            ->whereHas('instance', fn ($q) => $q->approved())
            ->where(function ($q) {
                $q->whereNull('image_path')
                    ->orWhereNull('image_fetched_url')
                    ->orWhereColumn('image_url', '!=', 'image_fetched_url');
            })
            ->limit($limit)
            ->get();

        $fetched = 0;

        foreach ($rows as $row) {
            $data = SafeFetch::safeFetch($row->image_url);

            if (! $data) {
                // Unreachable, blocked by the SSRF guard, or too large. Clear the URL so
                // a dead link is not retried every run; a re-push can advertise a new one.
                $row->image_url = null;
                $row->save();

                continue;
            }

            // Trust the bytes, not the declared content type or the file extension.
            // Note ImageUtils::detectImageFormat() cannot be used as the gate here: it
            // falls back to the URL extension and finally defaults to 'jpeg', so it
            // never rejects anything.
            if (! $this->looksLikeImage($data)) {
                $row->image_url = null;
                $row->save();

                continue;
            }

            // Drop the copy this one replaces, or a source that changes its flyer
            // repeatedly would leave a trail of orphaned files behind.
            $previous = $row->image_path;

            $row->image_path = ImageUtils::saveImageData($data, $row->image_url, 'federated_');
            $row->image_fetched_url = $row->image_url;
            // The copies were of the picture this one replaces (deleted with it below), and are
            // made again for this one by queueImageVariants().
            $row->image_variants = null;
            $row->save();

            if ($previous && $previous !== $row->image_path) {
                $this->deleteImage($previous);
            }

            $fetched++;
        }

        return $fetched;
    }

    /**
     * Queue the light copies (and the recorded size) of stored pictures that have none yet: new
     * ones, and those stored before the copies existed. Approved instances only, like the fetch;
     * a copy that cannot be made is recorded as skipped by the job, so it is not queued again.
     */
    public function queueImageVariants(int $limit = self::VARIANT_LIMIT): int
    {
        $rows = FederatedEvent::whereNotNull('image_path')
            ->whereNull('image_variants')
            ->whereNull('blocked_at')
            ->whereHas('instance', fn ($q) => $q->approved())
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'image_path']);

        foreach ($rows as $row) {
            GenerateFederatedImageVariants::dispatch($row->id, $row->image_path);
        }

        return $rows->count();
    }

    /**
     * Magic-byte check for the formats the app stores. Anything else is refused
     * rather than saved under this domain.
     */
    protected function looksLikeImage(string $data): bool
    {
        $head = substr($data, 0, 4);

        return str_starts_with($head, "\xFF\xD8")                              // jpeg
            || $head === "\x89PNG"                                              // png
            || $head === 'GIF8'                                                 // gif
            || ($head === 'RIFF' && substr($data, 8, 4) === 'WEBP')             // webp
            || str_starts_with($head, 'BM');                                    // bmp
    }

    /**
     * Drop listings whose last occurrence has passed.
     *
     * Sweeps on next_occurrence_at, never on starts_at: a recurring listing carries
     * resolved occurrences and a null starts_at, so a starts_at sweep would delete
     * exactly the rows that should persist.
     */
    public function pruneExpired(): int
    {
        // Bounded: every deleted row can cost an HTTP DELETE against object storage,
        // and this runs inside the hosted cron request. The backlog drains over
        // subsequent hourly runs.
        $rows = FederatedEvent::whereNull('blocked_at')
            ->whereNotNull('next_occurrence_at')
            ->where('next_occurrence_at', '<', now()->subWeek())
            ->limit(self::PRUNE_LIMIT)
            ->get();

        return $this->deleteWithImages($rows);
    }

    public function pruneTombstones(): int
    {
        $rows = FederatedEvent::whereNotNull('blocked_at')
            ->where('blocked_at', '<', now()->subDays(self::TOMBSTONE_DAYS))
            ->limit(self::PRUNE_LIMIT)
            ->get();

        return $this->deleteWithImages($rows);
    }

    /**
     * Drop pending registrations nobody is behind any more.
     *
     * Pending only. A suspended row is kept as a tombstone: a re-registration against it cannot
     * move it out of suspension (ApiFederationController::register()), whereas deleting it would
     * let the install come straight back as a fresh pending row on its next hourly reconnect.
     * What a quiet suspended install still holds is purged instead, so it costs no storage - see
     * purgeQuietSuspendedListings().
     */
    public function pruneStaleInstances(): int
    {
        $instances = FederatedInstance::where('status', FederatedInstance::STATUS_PENDING)
            ->where(function ($q) {
                // Registered a while ago and has gone quiet.
                $q->where(function ($stale) {
                    $stale->where(function ($seen) {
                        $seen->whereNull('last_seen_at')
                            ->orWhere('last_seen_at', '<', now()->subDays(self::STALE_INSTANCE_DAYS));
                    })->where('created_at', '<', now()->subDays(self::STALE_INSTANCE_DAYS));
                })
                    // Or registered, never sent a single event, and stopped checking in. The
                    // quiet clause sits in its own closure so its OR cannot widen the age test.
                    ->orWhere(function ($never) {
                        $never->where('created_at', '<', now()->subDays(self::ABANDONED_REGISTRATION_DAYS))
                            ->whereDoesntHave('events')
                            ->where(function ($quiet) {
                                $quiet->whereNull('last_seen_at')
                                    ->orWhere('last_seen_at', '<', now()->subDays(self::ABANDONED_REGISTRATION_QUIET_DAYS));
                            });
                    });
            })
            ->limit(self::PRUNE_LIMIT)
            ->get();

        foreach ($instances as $instance) {
            // purge() rather than ->get(): an abandoned instance may still hold thousands
            // of rows, and loading them all to delete them one at a time is what the
            // per-run bound above is trying to avoid.
            FederatedEvent::purge(FederatedEvent::where('federated_instance_id', $instance->id));
            $instance->delete();
        }

        return $instances->count();
    }

    /**
     * Listings held by suspended installs that have not checked in for STALE_INSTANCE_DAYS.
     * Nothing renders them (listable() needs an approved instance), so only their stored images
     * would be left taking up space. The instance row itself stays, and so do blocked rows:
     * they are what keeps a blocked listing blocked if the install is ever approved again.
     *
     * Bounded like pruneExpired(), for the same reason.
     */
    public function purgeQuietSuspendedListings(): int
    {
        // The instances first: a handful of rows, where a whereHas would test every listing on
        // the site against them on every hourly run.
        $instanceIds = FederatedInstance::where('status', FederatedInstance::STATUS_SUSPENDED)
            ->where(function ($seen) {
                $seen->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<', now()->subDays(self::STALE_INSTANCE_DAYS));
            })
            ->pluck('id');

        if ($instanceIds->isEmpty()) {
            return 0;
        }

        $rows = FederatedEvent::whereIn('federated_instance_id', $instanceIds)
            ->whereNull('blocked_at')
            ->limit(self::PRUNE_LIMIT)
            ->get();

        return $this->deleteWithImages($rows);
    }

    /**
     * Delete rows and their stored images, so files do not outlive their listings.
     *
     * The image goes via FederatedEvent's `deleting` hook, which is what also covers
     * anything else that deletes a single listing through a model instance.
     */
    protected function deleteWithImages($rows): int
    {
        $deleted = 0;

        foreach ($rows as $row) {
            $row->delete();
            $deleted++;
        }

        return $deleted;
    }

    protected function deleteImage(?string $path): void
    {
        FederatedEvent::deleteStoredImage($path);
    }
}
