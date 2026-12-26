<?php

namespace Tests\Feature;

use App\Models\LegalDocument;
use App\Services\Docs\DocsUtils;
use App\Services\GuestPages\PageDesign;
use App\Services\Marketing\TicketFees;
use App\Services\Plans\PlatformPricing;
use App\View\Marketing\DocsPage;
use App\View\Marketing\FeaturesPage;
use App\View\Marketing\PricingPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The seven pages of the 2026-12-25 redesign: Home, Features, Pricing, Use cases, Selfhost, the docs
 * home and Browse (resources/views/marketing/daylight, resources/js/pages/daylight).
 *
 * Nothing on them fails loudly. A feature shown on a plan it is not on is a wrong claim about what the
 * product costs, a renamed hook leaves a button that does nothing, a guide that moved leaves a dead
 * link. Each test below holds one of those joins.
 */
class DaylightPagesTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    private const PAGES = ['/', '/features', '/pricing', '/use-cases', '/selfhost', '/docs', '/browse'];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        LegalDocument::create(['type' => LegalDocument::COOKIES, 'content' => 'We use cookies to keep you signed in.']);
        PlatformPricing::flush();
    }

    protected function tearDown(): void
    {
        PlatformPricing::flush();

        parent::tearDown();
    }

    private function html(string $path): string
    {
        return $this->get($path)->assertOk()->getContent();
    }

    private function page(string $path): string
    {
        $response = $this->get($path);
        $this->assertSame(200, $response->getStatusCode(), $path);

        return $response->getContent();
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);

        return new \DOMXPath($dom);
    }

    private function text(?\DOMNode $node): string
    {
        $this->assertNotNull($node);

        return trim(preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private function config(string $html, string $id): array
    {
        $this->assertSame(1, preg_match('~<script type="application/json" id="'.$id.'">(.*?)</script>~s', $html, $match), "the page no longer hands #{$id} to its script");

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    // ------------------------------------------------------------- all seven

    public function test_every_page_has_one_h1_no_id_twice_and_no_link_to_nothing(): void
    {
        $this->createEvent($this->createRole($this->createOwner(), 'venue', ['name' => 'Corner Room']), ['name' => 'First Night', 'flyer_image_url' => 'flyer_first.png']);

        foreach (self::PAGES as $path) {
            $x = $this->xpath($this->html($path));
            $this->assertSame(1, $x->query('//h1')->length, $path);

            $ids = array_map(fn ($el) => $el->getAttribute('id'), iterator_to_array($x->query('//*[@id]')));
            $this->assertSame([], array_keys(array_filter(array_count_values($ids), fn ($n) => $n > 1)), "{$path}: ids used twice");

            foreach ($x->query('//a[starts-with(@href, "#")]') as $link) {
                $this->assertContains(substr($link->getAttribute('href'), 1), [...$ids, ''], "{$path}: a link goes to nothing");
            }
        }
    }

    /** One stored copy is given to everybody: nothing may differ between two renders, or run inline. */
    public function test_every_page_is_the_same_for_everyone(): void
    {
        $own = fn (string $path) => preg_replace('/nonce="[^"]*"/', '', preg_match('~<main.*</main>~s', $this->html($path), $main) ? $main[0] : $this->fail("{$path} has no main"));

        foreach (array_diff(self::PAGES, ['/browse']) as $path) {
            $first = $own($path);
            $this->assertSame($first, $own($path), $path);
            $this->assertDoesNotMatchRegularExpression('/<[a-z][^>]*\son[a-z]+="/', $first, "{$path}: an inline handler, which the content security policy refuses");
        }
    }

    public function test_every_question_in_the_head_is_answered_on_the_page(): void
    {
        foreach (self::PAGES as $path) {
            $html = $this->html($path);
            $faqs = [];
            preg_match_all('#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#s', $html, $blocks);
            foreach ($blocks[1] as $block) {
                $data = json_decode($block, true);
                $this->assertIsArray($data, "{$path}: a JSON-LD block does not parse");
                $faqs = [...$faqs, ...array_filter($data['@graph'] ?? [$data], fn ($node) => ($node['@type'] ?? null) === 'FAQPage')];
            }
            if ($path === '/docs' || $path === '/features') {
                continue;
            }
            $this->assertCount(1, $faqs, $path);
            $page = $this->text($this->xpath($html)->query('//main')->item(0));
            foreach (reset($faqs)['mainEntity'] as $question) {
                $this->assertStringContainsString($question['name'], $page, $path);
                $this->assertStringContainsString(preg_replace('/\s+/u', ' ', strip_tags($question['acceptedAnswer']['text'])), $page, $path);
            }
        }
    }

    /** The scripts look for places by name, and a renamed one is silent. */
    public function test_every_place_a_script_looks_for_is_on_its_page(): void
    {
        $pages = ['home' => '/', 'features' => '/features', 'pricing' => '/pricing', 'use-cases' => '/use-cases', 'selfhost' => '/selfhost'];

        foreach ($pages as $script => $path) {
            $code = File::get(resource_path("js/pages/daylight/{$script}.js")).($script === 'home' ? File::get(resource_path('js/pages/daylight/home-flyer.js')) : '');
            $html = $this->html($path);
            preg_match_all("/(?:one|all)\\('\\[(data-[a-z-]+)[\\]=]/", $code, $hooks);
            preg_match_all("/(?:one|all)\\('#([a-z-]+)'/", $code, $ids);
            $this->assertNotEmpty($hooks[1], $script);
            foreach (array_unique($hooks[1]) as $hook) {
                // The street is only there with enough posters, and an admin's notice with it.
                if (! str_starts_with($hook, 'data-passing') && ! in_array($hook, ['data-at', 'data-when'], true)) {
                    $this->assertMatchesRegularExpression('/\s'.$hook.'[\s=>]/', $html, "{$script}.js looks for [{$hook}]");
                }
            }
            foreach (array_unique($ids[1]) as $id) {
                $this->assertStringContainsString('id="'.$id.'"', $html, "{$script}.js looks for #{$id}");
            }
        }
    }

    public function test_the_two_faces_that_are_preloaded_exist(): void
    {
        preg_match_all('#<link rel="preload" as="font" type="font/woff2" href="([^"]+)" crossorigin>#', $this->html('/pricing'), $match);
        $this->assertCount(2, $match[1]);

        foreach ($match[1] as $url) {
            $path = public_path(ltrim(parse_url($url, PHP_URL_PATH), '/'));
            $this->assertFileExists($path);
            $faces = dirname($path).'/font.css';
            $this->assertStringContainsString(basename($path), File::get(resource_path('css/daylight.css')).(is_file($faces) ? File::get($faces) : ''));
        }
    }

    /** "Pick your link" works before any script does: a plain form whose field sign-up reads. */
    public function test_a_link_is_picked_with_a_plain_form(): void
    {
        foreach (['/', '/pricing', '/features'] as $path) {
            $forms = $this->xpath($this->html($path))->query('//form[@data-claim-form]');
            $this->assertGreaterThan(0, $forms->length, $path);
            foreach ($forms as $form) {
                $this->assertSame(app_url('/sign_up'), $form->getAttribute('action'));
                $this->assertSame('get', $form->getAttribute('method'));
                $this->assertSame(1, (new \DOMXPath($form->ownerDocument))->query('.//input[@name="schedule"]', $form)->length);
            }
        }
    }

    // ------------------------------------------------------------- home

    /** The page it shows is the plain one, so that is what a sign-up starts on (decided 2026-12-25). */
    public function test_a_sign_up_from_home_starts_on_the_plain_page(): void
    {
        $html = $this->html('/');

        $this->assertStringNotContainsString('design=', $this->text($this->xpath($html)->query('//main')->item(0)).implode(' ', array_map(fn ($a) => $a->getAttribute('href'), iterator_to_array($this->xpath($html)->query('//a')))));
        $this->assertSame(PageDesign::CLASSIC, $this->config($html, 'home-config')['flyer']['design']);
    }

    public function test_home_s_fees_and_checkout_add_up(): void
    {
        $html = $this->html('/');
        $config = $this->config($html, 'home-config');

        $this->assertSame(['stripe', 'eventschedule', 'eventbrite', 'luma', 'ticketleap'], array_keys($config['rates']));
        $page = $this->text($this->xpath($html)->query('//main')->item(0));
        foreach (['eventschedule', 'eventbrite', 'luma', 'ticketleap'] as $key) {
            $this->assertStringContainsString(PricingPage::usd(TicketFees::cost($key, 150, 25)), $page, $key);
        }
        $this->assertStringContainsString('Checkout, $58', $page);
    }

    // ------------------------------------------------------------- pricing

    public function test_every_need_on_pricing_marks_the_plan_the_rate_card_gives_it(): void
    {
        $needs = PricingPage::data()['needs'];
        $this->assertCount(7, $needs, 'A need whose row left the rate card is dropped without a word: seven are offered');
        $this->assertSame(['free' => 1, 'pro' => 3, 'enterprise' => 3], array_count_values(array_column($needs, 'plan')));

        $x = $this->xpath($this->html('/pricing'));
        $this->assertSame(array_column($needs, 'plan'), array_map(fn ($el) => $el->getAttribute('data-need'), iterator_to_array($x->query('//*[@data-need]'))));
    }

    public function test_pricing_only_sets_us_against_checked_rates(): void
    {
        foreach (PricingPage::data()['rivals'] as $rival) {
            $this->assertStringNotContainsString('not re-checked', $rival['label'], $rival['key']);
        }
    }

    public function test_pricing_follows_the_installation_s_prices_and_trial(): void
    {
        config([
            'services.stripe_platform.price_monthly_amount' => '7',
            'services.stripe_platform.price_yearly_amount' => '70',
            'services.stripe_platform.enterprise_price_monthly_amount' => '21',
            'services.stripe_platform.enterprise_price_yearly_amount' => '210',
            'app.trial_days' => 9,
        ]);
        PlatformPricing::flush();
        $page = $this->text($this->xpath($this->html('/pricing'))->query('//main')->item(0));

        foreach ([7, 70, 21, 210] as $amount) {
            $this->assertStringContainsString(plan_price($amount), $page);
        }
        $this->assertMatchesRegularExpression('/9[- ]days?/', $page);
        $this->assertDoesNotMatchRegularExpression('/\b7[- ]days?\b/i', $page, 'a trial length is typed into the page');
    }

    public function test_the_addresses_others_link_to_still_stand(): void
    {
        foreach (['/pricing' => ['pricing-plans', 'fees', 'selfhost', 'compare', 'faq'], '/features' => ['sell', 'schedule', 'promote', 'engage', 'own-it']] as $path => $ids) {
            $html = $this->html($path);
            foreach ($ids as $id) {
                $this->assertSame(1, substr_count($html, ' id="'.$id.'"'), "{$path}#{$id}");
            }
        }
    }

    /** A paid plan's button says which plan to sign-up, which starts it there (users.arrival_intent). */
    public function test_a_plan_s_button_carries_the_plan(): void
    {
        $x = $this->xpath($this->html('/pricing'));

        foreach (['free' => '', 'pro' => '?intent=pro', 'enterprise' => '?intent=enterprise'] as $plan => $query) {
            $this->assertSame(app_url('/sign_up').$query, $x->query('//*[@id="plan-'.$plan.'"]//a')->item(0)->getAttribute('href'));
        }
    }

    /** What differs by plan is the rate card's, which /faq prints whole. */
    public function test_compare_plans_is_the_rate_card(): void
    {
        $rows = $this->xpath($this->html('/pricing'))->query('//*[@id="compare"]//tbody/tr');
        $card = PricingPage::data()['rows'];

        $this->assertSame(count($card), $rows->length);
        foreach ($card as $i => $row) {
            $cells = array_map(fn ($cell) => $this->text($cell), iterator_to_array($rows->item($i)->childNodes->count() ? (new \DOMXPath($rows->item($i)->ownerDocument))->query('./th|./td', $rows->item($i)) : []));
            $this->assertStringStartsWith($cells[0], $row[0]);
            $this->assertSame(array_map(fn ($cell) => str_replace(' / ', ' a ', $cell), array_slice($row, 1, 3)), array_slice($cells, 1));
        }
    }

    // ------------------------------------------------------------- features

    /** Each key's row in docs/FEATURES.md, by the name the row has there. Its table is the key's plan. */
    private const KEY_FEATURES = [
        'tickets' => 'Sell paid tickets',
        'registration' => 'Free event registration / RSVP',
        'promo' => 'Promo/discount codes',
        'passes' => 'Passes & subscriptions',
        'gift' => 'Gift cards',
        'installments' => 'Installment payments',
        'waitlist' => 'Ticket waitlist',
        'seating' => 'Allocated (reserved) seating',
        'recurring' => 'Recurring events',
        'sync' => 'Google Calendar sync',
        'import' => 'AI event parsing',
        'subs' => 'Sub-schedules',
        'online' => 'Online events',
        'appointments' => 'Appointment booking (1 free appointment type)',
        'requests' => 'Event requests',
        'availability' => 'Availability management',
        'newsletters' => 'Newsletter management',
        'graphics' => 'Generate event graphics',
        'signup' => 'Email subscribers (audience capture)',
        'links' => 'Short links',
        'embedcal' => 'Embed calendar on website',
        'lineup' => 'Claim a page created for you',
        'boost' => 'Event boosting with ads',
        'embedtix' => 'Embed ticket widget',
        'checkin' => 'QR code scanning at the door',
        'fan' => 'Fan videos, photos & comments on events',
        'analytics' => 'Built-in analytics',
        'polls' => 'Event polls',
        'feedback' => 'Post-event feedback',
        'carpool' => 'Carpool matching',
        'gallery' => 'Photo gallery (events + schedules)',
        'sponsors' => 'Sponsor/partner logos',
        'whitelabel' => 'Remove Event Schedule branding',
        'css' => 'Custom CSS styling',
        'labels' => 'Custom labels',
        'fields' => 'Custom fields',
        'api' => 'REST API access',
        'domain' => 'Custom domains',
        'private' => 'Internal & unlisted events',
        'team' => 'Multiple team members',
    ];

    public function test_a_key_s_plan_is_its_table_in_the_feature_reference(): void
    {
        $features = [];
        $plan = null;
        foreach (file(base_path('docs/FEATURES.md'), FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^## (Free|Pro|Enterprise) Features\b/', $line, $heading)) {
                $plan = ['Free' => 'free', 'Pro' => 'pro', 'Enterprise' => 'ent'][$heading[1]];

                continue;
            }
            if (str_starts_with($line, '## ')) {
                $plan = null;
            }
            if ($plan !== null && preg_match('/^\| ([^|~][^|]*?) \|/', $line, $row) && $row[1] !== 'Feature' && ! str_starts_with($row[1], '-')) {
                $features[$row[1]] = $plan;
            }
        }
        $this->assertGreaterThan(80, count($features), 'docs/FEATURES.md was not read');

        $keys = array_merge(...array_values(FeaturesPage::board()));
        $buttons = [];
        foreach ($this->xpath($this->html('/features'))->query('//*[@data-key]') as $button) {
            $buttons[$button->getAttribute('data-key')] = $button->getAttribute('data-plan');
        }
        $this->assertSame(array_map(fn ($key) => $key['plan'], $keys), $buttons);
        $this->assertEqualsCanonicalizing(array_keys(self::KEY_FEATURES), array_keys($keys), 'the board and KEY_FEATURES name different keys');
        $this->assertCount(40, $keys);

        foreach (self::KEY_FEATURES as $id => $feature) {
            $this->assertArrayHasKey($feature, $features, "docs/FEATURES.md has no \"$feature\" row for the \"$id\" key");
            $this->assertSame($features[$feature], $keys[$id]['plan'], "the \"$id\" key says another plan than docs/FEATURES.md gives \"$feature\"");
        }
    }

    /** Every feature page and every section of one that Home and Features name is there. */
    public function test_every_link_into_a_marketing_page_lands(): void
    {
        $pages = [];
        foreach (['/', '/features', '/pricing', '/use-cases', '/selfhost'] as $from) {
            $links = array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($this->xpath($this->html($from))->query('//main//a[@href]')));
            // The board's own links are in its script's hands until a key is pressed.
            $links = $from === '/features' ? [...$links, ...array_column(array_merge(...array_values(FeaturesPage::board())), 'url')] : $links;
            foreach (array_unique($links) as $link) {
                $url = parse_url($link);
                $path = $url['path'] ?? '/';
                if (($url['host'] ?? '') !== parse_url(marketing_url('/'), PHP_URL_HOST) || ! preg_match('~^/(features|for-|docs|[a-z-]+$)~', $path) || in_array($path, ['/sign_up', '/login', '/dashboard', '/demo'], true)) {
                    continue;
                }
                $pages[$path] ??= $this->page($path);
                if (isset($url['fragment'])) {
                    $this->assertStringContainsString('id="'.$url['fragment'].'"', $pages[$path], "{$from} links to {$path}#{$url['fragment']}");
                }
            }
        }
        $this->assertGreaterThan(60, count($pages));
    }

    // ------------------------------------------------------------- use cases, selfhost, docs

    public function test_every_audience_page_is_linked_from_use_cases(): void
    {
        $html = $this->html('/use-cases');
        $slugs = collect(File::files(resource_path('views/marketing')))->map(fn ($file) => $file->getBasename('.blade.php'))->filter(fn ($name) => str_starts_with($name, 'for-'));

        $this->assertGreaterThanOrEqual(33, $slugs->count());
        foreach ([...$slugs, 'community-event-calendar'] as $slug) {
            $this->assertStringContainsString('href="'.marketing_url('/'.$slug).'"', $html, "Nothing on /use-cases links to /{$slug}");
        }
    }

    public function test_every_guide_is_on_the_docs_home_and_its_links_land(): void
    {
        $html = $this->html('/docs');
        foreach (DocsUtils::pagesInGroup('user-guide') as $page) {
            $this->assertStringContainsString(route($page['route']), $html, $page['key']);
        }

        $urls = array_flip(DocsUtils::urlMap());
        $links = [...array_column(DocsPage::steps(), 'url'), ...array_values(DocsPage::asked()), ...array_column(array_merge(...array_values(DocsPage::words())), 'url')];
        $this->assertGreaterThan(40, count($links));
        $pages = [];
        foreach ($links as $link) {
            [$url, $anchor] = array_pad(explode('#', $link), 2, '');
            $this->assertArrayHasKey($url, $urls, "{$link} is not a page of the guide");
            if ($anchor !== '') {
                $pages[$url] ??= $this->html(parse_url($url, PHP_URL_PATH));
                $this->assertStringContainsString('id="'.$anchor.'"', $pages[$url], $link);
            }
        }
    }

    public function test_the_house_rules(): void
    {
        foreach ([...File::allFiles(resource_path('views/marketing/daylight')), ...File::allFiles(resource_path('views/components/daylight')), ...File::allFiles(resource_path('js/pages/daylight'))] as $file) {
            $source = $file->getContents();
            $this->assertStringNotContainsString("\u{2014}", $source, $file->getFilename().': an em-dash');
            $this->assertDoesNotMatchRegularExpression('/self-host(?!ing)/i', preg_replace('~/self-hosting[a-z-]*~', '', $source), $file->getFilename());
            $this->assertStringNotContainsString('<!--', $source, $file->getFilename().': an HTML comment is sent to every visitor');
            $this->assertStringNotContainsString('innerHTML', $source, $file->getFilename().': what somebody typed reaches the page as text');
        }
    }

    /**
     * The chat button, the cookie banner, the accessibility menu and, since every marketing page has
     * this header and footer, a hundred pages of another build are drawn beside these rules. One bare
     * class shared with the chat button (.group, the space above a section) blew it up on 2026-12-25,
     * so every rule reaches only inside an .es element.
     */
    public function test_no_rule_of_the_look_reaches_outside_it(): void
    {
        $css = preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('css/daylight.css')));
        $css = preg_replace('/@keyframes[^{]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $css);
        preg_match_all('/([^{};]+)\{/', $css, $found);
        $this->assertGreaterThan(500, count($found[1]), 'the stylesheet was not read');

        $loose = [];
        foreach ($found[1] as $list) {
            if (str_starts_with(trim($list), '@')) {
                continue;
            }
            // A comma inside :where() or :not() is not the end of a selector.
            foreach (preg_split('/,(?![^(]*\))/', $list) as $selector) {
                if (! preg_match('/\.(es|rich)(?![\w-])/', $selector)) {
                    $loose[] = trim($selector);
                }
            }
        }

        $this->assertSame([], array_values(array_unique($loose)));
    }

    /** The inner pages' half of the look, fenced the same way by the wrapper the layout puts around them. */
    public function test_every_marketing_page_has_the_one_header_and_footer(): void
    {
        foreach (['/about', '/for-djs', '/docs/tickets', '/privacy', '/nothing-here'] as $path) {
            $html = $this->get($path)->getContent();

            $this->assertSame(1, substr_count($html, 'class="nav-glass"'), $path);
            $this->assertSame(1, substr_count($html, 'id="site-menu"'), $path);
            $this->assertSame(1, substr_count($html, '<footer'), $path);
        }
    }
}
