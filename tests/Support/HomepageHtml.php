<?php

namespace Tests\Support;

/**
 * The two homepages in the one document `/` answers with while HeroExperiment::PAIR_ROUND runs. The one
 * before 2026-12-22 waits in a template element, which a browser leaves alone and a search through the
 * source does not.
 */
final class HomepageHtml
{
    private const OLD = '~<template id="home-classic">(.*?)</template>~s';

    /** The document as a visitor with no script, a crawler, or one given today's page has it. */
    public static function today(string $html): string
    {
        return preg_replace(self::OLD, '', $html) ?? $html;
    }

    /** What is in the template, '' when only one page is printed. */
    public static function before(string $html): string
    {
        return preg_match(self::OLD, $html, $match) === 1 ? $match[1] : '';
    }
}
