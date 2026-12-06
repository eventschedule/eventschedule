<?php

return [
    'email_daily_limit' => (int) env('USAGE_EMAIL_DAILY_LIMIT', 500),
    'ai_daily_limit' => (int) env('USAGE_AI_DAILY_LIMIT', 200),
    'gcal_daily_limit' => (int) env('USAGE_GCAL_DAILY_LIMIT', 1000),
    'stripe_daily_limit' => (int) env('USAGE_STRIPE_DAILY_LIMIT', 500),
    'invoice_ninja_daily_limit' => (int) env('USAGE_INVOICE_NINJA_DAILY_LIMIT', 200),
    'caldav_daily_limit' => (int) env('USAGE_CALDAV_DAILY_LIMIT', 500),
    'stuck_translation_attempts' => (int) env('USAGE_STUCK_THRESHOLD', 3),

    // How long app:translate may run before it stops cleanly. It is invoked from a web request
    // (AppController::translateData), so it has to finish inside the cron lock and inside whatever
    // PHP-FPM / nginx allow. 0 disables the budget, which is the default for single-schedule runs.
    'translation_max_seconds' => (int) env('USAGE_TRANSLATION_MAX_SECONDS', 240),

    // A row that hit stuck_translation_attempts consecutive failures is retried once this long
    // after its last attempt, so a transient Gemini outage or quota window cannot freeze a
    // schedule permanently. Spend stays bounded at one retry per row per window.
    'translation_retry_after_hours' => (int) env('USAGE_TRANSLATION_RETRY_HOURS', 24),
    'ai_image_daily_limit_trial' => (int) env('AI_IMAGE_DAILY_LIMIT_TRIAL', 3),
    'ai_image_daily_limit_paid' => (int) env('AI_IMAGE_DAILY_LIMIT_PAID', 10),
    'ai_parse_daily_limit_pro' => (int) env('AI_PARSE_DAILY_LIMIT_PRO', 50),
    'ai_parse_daily_limit_enterprise' => (int) env('AI_PARSE_DAILY_LIMIT_ENTERPRISE', 100),
    'ai_agenda_daily_limit_enterprise' => (int) env('AI_AGENDA_DAILY_LIMIT_ENTERPRISE', 10),
    'ai_content_daily_limit_enterprise' => (int) env('AI_CONTENT_DAILY_LIMIT_ENTERPRISE', 50),

    // Anti-abuse caps on how many events a single schedule / user may create per day (hosted only).
    // Generous enough that no legitimate organizer is affected, low enough that mass abuse is stopped.
    'event_create_daily_limit_trial' => (int) env('EVENT_CREATE_DAILY_LIMIT_TRIAL', 100),
    'event_create_daily_limit_pro' => (int) env('EVENT_CREATE_DAILY_LIMIT_PRO', 500),
    'event_create_daily_limit_enterprise' => (int) env('EVENT_CREATE_DAILY_LIMIT_ENTERPRISE', 1000),
    'event_create_user_daily_limit_trial' => (int) env('EVENT_CREATE_USER_DAILY_LIMIT_TRIAL', 300),
    'event_create_user_daily_limit_pro' => (int) env('EVENT_CREATE_USER_DAILY_LIMIT_PRO', 1500),
    'event_create_user_daily_limit_enterprise' => (int) env('EVENT_CREATE_USER_DAILY_LIMIT_ENTERPRISE', 3000),

    // Free-plan allowance (hosted only; every paid plan, selfhost and the demo are unlimited).
    // Unlike the anti-abuse caps above this is a product limit, so there is only a _free variant:
    // appointmentTypeLimit() returns null for every other tier before any counting happens.
    // Neither money gate is metered: paid TICKET selling is gated in Event::canSellPaidTickets()
    // and charging for an APPOINTMENT in AppointmentType::canTakePayment(), by plan rather than by a
    // number here. Advanced scheduling is gated the same way, in AppointmentTypeController::fill().
    'appointment_type_limit_free' => (int) env('APPOINTMENT_TYPE_LIMIT_FREE', 1),

    // Ceiling on each row table in the growth payload (/admin/growth and app:pull-growth). Hitting
    // it is reported in meta.truncated rather than silently shortening the table. `?:` because a
    // blank variable would otherwise cast to 0 and cap every table at one row.
    // A newer sender's newsletter to more than this many people is held for an operator's review
    // (App\Services\Audience\AudienceMailGuard). Hosted, through the platform's mail only.
    'newsletter_review_threshold' => (int) (env('NEWSLETTER_REVIEW_THRESHOLD') ?: 10),

    'growth_row_cap' => (int) (env('GROWTH_ROW_CAP') ?: 20000),

    // Accounts one onboarding-nudge run may reach. A cap on PEOPLE for the whole run, not on
    // each stage query: per stage, the overflow from stage 3 fell into the stage 2 query in the
    // same run and those accounts received the entire sequence within hours.
    //
    // `?:` not a default argument, for the reason spelled out below: an EMPTY value in .env
    // yields '' and (int) '' is 0. Both nudge commands floor the result with max(1, ...), so a
    // blank var would not disable the run - it would drain the queue one nudge at a time, which
    // is far harder to notice than a stop.
    'onboarding_nudge_batch' => (int) (env('ONBOARDING_NUDGE_BATCH') ?: 500),

    // Activation nudges are per SCHEDULE and every trigger is bounded at both ends, so a run
    // is small by construction. The lower ceiling is deliberate anyway: these reach people who
    // are already using the app, where a burst of mail costs more than a slow drain.
    'activation_nudge_batch' => (int) (env('ACTIVATION_NUDGE_BATCH') ?: 200),

    // Weekly owner digests per run (one per owner). A run that stops here leaves the rest due on
    // the next one, since the claim is per ISO week.
    'owner_digest_batch' => (int) (env('OWNER_DIGEST_BATCH') ?: 500),

    // Audience mail (newsletters, and automatic event announcements) from a schedule that has
    // neither its own SMTP nor an SMS-verified owner still goes out on the PLATFORM mailer, so the
    // platform carries the reputation. Rather than refusing outright - which is what the newsletter
    // does today, and very likely why 4 of 671 schedules have ever used it - allow a small audience
    // and ask for verification above it. See ScheduleLimits::canSendAudienceMail().
    // `?:` not a default argument: an EMPTY value in .env yields '' and (int) '' is 0, which would
    // silently block every unverified send rather than falling back.
    'audience_mail_unverified_max_recipients' => (int) (env('AUDIENCE_MAIL_UNVERIFIED_MAX_RECIPIENTS') ?: 50),

    // Automatic new-event announcements (App\Console\Commands\SendEventAnnouncements).
    //
    // The cadence floor is what makes subscription_confirm_cadence true - the confirmation email
    // promises "at most one email every few days", so a schedule cannot announce again inside
    // this window however much it publishes. The batch ceiling drains a backlog over several
    // runs rather than in one burst, exactly as activation_nudge_batch does.
    //
    // `?:` not a default argument: an EMPTY value in .env yields '' and (int) '' is 0, which
    // max(1, ...) would then floor to an hourly mailshot rather than the intended default.
    'audience_announcement_min_hours' => (int) (env('AUDIENCE_ANNOUNCEMENT_MIN_HOURS') ?: 72),
    'audience_announcement_batch' => (int) (env('AUDIENCE_ANNOUNCEMENT_BATCH') ?: 100),

    // The ceiling that actually bounds outbound mail. audience_announcement_batch counts
    // SCHEDULES, so one schedule with a large confirmed audience is a single tick against it and
    // its whole list against the platform's sending reputation. A run stops once it has queued
    // this many messages; the rest of the schedules keep their watermark and go out next run.
    // `?:` for the same reason as its neighbours: an empty value in .env is (int) '' === 0.
    'audience_announcement_recipient_batch' => (int) (env('AUDIENCE_ANNOUNCEMENT_RECIPIENT_BATCH') ?: 2000),

    // How many talent/venue schedules one curator may pull events from, and how many
    // event links a single reconcile pass may write. Hitting the batch ceiling is logged
    // and the remainder is picked up by the next run rather than dropped.
    'curator_source_limit' => (int) env('CURATOR_SOURCE_LIMIT', 100),
    'curator_source_batch' => (int) env('CURATOR_SOURCE_BATCH', 50000),

    // Event-interest sends. How many hours before an occurrence the reminder goes out, and the
    // ceiling on messages one run may queue - counted in RECIPIENTS, for the same reason
    // audience_announcement_recipient_batch is: an event-shaped ceiling would let one event with a
    // large interest list spend the platform's whole sending reputation as a single tick.
    //
    // `?:` not a default argument, matching its neighbours: an EMPTY value in .env yields '' and
    // (int) '' is 0, which would turn the reminder into "send at the moment the event starts".
    'event_interest_reminder_hours' => (int) (env('EVENT_INTEREST_REMINDER_HOURS') ?: 48),
    'event_interest_recipient_batch' => (int) (env('EVENT_INTEREST_RECIPIENT_BATCH') ?: 2000),

    // How long a "tickets are on sale" row stays live. An occurrence that has passed is excluded
    // from the window by date, but a DATELESS event never ages out that way, and a row nothing can
    // ever satisfy must not occupy the window for ever - see the starvation guard in
    // SendEventInterestMail::candidates().
    'event_interest_tickets_max_age_days' => (int) (env('EVENT_INTEREST_TICKETS_MAX_AGE_DAYS') ?: 180),

    // Ticket reminders (app:send-ticket-reminders): the ceiling on reminders one run may queue,
    // counted in recipients for the same reason as the interest batch above. What is not sent this
    // run is picked up by the next one, an hour later.
    'ticket_reminder_recipient_batch' => (int) (env('TICKET_REMINDER_RECIPIENT_BATCH') ?: 2000),

    // The operator's switch for the whole install: false stops every ticket reminder, whatever each
    // schedule has chosen. On unless set to false.
    // An EMPTY value is on, as everywhere in this file: only an explicit false stops them.
    'ticket_reminders_enabled' => in_array(env('TICKET_REMINDERS'), [null, ''], true)
        || (filter_var(env('TICKET_REMINDERS'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true),
];
