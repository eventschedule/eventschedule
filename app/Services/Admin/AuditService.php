<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Support\LostTransaction;

class AuditService
{
    // Auth actions
    const AUTH_LOGIN = 'auth.login';

    const AUTH_LOGIN_FAILED = 'auth.login_failed';

    const AUTH_LOGOUT = 'auth.logout';

    const AUTH_REGISTER = 'auth.register';

    const AUTH_PASSWORD_CHANGE = 'auth.password_change';

    const AUTH_PASSWORD_RESET = 'auth.password_reset';

    const AUTH_GOOGLE_LOGIN = 'auth.google_login';

    const AUTH_FACEBOOK_LOGIN = 'auth.facebook_login';

    const AUTH_2FA_ENABLED = 'auth.2fa_enabled';

    const AUTH_2FA_DISABLED = 'auth.2fa_disabled';

    // Profile actions
    const PROFILE_UPDATE = 'profile.update';

    const PROFILE_DELETE = 'profile.delete';

    // API actions
    const API_KEY_GENERATED = 'api.key_generated';

    const API_KEY_DISABLED = 'api.key_disabled';

    const API_AUTH_FAILED = 'api.auth_failed';

    const API_REGISTER = 'api.register';

    const API_LOGIN = 'api.login';

    // Schedule actions
    const SCHEDULE_CREATE = 'schedule.create';

    const SCHEDULE_UPDATE = 'schedule.update';

    const SCHEDULE_DELETE = 'schedule.delete';

    const SCHEDULE_MEMBER_ADD = 'schedule.member_add';

    // The link that gives an invited member a password, handed to whoever invited them (TeamInvites).
    const SCHEDULE_INVITE_LINK = 'schedule.invite_link';

    const SCHEDULE_MEMBER_REMOVE = 'schedule.member_remove';

    // A feed is an address somebody chose for the schedule to keep reading. Who added, changed
    // or removed one is recorded with the site and the kind, never the address: for a private
    // calendar the address is the credential, and this log is read by the whole team.
    const FEED_ADD = 'schedule.feed_add';

    const FEED_UPDATE = 'schedule.feed_update';

    const FEED_REMOVE = 'schedule.feed_remove';

    // Destructive, and often performed by someone outside the schedule it touches (a curator
    // clearing a broken video off an unclaimed act), so worth a trail.
    const SCHEDULE_VIDEO_REMOVE = 'schedule.video_remove';

    // Booking details (the Participants tab): clearing a participant's and removing a file from
    // one both destroy what a teammate may still need, so they leave a trail on the schedule.
    const PARTICIPANT_BOOKING_CLEAR = 'schedule.participant_booking_clear';

    const PARTICIPANT_FILE_REMOVE = 'schedule.participant_file_remove';

    // Remove from past events on the Participants tab: one entry for the whole run, with counts.
    const PARTICIPANTS_REMOVE_PAST = 'schedule.participants_remove_past';

    // Ownership handover. The accept entry is logged against the RECIPIENT, who is the one
    // who acted; its metadata carries the user_id it came from, so the trail reads in both
    // directions on a schedule that has changed hands more than once.
    const SCHEDULE_TRANSFER_INITIATE = 'schedule.transfer_initiate';

    const SCHEDULE_TRANSFER_ACCEPT = 'schedule.transfer_accept';

    const SCHEDULE_TRANSFER_DECLINE = 'schedule.transfer_decline';

    const SCHEDULE_TRANSFER_CANCEL = 'schedule.transfer_cancel';

    // An ownerless placeholder gaining a real owner. Separate from the transfer family: nobody
    // handed this over, so there is no counterparty and no invitation to correlate it with.
    const SCHEDULE_CLAIM = 'schedule.claim';

    // Somebody said a placeholder created about them is not theirs. Two outcomes, one for each
    // half of the same question: TAKEDOWN is the page actually coming down, after they proved they
    // hold the contact on it; TAKEDOWN_REQUESTED is the request being passed to the schedule that
    // created the row, because there was nothing to prove control of.
    const SCHEDULE_TAKEDOWN = 'schedule.takedown';

    const SCHEDULE_TAKEDOWN_REQUESTED = 'schedule.takedown_requested';

    // The shared notification address (NotificationEmailService). CONFIRMED and REMOVED are
    // acted on from the mailbox itself, with no signed-in user, so they log a null user_id.
    const SCHEDULE_NOTIFICATION_EMAIL_SENT = 'schedule.notification_email_sent';

    const SCHEDULE_NOTIFICATION_EMAIL_CONFIRMED = 'schedule.notification_email_confirmed';

    const SCHEDULE_NOTIFICATION_EMAIL_REMOVED = 'schedule.notification_email_removed';

    // Event actions
    const EVENT_CREATE = 'event.create';

    const EVENT_UPDATE = 'event.update';

    const EVENT_DELETE = 'event.delete';

    const EVENT_ACCEPT = 'event.accept';

    const EVENT_DECLINE = 'event.decline';

    const EVENT_PUBLISH = 'event.publish';

    const EVENT_CANCEL = 'event.cancel';

    const EVENT_RESTORE = 'event.restore';

    const EVENT_GIVE_RIGHTS = 'event.give_rights';

    // Sales actions
    const SALE_CHECKOUT = 'sale.checkout';

    const SALE_PAID = 'sale.paid';

    const SALE_CANCEL = 'sale.cancel';

    const SALE_REFUND = 'sale.refund';

    const SALE_CHECKIN = 'sale.checkin';

    const SALE_EXPIRED = 'sale.expired';

    // Installment plan actions. Prefixed `sale.` on purpose: RoleAdminController::auditLog() scopes a
    // schedule owner's log to `sale.%` rows carrying an `event_id:<id>` metadata suffix, so any
    // other prefix would be invisible to the organizer whose buyer was just charged.
    const SALE_INSTALLMENT_PAID = 'sale.installment_paid';

    const SALE_INSTALLMENT_FAILED = 'sale.installment_failed';

    // Box office seat actions. Prefixed `sale.` for the reason given above: RoleAdminController's
    // organizer log only surfaces `sale.%` rows carrying an `event_id:<id>` metadata suffix, and
    // "who released whose seat" is exactly the question a schedule owner asks after a refund
    // dispute. Nothing recorded any of these before - neither the controller nor the service
    // wrote an audit row for block, unblock, release, exchange or a counter booking.
    const SALE_SEAT_BLOCKED = 'sale.seat_blocked';

    const SALE_SEAT_UNBLOCKED = 'sale.seat_unblocked';

    const SALE_SEAT_RELEASED = 'sale.seat_released';

    const SALE_SEAT_EXCHANGED = 'sale.seat_exchanged';

    const SALE_SEAT_BOOKED = 'sale.seat_booked';

    // Gift card actions
    const GIFT_CARD_CREATED = 'gift_card.created';

    const GIFT_CARD_PAID = 'gift_card.paid';

    const GIFT_CARD_CANCELLED = 'gift_card.cancelled';

    const GIFT_CARD_REFUNDED = 'gift_card.refunded';

    // Admin actions
    // Generic admin edit, used by the amount-mismatch review queue. Referenced by name before it
    // existed, which made every one of those actions fatal on an undefined constant.
    const ADMIN_UPDATE = 'admin.update';

    const ADMIN_PLAN_UPDATE = 'admin.plan_update';

    const ADMIN_EMAIL_VERIFY = 'admin.email_verify';

    const ADMIN_PHONE_VERIFY = 'admin.phone_verify';

    const ADMIN_QUEUE_ACTION = 'admin.queue_action';

    const ADMIN_PASSWORD_CONFIRMED = 'admin.password_confirmed';

    const ADMIN_PASSWORD_FAILED = 'admin.password_failed';

    const ADMIN_SESSION_CHANGED = 'admin.session_changed';

    const ADMIN_BOOST_CREDIT = 'admin.boost_credit';

    const ADMIN_BOOST_LIMIT = 'admin.boost_limit';

    const ADMIN_SETTINGS_UPDATE = 'admin.settings_update';

    const ADMIN_LEGAL_UPDATE = 'admin.legal_update';

    const ADMIN_TRANSLATIONS_UPDATE = 'admin.translations_update';

    const ADMIN_TRANSLATIONS_REVERT = 'admin.translations_revert';

    const ADMIN_TRANSLATIONS_SHARE = 'admin.translations_share';

    const ADMIN_TRANSLATIONS_AUTO_SHARE = 'admin.translations_auto_share';

    const ADMIN_TRANSLATION_SUGGESTION_APPROVE = 'admin.translation_suggestion_approve';

    const ADMIN_TRANSLATION_SUGGESTION_REJECT = 'admin.translation_suggestion_reject';

    const ADMIN_FEDERATION_APPROVE = 'admin.federation_approve';

    const ADMIN_FEDERATION_SUSPEND = 'admin.federation_suspend';

    const ADMIN_FEDERATION_DELETE = 'admin.federation_delete';

    const ADMIN_FEDERATION_ACCEPT_ADDRESS = 'admin.federation_accept_address';

    const ADMIN_FEDERATION_CLEAR_FLAG = 'admin.federation_clear_flag';

    const ADMIN_FEDERATION_BLOCK_EVENT = 'admin.federation_block_event';

    const ADMIN_DISCOVERY_HIDE_SCHEDULE = 'admin.discovery_hide_schedule';

    const ADMIN_FEDERATION_WELCOME = 'admin.federation_welcome';

    const ADMIN_DOMAIN_REPROVISION = 'admin.domain_reprovision';

    const ADMIN_DOMAIN_REMOVE = 'admin.domain_remove';

    const ADMIN_SCHEDULE_DELETE = 'admin.schedule_delete';

    const ADMIN_SCHEDULE_RESTORE = 'admin.schedule_restore';

    const ADMIN_SCHEDULE_UPDATE = 'admin.schedule_update';

    // An operator shutting an account out, and letting it back in (AccountBlockService), and
    // the list of what new accounts are refused for (Blocklist, /admin/blocked).
    const ADMIN_ACCOUNT_BLOCK = 'admin.account_block';

    const ADMIN_ACCOUNT_UNBLOCK = 'admin.account_unblock';

    const ADMIN_BLOCKLIST_ADD = 'admin.blocklist_add';

    const ADMIN_BLOCKLIST_REMOVE = 'admin.blocklist_remove';

    // An account a watched word turned up for, marked not spam and flagged again (SpamWatch).
    const ADMIN_SPAM_CLEAR = 'admin.spam_clear';

    const ADMIN_SPAM_UNCLEAR = 'admin.spam_unclear';

    // Email sending paused on an account and let back on, and a newsletter held for review
    // approved or sent back (AudienceMailGuard, /admin/mail-review). A pause the app made itself
    // (a watched word, a shared card) is logged with no user.
    const MAIL_PAUSED = 'admin.mail_paused';

    const MAIL_ENABLED = 'admin.mail_enabled';

    const MAIL_KEPT_PAUSED = 'admin.mail_kept_paused';

    const MAIL_FLAGGED = 'admin.mail_flagged';

    const MAIL_ACCESS_REQUESTED = 'admin.mail_access_requested';

    const NEWSLETTER_HELD = 'admin.newsletter_held';

    const NEWSLETTER_APPROVED = 'admin.newsletter_approved';

    const NEWSLETTER_REJECTED = 'admin.newsletter_rejected';

    // A schedule that looks like somebody's private calendar, published by a calendar sync
    // (/admin/private-calendars), and the placeholder venues imports made out of meeting links.
    const ADMIN_CALENDAR_PRIVACY_HIDE = 'admin.calendar_privacy_hide';

    const ADMIN_CALENDAR_PRIVACY_PUT_BACK = 'admin.calendar_privacy_put_back';

    const ADMIN_CALENDAR_PRIVACY_PAUSE = 'admin.calendar_privacy_pause';

    const ADMIN_CALENDAR_PRIVACY_RESUME = 'admin.calendar_privacy_resume';

    const ADMIN_CALENDAR_PRIVACY_EMAIL = 'admin.calendar_privacy_email';

    const ADMIN_CALENDAR_PRIVACY_REVIEWED = 'admin.calendar_privacy_reviewed';

    const ADMIN_CALENDAR_PRIVACY_VENUE_REMOVED = 'admin.calendar_privacy_venue_removed';

    const ADMIN_GRANT = 'admin.grant';

    const ADMIN_REVOKE = 'admin.revoke';

    // A pull of the growth payload by app:pull-growth (GrowthDataController). No user: the caller
    // is identified by the bearer token, and new_values carries its real IP and the build cost.
    const ADMIN_GROWTH_DATA_PULL = 'admin.growth_data_pull';

    // Subscription actions
    const SUBSCRIPTION_CREATE = 'subscription.create';

    const SUBSCRIPTION_SWAP = 'subscription.swap';

    const SUBSCRIPTION_CANCEL = 'subscription.cancel';

    const SUBSCRIPTION_RESUME = 'subscription.resume';

    // "End trial and start paying now" (SubscriptionController::endTrial()).
    const SUBSCRIPTION_END_TRIAL = 'subscription.end_trial';

    const TICKET_TRIAL_START = 'subscription.ticket_trial_start';

    // Boost actions
    const BOOST_CREATE = 'boost.create';

    const BOOST_PAUSE = 'boost.pause';

    const BOOST_RESUME = 'boost.resume';

    const BOOST_CANCEL = 'boost.cancel';

    // Boost partner actions (a partner's own Page and ad account; BoostPartnerService)
    const BOOST_PARTNER_SUBMIT = 'boost.partner.submit';

    const BOOST_PARTNER_EDIT = 'boost.partner.edit';

    const BOOST_PARTNER_APPROVE = 'boost.partner.approve';

    const BOOST_PARTNER_DECLINE = 'boost.partner.decline';

    const BOOST_PARTNER_PAYMENT = 'boost.partner.payment';

    const BOOST_PARTNER_PAYMENT_WITHDRAWN = 'boost.partner.payment_withdrawn';

    const BOOST_PARTNER_STOP = 'boost.partner.stop';

    const BOOST_PARTNER_LAUNCH = 'boost.partner.launch';

    const BOOST_PARTNER_ENABLE = 'boost.partner.enable';

    const BOOST_PARTNER_CONNECT = 'boost.partner.connect';

    const BOOST_PARTNER_CONFIRM = 'boost.partner.confirm';

    const BOOST_PARTNER_DISCONNECT = 'boost.partner.disconnect';

    // On-network promotion actions
    const PROMO_CREATE = 'promo.create';

    const PROMO_APPROVE = 'promo.approve';

    const PROMO_REJECT = 'promo.reject';

    // Webhook actions
    const WEBHOOK_CREATE = 'webhook.create';

    const WEBHOOK_UPDATE = 'webhook.update';

    const WEBHOOK_DELETE = 'webhook.delete';

    const WEBHOOK_TOGGLE = 'webhook.toggle';

    const WEBHOOK_REGENERATE_SECRET = 'webhook.regenerate_secret';

    // Google Calendar actions
    const GOOGLE_CALENDAR_CONNECT = 'google_calendar.connect';

    const GOOGLE_CALENDAR_DISCONNECT = 'google_calendar.disconnect';

    const GOOGLE_CALENDAR_SYNC = 'google_calendar.sync';

    const GOOGLE_CALENDAR_MEMBER_SYNC = 'google_calendar.member_sync';

    // Outlook / Microsoft Calendar actions
    const MICROSOFT_CALENDAR_CONNECT = 'microsoft_calendar.connect';

    const MICROSOFT_CALENDAR_DISCONNECT = 'microsoft_calendar.disconnect';

    const MICROSOFT_CALENDAR_SYNC = 'microsoft_calendar.sync';

    // Payment actions
    const STRIPE_LINK = 'stripe.link';

    const STRIPE_UNLINK = 'stripe.unlink';

    /**
     * Sensitive fields that should be stripped from logged values.
     */
    private static array $sensitiveFields = [
        'password',
        'current_password',
        'password_confirmation',
        'token',
        'secret',
        'api_key',
        'google_token',
        'google_refresh_token',
        'facebook_token',
        'stripe_account_id',
        'payfast_merchant_key',
        'payfast_passphrase',
        // The client id and the webhook id are identifiers, not secrets, so they stay readable.
        'paypal_client_secret',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Log an audit event. Silently fails so auditing never disrupts actual operations, but for a
     * deadlock inside the caller's transaction, which has already undone them (LostTransaction).
     *
     * Returns the row (null when logging failed) for the rare caller that records an outcome
     * onto it afterwards - see GrowthDataController, which logs before a long build so a pull
     * that dies is still on record.
     */
    public static function log(
        string $action,
        ?int $userId = null,
        ?string $modelType = null,
        ?int $modelId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $metadata = null,
    ): ?AuditLog {
        try {
            return AuditLog::create([
                'user_id' => $userId,
                'action' => $action,
                'model_type' => $modelType,
                'model_id' => $modelId,
                'old_values' => $oldValues ? self::filterSensitive($oldValues) : null,
                'new_values' => $newValues ? self::filterSensitive($newValues) : null,
                'ip_address' => request()->ip() ?? '0.0.0.0',
                'user_agent' => substr((string) request()->userAgent(), 0, 512),
                'metadata' => $metadata,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Except when it has rolled back the transaction the caller is in.
            LostTransaction::rethrow($e);

            \Log::warning('Audit logging failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Strip sensitive fields from values before logging.
     */
    private static function filterSensitive(array $values): array
    {
        foreach (self::$sensitiveFields as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] = '[REDACTED]';
            }
        }

        return $values;
    }
}
