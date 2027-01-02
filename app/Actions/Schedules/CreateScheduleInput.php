<?php

namespace App\Actions\Schedules;

use App\Models\User;

/**
 * What CreateSchedule is asked to make (docs/REFACTOR_PLAN.md 6.2, "An Action's input"). The form
 * builds it in RoleCreateRequest::toInput(), the API in ApiScheduleController::scheduleFields().
 *
 * $form is the schedule's fields as the door gives them: what fill() takes, bar the columns only
 * the server writes, and what the new-schedule page's own sections read (the list wording, the
 * Google sync direction, a custom background, the default curators, the import addresses and
 * options, the booking form, the sub-schedules, the pictures, Aurora). The API's holds only the
 * fields it accepts and the defaults it fills in, so none of those sections runs for it.
 *
 * The other fields are what the two doors did differently when they became one Action, each named
 * for what it decides (CreateSchedule's docblock lists them).
 */
final readonly class CreateScheduleInput
{
    public function __construct(
        /** Who makes it: the owner of the new schedule. */
        public User $user,
        public ScheduleForm $form,
        /** "Offer a second language" (translation_enabled); off, the target is the schedule's own language. Both doors set it: the new-schedule page and the API have no switch, so off. Null keeps the model's default target (English). */
        public ?bool $translationEnabled = null,
        /** The address claimed on the homepage, carried through sign-up in the session (signup_schedule_name); null when there is none. */
        public mixed $signupScheduleName = null,
        /** Made on the new-schedule page while onboarding: the name the account claimed may stand in for the session's, the account's pending choice is cleared, and a first schedule starts the setup guide. */
        public bool $onboarding = false,
        /** A guest-submit visit is under way (session pending_request): a first schedule does not start the setup guide. */
        public bool $pendingRequest = false,
        /** An Aurora the door picked (Aurora::randomStart()), saved once the row has its id; the form posts its own instead (aurora_submitted). */
        public ?array $auroraStart = null,
        /** While testing (config app.is_testing) the schedule is made Enterprise, as the form's always was; the API's starts on Free. */
        public bool $enterpriseWhileTesting = false,
        /** Made for somebody by App\Actions\Setups\ApplySetup, who has not seen it: its contact is not verified, whatever the account's is, so nobody but its team can open it, and no mail asks them to verify it. PutLive does both halves. */
        public bool $heldBack = false,
    ) {}
}
