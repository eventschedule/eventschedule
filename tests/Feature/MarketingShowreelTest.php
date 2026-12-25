<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The homepage's film (marketing/partials/home-film): a silent cut of our own that plays while it is
 * on screen, under a link to the YouTube overview, which opens in a dialog on the page when it is
 * pressed (resources/js/pages/homepage/film.js).
 */
class MarketingShowreelTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        return $this->get('/')->assertOk()->getContent();
    }

    /** Pressed with a modifier key, or with no script, it is a link to the film like any other. */
    public function test_the_film_is_a_link_that_works_by_itself(): void
    {
        $this->assertSame(1, preg_match('/<a\b[^>]*\bdata-film\b[^>]*>/s', $this->html(), $link), 'the film is gone from the homepage');
        $this->assertSame(1, preg_match('#href="https://www\.youtube\.com/watch\?v=([\w-]{11})"#', $link[0], $film));

        // And the dialog plays the same film.
        $this->assertStringContainsString('youtube-nocookie.com/embed/'.$film[1].'?', $this->html());
    }

    /** Nothing is fetched from YouTube until the visitor presses. */
    public function test_the_film_is_only_loaded_on_a_press(): void
    {
        $html = $this->html();

        $this->assertSame(1, preg_match('/<dialog\b[^>]*data-cinema.*?<\/dialog>/s', $html, $dialog));
        $this->assertDoesNotMatchRegularExpression('/^<dialog[^>]*\sopen[\s>]/', $dialog[0]);
        $this->assertStringNotContainsString('<iframe', $dialog[0]);
        $this->assertStringNotContainsString('i.ytimg.com', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }
}
