<?php

namespace App\View\Marketing;

use App\Services\Docs\DocsContents;
use App\Services\Docs\DocsUtils;

/**
 * What /docs shows beside the shelves of guides (config/docs.php): the reading list, the questions
 * people ask and the words the app uses. An address here is a page key of config/docs.php with the id
 * of a section on it.
 */
final class DocsPage
{
    public const DESCRIPTION = 'Guides for running your schedule on Event Schedule: events, tickets, subscribers and sharing, plus selfhost installation, SaaS operations and the REST API.';

    /** Ticked when the page opens, so the list shows what a tick does. */
    private const TICKED = ['tickets'];

    /** What people come here to do, and the plan it needs (docs/FEATURES.md); null costs nothing. */
    private const GOALS = [
        'import' => ['Import my events', null],
        'rsvp' => ['Take free sign-ups', null],
        'tickets' => ['Sell tickets', 'pro'],
        'seats' => ['Reserved seats', 'enterprise'],
        'passes' => ['Sell passes, gift cards', 'pro'],
        'bookings' => ['Take bookings', null],
        'website' => ['Embed on my website', null],
        'audience' => ['Email my audience', null],
        'social' => ['Make social graphics', null],
        'team' => ['Work as a team', 'enterprise'],
    ];

    /** The reading list, in the order the product is set up: the goal that adds a step ('base' is everybody's), its title, its guide. */
    private const STEPS = [
        ['base', 'Create your schedule', 'getting-started#create-schedule'],
        ['base', 'Make it look like yours', 'schedule-styling#overview'],
        ['base', 'Add your first event', 'creating-events#manual'],
        ['import', 'Bring in the rest from a link, text or a flyer', 'ai-import#ai-import'],
        ['import', 'Keep it in step with your calendar', 'creating-schedules#calendar-sync'],
        ['rsvp', 'Open free sign-ups', 'tickets#registration'],
        ['tickets', 'Connect a way to get paid', 'tickets#payment'],
        ['tickets', 'Set up your ticket types', 'tickets#ticket-types'],
        ['seats', 'Draw your seating plan', 'allocated-seating#build'],
        ['seats', 'Put the seats on sale', 'allocated-seating#sell'],
        ['passes', 'Create a pass', 'subscriptions#setup'],
        ['passes', 'Switch on gift cards', 'gift-cards#setup'],
        ['bookings', 'List what can be booked', 'appointments#appointment-types'],
        ['bookings', 'Set your weekly hours', 'appointments#weekly-hours'],
        ['base', 'Share your page', 'sharing#schedule-url'],
        ['website', 'Put the calendar on your website', 'sharing#embed'],
        ['audience', 'Start collecting subscribers', 'sharing#followers'],
        ['audience', 'Send your first newsletter', 'newsletters#newsletter-builder'],
        ['social', 'Make a graphic of your events to post', 'event-graphics#overview'],
        ['tickets', 'Scan tickets at the door', 'tickets#check-in'],
        ['team', 'Bring in your team', 'managing-schedules#team'],
    ];

    /** Questions that come up most, each answered by one section. */
    private const ASKED = [
        'How do refunds work?' => 'tickets#refunds',
        'Embed my calendar' => 'sharing#embed',
        'Events that repeat' => 'creating-events#recurring',
        'Import from Eventbrite' => 'ai-import#eventbrite-import',
        'Scan tickets at the door' => 'tickets#check-in',
        'Use my own domain' => 'creating-schedules#custom-domain',
    ];

    /** The words, by family: the word, the guide that explains it at length, and one line. */
    private const WORDS = [
        'Your calendar' => [
            ['Schedule', 'creating-schedules', 'Your event calendar, with its own URL, branding and settings.'],
            ['Schedule type', 'getting-started#schedule-types', 'Event schedule (the standard kind), Venue or Curator.'],
            ['Sub-schedule', 'creating-schedules#customize-subschedules', 'A category inside one schedule, such as Live Music, Comedy or Workshops.'],
            ['Embed', 'sharing#embed', 'Your schedule shown on another website, inside an iframe.'],
            ['Admin Panel', 'managing-schedules', 'The management side of one schedule: add events, answer requests, manage your team.'],
        ],
        'What is on it' => [
            ['Event', 'creating-events', 'A single occurrence with a date, time, location and details.'],
            ['Request', 'managing-schedules#requests', 'An event waiting for your approval, from a visitor or another schedule.'],
            ['Unclaimed page', 'creating-events#claim', 'A page made for a performer or venue you named before they joined.'],
            ['Ticket', 'tickets', 'A ticket type on an event, such as General or VIP.'],
            ['RSVP', 'tickets#registration', 'Free sign-up for an event, with an optional capacity limit per date.'],
        ],
        'Your audience' => [
            ['Follower', 'sharing#followers', 'Someone with an account who follows your schedule and shares their name and email with you.'],
            ['Subscriber', 'newsletters#email-subscribers', 'Someone who asked for email updates, on your page or when they bought a ticket.'],
            ['Interest list', 'tickets#interest-list', 'Addresses left on one event with "Tell me when tickets go on sale".'],
            ['Newsletter', 'newsletters', 'An email you write and send to a segment.'],
            ['Segment', 'newsletters#managing-segments', 'A saved audience: all followers, ticket buyers, a waitlist or a list you enter.'],
        ],
    ];

    /** @return array<int, array{key: string, name: string, plan: ?string, on: bool}> */
    public static function goals(): array
    {
        return array_map(fn (string $key, array $goal) => [
            'key' => $key, 'name' => $goal[0], 'plan' => $goal[1], 'on' => in_array($key, self::TICKED, true),
        ], array_keys(self::GOALS), self::GOALS);
    }

    /** @return array<int, array{goal: string, title: string, url: string, guide: string, on: bool}> */
    public static function steps(): array
    {
        return array_map(function (array $step) {
            [$goal, $title, $to] = $step;
            [$key, $anchor] = explode('#', $to);
            $page = DocsUtils::page($key);
            $part = self::partName($key, $anchor);

            return [
                'goal' => $goal,
                'title' => $title,
                'url' => DocsUtils::url($key, '#'.$anchor),
                'guide' => ($page['nav_title'] ?? $page['title']).($part ? ', '.$part : ''),
                'on' => $goal === 'base' || in_array($goal, self::TICKED, true),
            ];
        }, self::STEPS);
    }

    /** @return array<string, string> */
    public static function asked(): array
    {
        return array_map(self::address(...), self::ASKED);
    }

    /** @return array<string, array<int, array{word: string, url: string, means: string}>> */
    public static function words(): array
    {
        return array_map(fn (array $family) => array_map(fn (array $word) => [
            'word' => $word[0], 'url' => self::address($word[1]), 'means' => $word[2],
        ], $family), self::WORDS);
    }

    private static function address(string $to): string
    {
        [$key, $anchor] = array_pad(explode('#', $to), 2, '');

        return DocsUtils::url($key, $anchor === '' ? '' : '#'.$anchor);
    }

    /** The name of a part of a guide, as that guide's own contents list calls it. */
    private static function partName(string $key, string $anchor): ?string
    {
        foreach (DocsContents::for($key) as $part) {
            foreach ([$part, ...$part['children']] as $entry) {
                if ($entry['anchor'] === $anchor) {
                    return $entry['label'];
                }
            }
        }

        return null;
    }
}
