<?php

namespace Tests\Feature;

use App\Models\PageView;
use App\Models\Webhook;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The marketing site does not hedge: it says "110 crawler signatures", "fourteen
 * event types", "twelve languages", "24 authenticated endpoints". That specificity
 * is the reason the pages are worth reading, and it is also the reason they rot -
 * every one of those numbers is a count of something that grows.
 *
 * /features/custom-labels is the worked example: it advertised 34 renameable labels
 * for months while the app offered 35, because the audience feature added one and
 * nothing connected the page to the list. MarketingCustomLabelsTest covers that one.
 * This covers the rest, and each case names the source of truth so a future edit
 * knows where to look rather than only that a number moved.
 */
class MarketingCountedClaimsTest extends TestCase
{
    private function page(string $relative): string
    {
        $path = resource_path("views/marketing/{$relative}.blade.php");
        $this->assertFileExists($path, "the page {$relative} has moved; this test needs its new path");

        return file_get_contents($path);
    }

    /**
     * The accessibility page's conformance record must not claim more coverage than it has.
     *
     * config/accessibility.php pins how many public pages were swept and when; its own docblock
     * says the number is "the same 153 config/sitemap_lastmod.php dates". That invariant broke
     * silently: the manifest grew to 161 as this release added seven marketing pages and a docs
     * page, while the sentence went on saying "every one of the 153" - a legally-toned claim of
     * complete coverage over a set that no longer included two of the flagship new pages.
     *
     * Nothing caught it, because nothing connected the pinned number to the manifest. This does.
     * The sentence now renders ":pages of the :total" with :total derived from the manifest at
     * render time, so adding a page widens the stated gap instead of falsifying the claim - and
     * the placeholder assertion below stops anyone reinstating an unqualified "every one of".
     */
    public function test_the_accessibility_conformance_claim_does_not_overstate_its_coverage(): void
    {
        $measured = (int) config('accessibility.public_pages_measured');
        $total = count(config('sitemap_lastmod', []));

        $this->assertGreaterThan(0, $measured);
        $this->assertGreaterThan(0, $total, 'the lastmod manifest is the denominator; it must not be empty');

        $this->assertLessThanOrEqual(
            $total,
            $measured,
            "the page claims $measured pages were swept but the manifest only lists $total - ".
            'either the manifest shrank or the measured count was raised without a sweep'
        );

        // Every locale must keep BOTH numbers. Dropping :total is how the claim silently becomes
        // "we measured all of them" again, which is the exact regression this pins.
        foreach (config('app.supported_languages') as $locale => $_label) {
            $file = resource_path("lang/{$locale}/accessibility.php");

            if (! file_exists($file)) {
                continue;
            }

            $line = (include $file)['section_status_measured'] ?? null;

            if ($line === null) {
                continue;
            }

            $this->assertStringContainsString(':pages', $line, "[$locale] must state how many were measured");
            $this->assertStringContainsString(':total', $line, "[$locale] must state how many pages exist");
        }
    }

    public function test_the_crawler_signature_count_matches_the_filter(): void
    {
        // PageView::isBot() holds the list inline, so read it off the method body.
        $method = new ReflectionMethod(PageView::class, 'isBot');
        $lines = file($method->getFileName());
        $body = implode('', array_slice(
            $lines,
            $method->getStartLine(),
            $method->getEndLine() - $method->getStartLine()
        ));
        preg_match_all("/^\s*'([^']+)',/m", $body, $matches);
        $count = count($matches[1]);

        $this->assertGreaterThan(50, $count, 'the signature list looks unreadable, not shorter');
        $this->assertStringContainsString(
            'data-count-to="'.$count.'"',
            $this->page('analytics'),
            "/features/analytics states a crawler-signature count; PageView::isBot() now has {$count}"
        );
    }

    public function test_the_webhook_event_type_count_matches_the_model(): void
    {
        $count = count(Webhook::EVENT_TYPES);
        $words = [12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen'];
        $this->assertArrayHasKey($count, $words, 'add the new number word to this test');

        $this->assertStringContainsString(
            $words[$count].' event types',
            $this->page('integrations'),
            "/features/integrations states the webhook event-type count; Webhook::EVENT_TYPES now has {$count}"
        );
    }

    public function test_the_language_count_matches_the_config(): void
    {
        $count = count(config('app.supported_languages'));

        // Read every marketing view AND the marketing lang file. The first draft of
        // this test read only the Blade sources and passed while the wrong number
        // sat in marketing.php's ai_description, which is where the site's
        // "translate to N languages" line actually lives.
        // array_merge, NOT +. The union operator keys on index, so the lang file at
        // index 0 of the third array was silently dropped and this test passed with
        // the wrong number sitting in it - which is exactly what it happened to be
        // guarding against.
        $sources = array_merge(
            glob(resource_path('views/marketing/*.blade.php')) ?: [],
            glob(resource_path('views/marketing/*/*.blade.php')) ?: [],
            [lang_path('en/marketing.php')]
        );

        $seen = 0;
        foreach (array_unique($sources) as $file) {
            preg_match_all('/(\d{1,2})\s+languages\b/i', file_get_contents($file), $matches);
            foreach ($matches[1] as $stated) {
                $seen++;
                $this->assertSame((string) $count, $stated,
                    basename($file)." says {$stated} languages; config('app.supported_languages') has {$count}");
            }
        }

        $this->assertGreaterThan(0, $seen, 'nothing states the language count any more, so this test pins nothing');
    }

    public function test_the_api_endpoint_counts_match_the_routes(): void
    {
        $routes = file_get_contents(base_path('routes/api.php'));
        $marker = 'Route::middleware([ApiAuthentication::class])->group';
        $this->assertStringContainsString($marker, $routes, 'the API-key route group has been renamed');

        $behindTheKey = substr($routes, strpos($routes, $marker));
        $authenticated = preg_match_all('/Route::(get|post|put|patch|delete)/', $behindTheKey);

        $words = [22 => 'Twenty-two', 23 => 'Twenty-three', 24 => 'Twenty-four', 25 => 'Twenty-five', 26 => 'Twenty-six',
            27 => 'Twenty-seven', 28 => 'Twenty-eight', 29 => 'Twenty-nine', 30 => 'Thirty', 31 => 'Thirty-one',
            32 => 'Thirty-two', 33 => 'Thirty-three', 34 => 'Thirty-four', 35 => 'Thirty-five', 36 => 'Thirty-six',
            37 => 'Thirty-seven', 38 => 'Thirty-eight', 39 => 'Thirty-nine', 40 => 'Forty', 41 => 'Forty-one'];
        $this->assertArrayHasKey($authenticated, $words, 'add the new number word to this test');

        $this->assertStringContainsString(
            $words[$authenticated].' authenticated endpoints',
            $this->page('open-source'),
            "/open-source states the authenticated endpoint count; routes/api.php now has {$authenticated}"
        );
        // The section's heading says the same number again, in words.
        $this->assertMatchesRegularExpression(
            '/'.$words[$authenticated].' endpoints,\s*<span[^>]*>one header\.<\/span>/',
            $this->page('open-source'),
            "the API heading on /open-source states the authenticated endpoint count; routes/api.php now has {$authenticated}"
        );
    }

    /**
     * /for-ai-agents prints the API as a ledger of 44 rows and states that number
     * in its own meta description. The count is the easy half: what actually
     * matters is that each printed row is a route that exists, because a reader
     * of that page is an agent about to call it.
     *
     * 44: the page documents the three auth routes plus the 41 behind the key,
     * and leaves out the four machine-to-machine ones (translation suggestions,
     * federation), the /admin/realtime browser beacon and the operator's growth
     * data pull (/api/internal/growth), none of which anything on that page would
     * ever call.
     */
    public function test_the_ai_agent_ledger_matches_the_routes(): void
    {
        $source = $this->page('for-ai-agents');
        $start = strpos($source, '$ledger = [');
        $this->assertNotFalse($start, 'the /for-ai-agents endpoint ledger has been renamed');
        $ledger = substr($source, $start, strpos($source, "\n        ];", $start) - $start);

        preg_match_all("/\['(GET|POST|PUT|DELETE)',\s*'(\/api\/[^']*)'/", $ledger, $rows, PREG_SET_ORDER);
        $this->assertGreaterThan(20, count($rows), 'the ledger looks truncated, not shorter');

        $routes = file_get_contents(base_path('routes/api.php'));

        $absent = [];
        foreach ($rows as [, $verb, $path]) {
            // routes/api.php declares them without the /api prefix, and {id}
            // placeholders are named there too, so compare on the literal path.
            $needle = 'Route::'.strtolower($verb)."('".substr($path, 4)."'";
            if (! str_contains($routes, $needle)) {
                $absent[] = "{$verb} {$path}";
            }
        }

        $this->assertSame([], $absent,
            "these endpoints are printed on /for-ai-agents but are not in routes/api.php:\n".implode("\n", $absent));

        $this->assertStringContainsString(
            count($rows).' REST endpoints',
            $source,
            'the stated endpoint count and the ledger have drifted apart'
        );
    }

    public function test_the_openapi_counts_match_the_published_spec(): void
    {
        $spec = json_decode(file_get_contents(public_path('api/openapi.json')), true);
        $this->assertIsArray($spec['paths'] ?? null, 'the published OpenAPI spec has no paths');

        $paths = count($spec['paths']);
        $operations = 0;
        foreach ($spec['paths'] as $methods) {
            foreach (array_keys($methods) as $verb) {
                if (in_array($verb, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $operations++;
                }
            }
        }

        $source = $this->page('open-source');
        $this->assertMatchesRegularExpression(
            '/Thirty-two paths, forty-four operations/i',
            $source,
            "/open-source states the OpenAPI shape; public/api/openapi.json now has {$paths} paths and {$operations} operations"
        );
        $this->assertSame(32, $paths);
        $this->assertSame(44, $operations);
    }
}
