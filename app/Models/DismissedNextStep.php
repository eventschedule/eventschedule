<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A suggestion the user turned down on the dashboard Next steps panel.
 *
 * This model owns the vocabulary shared by the two halves of the activation programme -
 * Dashboard\NextSteps::items() offers the steps, SendActivationNudges emails them - so a
 * step type and the mail it silences cannot drift apart in two files.
 */
class DismissedNextStep extends Model
{
    /**
     * The "List on the network" prompt's dismissals (the dashboard and the schedule page, once an
     * install has joined the network). They share this table because the answer has the same
     * shape - per user, per schedule, permanent - so a schedule created after a "no thanks" is
     * still asked. Deliberately NOT in STEP_TYPES: that is the Next steps panel's vocabulary and
     * the allow-list its dismiss route validates against, and this prompt has its own route
     * (HomeController::dismissFederationListing()). It silences no email.
     */
    public const FEDERATION_LISTING = 'federation_listing';

    /**
     * The dashboard banner telling a selfhost admin with a single schedule that it can be shown at
     * the site's own address (App\Support\HomeSchedule::promptFor()). Per user and per that
     * schedule, for the same reason as above, and with its own route. Silences no email.
     */
    public const HOME_SCHEDULE = 'home_schedule';

    protected $fillable = [
        'user_id',
        'role_id',
        'step_type',
    ];

    /**
     * The steps the panel can offer, and the only values a dismiss form may carry.
     *
     * Validated on the way in: without it the discriminator column accepts any string, and a
     * value that later collided with a real step type would silently suppress both a panel row
     * and an email.
     */
    public const STEP_TYPES = [
        'next_step_tickets',
        'next_step_payments',
        // Two types, not one, because they are two different asks. "You have never put a date on
        // this page" and "this page has been quiet for a month" happen at opposite ends of a
        // schedule's life, and a dismissal never expires - so folding them together lets a
        // day-one "not ready yet" silence the dormancy nudge two years later, on a schedule that
        // has since run and gone quiet. That nudge is the one this whole programme exists for.
        'next_step_first_event',
        'next_step_next_event',
        // An upcoming event that is still a draft. Its own type because the ask is different -
        // publish what is there, not add another - and answering "not yet" to it must not
        // silence the empty-page or dormancy asks above.
        'next_step_publish_event',
        // An event that just ended with no photo gallery (a Pro feature): the moment an organizer
        // has photos to share.
        'next_step_gallery',
        // A schedule with upcoming dates and none of the four accounts Event Schedule tags
        // people on (Role::hasSocialAccount()).
        'next_step_social',
        // A schedule's next event with no FAQ yet (App\Services\Dashboard\FaqStep), when nothing
        // above is asked of it.
        'next_step_faq',
    ];

    /**
     * Steps whose ask is a property of the ACCOUNT rather than the schedule, so one dismissal
     * answers it everywhere, including for schedules created later.
     *
     * payment_gateways()->connectedFor() resolves one gateway per USER: connecting it fixes every
     * schedule at once, so there is nothing schedule-specific to say no to. Asking an owner with
     * five schedules to turn the same ask down five times is not granularity, it is a loop.
     */
    public const ACCOUNT_WIDE_STEP_TYPES = ['next_step_payments'];

    /**
     * Which activation nudge emails an in-app dismissal also silences.
     *
     * The two event types line up with the two halves of the email side: no_event is the new
     * schedule that never published, the idle windows are the one that published and stopped.
     *
     * first_sale is deliberately absent. It congratulates rather than asks, so it has no dismiss
     * control on the panel and nothing can silence it.
     */
    public const NUDGE_KEYS = [
        'next_step_tickets' => ['no_ticket_type', 'no_ticket_type_free'],
        'next_step_payments' => ['no_gateway'],
        'next_step_first_event' => ['no_event'],
        'next_step_next_event' => ['idle_30', 'idle_60'],
        // No email asks this, so a dismissal of it silences nothing.
        'next_step_publish_event' => [],
        'next_step_gallery' => [],
        'next_step_social' => [],
    ];

    /**
     * The inverse of NUDGE_KEYS: which step types silence a given nudge key.
     *
     * Returns an empty array for a key nothing dismisses, which is how first_sale stays
     * unaffected without a special case in the query that calls this.
     */
    /** Whether a dismissal of this step covers the user's whole account rather than one schedule. */
    public static function isAccountWide(string $stepType): bool
    {
        return in_array($stepType, self::ACCOUNT_WIDE_STEP_TYPES, true);
    }

    public static function stepTypesForNudge(string $key): array
    {
        $types = [];

        foreach (self::NUDGE_KEYS as $stepType => $nudgeKeys) {
            if (in_array($key, $nudgeKeys, true)) {
                $types[] = $stepType;
            }
        }

        return $types;
    }
}
