<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Services\Newsletters\NewsletterSendGates;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Schedule a newsletter, once or as a repeat (docs/REFACTOR_PLAN.md, newsletters). Both doors
 * go through it; what differs between them is in ScheduleNewsletterInput.
 */
final class ScheduleNewsletter
{
    public function __construct(private NewsletterSendGates $gates) {}

    /**
     * @throws ValidationException for a time or a repeat the dialog could not have posted, as the
     *                             doors' own validate() did
     */
    public function handle(ScheduleNewsletterInput $input): NewsletterScheduled|NewsletterRefused
    {
        $newsletter = $input->newsletter;
        $role = $input->role;

        if ($refused = $this->gates->refusal($input->checks, $newsletter, $role, $input->user)) {
            return $refused;
        }

        $rules = ['scheduled_at' => 'required|date'];
        if ($input->offersRepeat) {
            $rules['repeat'] = 'nullable|in:'.implode(',', Newsletter::REPEAT_EVERY);
        }
        Validator::make($input->typed, $rules)->validate();

        $every = $input->offersRepeat ? (($input->typed['repeat'] ?? null) ?: null) : null;

        // A repeat runs on the schedule's clock, whoever sets it (Newsletter::repeatZone()), so
        // the time typed for one is read there; a single send is read in the person's own. A
        // newsletter that repeats now showed its time on the schedule's clock, and is read
        // there when its repeat is turned off too, or the send would move by the difference.
        $timezone = $input->offersRepeat && ($every || $newsletter->isRepeating())
            ? Newsletter::zoneOf($role)
            : $input->singleSendZone;
        $local = Carbon::parse($input->typed['scheduled_at'], $timezone);
        $scheduledAtUtc = $local->copy()->setTimezone('UTC');

        if ($scheduledAtUtc->lte(now())) {
            return new NewsletterRefused(NewsletterRefused::IN_PAST);
        }

        if (! $every) {
            // The platform's door never wrote the repeat: a platform newsletter has none.
            $newsletter->forceFill(['status' => 'scheduled', 'scheduled_at' => $scheduledAtUtc]
                + ($input->offersRepeat ? ['repeat' => null] : []))->save();

            return new NewsletterScheduled($local, null);
        }

        if ($newsletter->ab_test_id) {
            return new NewsletterRefused(NewsletterRefused::REPEAT_AB_TEST);
        }

        if ($over = $this->gates->repeatOverLimit($role, $this->gates->recipientCount($newsletter, $role), $every)) {
            return new NewsletterRefused(NewsletterRefused::REPEAT_TOO_BIG, $over);
        }

        // The anchor every run is counted from. Saving the dialog again with the time it shows
        // (the NEXT run) and the same cadence keeps the one already stored: a monthly anchor on
        // the 31st that shows Feb 28 must not become the 28th.
        $typed = $local->format('Y-m-d H:i');
        $stored = $newsletter->isRepeating() ? $newsletter->repeat : null;
        $shownNext = $stored ? $newsletter->scheduled_at->copy()->setTimezone($timezone)->format('Y-m-d H:i') : null;
        $anchor = $stored && $stored['every'] === $every && $shownNext === $typed ? $stored['at'] : $typed;

        $newsletter->forceFill([
            'status' => 'scheduled',
            'scheduled_at' => $scheduledAtUtc,
            'repeat' => ['every' => $every, 'at' => $anchor],
        ])->save();

        return new NewsletterScheduled($local, $every);
    }
}
