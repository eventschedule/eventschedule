<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the schedule form's Feedback row starts from (Engagement > Feedback in role/edit.blade.php,
 * resources/js/pages/role-edit/feedback.js): whether it can be used at all (Pro, and on hosted with email
 * settings of the schedule's own), whether what goes with the switch is drawn, and how the line under the
 * delay reads, with `__TIME__` where the script puts the time.
 */
final class FeedbackEditor
{
    public function __construct(private Role $role) {}

    /** On hosted, feedback mail goes out through the schedule's own mail server only. */
    public function needsEmailSettings(): bool
    {
        return config('app.hosted') && ! $this->role->hasEmailSettings();
    }

    public function disabled(): bool
    {
        return $this->needsEmailSettings() || ! $this->role->isPro();
    }

    /** The delay, Show publicly and the test button go with the switch, after a refused save too. */
    public function shown(): bool
    {
        return (old('feedback_enabled') ?? $this->role->feedback_enabled) && ! $this->disabled();
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        return [
            'feedbackDisabled' => $this->disabled(),
            'feedbackDelayHint' => __('messages.feedback_delay_hint', ['time' => '__TIME__']),
        ];
    }
}
