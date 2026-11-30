<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\Role;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * The event a guest address names: by id, by a second schedule's subdomain, by slug and date, and
 * by date alone (docs/REFACTOR_PLAN.md S3.1). Moved verbatim from EventRepo, where a delegate keeps
 * getEvent() for RoleController until that file calls this class.
 */
class GuestEventLookup
{
    /**
     * Get UTC date range for a date in a given timezone
     */
    private function getUtcDateRange(Carbon $date): array
    {
        return [
            $date->copy()->startOfDay()->utc(),
            $date->copy()->endOfDay()->utc(),
        ];
    }

    /**
     * Find event attached to both roles on a specific date
     */
    private function findEventForBothRoles(Role $subdomainRole, Role $slugRole, Carbon $eventDate): ?Event
    {
        [$startOfDay, $endOfDay] = $this->getUtcDateRange($eventDate);

        return Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
            ->whereHas('roles', fn ($q) => $q->where('role_id', $slugRole->id)->where('is_accepted', true))
            ->where('is_draft', false)
            ->where(function ($query) use ($startOfDay, $endOfDay, $eventDate) {
                $query->whereBetween('starts_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($query) use ($eventDate, $endOfDay) {
                        $query->whereNotNull('days_of_week')
                            ->whereRaw("SUBSTRING(days_of_week, ?, 1) = '1'", [$eventDate->dayOfWeek + 1])
                            ->where('starts_at', '<=', $endOfDay);
                    })
                    ->orWhere(function ($query) use ($startOfDay, $endOfDay) {
                        $query->where('duration', '>=', 24)
                            ->where('starts_at', '<', $endOfDay)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [$startOfDay]);
                    });
            })
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * Find event by slug on a specific date
     */
    private function findEventBySlug(string $subdomain, string $slug, Carbon $eventDate): ?Event
    {
        [$startOfDay, $endOfDay] = $this->getUtcDateRange($eventDate);

        return Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->where('slug', $slug)
            ->where('is_draft', false)
            ->where(function ($query) use ($startOfDay, $endOfDay, $eventDate) {
                $query->whereBetween('starts_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($query) use ($eventDate) {
                        $query->whereNotNull('days_of_week')
                            ->whereRaw("SUBSTRING(days_of_week, ?, 1) = '1'", [$eventDate->dayOfWeek + 1]);
                    })
                    ->orWhere(function ($query) use ($startOfDay, $endOfDay) {
                        $query->where('duration', '>=', 24)
                            ->where('starts_at', '<', $endOfDay)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [$startOfDay]);
                    });
            })
            ->where(function ($query) use ($subdomain) {
                $query->whereHas('roles', function ($q) use ($subdomain) {
                    $q->where('subdomain', $subdomain)->where('is_accepted', true);
                });
            })
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * Find event by subdomain on a specific date (final fallback)
     */
    private function findEventBySubdomain(string $subdomain, Carbon $eventDate): ?Event
    {
        [$startOfDay, $endOfDay] = $this->getUtcDateRange($eventDate);

        return Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->where('is_draft', false)
            ->where(function ($query) use ($startOfDay, $endOfDay) {
                $query->whereBetween('starts_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($query) use ($startOfDay, $endOfDay) {
                        $query->where('duration', '>=', 24)
                            ->where('starts_at', '<', $endOfDay)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [$startOfDay]);
                    });
            })
            ->where(function ($query) use ($subdomain) {
                $query->whereHas('roles', function ($q) use ($subdomain) {
                    $q->where('subdomain', $subdomain)->where('is_accepted', true);
                });
            })
            ->first();
    }

    public function getEvent($subdomain, $slug, $date = null, $eventId = null, ?Role $role = null)
    {
        $event = null;

        $subdomainRole = $role ?? Role::where('subdomain', $subdomain)->first();
        // Use explicit event ID if provided, otherwise try to decode from slug
        $lookupEventId = $eventId ?: UrlUtils::decodeId($slug);

        // The date is a day in the schedule's own timezone. There used to be a second try on the
        // same day read in UTC after each dated rung; it could never run (both were parsed from one
        // Y-m-d string, so their days always matched) and went on 2026-11-30.
        $roleTimezone = $subdomainRole?->timezone ?? config('app.timezone');
        // A real calendar date, not just the shape of one: Carbon::parse() throws on 2026-13-45.
        $validDate = Event::isOccurrenceDate($date);
        $eventDateLocal = $validDate ? Carbon::parse($date, $roleTimezone) : null;

        if ($subdomainRole && $lookupEventId) {
            $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                ->where('id', $lookupEventId)
                ->where('is_draft', false)
                ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
                ->first();

            if ($event) {
                return $event;
            }
        }

        // Only load $slugRole when actually needed (ID lookup failed)
        $slugRole = Role::where('subdomain', $slug)->first();

        // Find events attached to both roles (handles all combinations: venue+talent, curator+venue, curator+talent, etc.)
        if ($subdomainRole && $slugRole && $slugRole->isClaimed()) {
            if ($eventDateLocal) {
                $event = $this->findEventForBothRoles($subdomainRole, $slugRole, $eventDateLocal);
            }

            // No date provided - find most recent/upcoming
            if (! $event && ! $date) {
                $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $slugRole->id)->where('is_accepted', true))
                    ->where('is_draft', false)
                    ->where(function ($q) {
                        $q->where('starts_at', '>=', now()->subDay())
                            ->orWhere(function ($q2) {
                                $q2->where('duration', '>=', 24)
                                    ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                            });
                    })
                    ->orderBy('starts_at')
                    ->first();

                if (! $event) {
                    $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                        ->whereHas('roles', fn ($q) => $q->where('role_id', $subdomainRole->id)->where('is_accepted', true))
                        ->whereHas('roles', fn ($q) => $q->where('role_id', $slugRole->id)->where('is_accepted', true))
                        ->where('is_draft', false)
                        ->where('starts_at', '<', now())
                        ->orderBy('starts_at', 'desc')
                        ->first();
                }
            }

            if ($event) {
                return $event;
            }
        }

        // Slug-based search
        if ($eventDateLocal) {
            $event = $this->findEventBySlug($subdomain, $slug, $eventDateLocal);
        } else {
            $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                ->where('slug', $slug)
                ->where('is_draft', false)
                ->where(function ($q) {
                    $q->where('starts_at', '>=', now()->subDay())
                        // A recurring event stores only its FIRST occurrence in starts_at, so a
                        // live weekly residency older than a day fell out of this arm entirely and
                        // was answered by the past-events fallback below - which orders DESC and so
                        // hands back the series' anchor rather than treating it as current.
                        // findEventBySlug() (the dated sibling) has always carried this arm; only
                        // the undated branch was missing it. Bounded on the one end SQL can
                        // evaluate, exactly as AnalyticsService::getEventsForSchedule() bounds it,
                        // so a series that ended in 2019 cannot outrank a real upcoming event.
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('days_of_week')
                                ->where(function ($q3) {
                                    $q3->where('recurring_end_type', '!=', 'on_date')
                                        ->orWhereNull('recurring_end_type')
                                        ->orWhereNull('recurring_end_value')
                                        ->orWhere('recurring_end_value', '>=', now()->toDateString());
                                });
                        })
                        ->orWhere(function ($q2) {
                            $q2->where('duration', '>=', 24)
                                ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                        });
                })
                ->where(function ($query) use ($subdomain) {
                    $query->whereHas('roles', function ($q) use ($subdomain) {
                        $q->where('subdomain', $subdomain)->where('is_accepted', true);
                    });
                })
                // ASCENDING, matching findEventBySlug() (the dated sibling) and the both-roles
                // upcoming branch above. events.slug is not unique and a {day}-{month} pattern
                // collides every year, so DESC meant a bare /slug resolved to NEXT year's event
                // while /slug/{date} resolved to this year's - two addresses for one show, each
                // banking its views on a different row. A bare slug means "the next one".
                ->orderBy('starts_at')
                ->first();

            if (! $event) {
                $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                    ->where('slug', $slug)
                    ->where('is_draft', false)
                    ->where('starts_at', '<', now())
                    ->where(function ($query) use ($subdomain) {
                        $query->whereHas('roles', function ($q) use ($subdomain) {
                            $q->where('subdomain', $subdomain)->where('is_accepted', true);
                        });
                    })
                    ->orderBy('starts_at', 'desc')
                    ->first();
            }
        }

        if ($event) {
            return $event;
        }

        // Final fallback: subdomain-based search
        if ($eventDateLocal) {
            $event = $this->findEventBySubdomain($subdomain, $eventDateLocal);
        }

        return $event;
    }
}
