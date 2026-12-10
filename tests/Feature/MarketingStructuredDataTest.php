<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketingController;
use App\Models\BlogPost;
use App\Models\LegalDocument;
use App\Utils\DocsUtils;
use App\Utils\PlatformPricing;
use App\Utils\SeoUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The marketing layout and several marketing pages emit JSON-LD. A block that does not parse is
 * invisible to Google and silent in the browser, so nothing else in the suite would catch it.
 *
 * The one failure mode worth naming: the BreadcrumbList used to interpolate the page title with
 * {{ }}, which HTML-escapes but does NOT JSON-escape. A title carrying a double quote produced a
 * raw " inside a JSON string and invalidated the whole block, and the layout hands that title to
 * every subpage on the site.
 */
class MarketingStructuredDataTest extends TestCase
{
    // The homepage queries the events table for its poster wall.
    use RefreshDatabase;

    /** See test_a_double_quote_in_the_page_title_does_not_break_the_breadcrumb for the depth. */
    private const QUOTE_FIXTURE_PATH = '/seo/breadcrumb/quote-fixture';

    /** The same fixture twice, once with a hostile breadcrumb title and once without. */
    private const PLAIN_FIXTURE_PATH = '/seo/breadcrumb/plain-fixture';

    private const SCRIPT_FIXTURE_PATH = '/seo/breadcrumb/script-fixture';

    /** Every page whose structured data this test walks. */
    private const PAGES = [
        '/',
        '/about',
        '/features/allocated-seating',
        '/features/passes',
        '/features/ticketing',
        '/for-djs',
    ];

    public function test_every_json_ld_block_on_the_marketing_pages_parses(): void
    {
        foreach (self::PAGES as $path) {
            $blocks = $this->jsonLdBlocks($this->get($path)->assertOk()->getContent());

            $this->assertNotEmpty($blocks, "{$path} emits no JSON-LD at all");

            foreach ($blocks as $i => $block) {
                $this->assertIsArray(
                    $block,
                    "JSON-LD block {$i} on {$path} did not decode"
                );
            }
        }
    }

    public function test_a_double_quote_in_the_page_title_does_not_break_the_breadcrumb(): void
    {
        $this->pinAppUrl('https://eventschedule.test');

        // A real page cannot be relied on to carry a quote in its title, so bind one that does.
        // strip_tags and html_entity_decode are exercised too: the slot arrives already rendered.
        //
        // Three segments deep on purpose: a route added at runtime is appended AFTER
        // `/{subdomain}` and `/{subdomain}/{slug}` in routes/web.php, so any shorter path is
        // swallowed by the guest portal's catch-all and 302s before this ever runs.
        Route::get(self::QUOTE_FIXTURE_PATH, fn () => Blade::render(<<<'BLADE'
            <x-marketing-layout>
                <x-slot name="title">Sound &amp; "Vision" - Event Schedule</x-slot>
                <x-slot name="description">A page whose title carries a double quote.</x-slot>
                <x-slot name="breadcrumbTitle">Sound &amp; <em>"Vision"</em></x-slot>
                <p>Body.</p>
            </x-marketing-layout>
            BLADE));

        $blocks = $this->jsonLdBlocks($this->get(self::QUOTE_FIXTURE_PATH)->assertOk()->getContent());

        $breadcrumb = $this->nodeOfType($blocks, 'BreadcrumbList');
        $this->assertNotNull($breadcrumb, 'the layout emitted no BreadcrumbList');

        $last = end($breadcrumb['itemListElement']);
        $this->assertSame('Sound & "Vision"', $last['name']);

        // The deepest crumb is this page, so it has to agree with the canonical, which is built
        // from config('app.url') rather than from whatever host served the request.
        $this->assertSame('https://eventschedule.test'.self::QUOTE_FIXTURE_PATH, $last['item']);
        $this->assertSame(1, $breadcrumb['itemListElement'][0]['position']);
        $this->assertSame('Home', $breadcrumb['itemListElement'][0]['name']);
    }

    /**
     * The other half of that rewrite. {{ }} HTML-escapes, so it could never emit a literal
     * "</script>"; an encoder carrying only the UNESCAPED flags can, and a
     * <script type="application/ld+json"> element is raw text, so that string closes it and
     * everything after it is markup the browser runs.
     *
     * The layout hands the breadcrumb title to every subpage on the site, which is why this is
     * asserted here rather than only where a title happens to come from the database.
     */
    public function test_a_closing_script_tag_in_the_page_title_cannot_break_out_of_the_breadcrumb(): void
    {
        $this->pinAppUrl('https://eventschedule.test');

        // Written as entities so the slot renders the payload as TEXT, which is what a title read
        // out of the database looks like by the time the layout sees it. $crumbName strips tags
        // before it decodes entities, so this survives to the encoder intact - as it should.
        Route::get(self::PLAIN_FIXTURE_PATH, fn () => Blade::render(<<<'BLADE'
            <x-marketing-layout>
                <x-slot name="title">A Fixture - Event Schedule</x-slot>
                <x-slot name="description">A page used to count the script elements on it.</x-slot>
                <x-slot name="breadcrumbTitle">Seating Charts</x-slot>
                <p>Body.</p>
            </x-marketing-layout>
            BLADE));

        Route::get(self::SCRIPT_FIXTURE_PATH, fn () => Blade::render(<<<'BLADE'
            <x-marketing-layout>
                <x-slot name="title">A Fixture - Event Schedule</x-slot>
                <x-slot name="description">A page used to count the script elements on it.</x-slot>
                <x-slot name="breadcrumbTitle">Seating &lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt; Charts</x-slot>
                <p>Body.</p>
            </x-marketing-layout>
            BLADE));

        $plain = $this->get(self::PLAIN_FIXTURE_PATH)->assertOk()->getContent();
        $body = $this->get(self::SCRIPT_FIXTURE_PATH)->assertOk()->getContent();

        // The count is the whole assertion: an escaped payload adds no element, an unescaped one
        // adds the <script> it smuggled in.
        $this->assertSame(
            substr_count($plain, '<script'),
            substr_count($body, '<script'),
            'the breadcrumb title opened a script element of its own'
        );
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);

        // And the block still parses and still says what it is supposed to say.
        $breadcrumb = $this->nodeOfType($this->jsonLdBlocks($body), 'BreadcrumbList');
        $this->assertNotNull($breadcrumb, 'the layout emitted no BreadcrumbList');
        $this->assertSame(
            'Seating </script><script>alert(1)</script> Charts',
            end($breadcrumb['itemListElement'])['name']
        );
    }

    /**
     * compare-single and replace-single render every comparison and replacement page from
     * controller data, and both once built their HowTo block by hand with
     * {{ str_replace('"', '\\"', ...) }}. Blade then HTML-escaped the quote the str_replace had
     * just escaped, so `\&quot;` - not a JSON escape at all - reached the page, and one double quote
     * in a competitor name or a step invalidated the whole block. The HowTo is gone (2026-12-10),
     * but the name still rides in the WebPage node and the questions in the FAQPage.
     *
     * Rendered from the real data with the name, the steps and a question swapped for a hostile
     * string, beside a control with plain ones: every block must decode, the WebPage and the
     * FAQPage must say exactly what they were given, the steps must stay out of the structured
     * data, and neither template may gain a <script> element.
     */
    public function test_the_compare_and_replace_templates_encode_their_json_ld(): void
    {
        $hostile = 'Rock "N" Roll\'s </script><script>alert(1)</script> & Co';
        $controller = app(MarketingController::class);

        $templates = [
            'compare-single' => (new \ReflectionMethod($controller, 'getComparisonData'))->invoke($controller, 'eventbrite'),
            'replace-single' => (new \ReflectionMethod($controller, 'getReplacementData'))->invoke($controller, 'mailchimp'),
        ];

        foreach ($templates as $view => $data) {
            $render = function (string $variant, string $text) use ($view, $data) {
                $path = '/seo/json-ld/'.$view.'-'.$variant;
                $data['name'] = $text;
                $data['short_name'] = $text;
                $data['switch_steps'] = [
                    ['title' => $text, 'description' => 'Step one for '.$text],
                    ['title' => 'Then '.$text, 'description' => 'Step two for '.$text],
                ];
                $data['faq'] = [['question' => 'Is '.$text.' free?', 'answer' => 'Answer for '.$text]];

                Route::get($path, fn () => view('marketing.'.$view, $data));

                return $this->get($path)->assertOk()->getContent();
            };

            $control = $render('control', 'Plain Tool');
            $body = $render('hostile', $hostile);

            $blocks = $this->jsonLdBlocks($body);
            $this->assertNotEmpty($blocks, "{$view} emitted no JSON-LD");

            foreach ($blocks as $i => $block) {
                $this->assertIsArray($block, "JSON-LD block {$i} on {$view} did not decode");
            }

            // The steps are on the page and nowhere in the structured data.
            $this->assertNull($this->nodeOfType($blocks, 'HowTo'), "{$view} carries a HowTo block again");
            $this->assertStringContainsString(e('Step one for '.$hostile), $body, "{$view} lost its visible steps");

            $faqPage = $this->nodeOfType($blocks, 'FAQPage');
            $this->assertNotNull($faqPage, "{$view} lost its FAQPage block");
            $this->assertSame(
                [['@type' => 'Question', 'name' => 'Is '.$hostile.' free?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Answer for '.$hostile]]],
                $faqPage['mainEntity']
            );

            // The competitor or the replaced tool is quoted into the page's WebPage node too.
            $this->assertSame(
                [['@type' => 'Brand', 'name' => $hostile]],
                $this->nodeOfType($blocks, 'WebPage')['mentions'] ?? null,
                "{$view}: the WebPage does not mention the competitor exactly"
            );

            // An escaped payload adds no element; an unescaped one adds the <script> it smuggled in.
            $this->assertSame(
                substr_count($control, '<script'),
                substr_count($body, '<script'),
                "{$view}: the name opened a script element of its own"
            );
            $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        }
    }

    /**
     * Google shows neither HowTo nor FAQ results for a site like this one since 2023, so the
     * markup only told it the pages were templated: in 2026-11 FAQPage was on 150 of 196 marketing
     * pages, most of them 10 to 17 questions long, and HowTo on 92. Since 2026-12-10 no page
     * carries HowTo, FAQPage is kept only where a page asks six questions or fewer, and every
     * question it names is one the page shows.
     *
     * /faq is the one long one, because the whole page is questions and answers. /for-ai-agents is
     * being rewritten on its own; take it off this list when its FAQ is six or fewer.
     */
    public function test_no_page_carries_howto_and_faq_markup_is_short_and_visible(): void
    {
        $longFaqAllowed = ['/faq', '/for-ai-agents'];

        $xml = simplexml_load_string($this->get('/sitemap-pages.xml')->assertOk()->streamedContent());
        $paths = collect(iterator_to_array($xml->url, false))->map(fn ($node) => parse_url((string) $node->loc, PHP_URL_PATH) ?: '/')->all();
        $this->assertGreaterThan(100, count($paths), 'fixture: the sitemap lists the marketing pages');

        $withFaq = 0;
        foreach ($paths as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $blocks = $this->jsonLdBlocks($html);

            $howTos = [];
            $faqPages = [];
            foreach ($blocks as $block) {
                $this->collectNodesOfType($block, 'HowTo', $howTos);
                $this->collectNodesOfType($block, 'FAQPage', $faqPages);
            }

            $this->assertSame([], $howTos, "{$path} carries HowTo markup");
            $this->assertLessThanOrEqual(1, count($faqPages), "{$path} carries two FAQPage blocks");

            if ($faqPages === []) {
                continue;
            }

            $withFaq++;
            $questions = array_column($faqPages[0]['mainEntity'] ?? [], 'name');
            $this->assertNotEmpty($questions, "{$path} carries an empty FAQPage");

            if (! in_array($path, $longFaqAllowed, true)) {
                $this->assertLessThanOrEqual(6, count($questions), "{$path} marks up ".count($questions).' questions; keep FAQPage to six or fewer');
            }

            $visible = preg_replace('~<script\b[^>]*>.*?</script>~s', '', $html);
            foreach ($questions as $question) {
                $this->assertStringContainsString(e($question), $visible, "{$path} marks up a question it does not show: {$question}");
            }
        }

        $this->assertGreaterThan(50, $withFaq, 'fixture: pages with a short FAQ keep their FAQPage');
    }

    /**
     * One publisher, drawn one way. The layout named dark_logo.png as the Organization's logo while
     * the docs and the blog named light_logo.png as the publisher of the very same @id, so the nodes
     * that are meant to merge disagreed about what the publisher looks like. Every copy now comes
     * from SeoUtils::organization().
     */
    public function test_every_publisher_logo_is_the_one_dark_logo(): void
    {
        $post = BlogPost::create([
            'title' => 'A Post About Calendars',
            'slug' => 'a-post-about-calendars',
            'content' => '<p>Body copy.</p>',
            'is_published' => true,
            'published_at' => now()->subWeek(),
        ]);

        $logo = config('app.url').'/images/dark_logo.png';

        foreach (['/', '/docs', '/docs/getting-started', '/blog', '/blog/'.$post->slug] as $path) {
            $found = ['logos' => [], 'ids' => []];

            foreach ($this->jsonLdBlocks($this->get($path)->assertOk()->getContent()) as $block) {
                $this->collectOrganizations($block, $found);
            }

            $this->assertNotEmpty($found['logos'], "{$path} names no publisher logo");
            $this->assertSame([$logo], array_values(array_unique($found['logos'])), "{$path} names another logo");
            $this->assertSame([config('app.url').'/#organization'], array_values(array_unique($found['ids'])),
                "{$path} names an Organization other than the site's own");
        }
    }

    /**
     * The docs <title> ends in " - Event Schedule" so a search result names the site. The
     * TechArticle headline used to copy it whole, so all 39 docs articles ended in the same two
     * words; the publisher already says who wrote them.
     */
    public function test_no_docs_article_headline_ends_with_the_brand(): void
    {
        $paths = array_merge(['/docs'], array_column(DocsUtils::pages(), 'path'));
        $checked = 0;

        foreach ($paths as $path) {
            $article = $this->nodeOfType($this->jsonLdBlocks($this->get($path)->assertOk()->getContent()), 'TechArticle');

            $this->assertNotNull($article, "{$path} has no TechArticle");
            $this->assertNotSame('', trim($article['headline']), "{$path} has an empty headline");
            $this->assertStringEndsNotWith('Event Schedule', $article['headline'], "{$path}: {$article['headline']}");
            $checked++;
        }

        $this->assertGreaterThanOrEqual(40, $checked, 'fixture: every docs page was checked');
    }

    /**
     * One product, described once.
     *
     * 92 marketing pages each emitted a SoftwareApplication of their own - "Event Schedule for Bars
     * and Pubs", "Event Schedule - Gift Cards" - with their own offers, so to a crawler the site
     * described 92 different applications, and the replace pages hung an invalid isSimilarTo off
     * theirs. Now the layout emits one node, {site}/#software, from SeoUtils::softwareApplication(),
     * and a page describes itself with a WebPage that is `about` it. Counted recursively, because a
     * product nested as a page's `about` is a second product all the same.
     */
    public function test_every_sitemap_page_describes_exactly_one_product(): void
    {
        $xml = simplexml_load_string($this->get('/sitemap-pages.xml')->assertOk()->streamedContent());
        $this->assertNotFalse($xml, 'the pages sitemap is not valid XML');

        $software = config('app.url').'/#software';
        $checked = 0;
        $webPages = 0;

        foreach ($xml->url as $node) {
            $path = parse_url((string) $node->loc, PHP_URL_PATH) ?: '/';
            $blocks = $this->jsonLdBlocks($this->get($path)->assertOk()->getContent());

            // An operator-authored policy renders on layouts/legal.blade.php, which carries no
            // structured data at all by design (see its docblock). Every other page listed here is
            // on the marketing layout.
            if ($blocks === [] && in_array($path, LegalDocument::PATHS, true)) {
                continue;
            }

            $products = [];

            foreach ($blocks as $i => $block) {
                $this->assertIsArray($block, "JSON-LD block {$i} on {$path} did not decode");
                $this->collectNodesOfType($block, 'SoftwareApplication', $products);

                if (($block['@type'] ?? null) === 'WebPage' && isset($block['@id'])) {
                    $this->assertSame(SeoUtils::canonicalUrl($path).'#webpage', $block['@id'], "{$path}: the WebPage names another URL");
                    $this->assertSame(['@id' => $software], $block['about'] ?? null, "{$path}: the WebPage is not about the product");
                    $webPages++;
                }
            }

            $this->assertCount(1, $products, "{$path} describes ".count($products).' products');
            $this->assertSame($software, $products[0]['@id'] ?? null, "{$path}: the product node is not {$software}");
            $checked++;
        }

        $this->assertGreaterThan(150, $checked, 'fixture: the whole pages sitemap was walked');
        $this->assertGreaterThan(80, $webPages, 'fixture: the marketing pages describe themselves');
    }

    /** The product node is what every WebPage points at, so it has to carry the real offers. */
    public function test_the_product_node_quotes_the_configured_plans(): void
    {
        $product = SeoUtils::softwareApplication();

        $this->assertSame(config('app.url').'/#software', $product['@id']);
        $this->assertSame(config('app.url').'/#organization', $product['publisher']['@id']);
        $this->assertSame(['Free', 'Pro', 'Enterprise'], array_column($product['offers'], 'name'));
        $this->assertSame(
            ['0', number_format(PlatformPricing::proMonthly(), 2, '.', ''), number_format(PlatformPricing::enterpriseMonthly(), 2, '.', '')],
            array_column($product['offers'], 'price')
        );
        $this->assertSame([platform_currency()], array_values(array_unique(array_column($product['offers'], 'priceCurrency'))));
    }

    public function test_about_does_not_emit_a_second_unrelated_organization(): void
    {
        $blocks = $this->jsonLdBlocks($this->get('/about')->assertOk()->getContent());

        $ids = [];
        foreach ($blocks as $block) {
            if (($block['@type'] ?? null) === 'Organization') {
                $this->assertArrayHasKey('@id', $block, 'an Organization node on /about has no @id to merge on');
                $ids[] = $block['@id'];
            }
        }

        $this->assertNotEmpty($ids, '/about lost its Organization node');
        $this->assertSame([config('app.url').'/#organization'], array_values(array_unique($ids)));
    }

    public function test_the_site_navigation_element_block_is_gone(): void
    {
        // Google does not consume SiteNavigationElement; it was ~1 KB on every one of ~150 pages.
        foreach (self::PAGES as $path) {
            foreach ($this->jsonLdBlocks($this->get($path)->getContent()) as $block) {
                $this->assertNotSame('SiteNavigationElement', $block['@type'] ?? null, "still on {$path}");
            }
        }
    }

    public function test_the_faq_schema_matches_the_visible_faq(): void
    {
        // The four for-* pages used to hand-roll this block beside a hand-written FAQ, so the two
        // could drift. Both now come off one array; this proves the copy and the schema agree.
        foreach (['/features/allocated-seating', '/for-live-concerts', '/for-djs', '/for-comedians', '/for-magicians'] as $path) {
            $body = $this->get($path)->assertOk()->getContent();

            $faq = $this->nodeOfType($this->jsonLdBlocks($body), 'FAQPage');
            $this->assertNotNull($faq, "{$path} renders an FAQ with no FAQPage schema");
            $this->assertNotEmpty($faq['mainEntity']);

            foreach ($faq['mainEntity'] as $entry) {
                $this->assertStringContainsString(
                    e($entry['name']),
                    $body,
                    "a question in {$path}'s schema is not on the page: {$entry['name']}"
                );
                $this->assertStringContainsString(
                    e($entry['acceptedAnswer']['text']),
                    $body,
                    "an answer in {$path}'s schema is not on the page"
                );
            }
        }
    }

    public function test_the_public_layouts_offer_a_favicon_google_will_accept(): void
    {
        // Google only shows a favicon in search results when it is a multiple of 48 px square.
        $this->assertFileExists(public_path('images/favicon-96.png'));
        $this->assertSame([96, 96], array_slice(getimagesize(public_path('images/favicon-96.png')), 0, 2));

        // A zero-byte favicon.ico served a 200 and taught crawlers there was no icon.
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));

        foreach (['/', '/about', '/for-djs'] as $path) {
            $body = $this->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('images/favicon.png', $body);
            $this->assertStringContainsString('images/favicon-96.png', $body);
            $this->assertStringContainsString('sizes="96x96"', $body);
        }
    }

    /**
     * The tags have to describe the actual bytes: a declared size the file does not have gets the
     * image re-cropped by every scraper, and the wrong type gets it rejected outright.
     *
     * The 300 KB ceiling is WhatsApp's - over it, it renders no link preview at all - and it is
     * why these are JPEG rather than the 460 KB PNG captures they started as.
     */
    public function test_the_og_image_tags_describe_the_file_that_is_served(): void
    {
        foreach (['/', '/pricing'] as $path) {
            $body = $this->get($path)->assertOk()->getContent();

            preg_match('~<meta property="og:image" content="([^"]+)">~', $body, $m);
            $this->assertNotEmpty($m, $path.' declares no og:image');
            $this->assertStringEndsWith('.jpg', $m[1], $path.' should share a JPEG');

            $file = public_path('images/social/'.basename($m[1]));
            $this->assertFileExists($file);

            [$width, $height, $type] = getimagesize($file);
            $this->assertSame(IMAGETYPE_JPEG, $type, $file.' is not a JPEG');
            $this->assertSame([1200, 630], [$width, $height], $file.' is not 1200x630');
            $this->assertStringContainsString('<meta property="og:image:type" content="image/jpeg">', $body);
            $this->assertStringContainsString('<meta property="og:image:width" content="'.$width.'">', $body);
            $this->assertStringContainsString('<meta property="og:image:height" content="'.$height.'">', $body);

            $this->assertLessThan(
                300 * 1024,
                filesize($file),
                basename($file).' is over 300 KB, so WhatsApp will not render a preview for it'
            );
        }
    }

    /** Nothing shipped in the social directory may exceed the ceiling or contradict the tags. */
    public function test_every_social_image_is_a_shareable_size(): void
    {
        $offenders = [];

        foreach (glob(public_path('images/social/*.jpg')) ?: [] as $file) {
            [$width, $height] = getimagesize($file);

            if ($width !== 1200 || $height !== 630) {
                $offenders[] = basename($file)." is {$width}x{$height}";
            }

            if (filesize($file) > 300 * 1024) {
                $offenders[] = basename($file).' is '.round(filesize($file) / 1024).' KB';
            }
        }

        $this->assertSame([], $offenders, 'regenerate these with `php artisan app:generate-social-images`');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    /**
     * Every #website and #organization reference on a page names the same node, even when APP_URL
     * carries a trailing slash: the layout used to spell the site root three ways (raw config,
     * a local rtrim, SeoUtils::siteUrl()), so "https://x//#website" and "https://x/#website" would
     * have been two unlinked websites in one graph.
     */
    public function test_the_graph_ids_agree_when_app_url_has_a_trailing_slash(): void
    {
        $root = rtrim((string) config('app.url'), '/');
        $this->pinAppUrl($root.'/');

        $html = $this->get($root.'/features')->assertOk()->getContent();

        preg_match_all('~"(?:@id|url)":\s*"([^"]*#(?:website|organization))"~', $html, $m);

        $this->assertNotEmpty($m[1]);

        $ids = array_values(array_unique(array_map(fn ($id) => str_replace('\/', '/', $id), $m[1])));
        sort($ids);

        $this->assertSame([$root.'/#organization', $root.'/#website'], $ids);
    }

    private function jsonLdBlocks(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $matches);

        return array_map(function (string $raw) {
            return json_decode($raw, true);
        }, $matches[1]);
    }

    /**
     * Every Organization node anywhere in $node - a top-level block, a publisher, an author - with
     * the logo URL it names and its @id.
     *
     * @param  array{logos: array<int, string>, ids: array<int, string>}  $found
     */
    private function collectOrganizations(mixed $node, array &$found): void
    {
        if (! is_array($node)) {
            return;
        }

        if (($node['@type'] ?? null) === 'Organization') {
            if (isset($node['logo'])) {
                $found['logos'][] = is_array($node['logo']) ? ($node['logo']['url'] ?? '') : (string) $node['logo'];
            }

            if (isset($node['@id'])) {
                $found['ids'][] = $node['@id'];
            }
        }

        foreach ($node as $child) {
            $this->collectOrganizations($child, $found);
        }
    }

    /**
     * Every node of $type anywhere in $node, nested ones included.
     *
     * @param  array<int, array<string, mixed>>  $found
     */
    private function collectNodesOfType(mixed $node, string $type, array &$found): void
    {
        if (! is_array($node)) {
            return;
        }

        $types = (array) ($node['@type'] ?? []);

        if (in_array($type, $types, true)) {
            $found[] = $node;
        }

        foreach ($node as $child) {
            $this->collectNodesOfType($child, $type, $found);
        }
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @return array<string, mixed>|null
     */
    private function nodeOfType(array $blocks, string $type): ?array
    {
        foreach ($blocks as $block) {
            if (is_array($block) && ($block['@type'] ?? null) === $type) {
                return $block;
            }
        }

        return null;
    }
}
