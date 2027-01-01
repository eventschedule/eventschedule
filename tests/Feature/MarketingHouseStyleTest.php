<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * The house style: the homepage's design language (2026-10) on the other pages named in the
 * header, switched on per page with :hp="true" on the marketing layout.
 *
 * The switch does two things in the layout (a wrapper with the id "hp", and the stylesheet
 * resources/css/daylight-kit.css), and the kit re-dresses the shared components from inside
 * that wrapper. Everything it does is scoped to the wrapper, so the failure this guards against
 * is quiet in both directions: a page that lost the switch renders in the old grey with no
 * error, and a kit that leaked would change the hundred pages that never asked for it.
 */
class MarketingHouseStyleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The pages rebuilt around the homepage's own pieces (hero, line-up, bill, night band).
     * The seven pages of the daylight look (DaylightPagesTest) are not among them.
     */
    private const PAGES = ['/examples', '/saas'];

    /**
     * The marketing views that deliberately do NOT take the house style: the homepage (its own
     * inline copy), /browse, and the audience pages, each of which is a site of its own with its
     * own typefaces.
     */
    private const OWN_STYLE = ['index.blade.php', 'browse.blade.php'];

    public function test_each_page_in_the_house_style_gets_the_wrapper_the_kit_and_the_typeface_once(): void
    {
        foreach (self::PAGES as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, '<div id="hp">'), "{$path} is not wrapped once in the house style");
            $this->assertTrue($this->asksForTheKit($path), "{$path} does not load the kit");
            $this->assertSame(1, preg_match_all('#<link rel="preload" as="font" type="font/woff2" href="[^"]*Red_Hat_Display[^"]*" crossorigin>#', $html),
                "{$path} does not preload the one font file its first screen is set in");
            $this->assertSame(1, preg_match_all('#<h1\b#', $html), "{$path} must have one h1");
            // The kit names the class in its own stylesheet (to hide a nav a page forgot), so this
            // looks for the element, not the word.
            $this->assertStringNotContainsString('<nav class="es-dotnav', $html, "{$path} still draws the dots the house style dropped");
        }
    }

    public function test_a_page_that_did_not_ask_is_left_alone(): void
    {
        $html = $this->get('/for-djs')->assertOk()->getContent();

        $this->assertStringNotContainsString('id="hp"', $html);
        $this->assertFalse($this->asksForTheKit('/for-djs'));
    }

    /**
     * Every other marketing page asks for it, so a new page that forgets the attribute renders in
     * the old grey beside a hundred that do not. The guide pages ask through the docs-page
     * component, and the blog and the 404 page ask too.
     */
    public function test_every_marketing_page_but_the_ones_with_a_style_of_their_own_asks_for_it(): void
    {
        $missing = [];

        foreach (File::files(resource_path('views/marketing')) as $file) {
            $name = $file->getFilename();
            if (in_array($name, self::OWN_STYLE, true) || str_starts_with($name, 'for-')) {
                continue;
            }
            if (! str_contains(File::get($file->getPathname()), ':hp="true"')) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'these marketing pages do not take the house style (add :hp="true" to their layout tag)');

        foreach (['components/docs-page.blade.php', 'blog/index.blade.php', 'blog/show.blade.php', 'errors/404-hosted.blade.php'] as $view) {
            $this->assertStringContainsString(':hp="true"', File::get(resource_path('views/'.$view)), "{$view} lost the house style");
        }
    }

    /** A bespoke page keeps its own hero and takes the wrapper, the kit and the typeface around it. */
    public function test_a_bespoke_page_is_wrapped_without_being_rebuilt(): void
    {
        foreach (['/about', '/features/polls', '/docs/tickets'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, '<div id="hp">'), "{$path} is not wrapped once");
            $this->assertTrue($this->asksForTheKit($path), "{$path} does not load the kit");
            $this->assertStringNotContainsString('class="es-hero hp-hero', $html, "{$path} is a page with a hero of its own");
        }
    }

    /** The stylesheet is named to Vite, which is a stub here, so what the layout asked it for is read. */
    private function asksForTheKit(string $path): bool
    {
        $asked = [];
        $this->app->instance(Vite::class, new class($asked) extends Vite
        {
            public function __construct(private array &$asked) {}

            public function __invoke($entrypoints, $buildDirectory = null)
            {
                $this->asked = [...$this->asked, ...(array) $entrypoints];

                return new HtmlString('');
            }

            public function __call($method, $parameters)
            {
                return '';
            }

            public function __toString(): string
            {
                return '';
            }
        });
        $this->get($path)->assertOk();
        $this->withoutVite();

        return in_array('resources/css/daylight-kit.css', $asked, true);
    }
}
