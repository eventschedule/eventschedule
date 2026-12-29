<?php

namespace App\Services\Calendars;

use App\Mail\CalendarPrivacyMail;
use App\Models\CalendarExposureReview;
use App\Models\Role;

/** The mail that tells an owner a sync made their schedule into a private calendar, as it would read now. */
class CalendarPrivacyNotice
{
    /**
     * The mail as it stands: the kinds still on the page (or, after Hide, the ones found), what
     * was hidden, and whether reading is paused.
     */
    public static function mail(Role $role): CalendarPrivacyMail
    {
        $events = CalendarExposureWatch::eventsFor($role);
        $review = CalendarExposureReview::where('role_id', $role->id)->first();
        $syncs = CalendarExposureWatch::syncs($role);

        return new CalendarPrivacyMail(
            $role,
            $role->user,
            array_values(array_intersect(CalendarPrivacy::FLAGS, $events->pluck('kinds')->flatten()->unique()->all())),
            (int) ($review?->hidden_at ? $review->hidden_count : 0),
            collect($syncs)->contains(fn ($sync) => $sync['paused']),
            $syncs[0]['provider'] ?? null,
        );
    }

    /** The owner's language, or English when theirs is not one of ours. */
    public static function locale(Role $role): string
    {
        $locale = $role->user?->language_code;

        return $locale && array_key_exists($locale, config('app.supported_languages')) ? $locale : 'en';
    }

    /** Mail goes nowhere on an install that has no mailer set up. */
    public static function canBeSent(): bool
    {
        return ! in_array(config('mail.default'), [null, '', 'log', 'array'], true) || config('app.is_testing');
    }
}
