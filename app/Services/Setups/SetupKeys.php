<?php

namespace App\Services\Setups;

/**
 * Every word of ours a setup request's `result` may hold, as keys: what a page prints is from the
 * language files by these, never a sentence a model wrote. A model picks from YOU and TOPICS; the rest
 * is decided in code. A key added here needs its words in every language.
 */
final class SetupKeys
{
    /** What happened, in this order, each written when it has (result.steps; `n` where there is a number). */
    public const STEPS = ['screened', 'read', 'checked', 'schedule', 'look', 'parts', 'events', 'signup', 'pictures', 'requests'];

    /**
     * What we guessed, changed or left out, for the person to look at (result.check; `ref` names the
     * part of the setup, `value` is a checked value of it, or null).
     */
    public const CHECKS = [
        'no_name',          // they gave no name: a plain one stands there
        'timezone',         // value: the time zone we took
        'currency',         // value: the currency we took, where they named none
        'no_currency',      // value: the currency they named, which the app does not have: the price was left out
        'last_week',        // "the last Sunday" is set to the fourth: the app has no "last"
        'no_time',          // no time given: stays a draft until they set one
        'no_date',          // value: the name of an event left out, because no day was given
        'past',             // value: the name of an event left out, because its day is over
        'too_many_events',  // n more than we set up at once; value: how many were left out
        'too_many_places',  // value: the places past the most we make at once: an event there has none yet
        'too_many_parts',   // value: the sub-schedules past the most we make at once
        'left_out',         // a link, an address to write to, a phone number or a payment line was left out of a text
        'name_left_out',    // an event or a part whose name was one of those was left out whole
        'price_not_taken',  // they asked for sign-up on an event with a price, which the app would call free: it is not on
    ];

    /**
     * What only the person can do, or what their plan decides: named, never done (result.you).
     * Ready on every plan: password, calendar, embed, appointments, links, contact, newsletter.
     * Pro: payments, passes, promo_codes, gallery. Enterprise: domain, team, seating, feeds.
     * docs/FEATURES.md decides; whoever words these reads it.
     */
    public const YOU = [
        'password', 'payments', 'calendar', 'embed', 'appointments', 'links', 'contact', 'newsletter',
        'passes', 'promo_codes', 'gallery', 'domain', 'team', 'seating', 'feeds',
    ];

    /** What the app does not do, by topic (result.topics, and the operator's list). `other` is the rest. */
    public const TOPICS = [
        'till', 'text_messages', 'chat_app', 'memberships', 'shop', 'website', 'courses', 'invoices',
        'staff_rota', 'live_stream', 'mobile_app', 'equipment_hire', 'food_orders', 'other',
    ];

    /**
     * What a lit phrase can be about once it is done (result.phrases), and what a check can point at,
     * beside `event:{n}`. `places` is how many on each date, `parts` the sub-schedules, `requests` that
     * others may ask to be on it, `look` the colour, `photo` the picture at the top of the page.
     */
    public const DONE = [
        'name', 'about', 'place', 'look', 'events', 'times', 'signup', 'places', 'price', 'parts',
        'requests', 'logo', 'photo', 'flyer',
    ];

    /** What a picture was used as (pictures[].used_as), or null when it was not. */
    public const USED_AS = ['logo', 'photo', 'timetable', 'flyer', 'prices'];

    public const PHRASE_DONE = 'done';

    public const PHRASE_YOU = 'you';

    public const PHRASE_NOT_YET = 'not_yet';

    /**
     * @param  array<mixed>  $keys
     * @param  list<string>  $known
     * @return list<string> the known ones, each once, in our order
     */
    public static function only(array $keys, array $known): array
    {
        return array_values(array_filter($known, fn (string $key) => in_array($key, $keys, true)));
    }
}
