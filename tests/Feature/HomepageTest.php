<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\PageDesign;
use App\Services\Marketing\TicketFees;
use App\Services\Plans\PlatformPricing;
use App\View\Marketing\HomeStreet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\HomepageHtml;
use Tests\TestCase;

/**
 * The marketing homepage of 2026-12-22, "your name in lights": the visitor's name is lit up as a
 * sign, runs through every section below, and rides every sign-up link.
 *
 * Its parts are wired together by data attributes (marketing/partials/home-*, driven by
 * resources/js/pages/homepage.js), and none of that breaks loudly: a renamed attribute leaves a
 * poster that never takes a name or a button that sells nothing, on a page that returns 200.
 *
 * What the page SAYS is held elsewhere: MarketingHeroClaimTest (the fold), HeroExperimentTest,
 * MarketingPriceTest and MarketingTicketingTierTest (prices and plans), TicketFeesTest (the fee
 * figures), ImageVariantsTest (what loads up front), SignupScheduleNameTest (where a name and a
 * look end up).
 */
class HomepageTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    private function html(): string
    {
        return HomepageHtml::today($this->get('/')->assertOk()->getContent());
    }

    private function xpath(?string $html = null): \DOMXPath
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.($html ?? $this->html()));
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    private function text(?\DOMNode $node): string
    {
        $this->assertNotNull($node);

        return trim(preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private function script(): string
    {
        return implode("\n", array_map(fn ($file) => File::get(resource_path('js/'.$file.'.js')), ['pages/homepage', 'pages/homepage/film', 'pages/homepage/flyer', 'pages/homepage/room', 'pages/homepage/street', 'lit-sign']));
    }

    /** What the page hands to its script. */
    private function island(string $html): array
    {
        $this->assertSame(1, preg_match('/window\.HomePage = (\{.*?\});\s/s', $html, $match), 'the page no longer hands its choices to the script');

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    // ------------------------------------------------------------- the name

    public function test_both_name_boxes_have_a_label_and_a_sign_up_link_of_their_own(): void
    {
        $x = $this->xpath();
        $boxes = $x->query('//div[@data-hm-claim]//input[@data-hm-name]');
        $this->assertSame(2, $boxes->length, 'one box in the first screen and one at the close');

        foreach ($boxes as $box) {
            $this->assertSame(1, $x->query('//label[@for="'.$box->getAttribute('id').'"]')->length);
            // Enter in the box presses the link beside it.
            $link = $x->query('./ancestor::div[@data-hm-claim][1]//a[@data-hm-keep]', $box)->item(0);
            $this->assertStringContainsString('/sign_up', $link->getAttribute('href'));
        }
    }

    /** A sign-up link that does not carry the name throws away what the visitor just made. */
    public function test_every_sign_up_link_on_the_page_carries_what_was_made(): void
    {
        $x = $this->xpath();
        $links = $x->query('//div[@data-hm]//a[contains(@href, "/sign_up")]');

        $this->assertSame(6, $links->length, 'the first screen, the page itself, the torn ticket, the prices, the close and the bar');
        foreach ($links as $link) {
            $this->assertTrue($link->hasAttribute('data-hm-keep'), $this->text($link).' drops the name and the look');
            $this->assertStringContainsString('design=lights', $link->getAttribute('href'), 'the page they saw is the page they start with');
        }

        // The site header's stay as every page prints them, and the script adds the name.
        $this->assertGreaterThan(0, $x->query('//header//a[contains(@href, "/sign_up")]')->length);
        $this->assertStringContainsString("document.querySelectorAll('header a[href*=\"/sign_up\"]')", $this->script());
    }

    public function test_the_address_is_on_the_installs_own_domain(): void
    {
        $x = $this->xpath();

        foreach ($x->query('//bdi[b[@data-hm-slug]]') as $address) {
            $this->assertSame('your-name.'._base_domain(), $this->text($address));
            $this->assertSame('ltr', $address->getAttribute('dir'));
        }
        $this->assertSame(3, $x->query('//bdi[b[@data-hm-slug]]')->length);
    }

    /** The slug the script makes is always one RegisteredUserController::create() accepts. */
    public function test_the_script_makes_addresses_that_sign_up_accepts(): void
    {
        if (! (new ExecutableFinder)->find('node')) {
            $this->markTestSkipped('node is not installed');
        }
        $this->assertSame(1, preg_match('/^function slugOf\(name\) \{.*?^\}/ms', $this->script(), $function));

        $names = ['The Blue Room' => 'the-blue-room', "Jane's Café & Bar" => 'janes-cafe-bar', '  --DJ  MC--  ' => 'dj-mc', '日本' => '', '!!!' => '', 'Çağrı & Straße' => 'cagri-strasse',
            'The Extraordinarily Long Community Centre' => 'the-extraordinarily-long',
            str_repeat('a', 40) => str_repeat('a', 30), str_repeat('ab ', 14) => null, '- 29 characters and a hyphen here' => null];
        $process = new Process(['node', '-e', $function[0].' process.stdout.write(JSON.stringify(JSON.parse(process.argv[1]).map(slugOf)));', json_encode(array_keys($names))]);
        $process->mustRun();

        foreach (array_combine(array_keys($names), json_decode($process->getOutput(), true)) as $name => $slug) {
            if ($names[$name] !== null) {
                $this->assertSame($names[$name], $slug);
            }
            if ($slug !== '') {
                $this->assertMatchesRegularExpression('/^[a-z0-9](?:[a-z0-9-]{0,28}[a-z0-9])?$/', $slug, "\"{$name}\" makes an address sign-up drops");
            }
        }
    }

    // ------------------------------------------------------------- the page it makes

    public function test_every_kind_fills_the_whole_page(): void
    {
        $html = $this->html();
        $x = $this->xpath($html);
        $kinds = $this->island($html)['kinds'];

        $offered = array_map(fn ($el) => $el->getAttribute('data-hm-kind'), iterator_to_array($x->query('//button[@data-hm-kind]')));
        $this->assertSame($offered, array_keys($kinds));

        foreach ($kinds as $kind) {
            $this->assertNotSame('', $kind['book']);
            $this->assertCount(3, $kind['events']);
            foreach ($kind['events'] as $event) {
                foreach (['name', 'act', 'chip', 'date', 'day', 'week', 'month', 'num', 'time'] as $words) {
                    $this->assertNotSame('', $event[$words]);
                }
                $file = public_path(ltrim(parse_url($event['img'], PHP_URL_PATH), '/'));
                $this->assertFileExists($file);
                $this->assertLessThan(80 * 1024, filesize($file), basename($file).' is too heavy');
            }
        }
        $prices = array_merge(...array_values(array_map(fn ($kind) => array_column($kind['events'], 'price'), $kinds)));
        $this->assertContains(0, $prices, 'nothing on the page is free to join');

        // The server draws the first kind, so the page is whole before the script and without it.
        $first = reset($kinds);
        $this->assertSame($first['book'], $this->text($x->query('//*[@data-hm-book]')->item(0)));
        $this->assertSame($first['says'], $this->text($x->query('//*[@data-hm-says]')->item(0)));
        foreach (['lights' => ['date', 'chip'], 'classic' => ['week', 'chip', 'act']] as $design => $says) {
            $posters = $x->query('//div[@data-hm-pv="'.$design.'"]//button[@data-hm-event and @data-hm-event != "own"]');
            $this->assertSame(3, $posters->length);
            foreach ($posters as $i => $poster) {
                foreach (['name', 'time', ...$says] as $words) {
                    $this->assertStringContainsString($first['events'][$i][$words], $this->text($poster));
                }
                $this->assertSame($first['events'][$i]['img'], $x->query('.//img', $poster)->item(0)->getAttribute('src'));
            }
        }
    }

    /** Bold is the page a sign-up from here starts with, and Calm is one press away. */
    public function test_the_page_is_shown_in_both_designs_and_opens_in_the_bold_one(): void
    {
        $x = $this->xpath();
        $designs = array_map(fn ($el) => $el->getAttribute('data-hm-design'), iterator_to_array($x->query('//button[@data-hm-design]')));

        // Custom is the calm page under a stylesheet of one's own.
        $this->assertEqualsCanonicalizing([...array_keys(PageDesign::choices()), 'custom'], $designs);
        $this->assertSame('lights', $x->query('//button[@data-hm-design and @aria-pressed="true"]')->item(0)->getAttribute('data-hm-design'));
        foreach (array_diff($designs, ['custom']) as $design) {
            $this->assertSame($design !== 'lights', $x->query('//div[@data-hm-pv="'.$design.'"]')->item(0)->hasAttribute('hidden'));
        }
    }

    /** The page in the frame is dark on a light site too, as the schedule made from it will be. */
    public function test_the_preview_is_a_dark_page_on_a_light_site(): void
    {
        $html = $this->html();
        $this->assertSame(1, preg_match_all('/^\s*(.*)#hp \.hm-frame \{ --ground: (#\w+);/m', $html, $frames));
        $this->assertSame(['', '#04060c'], [$frames[1][0], $frames[2][0]]);
        $this->assertDoesNotMatchRegularExpression('/html:not\(\.dark\)[^{]*(?:\.hm-frame|\.hm-mast|\.gk-posters)/', $html);
    }

    /** Custom gives a brief for an AI agent: the guide's own, with the places the page fills in, and the plan it needs. */
    public function test_custom_offers_a_brief_for_an_agent(): void
    {
        $html = $this->html();
        $x = $this->xpath($html);
        $agent = $x->query('//div[@data-hm-agent]')->item(0);

        $this->assertTrue($agent->hasAttribute('hidden'));
        $this->assertStringContainsString('Part of Pro, '.plan_price(PlatformPricing::proMonthly()).' a month', $agent->textContent);
        $this->assertStringContainsString('#ai-agent', $x->query('.//a', $agent)->item(0)->getAttribute('href'));

        $brief = $this->island($html)['brief'];
        $this->assertStringContainsString($brief['look'], $brief['text']);
        foreach ($x->query('.//button[@data-hm-skin]', $agent) as $wish) {
            $this->assertStringContainsString('[data-skin='.$wish->getAttribute('data-hm-skin').']', $html);
        }
        foreach ($this->island($html)['skinFonts'] as $font) {
            $this->assertFileExists(public_path(ltrim(parse_url($font, PHP_URL_PATH), '/')));
        }

        $guide = $this->get('/docs/schedule-styling')->assertOk()->getContent();
        $this->assertStringContainsString('id="ai-agent"', $guide);
        $this->assertStringContainsString(e($brief['text']), $guide);
    }

    /** Dropped, chosen or pasted, a flyer goes to the two addresses that take one, and nothing asks for either before that. */
    public function test_a_flyer_can_be_given_and_nothing_is_a_form(): void
    {
        $html = $this->html();
        $x = $this->xpath($html);

        $this->assertSame(1, $x->query('//section[contains(@class, "hm-hero")]//label[@data-hm-drop]//input[@type="file" and @accept="image/*"]')->length);
        $this->assertSame(0, $x->query('//div[@data-hm]//form[not(@method="dialog")]')->length, 'AI writes the page; nobody is given a form to fill in');

        // Every word of theirs opens its own box, in both designs, and all of it waits for a flyer.
        $bubble = $x->query('//div[@data-hm-ed]')->item(0);
        $this->assertTrue($bubble->hasAttribute('hidden'));
        $this->assertSame(1, $x->query('.//input[@name="website"]', $bubble)->length, 'the honeypot is gone');
        $opens = array_map(fn ($el) => $el->getAttribute('data-hm-pane'), iterator_to_array($x->query('.//div[@data-hm-pane]', $bubble)));
        foreach (array_keys(PageDesign::choices()) as $design) {
            $words = array_map(fn ($el) => $el->getAttribute('data-hm-edit'), iterator_to_array($x->query('//div[@data-hm-pv="'.$design.'"]//button[@data-hm-edit]')));
            $this->assertEqualsCanonicalizing($opens, $words);
        }
        foreach ($x->query('//*[@data-hm-own or @data-hm-about or @data-hm-aid or @data-hm-kept]') as $waiting) {
            $this->assertTrue($waiting->hasAttribute('hidden'));
        }
        $this->assertSame(['read' => '/flyer/read', 'keep' => '/flyer/keep'], array_intersect_key($this->island($html)['flyer'], ['read' => 1, 'keep' => 1]));
        $this->assertStringNotContainsString('challenges.cloudflare.com/turnstile', $html, 'the captcha is asked for before there is a flyer');
    }

    /** A date with the wrong weekday, or one that is over, gives an example away. */
    public function test_the_dates_are_ahead_and_agree_with_their_weekdays_whatever_today_is(): void
    {
        foreach (['2026-12-22', '2026-12-27', '2027-01-01', '2028-02-20'] as $today) {
            $this->travelTo($today.' 12:00:00');

            foreach ($this->island($this->html())['kinds'] as $kind) {
                foreach ($kind['events'] as $event) {
                    [$dow, $day] = explode(', ', $event['date']);
                    $at = Carbon::createFromFormat('!M j Y', $day.' '.now()->year);
                    if ($at->isPast()) {
                        $at->addYear();
                    }
                    $this->assertSame($dow, $at->format('D'), "on {$today}: {$event['date']}");
                    $this->assertSame([$event['week'], $event['month'], $event['num'], $event['day']], [$at->format('l'), $at->format('F'), $at->format('j'), $at->format('l, F j')]);
                    $this->assertLessThan(22, now()->diffInDays($at));
                }
            }
        }
    }

    /** The marketing site is never purple or pink, and the product's palettes include both. */
    public function test_no_look_on_offer_is_purple_or_pink(): void
    {
        $html = $this->html();
        $looks = $this->island($html)['looks'];
        $swatches = $this->xpath($html)->query('//button[@data-hm-look]');
        $this->assertSame(6, $swatches->length);

        foreach ($swatches as $swatch) {
            $this->assertTrue(Aurora::isLook($swatch->getAttribute('data-hm-look')));
            $this->assertNotSame('', $swatch->getAttribute('aria-label'), 'a swatch has no name');
            // Three are the light, and two the flat colours: buttons and dates, and the ticket's far end.
            $look = $looks[$swatch->getAttribute('data-hm-look')];
            $this->assertCount(5, [...$look['lights'], ...$look['day']]);
            foreach ([...$look['lights'], ...$look['day']] as $hex) {
                $hex = ltrim($hex, '#');
                [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
                $max = max($r, $g, $b);
                $spread = $max - min($r, $g, $b);
                $hue = $spread === 0 ? 0 : 60 * match ($max) {
                    $r => fmod(($g - $b) / $spread + 6, 6),
                    $g => ($b - $r) / $spread + 2,
                    default => ($r - $g) / $spread + 4,
                };
                $this->assertFalse($hue > 240 && $hue < 340, "#{$hex} in ".$swatch->getAttribute('data-hm-look').' is purple or pink');
            }
        }
    }

    /** The ticket a press prints is not on screen, or read out, before it is pressed. */
    public function test_the_ticket_waits(): void
    {
        $x = $this->xpath();
        $ticket = $x->query('//div[@data-hm-ticket]')->item(0);

        $this->assertTrue($ticket->hasAttribute('hidden'));
        $this->assertSame('status', $ticket->getAttribute('role'));
        $this->assertSame(0, $x->query('//div[@data-hm]//button[not(@type)]')->length);
    }

    /** Every attribute the script looks for is one the page prints. */
    public function test_the_script_and_the_page_use_the_same_names(): void
    {
        $this->settleForTheHomepage(company: 3);
        $html = $this->html();

        preg_match_all('/\[(data-hm-[a-z-]*[a-z]|data-hm|data-discovery-[a-z]+)[\]=]/', $this->script(), $names);
        $this->assertGreaterThan(20, count(array_unique($names[1])));
        foreach (array_unique($names[1]) as $name) {
            $this->assertMatchesRegularExpression('/\s'.$name.'(?=[\s=>])/', $html, "the script looks for {$name}, which the page no longer prints");
        }
    }

    // ------------------------------------------------------------- real events, the fees, the prices

    public function test_the_street_is_there_only_with_enough_posters_and_has_a_place_for_the_visitors(): void
    {
        $street = '//section[@id="discover"]';
        $this->assertSame(0, $this->xpath()->query($street)->length);

        $event = $this->createEvent($this->createRole($this->createOwner(), 'venue', ['name' => 'Corner Room', 'city' => 'Lisbon']), ['name' => 'First Night', 'flyer_image_url' => 'flyer_first.png']);
        $this->settleForTheHomepage(company: 1);
        $this->assertSame(0, $this->xpath()->query($street)->length, 'two posters are no street');

        $this->settleForTheHomepage(company: 1);
        $x = $this->xpath();
        $this->assertSame(3, $x->query($street.'//li[@data-discovery-event]')->length);
        $first = $x->query($street.'//li[@data-discovery-event="'.$event->hashedId().'"]')->item(0);
        $this->assertStringContainsString('First Night', $this->text($first));
        $this->assertStringContainsString('Corner Room, Lisbon', $this->text($first));
        $this->assertSame(1, $x->query($street.'//a[@data-hm-mine and @data-hm-keep]')->length);
    }

    /** The flyers stand in the order they happen, each in its own shape and under the hour it is on there. */
    public function test_the_street_gives_every_flyer_its_shape_and_its_hour(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 15:00', 'UTC'));
        $shapes = ['Later' => ['2027-01-09 20:00', 480, 640], 'Next' => ['2026-12-23 18:15', 960, 480], 'Now' => ['2026-12-22 14:30', 480, 860], 'Tonight' => ['2026-12-23 00:00', 480, 640], 'Friday' => ['2026-12-25 20:00', 600, 600]];
        foreach ($shapes as $name => [$at, $width, $height]) {
            $role = $this->createRole($this->createOwner(), 'venue', ['name' => $name.' Room', 'timezone' => 'America/New_York']);
            $event = $this->createEvent($role, ['name' => $name, 'creator_role_id' => $role->id, 'flyer_image_url' => $name.'.png', 'starts_at' => $at.':00']);
            $event->recordImageVariants(['src' => ['w' => $width, 'h' => $height]]);
        }

        $street = array_column(HomeStreet::stand(Event::with(['roles', 'creatorRole'])->get()), null, 'name');

        // Midnight in UTC is still today in New York.
        $this->assertSame(
            ['Now' => 'On now', 'Tonight' => 'Today, 7 PM', 'Next' => 'Tomorrow, 1:15 PM', 'Friday' => 'Friday, 3 PM', 'Later' => 'Sat, Jan 9'],
            array_map(fn ($poster) => $poster['when'], $street)
        );
        $this->assertSame('2026-12-23T00:00:00Z', $street['Tonight']['at']);

        foreach ($street as $name => $poster) {
            $this->assertEqualsWithDelta($shapes[$name][1] / $shapes[$name][2], $poster['ratio'], 0.001);
        }
    }

    /** The bars, the headline and the sentence are TicketFees' figures, whatever is worked out in the browser after. */
    public function test_the_fees_add_up(): void
    {
        $html = $this->html();
        $x = $this->xpath($html);
        $room = $x->query('//section[@id="fees"]')->item(0);
        [$tickets, $price] = array_map(fn ($name) => (int) $room->getAttribute('data-fee-'.$name), ['tickets', 'price']);
        $costs = [];
        foreach ($x->query('.//tr[@data-hm-fee]', $room) as $row) {
            $costs[$key = $row->getAttribute('data-hm-fee')] = $cost = TicketFees::cost($key, $tickets, $price);
            $this->assertSame('$'.number_format($cost), $this->text($x->query('./td', $row)->item(0)));
            $this->assertStringContainsString('--w: '.round($cost / reset($costs) * 100, 1).'%', $x->query('.//i', $row)->item(0)->getAttribute('style'));
        }
        // The dearest first, and the last is ours.
        $this->assertSame(collect($costs)->sortDesc()->keys()->all(), array_keys($costs));
        $this->assertSame('eventschedule', array_key_last($costs));
        $this->assertEqualsCanonicalizing(['stripe', ...array_keys($costs)], array_keys($this->island($html)['rates']));

        // The sliders start on the night the server worked out.
        foreach (['hm-qty' => $tickets, 'hm-price' => $price] as $id => $value) {
            $slider = $x->query('.//input[@id="'.$id.'" and @type="range"]', $room)->item(0);
            $this->assertSame((string) $value, $slider->getAttribute('value'));
            $this->assertSame(1, $x->query('.//label[@for="'.$id.'"]', $room)->length);
        }

        $said = $this->text($room);
        $this->assertStringContainsString("{$tickets} tickets sold.", $said);
        $this->assertStringContainsString('Eventbrite keeps '.round($costs['eventbrite'] / $price).'.', $said);
        $this->assertStringContainsString('$'.number_format($tickets * $price), $said);
        $this->assertStringContainsString('You keep $'.number_format(round($costs['eventbrite']) - round($costs['eventschedule'])).' more.', $said);
    }

    /** One way in, one set of words for it. The header's button says the same here, and only here. */
    public function test_every_sign_up_button_says_start_free(): void
    {
        $x = $this->xpath();
        foreach ($x->query('//a[@data-hm-keep and contains(@class, "hm-btn")]') as $button) {
            $this->assertSame('Start free', $this->text($button));
        }
        foreach ($x->query('//header//a[contains(@href, "/sign_up")]') as $button) {
            $this->assertSame('Start free', $this->text($button));
        }
        $this->assertStringContainsString('Get Started', $this->text($this->xpath($this->get('/pricing')->getContent())->query('//header')->item(0)));
    }

    public function test_the_plans_carry_the_installs_own_prices(): void
    {
        $prices = array_map(fn ($el) => $this->text($el), iterator_to_array($this->xpath()->query('//section[@id="pricing"]//b[@class="hm-lum"]')));

        $this->assertSame([plan_price(0), plan_price(PlatformPricing::proMonthly()), plan_price(PlatformPricing::enterpriseMonthly())], $prices);
    }

    // ------------------------------------------------------------- the page as a whole

    public function test_the_page_describes_itself_and_its_questions(): void
    {
        $html = $this->html();
        $nodes = [];
        preg_match_all('#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#s', $html, $blocks);
        foreach ($blocks[1] as $block) {
            $data = json_decode($block, true);
            $this->assertIsArray($data, 'a JSON-LD block does not parse');
            array_push($nodes, ...($data['@graph'] ?? [$data]));
        }
        $of = fn (string $type) => array_values(array_filter($nodes, fn ($node) => ($node['@type'] ?? null) === $type));

        $this->assertSame([], $of('HowTo'));
        $this->assertCount(1, $of('WebPage'));
        $this->assertStringEndsWith('/#software', $of('WebPage')[0]['about']['@id']);
        $this->assertSame(__('marketing.home_title'), $of('WebPage')[0]['name']);

        // The answers in the markup are the ones on the page.
        $this->assertCount(1, $of('FAQPage'));
        $page = $this->text($this->xpath($html)->query('//div[@id="questions"]')->item(0));
        $this->assertCount(6, $of('FAQPage')[0]['mainEntity']);
        foreach ($of('FAQPage')[0]['mainEntity'] as $question) {
            $this->assertStringContainsString($question['name'], $page);
            $this->assertStringContainsString($question['acceptedAnswer']['text'], $page);
        }
    }

    public function test_one_h1_no_id_twice_and_the_addresses_others_link_to(): void
    {
        $this->createEvent($this->createRole($this->createOwner(), 'venue', ['name' => 'Corner Room']), ['name' => 'First Night', 'flyer_image_url' => 'flyer_first.png']);
        $x = $this->xpath();

        $this->assertSame(1, $x->query('//h1')->length);

        $ids = array_map(fn ($el) => $el->getAttribute('id'), iterator_to_array($x->query('//*[@id]')));
        $this->assertSame([], array_keys(array_filter(array_count_values($ids), fn ($n) => $n > 1)));

        foreach (['top', 'how-it-works', 'fees', 'film', 'features', 'showcase', 'pricing', 'questions', 'claim'] as $anchor) {
            $this->assertContains($anchor, $ids, "#{$anchor} is gone");
        }
    }

    /** Every feature leads to its page, and says which plan it needs. */
    public function test_the_features_lead_somewhere_and_name_their_plan(): void
    {
        $x = $this->xpath();
        $links = array_map(fn ($a) => parse_url($a->getAttribute('href'), PHP_URL_PATH), iterator_to_array($x->query('//section[@id="features"]//a')));

        $this->assertCount(25, array_unique($links), 'twelve in the acts, twelve below and the way to all of them, each once');
        foreach ($links as $path) {
            $this->assertSame(200, $this->get($path)->getStatusCode(), $path);
        }

        $plans = [];
        foreach ($x->query('//div[@class="hm-act"]//h4[small]') as $feature) {
            $plans[$this->text($x->query('./a', $feature)->item(0))] = $this->text($x->query('./small', $feature)->item(0));
        }
        $this->assertSame(['Ticketing' => 'Pro', 'Passes and gift cards' => 'Pro', 'Reserved seating' => 'Enterprise'], $plans);
    }

    /** The page is one stored copy for everyone: the layout hides the bar from a signed-in visitor. */
    public function test_the_bar_is_a_guests_sign_up_link(): void
    {
        $x = $this->xpath();
        $bar = $x->query('//div[@data-hm-bar]')->item(0);

        $this->assertStringContainsString('es-auth-guest', $bar->getAttribute('class'));
        $this->assertSame(1, $x->query('.//a[@data-hm-keep]', $bar)->length);
    }

    public function test_the_typeface_that_is_preloaded_is_one_that_exists(): void
    {
        $this->assertSame(1, preg_match('#<link rel="preload" as="font" type="font/woff2" href="([^"]+)" crossorigin>#', $this->html(), $match),
            'the first screen is set in one font file, and it is no longer asked for early');

        $path = public_path(ltrim(parse_url($match[1], PHP_URL_PATH), '/'));
        $this->assertFileExists($path);
        $this->assertStringContainsString(basename($path), File::get(dirname($path).'/font.css'));
    }

    /** What moves by itself does so only behind the class a visitor who asked for less never gets. */
    /** The light is on the page the name makes and nowhere else, or the second one is a repeat of the first. */
    public function test_the_name_is_lit_in_one_place(): void
    {
        $x = $this->xpath();

        $this->assertSame(1, $x->query('//canvas[contains(@class, "hm-gl")]')->length);
        $this->assertSame(1, $x->query('//section[@id="how-it-works"]//div[@data-hm-lit]//div[contains(@class, "hm-sign")]')->length);
        $this->assertSame(1, $x->query('//div[contains(@class, "hm-sign")]')->length);
        $this->assertSame(1, substr_count($this->script(), 'addLight(one('));
    }

    /** The name and the colour are the visitor's: they change when somebody types or presses, never by themselves. */
    public function test_the_name_and_its_colour_never_change_by_themselves(): void
    {
        $script = $this->script();

        $this->assertStringNotContainsString('Tour', $script);
        $this->assertDoesNotMatchRegularExpression('/set(?:Timeout|Interval)\([^;]*(?:drawLook|drawName|chooseLook)/', $script);
    }

    public function test_nothing_moves_for_a_visitor_who_asked_for_less_motion(): void
    {
        $styles = implode("\n", array_map(fn ($file) => File::get(resource_path('views/marketing/partials/'.$file.'.blade.php')), ['home-styles', 'home-preview-styles']));
        foreach (explode("\n", $styles) as $line) {
            if (preg_match('/\banimation:(?!\s*none)/', $line)) {
                $this->assertStringContainsString('html.es-anim', $line, 'moves whatever the visitor asked for: '.trim($line));
            }
        }

        $script = $this->script();
        foreach (['frame', 'initFilm', 'initPoster', 'initRoom'] as $function) {
            $this->assertSame(1, preg_match('/^(?:export )?function '.$function.'\(.*?^\}/ms', $script, $body));
            $this->assertMatchesRegularExpression('/\bstill\b/', $body[0], "{$function}() does not ask");
        }
    }
}
