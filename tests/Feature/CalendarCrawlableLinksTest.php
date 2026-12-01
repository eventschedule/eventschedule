<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The guest calendar's event cards carry real links.
 *
 * The Vue calendar is rendered in the browser, so a crawler that does not run it sees only the
 * <noscript> list (GuestNoscriptListTest); one that does - Googlebot renders - found a single
 * <a href> per event, in the desktop month grid. The list view, the mobile agenda and the mobile
 * cards were `div @click="navigateToEvent"`, which no crawler follows and no visitor can
 * middle-click or open in a new tab.
 *
 * A source scan, in the style of MarketingPriceTest, because these templates only ever run in the
 * browser: the markup a feature test gets back is the uncompiled template.
 */
class CalendarCrawlableLinksTest extends TestCase
{
    /** The anchor every card title is: the event URL, the card target, the shared click handler. */
    private const LINK_ATTRIBUTES = ':href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)"';

    /** Direct registration opens the registration link only when it is an http(s) one... */
    private const DIRECT_REGISTRATION_TEST = 'this.directRegistration && event.registration_url && /^https?:\/\//i.test(event.registration_url)';

    /** ...and without handing the new tab window.opener. */
    private const DIRECT_REGISTRATION_OPEN = "window.open(event.registration_url, '_blank', 'noopener');";

    private function source(string $view): string
    {
        return File::get(resource_path('views/'.$view));
    }

    /** The calendar's script: the Vite module role/partials/calendar loads (F3). */
    private function script(): string
    {
        return File::get(resource_path('js/pages/schedule-calendar.js'));
    }

    public function test_the_mobile_card_title_is_a_real_link(): void
    {
        $card = $this->source('role/partials/mobile-event-card.blade.php');

        $this->assertStringContainsString('<a '.self::LINK_ATTRIBUTES.' v-text="event.name"></a>', $card);
        $this->assertStringNotContainsString('<span v-text="event.name"></span>', $card, 'The title is no longer a bare span');
    }

    /**
     * The mobile agenda and the mobile list of the admin and the dashboard render every card
     * through that partial, so its link is theirs: both includes must still be there. (A guest
     * page's phone list and phone month draw role/partials/guest-row, whose name is the link.)
     */
    public function test_the_mobile_agenda_and_the_mobile_list_render_the_linked_card(): void
    {
        $calendar = $this->source('role/partials/calendar.blade.php');

        $this->assertSame(2, substr_count($calendar, "@include('role/partials/mobile-event-card')"));
    }

    public function test_both_desktop_list_layouts_link_their_titles(): void
    {
        $calendar = $this->source('role/partials/calendar.blade.php');

        // commaBreak() escapes the name before inserting its line breaks, so v-html is safe here.
        // The link is the v-else of the list wording: a worded title is drawn part by part.
        $this->assertSame(
            2,
            substr_count($calendar, '<a v-else '.self::LINK_ATTRIBUTES.' v-html="commaBreak(event.name)"></a>'),
            'The flyer layout and the stacked layout each link the title'
        );
        // And the worded title's name is the same link.
        $this->assertStringContainsString(
            '<a v-if="part.k === \'name\'" '.self::LINK_ATTRIBUTES,
            $this->source('role/partials/wording-part.blade.php'),
            'A title in the list wording links the name, as the standard title does'
        );
        $this->assertStringNotContainsString('<span v-html="commaBreak(event.name)"></span>', $calendar);
        $this->assertMatchesRegularExpression('/commaBreak\(text\) \{\s*if \(!text\) return \'\';\s*const div = document\.createElement\(\'div\'\);\s*div\.textContent = text;/', $this->script());
    }

    /**
     * The images link to the same place, and duplicate the title's link, so they are kept out of
     * the tab order and the accessibility tree rather than announced twice.
     */
    public function test_card_images_link_but_stay_out_of_the_tab_order(): void
    {
        foreach ([
            'role/partials/mobile-event-card.blade.php' => 1,
            'role/partials/calendar.blade.php' => 2,
        ] as $view => $expected) {
            preg_match_all('/<a '.preg_quote(self::LINK_ATTRIBUTES, '/').'([^>]*)>\s*<img\b/', $this->source($view), $m);

            $this->assertCount($expected, $m[0], "{$view}: every card image is wrapped in the event link");

            foreach ($m[1] as $attributes) {
                $this->assertStringContainsString('tabindex="-1"', $attributes, $view);
                $this->assertStringContainsString('aria-hidden="true"', $attributes, $view);
            }
        }
    }

    /**
     * A link must not lose what the card click did: a new tab in an embed and in the admin portal,
     * and the direct-registration jump. And it must not take over what a link is for: a modified
     * or middle click is the browser's.
     */
    public function test_the_link_handler_keeps_the_card_behaviour_and_the_browsers(): void
    {
        $calendar = $this->script();

        $this->assertSame(1, preg_match('/eventLinkTarget\(\) \{(.*?)\n        \},/s', $calendar, $target));
        $this->assertStringContainsString("(this.embed || this.route === 'admin') ? '_blank' : null", $target[1]);

        $this->assertSame(1, preg_match('/onEventLinkClick\(event, e\) \{(.*?)\n        \},/s', $calendar, $handler));
        foreach (['e.defaultPrevented', 'e.button !== 0', 'e.metaKey', 'e.ctrlKey', 'e.shiftKey', 'e.altKey'] as $guard) {
            $this->assertStringContainsString($guard, $handler[1], "A {$guard} click is left to the browser");
        }
        $this->assertStringContainsString(self::DIRECT_REGISTRATION_TEST, $handler[1]);
        $this->assertStringContainsString('e.preventDefault();', $handler[1]);
        $this->assertStringContainsString(self::DIRECT_REGISTRATION_OPEN, $handler[1]);

        // An embed that shows events on the organizer's site (?events=onsite) keeps the same link,
        // to the event's page in a new tab, for crawlers, middle clicks and "open in new tab": only
        // a plain click is taken over, after direct registration has had its say, and by the one
        // opener, which repeats the guards above (EmbedEventViewTest holds it).
        $this->assertStringContainsString('this.embedOpenEvent(this.getEventUrl(event), event.name, e);', $handler[1]);
        $this->assertGreaterThan(strpos($handler[1], self::DIRECT_REGISTRATION_OPEN), strpos($handler[1], 'this.embedOpenEvent('));
    }

    /**
     * Both places a card opens the registration link - the link handler and the whole-card click -
     * open only an http(s) link, and without an opener. registration_url arrives as
     * Event::registrationHref(), but window.open() is where a javascript: value would run, on the
     * schedule's page, and the card click used to open it with window.opener still set.
     */
    public function test_direct_registration_opens_only_a_web_link_without_an_opener(): void
    {
        $calendar = $this->script();
        $this->assertStringNotContainsString('window.open(event.registration_url', $this->source('role/partials/calendar.blade.php'), 'nothing left in the partial opens it');

        $this->assertSame(1, preg_match('/navigateToEvent\(event, e\) \{(.*?)\n        \},/s', $calendar, $navigate));
        $this->assertStringContainsString(self::DIRECT_REGISTRATION_TEST, $navigate[1]);
        $this->assertStringContainsString(self::DIRECT_REGISTRATION_OPEN, $navigate[1]);

        $this->assertSame(2, substr_count($calendar, 'window.open(event.registration_url'), 'no third way to open it');
        $this->assertSame(2, substr_count($calendar, self::DIRECT_REGISTRATION_TEST));
        $this->assertSame(2, substr_count($calendar, self::DIRECT_REGISTRATION_OPEN));
    }

    /**
     * The whole card stays clickable, and it ignores clicks that land in a link - or a click on
     * the title would navigate twice.
     */
    public function test_the_whole_card_click_stays_and_ignores_clicks_inside_a_link(): void
    {
        $calendar = $this->source('role/partials/calendar.blade.php');

        $this->assertSame(3, substr_count($calendar, '@click="navigateToEvent(event, $event)"'), 'The agenda, the desktop list and the mobile list cards');
        $this->assertSame(1, preg_match('/navigateToEvent\(event, e\) \{(.*?)\n        \},/s', $this->script(), $navigate));
        $this->assertStringContainsString("e.target?.closest('a')", $navigate[1]);
    }
}
