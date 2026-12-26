<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The header of every marketing page has one bar and one menu, and the window's width picks between
 * them. Until 2026-12 the logo was the flex item that gave: it was 0px wide at a 768px window, with
 * no error anywhere. The new logo is a drawing with a width of its own, so what is left to hold is
 * that it keeps that width, and that the bar's links go and the menu comes at ONE width: two widths
 * would leave a range of windows with both, or with neither.
 */
class MarketingHeaderLogoTest extends TestCase
{
    public function test_the_logo_has_a_width_of_its_own(): void
    {
        $this->assertMatchesRegularExpression('/^<svg width="\d+" height="\d+"/', File::get(resource_path('views/marketing/daylight/logo.blade.php')));

        foreach (['header', 'footer'] as $part) {
            $this->assertStringContainsString("@include('marketing.daylight.logo')", File::get(resource_path("views/marketing/daylight/{$part}.blade.php")));
        }
    }

    public function test_the_links_go_and_the_menu_comes_at_one_width(): void
    {
        $css = File::get(resource_path('css/daylight.css'));

        $this->assertSame(1, preg_match('/@media \(max-width:(\d+)px\)\{\s*:where\(\.es\) \.nav-links,:where\(\.es\) \.nav-end \.hide\{display:none!important\}\s*:where\(\.es\) \.nav \.menu\{display:grid\}/', $css, $bar),
            'the bar\'s links and the menu button no longer change in the same media query');
        $this->assertSame(1, preg_match('/@media \(max-width:(\d+)px\)\{\.es \.nav-drop:not\(\[hidden\]\)\{display:grid\}\}/', $css, $menu));
        $this->assertSame($bar[1], $menu[1], 'the menu opens at another width than its button is shown at');
        $this->assertGreaterThanOrEqual(1024, (int) $bar[1], 'the whole bar needs more room than a tablet has');
    }

    public function test_the_menu_button_names_the_menu_it_opens(): void
    {
        $header = File::get(resource_path('views/marketing/daylight/header.blade.php'));

        $this->assertStringContainsString('aria-controls="site-menu"', $header);
        $this->assertStringContainsString('id="site-menu" aria-label="Menu" hidden', $header);
    }
}
