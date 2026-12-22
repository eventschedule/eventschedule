<?php

namespace App\Services\GuestPages;

/**
 * What somebody hands their AI agent to have it design their public page through Custom CSS (Pro;
 * Style > Custom CSS). One text, in the guide (docs/schedule-styling#ai-agent) and behind "Copy the
 * brief" on the homepage. The rules are what CssUtils::sanitizeCss() keeps and what the box takes.
 */
final class DesignBrief
{
    /** The places a reader fills in: the homepage's script knows both words. */
    public const LOOK = '[say what it should look like]';

    public const PAGE = '[your page\'s address]';

    public static function text(): string
    {
        $guide = marketing_url('/docs/schedule-styling#ai-agent');
        $examples = marketing_url('/examples');

        return implode("\n", [
            'Design my Event Schedule page with custom CSS.',
            '',
            'Make it look like: '.self::LOOK,
            'My page: '.self::PAGE,
            '',
            "1. Read {$guide} for the colour tokens and the ids.",
            "2. Open my page and one of its events to see the markup. If my page is not up yet, open one from {$examples}.",
            '3. Answer with CSS only, under 10,000 characters. I will paste it into Edit Schedule > Style > Custom CSS.',
            '',
            '- Start with the tokens, then style the #gp- ids and .gk- classes you find on the page.',
            '- No @import, @font-face or outside url(): they are removed when I save.',
            '- Tell me what to pick under Style to go with it: the font (Style > Header), and the Page style (Style > Background), Paper for a light design or Carbon for a dark one.',
            '- Keep the dates, the prices, the ticket button and the cookie controls visible.',
            '- Keep text at a contrast of 4.5:1 or more, and make it work on a phone 390 pixels wide.',
        ]);
    }
}
