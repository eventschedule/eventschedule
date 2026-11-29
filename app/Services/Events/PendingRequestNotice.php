<?php

namespace App\Services\Events;

use App\Models\Role;
use App\Services\RequestNotifier;
use Illuminate\Support\Facades\Cache;

/**
 * Telling a schedule's owners, at once, that a request is waiting. Moved verbatim out of
 * EventSubmissionController (docs/REFACTOR_PLAN.md, Stage 4 for events), where all three public
 * request forms called it, so that SubmitBookingRequest can call it too.
 */
final class PendingRequestNotice
{
    /**
     * How often a schedule's owners are told, at most, that a request has arrived. Anyone can
     * send a request, and each one used to be its own email to every owner and admin: a stranger
     * with one account could have a schedule mailed several hundred times a day, and on a
     * selfhost install, where nothing caps event creation, as often as the route throttle allows.
     */
    private const REQUEST_NOTICE_MINUTES = 15;

    /**
     * Tell a schedule's owners and admins that a request is waiting for them, at the moment it
     * arrives. All three public request forms call this (the booking form, the submit page, the
     * import page); the booking form was the only one that did, and the other two left the owner to
     * find out at the next noon run of app:notify-request-changes while the submitter had just
     * been told their event would be reviewed.
     *
     * The same condition as that digest (accepting requests, approval required), the same email
     * and the same push, through the same sender: RequestNotifier, which spells each request out
     * in one mail and marks it as told on its own row (event_role.request_notified_at), so the
     * digest does not announce the same request again.
     *
     * Three things about when and how:
     *  - After the response. The mail is one round trip to the mail server per recipient, and the
     *    visitor's Submit must not wait on it: a slow server held the button, they pressed again,
     *    and the event was saved twice.
     *  - At most once per REQUEST_NOTICE_MINUTES per schedule. A request inside that window sends
     *    nothing and is left unmarked, which is what lets the next mail (the next request after
     *    the window, or the digest at noon) spell it out.
     *  - In each person's own language, not the submitter's: this runs inside a guest's request,
     *    whose locale is the guest's.
     *
     * A mail that cannot be sent must never refuse a request that has already been saved. If the
     * window cannot be read (the cache is down) nothing is sent either: the digest still will.
     */
    public static function tell(Role $role): void
    {
        if (! $role->accept_requests || ! $role->require_approval) {
            return;
        }

        dispatch(static function () use ($role) {
            try {
                if (! Cache::add('request-notice:'.$role->id, 1, now()->addMinutes(self::REQUEST_NOTICE_MINUTES))) {
                    return;
                }

                // Who is told, in which language, what the mail spells out and what it leaves
                // for the noon summary is the notifier's, which that summary sends through too.
                app(RequestNotifier::class)->announce($role);
            } catch (\Throwable $e) {
                report($e);
            }
        })->afterResponse();
    }
}
