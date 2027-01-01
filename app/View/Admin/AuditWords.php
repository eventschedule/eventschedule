<?php

namespace App\View\Admin;

/**
 * What an entry of the audit log says in words, for a schedule's log and the operator's. An action with no
 * words here is null, and the page shows its own name.
 */
class AuditWords
{
    public static function of(string $action): ?string
    {
        return match ($action) {
            'event.create' => __('messages.audit_event_created'),
            'event.update' => __('messages.audit_event_updated'),
            'event.delete' => __('messages.audit_event_deleted'),
            'event.accept' => __('messages.audit_event_accepted'),
            'event.decline' => __('messages.audit_event_declined'),
            'event.publish' => __('messages.audit_event_published'),
            'schedule.create' => __('messages.audit_schedule_created'),
            'schedule.update' => __('messages.audit_schedule_updated'),
            'schedule.delete' => __('messages.audit_schedule_deleted'),
            'schedule.member_add' => __('messages.audit_member_added'),
            'schedule.member_remove' => __('messages.audit_member_removed'),
            'schedule.invite_link' => __('messages.audit_invite_link_made'),
            'schedule.feed_add' => __('messages.audit_feed_added'),
            'schedule.feed_update' => __('messages.audit_feed_updated'),
            'schedule.feed_remove' => __('messages.audit_feed_removed'),
            'schedule.video_remove' => __('messages.audit_video_removed'),
            'schedule.participant_booking_clear' => __('messages.audit_participant_booking_cleared'),
            'schedule.participant_file_remove' => __('messages.audit_participant_file_removed'),
            'schedule.participants_remove_past' => __('messages.audit_participants_removed_from_past'),
            'schedule.transfer_initiate' => __('messages.audit_transfer_initiated'),
            'schedule.transfer_accept' => __('messages.audit_transfer_accepted'),
            'schedule.transfer_decline' => __('messages.audit_transfer_declined'),
            'schedule.transfer_cancel' => __('messages.audit_transfer_cancelled'),
            'subscription.create' => __('messages.audit_subscription_created'),
            'subscription.swap' => __('messages.audit_subscription_changed'),
            'subscription.cancel' => __('messages.audit_subscription_cancelled'),
            'subscription.resume' => __('messages.audit_subscription_resumed'),
            'subscription.ticket_trial_start' => __('messages.audit_ticket_trial_started'),
            'boost.create' => __('messages.audit_boost_created'),
            'boost.pause' => __('messages.audit_boost_paused'),
            'boost.resume' => __('messages.audit_boost_resumed'),
            'boost.cancel' => __('messages.audit_boost_cancelled'),
            'sale.checkout' => __('messages.checkout'),
            'sale.paid' => __('messages.paid'),
            'sale.cancel' => __('messages.cancelled'),
            'sale.refund' => __('messages.refunded'),
            'sale.checkin' => __('messages.checked_in'),
            'sale.expired' => __('messages.expired'),
            'sale.installment_paid' => __('messages.audit_installment_paid'),
            'sale.installment_failed' => __('messages.audit_installment_failed'),
            'sale.seat_blocked' => __('messages.audit_seat_blocked'),
            'sale.seat_unblocked' => __('messages.audit_seat_unblocked'),
            'sale.seat_released' => __('messages.audit_seat_released'),
            'sale.seat_exchanged' => __('messages.audit_seat_exchanged'),
            'sale.seat_booked' => __('messages.audit_seat_booked'),
            'event.cancel' => __('messages.audit_event_cancel'),
            'auth.login' => __('messages.audit_auth_login'),
            'auth.login_failed' => __('messages.audit_auth_login_failed'),
            'auth.logout' => __('messages.audit_auth_logout'),
            'auth.register' => __('messages.audit_auth_register'),
            'auth.password_change' => __('messages.audit_auth_password_change'),
            'auth.password_reset' => __('messages.audit_auth_password_reset'),
            'profile.update' => __('messages.audit_profile_update'),
            'admin.password_confirmed' => __('messages.audit_admin_password_confirmed'),
            'admin.password_failed' => __('messages.audit_admin_password_failed'),
            'admin.settings_update' => __('messages.audit_admin_settings_update'),
            default => null,
        };
    }
}
