<?php

namespace App\Services\Admin;

use App\Models\UsageDaily;
use App\Support\LostTransaction;

class UsageTrackingService
{
    // Email operations
    const EMAIL_TICKET = 'email_ticket';

    const EMAIL_NEWSLETTER = 'email_newsletter';

    const EMAIL_GRAPHIC = 'email_graphic';

    const EMAIL_TEST = 'email_test';

    // Gemini AI operations
    const GEMINI_TRANSLATE = 'gemini_translate';

    const GEMINI_PARSE_EVENT = 'gemini_parse_event';

    const GEMINI_PARSE_PARTS = 'gemini_parse_parts';

    // A vendor map drafted from photos. Counted against the same daily AI allowance as an import
    // (ScheduleLimits::canMakeAiParseRequest()), once per photo, since a photo is what costs.
    const GEMINI_PARSE_VENDOR_MAP = 'gemini_parse_vendor_map';

    const GEMINI_BLOG = 'gemini_blog';

    const GEMINI_BLOG_TOPIC = 'gemini_blog_topic';

    const GEMINI_TRANSLATE_GROUPS = 'gemini_translate_groups';

    const GEMINI_TRANSLATE_FIELDS = 'gemini_translate_fields';

    const GEMINI_TRANSLATE_FIELD_OPTIONS = 'gemini_translate_field_options';

    const GEMINI_GENERATE_FLYER = 'gemini_generate_flyer';

    const GEMINI_GENERATE_STYLE = 'gemini_generate_style';

    const GEMINI_GENERATE_STYLE_IMAGE = 'gemini_generate_style_image';

    const GEMINI_GENERATE_SCHEDULE_DETAILS = 'gemini_generate_schedule_details';

    const GEMINI_GENERATE_EVENT_DETAILS = 'gemini_generate_event_details';

    const GEMINI_SUGGEST_EVENT_FAQS = 'gemini_suggest_event_faqs';

    // A flyer dropped on the homepage by somebody with no schedule yet, so counted under role 0.
    const GEMINI_READ_HOME_FLYER = 'gemini_read_home_flyer';

    // One call to the model for a visitor's setup request (App\Services\Setups), before there is a
    // schedule, so counted under role 0. What a whole request took is on its own row (model_use).
    const GEMINI_SETUP = 'gemini_setup';

    // YouTube
    const YOUTUBE_SEARCH = 'youtube_search';

    // Google Calendar operations
    const GCAL_CREATE = 'gcal_create';

    const GCAL_UPDATE = 'gcal_update';

    const GCAL_DELETE = 'gcal_delete';

    const GCAL_SYNC = 'gcal_sync';

    const GCAL_WEBHOOK = 'gcal_webhook';

    // Outlook / Microsoft Calendar operations
    const MSCAL_CREATE = 'mscal_create';

    const MSCAL_UPDATE = 'mscal_update';

    const MSCAL_DELETE = 'mscal_delete';

    const MSCAL_SYNC = 'mscal_sync';

    const MSCAL_WEBHOOK = 'mscal_webhook';

    // Stripe operations
    const STRIPE_ACCOUNT = 'stripe_account';

    const STRIPE_PAYMENT = 'stripe_payment';

    const STRIPE_SUBSCRIPTION = 'stripe_subscription';

    // A checkout that was attempted and threw. Counted rather than only logged, because
    // Log::error is not queryable and so a run of failed card attempts was indistinguishable
    // from nobody trying to buy - the two call for opposite responses.
    const STRIPE_SUBSCRIPTION_FAILED = 'stripe_subscription_failed';

    // Invoice Ninja operations
    const INVOICENINJA_CLIENT = 'invoiceninja_client';

    const INVOICENINJA_INVOICE = 'invoiceninja_invoice';

    const INVOICENINJA_PAYMENT_LINK = 'invoiceninja_payment_link';

    // CalDAV operations
    const CALDAV_SYNC = 'caldav_sync';

    // Push notifications
    const PUSH_NOTIFICATION = 'push_notification';

    // Event operations
    const EVENT_CREATE = 'event_create';

    // A schedule's newsletter sign-up and its challenge (RoleSubscriberController::refuse()):
    // passed, sent no answer, answer refused, or the honeypot filled. Counted because a refusal
    // leaves no row: these four say whether the captcha turns real people away or only bots.
    const SIGNUP_CAPTCHA_PASSED = 'signup_captcha_passed';

    const SIGNUP_CAPTCHA_NO_TOKEN = 'signup_captcha_no_token';

    const SIGNUP_CAPTCHA_REJECTED = 'signup_captcha_rejected';

    const SIGNUP_HONEYPOT = 'signup_honeypot';

    /**
     * Track a usage operation. Silently fails so tracking never disrupts actual operations.
     */
    public static function track(string $operation, int $roleId = 0): void
    {
        if (! config('app.hosted')) {
            return;
        }

        try {
            UsageDaily::record($operation, $roleId);
        } catch (\Exception $e) {
            // Tracking failures should never disrupt actual operations, and one that has rolled back
            // the transaction the caller is in already has.
            LostTransaction::rethrow($e);
        }
    }
}
