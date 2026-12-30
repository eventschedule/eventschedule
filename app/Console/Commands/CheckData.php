<?php

namespace App\Console\Commands;

use App\Actions\Ticketing\CorrectSalesBooks;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleUser;
use App\Queries\Ticketing\SalesBooks;
use App\Queries\Ticketing\SalesBooksDifference;
use App\Services\Admin\SalesBooksWatch;
use App\Services\Events\EventUrls;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class CheckData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-data {check? : The specific check to run} {--fix : Attempt to fix the detected issues} {--keep : For sales-books, every night: change nothing, and show what can still be acted on to the admins}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check data and optionally fix issues';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $errors = [];
        $shouldFix = $this->option('fix');
        $check = $this->argument('check');

        if (! $check || $check === 'role-ownership') {
            $this->checkRoleOwnership($errors, $shouldFix);
        }
        if (! $check || $check === 'event-slugs' || $check === 'event-subdomains') {
            $this->checkEvents($errors, $check);
        }
        if (! $check || $check === 'creator-roles') {
            $this->checkEventCreatorRoles($errors, $shouldFix);
        }
        if (! $check || $check === 'duplicate-event-slugs') {
            $this->checkDuplicateEventSlugs($errors, $shouldFix);
        }
        if (! $check || $check === 'encryption') {
            $this->checkEncryption($errors);
        }
        if (! $check || $check === 'orphaned-events') {
            $this->checkOrphanedEvents($errors);
        }
        if (! $check || $check === 'unverified-roles') {
            $this->checkUnverifiedClaimedRoles($errors);
        }
        if (! $check || $check === 'role-subdomains') {
            $this->checkRoleSubdomains($errors);
        }
        // The three counts beside a sale, by name or together as sales-books.
        $this->checkSalesBooks($errors, ! $check || $check === 'sales-books'
            ? SalesBooks::CHECKS
            : array_values(array_intersect(SalesBooks::CHECKS, [$check])), $shouldFix);

        if (count($errors) > 0) {
            $this->error('Errors found:');
            $this->info(implode("\n", $errors));
        } else {
            $this->info('No errors found');
        }
    }

    private function checkRoleOwnership(array &$errors, bool $shouldFix): void
    {
        Role::with('members')->where('is_deleted', false)->chunkById(500, function ($roles) use (&$errors, $shouldFix) {
            foreach ($roles as $role) {
                if ($role->isClaimed() && ! $role->owner()) {
                    $error = 'No owner for role '.$role->id.': '.$role->name;

                    if (! $shouldFix) {
                        $errors[] = $error;
                    } else {
                        $this->error("Attempting to fix role {$role->id}");

                        $roleUser = RoleUser::where('role_id', $role->id)->first();

                        if ($roleUser && $roleUser->user_id == $role->user_id) {
                            $this->info('Found matching role_user: correcting...');
                            $roleUser->level = 'owner';
                            $roleUser->save();
                        } else {
                            $errors[] = $error;
                        }
                    }
                }
            }
        });
    }

    private function checkEvents(array &$errors, ?string $check): void
    {
        Event::with(['venue', 'roles', 'user'])->chunkById(500, function ($events) use (&$errors, $check) {
            foreach ($events as $event) {
                if ((! $check || $check === 'event-slugs') && ! $event->slug) {
                    $errors[] = 'No slug for event '.$event->id.': '.$event->name.' ('.$event->user->id.': '.$event->user->name.')';
                }

                if ((! $check || $check === 'event-subdomains')) {
                    $data = (new EventUrls($event))->getGuestUrlData();

                    if (! $data['subdomain']) {
                        $error = 'No subdomain for event '.$event->id.': '.$event->name.' ('.$event->user->id.': '.$event->user->name.') - ';

                        foreach ($event->roles as $role) {
                            $error .= $role->name.' ('.$role->type.'), ';
                        }

                        $error = rtrim($error, ', ');

                        $errors[] = $error;
                    }
                }
            }
        });
    }

    /**
     * Events whose creating schedule has no event_role row.
     *
     * This is the one state no arm of Event::scopeManagedThrough() can rescue: the owner still
     * reads the event through events.user_id, so nobody notices, while every team member on that
     * schedule silently loses its sales, check-in stats and scan picker. creator_role_id is
     * write-once (SaveEvent::newEvent()) but event_role is fully replaced by
     * sync() on every save, so the two drift and nothing else reconciles them.
     */
    /**
     * Two events on one schedule sharing a slug.
     *
     * events.slug has no unique constraint, and until uniqueSlugFor() landed nothing in the save
     * path checked for a collision, so a pattern like {venue}-{day_pad}-{month} produced one
     * whenever a venue ran two shows on a night - and produces one every year on the anniversary of
     * any dated slug. GuestEventLookup::getEvent() answers a bare /slug with a single row, so the other
     * event is unreachable at that address, records no page views, and is simply missing from
     * /analytics. That is not visible from anywhere else: both events render fine by their id URLs.
     *
     * Scoped per creator schedule, not globally: two unrelated schedules legitimately both have a
     * "new-years-eve", and the lookup that matters is scoped by role.
     *
     * There is deliberately no unique index behind this. creator_role_id is nullable and known to
     * be wrong on real rows (see checkEventCreatorRoles above), MySQL treats NULLs as distinct, and
     * ADD UNIQUE fails outright on the first existing duplicate - which would fail the deploy on a
     * database we cannot inspect beforehand.
     */
    private function checkDuplicateEventSlugs(array &$errors, bool $shouldFix): void
    {
        $groups = Event::query()
            ->select('creator_role_id', 'slug', DB::raw('COUNT(*) as total'))
            ->whereNotNull('creator_role_id')
            ->where('slug', '!=', '')
            ->whereNotNull('slug')
            ->groupBy('creator_role_id', 'slug')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            // Oldest occurrence keeps the address: it is the one most likely to have been printed,
            // shared and linked, and the one already banking views under that slug.
            $events = Event::where('creator_role_id', $group->creator_role_id)
                ->where('slug', $group->slug)
                ->orderBy('starts_at')
                ->orderBy('id')
                ->get();

            $keep = $events->shift();

            $errors[] = 'Duplicate event slug "'.$group->slug.'" on schedule '.$group->creator_role_id
                .' shared by events '.$events->pluck('id')->prepend($keep->id)->implode(', ')
                .' (keeping '.$keep->id.', starts_at '.($keep->starts_at ?: 'none').')';

            if (! $shouldFix) {
                continue;
            }

            $taken = Event::where('creator_role_id', $group->creator_role_id)
                ->where(function ($q) use ($group) {
                    $q->where('slug', $group->slug)->orWhere('slug', 'like', $group->slug.'-%');
                })
                ->pluck('slug')
                ->flip();

            foreach ($events as $event) {
                // Same "-2"/"-3" shape uniqueSlugFor() and updateAllSlugs() produce.
                for ($suffix = 2; $suffix <= 500; $suffix++) {
                    if ($taken->has($candidate = $group->slug.'-'.$suffix)) {
                        continue;
                    }

                    $event->slug = $candidate;
                    $event->saveQuietly();
                    $taken[$candidate] = true; // @phpstan-ignore offsetAssign.valueType (a set of slugs, keyed by slug)
                    $this->info('Re-slugged event '.$event->id.' to '.$candidate);

                    break;
                }
            }
        }
    }

    private function checkEventCreatorRoles(array &$errors, bool $shouldFix): void
    {
        // Reported in aggregate and NEVER repaired. Choosing a creator for an event that never
        // recorded one is a guess, and the 2025_01_15 backfill already guessed once - it read the
        // user's OLDEST role_user row, with no join to event_role and no level filter, which is
        // where a large share of today's wrong values came from. Do not add a heuristic here.
        $nullCreator = [];

        // No whereNotNull() filter: a NULL creator_role_id kills the same arm of the scope, and
        // excluding it here is what made that population invisible to this check.
        Event::with('roles')->chunkById(500, function ($events) use (&$errors, &$nullCreator, $shouldFix) {
            foreach ($events as $event) {
                if (! $event->creator_role_id) {
                    $nullCreator[] = $event->id;

                    continue;
                }

                if ($event->roles->contains('id', $event->creator_role_id)) {
                    continue;
                }

                $error = 'Creator role not in event roles for event '.$event->id.': '.$event->name;

                if (! $shouldFix) {
                    $errors[] = $error;

                    continue;
                }

                // Re-attach the pivot. Do NOT rewrite creator_role_id: the discrepancy is a
                // missing MEMBERSHIP row, while creator_role_id is provenance. The previous
                // repair stamped whichever claimed role happened to come first out of an
                // unordered relation, which left the schedule's team just as blind, destroyed the
                // record of who created the event, and made this check report clean for ever
                // after. App\Actions\Schedules\MergeSchedule already carries a comment warning about
                // precisely that behaviour.
                $creatorRole = Role::find($event->creator_role_id);

                if ($creatorRole && ! $creatorRole->is_deleted) {
                    // true, not null: for a schedule's own event autoAcceptsEventFrom() returns
                    // true on its first rule, so this restores the row the save should have kept
                    // rather than inventing a pending one the guest page would hide.
                    $event->roles()->attach($creatorRole->id, ['is_accepted' => true]);
                    $this->info("Re-attached creator role {$creatorRole->id} to event {$event->id}");
                } else {
                    $errors[] = $error;
                }
            }
        });

        if ($nullCreator) {
            $shown = implode(', ', array_slice($nullCreator, 0, 20));
            $errors[] = 'Null creator_role_id on '.count($nullCreator).' event(s) (not auto-fixable): '
                .$shown.(count($nullCreator) > 20 ? ', ...' : '');
        }
    }

    private function checkEncryption(array &$errors): void
    {
        $users = DB::table('users')
            ->whereNotNull('invoiceninja_api_key')
            ->orWhereNotNull('invoiceninja_webhook_secret')
            ->get(['id', 'name', 'email', 'invoiceninja_api_key', 'invoiceninja_webhook_secret']);

        foreach ($users as $user) {
            foreach (['invoiceninja_api_key', 'invoiceninja_webhook_secret'] as $field) {
                if ($user->$field === null) {
                    continue;
                }

                try {
                    Crypt::decryptString($user->$field);
                } catch (DecryptException $e) {
                    $errors[] = "Invalid encrypted {$field} for user {$user->id}: {$user->name} ({$user->email})";
                }
            }
        }

        $roles = DB::table('roles')
            ->whereNotNull('email_settings')
            ->orWhereNotNull('caldav_settings')
            ->get(['id', 'email_settings', 'caldav_settings']);

        foreach ($roles as $role) {
            foreach (['email_settings', 'caldav_settings'] as $field) {
                if ($role->$field === null) {
                    continue;
                }

                try {
                    Crypt::decryptString($role->$field);
                } catch (DecryptException $e) {
                    $owner = DB::table('role_user')
                        ->join('users', 'users.id', '=', 'role_user.user_id')
                        ->where('role_user.role_id', $role->id)
                        ->where('role_user.level', 'owner')
                        ->first(['users.name', 'users.email']);

                    $ownerName = $owner->name ?? 'N/A';
                    $ownerEmail = $owner->email ?? 'N/A';
                    $errors[] = "Invalid encrypted {$field} for role {$role->id} (owner: {$ownerName}, {$ownerEmail})";
                }
            }
        }
    }

    private function checkOrphanedEvents(array &$errors): void
    {
        Event::doesntHave('roles')->chunkById(500, function ($events) use (&$errors) {
            foreach ($events as $event) {
                $errors[] = 'No roles for event '.$event->id.': '.$event->name;
            }
        });
    }

    private function checkUnverifiedClaimedRoles(array &$errors): void
    {
        Role::whereNotNull('user_id')
            ->whereNull('email_verified_at')
            ->whereNull('phone_verified_at')
            ->chunkById(500, function ($roles) use (&$errors) {
                foreach ($roles as $role) {
                    $errors[] = 'Unverified role with owner '.$role->id.': '.$role->name;
                }
            });
    }

    private function checkRoleSubdomains(array &$errors): void
    {
        Role::where('is_deleted', false)
            ->where(function ($query) {
                $query->whereNull('subdomain')->orWhere('subdomain', '');
            })
            ->chunkById(500, function ($roles) use (&$errors) {
                foreach ($roles as $role) {
                    $errors[] = 'No subdomain for role '.$role->id.': '.$role->name;
                }
            });
    }

    /**
     * The counts an event keeps beside its sales (SalesBooks): what it finds, printed like every other
     * check, corrected with --fix, and with --keep put where the admin's dashboard reads it.
     *
     * @param  list<string>  $checks
     */
    private function checkSalesBooks(array &$errors, array $checks, bool $shouldFix): void
    {
        if ($this->option('keep')) {
            $found = app(SalesBooksWatch::class)->look($checks);
            array_push($errors, ...array_map(fn (SalesBooksDifference $difference) => $difference->message, $found));

            return;
        }

        foreach ($checks as $check) {
            $found = app(SalesBooks::class)->differences($check);
            array_push($errors, ...array_map(fn (SalesBooksDifference $difference) => $difference->message, $found));

            if ($shouldFix) {
                foreach (array_unique(array_map(fn (SalesBooksDifference $difference) => $difference->id, $found)) as $id) {
                    app(CorrectSalesBooks::class)->handle($check, $id);
                    $this->info("Fixed {$check} for {$id}");
                }

                SalesBooksWatch::forget($check);
            }
        }
    }
}
