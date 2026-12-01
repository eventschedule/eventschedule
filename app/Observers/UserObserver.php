<?php

namespace App\Observers;

use App\Models\SubscriptionCancellation;
use App\Models\User;
use App\Utils\PhoneUtils;

/**
 * User's model hooks, moved verbatim from User::boot() (REFACTOR_PLAN.md rule 5(f), P16), one
 * method per closure: boot() registered one `saving`, one `updating` and one `deleted` closure.
 * Registered by #[ObservedBy] on User, which Eloquent runs as soon as the model has booted, so each
 * listener still registers when the closures did, one listener per model event, and nothing can
 * trade places with another. saveQuietly() and withoutEvents() skip these exactly as they skipped
 * the closures. UserHooksCharacterizationTest holds each behaviour.
 */
class UserObserver
{
    public function saving(User $model): void
    {
        $model->email = strtolower($model->email);
        if ($model->phone) {
            $model->phone = PhoneUtils::normalize($model->phone);
        }
        if (! config('app.hosted') && $model->isDirty('phone')) {
            $model->phone_verified_at = $model->phone ? now() : null;
        }
    }

    public function updating(User $user): void
    {
        if ($user->isDirty('email') && (config('app.hosted'))) {
            $user->email_verified_at = null;
            $user->sendEmailVerificationNotification();
        }

        if ($user->isDirty('phone') && config('app.hosted')) {
            $user->phone_verified_at = null;
        }
    }

    // A cancellation comment is free text someone wrote about leaving. It outlives the
    // account otherwise (subscription_cancellations.user_id has no foreign key, so the row
    // stays for the churn count), so the words go with the person. The row and its reason
    // are kept: they are counts, not personal data.
    public function deleted(User $user): void
    {
        SubscriptionCancellation::where('user_id', $user->id)->update(['comment' => null]);
    }
}
