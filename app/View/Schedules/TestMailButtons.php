<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Models\User;

/**
 * What the schedule form's two test mail buttons start from (resources/js/pages/role-edit/test-mail.js):
 * "Send test email" under Integrations > Email settings and "Send test feedback email" under
 * Engagement > Feedback. Each posts to the schedule's own address, which a schedule not saved yet does
 * not have, so both addresses are null there and neither button does anything.
 */
final class TestMailButtons
{
    public function __construct(private Role $role, private User $viewer) {}

    /** @return array<string, mixed> */
    public function setup(): array
    {
        $saved = $this->role->exists && $this->role->subdomain;

        return [
            'testEmailUrl' => $saved ? route('role.test_email', ['subdomain' => $this->role->subdomain]) : null,
            'testFeedbackUrl' => $saved ? route('role.test_feedback_email', ['subdomain' => $this->role->subdomain]) : null,
            'csrfToken' => csrf_token(),
            // The feedback mail goes to the person signed in, and the question names them.
            'feedbackTestConfirm' => __('messages.feedback_test_confirm', ['email' => $this->viewer->email]),
            't' => [
                'please_enter_from_address_u' => __('messages.please_enter_from_address'),
                'invalid_email_address_u' => __('messages.invalid_email_address'),
                'sending_u' => __('messages.sending'),
                'send_test_email_u' => __('messages.send_test_email'),
                'test_email_sent_u' => __('messages.test_email_sent'),
                'failed_to_send_test_email_u' => __('messages.failed_to_send_test_email'),
                'test_email_failed' => __('messages.test_email_failed'),
            ],
        ];
    }
}
