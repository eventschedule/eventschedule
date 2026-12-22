<?php

namespace App\Console\Commands;

use App\Services\Marketing\HeroExperiment;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Console\Command;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Chrome\ChromeProcess;

/**
 * Writes public/images/social/<slug>.jpg by screenshotting each marketing hero.
 *
 * The output is JPEG, not PNG. These frames are photographic dark-mode heroes with gradients and
 * noise, which PNG stores at around 460 KB each - and WhatsApp does not render a link preview at
 * all for an image over roughly 300 KB, while other scrapers time out fetching one. The same
 * frames land at around 67 KB as JPEG at quality 82, none of them over 300 KB, and at this size
 * the difference is not visible.
 *
 * The .png files generated before that change are deliberately left on disk: links already shared
 * point at them. Nothing regenerates them, and the marketing layout prefers the .jpg.
 *
 * No .webp twin is written, and the ones that existed were deleted. These files are never
 * rendered as an <img> on any page - they exist solely as og:image, twitter:image and JSON-LD
 * screenshot targets, fetched once by a scraper and never by a visitor - so a smaller encode
 * saves no page weight, while Facebook, WhatsApp and LinkedIn do not reliably render a WebP
 * og:image. Nothing in the repo ever referenced them, so unlike the PNGs above there was no
 * shared link to keep working.
 */
class GenerateSocialImages extends Command
{
    protected $signature = 'app:generate-social-images
        {--page= : Generate a single page image}
        {--force : Overwrite existing files}
        {--convert-existing : Re-encode the PNGs already on disk as JPEG instead of capturing anything}';

    protected $description = 'Generate social/OG images by screenshotting marketing page heroes with ChromeDriver';

    private array $serverPipes = [];

    /**
     * The OG image size the marketing layout declares in og:image:width / og:image:height.
     * Keep the two in step: a capture that is not this size gets re-cropped by every scraper.
     */
    private const WIDTH = 1200;

    private const HEIGHT = 630;

    /** Measured: 82 keeps every 1200x630 hero under 300 KB, averaging around 67 KB. */
    private const JPEG_QUALITY = 82;

    private const PAGES = [
        // Core pages
        'home' => '/',
        'features' => '/features',
        'pricing' => '/pricing',
        'about' => '/about',
        'examples' => '/examples',
        'browse' => '/browse',
        'faq' => '/faq',
        'why-create-account' => '/why-create-account',

        // Feature pages
        'features-ticketing' => '/features/ticketing',
        'features-ai' => '/features/ai',
        'features-calendar-sync' => '/features/calendar-sync',
        'features-analytics' => '/features/analytics',
        'features-integrations' => '/features/integrations',
        'features-custom-fields' => '/features/custom-fields',
        'features-team-scheduling' => '/features/team-scheduling',
        'features-sub-schedules' => '/features/sub-schedules',
        'features-online-events' => '/features/online-events',
        'features-newsletters' => '/features/newsletters',
        'features-recurring-events' => '/features/recurring-events',
        'features-embed-calendar' => '/features/embed-calendar',
        'features-fan-videos' => '/features/fan-videos',
        'features-boost' => '/features/boost',
        'features-private-events' => '/features/private-events',
        'features-event-graphics' => '/features/event-graphics',
        'features-polls' => '/features/polls',
        'features-white-label' => '/features/white-label',
        'features-custom-css' => '/features/custom-css',
        'features-custom-domain' => '/features/custom-domain',
        'features-custom-labels' => '/features/custom-labels',
        'features-embed-tickets' => '/features/embed-tickets',
        'features-availability' => '/features/availability',
        'features-feedback' => '/features/feedback',
        'features-carpool' => '/features/carpool',
        'features-registration' => '/features/registration',
        'features-booking-requests' => '/features/booking-requests',
        'features-lineup' => '/features/lineup',
        'features-vendor-map' => '/features/vendor-map',
        'features-participants' => '/features/participants',

        // Integration pages
        'google-calendar' => '/google-calendar',
        'caldav' => '/caldav',
        'stripe' => '/stripe',
        'invoiceninja' => '/invoiceninja',
        'stackapella' => '/stackapella',

        // For-X persona pages
        'for-talent' => '/for-talent',
        'for-venues' => '/for-venues',
        'for-curators' => '/for-curators',
        'for-djs' => '/for-djs',
        'for-comedians' => '/for-comedians',
        'for-circus-acrobatics' => '/for-circus-acrobatics',
        'for-magicians' => '/for-magicians',
        'for-spoken-word' => '/for-spoken-word',
        'for-bars' => '/for-bars',
        'for-nightclubs' => '/for-nightclubs',
        'for-music-venues' => '/for-music-venues',
        'for-theaters' => '/for-theaters',
        'for-comedy-clubs' => '/for-comedy-clubs',
        'for-restaurants' => '/for-restaurants',
        'for-breweries-and-wineries' => '/for-breweries-and-wineries',
        'for-art-galleries' => '/for-art-galleries',
        'for-community-centers' => '/for-community-centers',
        'for-fitness-and-yoga' => '/for-fitness-and-yoga',
        'for-farmers-markets' => '/for-farmers-markets',
        'for-craft-fairs' => '/for-craft-fairs',
        'for-flea-markets' => '/for-flea-markets',
        'for-conferences-and-expos' => '/for-conferences-and-expos',
        'for-hotels-and-resorts' => '/for-hotels-and-resorts',
        'for-libraries' => '/for-libraries',
        'for-churches' => '/for-churches',
        'for-nonprofits' => '/for-nonprofits',
        'for-festivals' => '/for-festivals',
        'community-event-calendar' => '/community-event-calendar',
        'wordpress-event-calendar' => '/wordpress-event-calendar',
        'event-landing-page' => '/event-landing-page',
        'for-webinars' => '/for-webinars',
        'for-live-concerts' => '/for-live-concerts',
        'for-online-classes' => '/for-online-classes',
        'for-virtual-conferences' => '/for-virtual-conferences',
        'for-live-qa-sessions' => '/for-live-qa-sessions',
        'for-ai-agents' => '/for-ai-agents',

        // Comparison pages
        'use-cases' => '/use-cases',
        'compare' => '/compare',
        'ticket-fee-calculator' => '/ticket-fee-calculator',
        'event-agenda-maker' => '/event-agenda-maker',
        'tools' => '/tools',
        'add-to-calendar-generator' => '/add-to-calendar-generator',
        'seating-chart-maker' => '/seating-chart-maker',
        'event-flyer-maker' => '/event-flyer-maker',
        'eventbrite-alternative' => '/eventbrite-alternative',
        'luma-alternative' => '/luma-alternative',
        'ticket-tailor-alternative' => '/ticket-tailor-alternative',
        'google-calendar-alternative' => '/google-calendar-alternative',
        'meetup-alternative' => '/meetup-alternative',
        'dice-alternative' => '/dice-alternative',
        'brown-paper-tickets-alternative' => '/brown-paper-tickets-alternative',
        'splash-alternative' => '/splash-alternative',
        'sched-alternative' => '/sched-alternative',
        'whova-alternative' => '/whova-alternative',
        'accelevents-alternative' => '/accelevents-alternative',
        'tito-alternative' => '/tito-alternative',
        'addevent-alternative' => '/addevent-alternative',
        'pretix-alternative' => '/pretix-alternative',
        'humanitix-alternative' => '/humanitix-alternative',
        'eventzilla-alternative' => '/eventzilla-alternative',
        'hi-events-alternative' => '/hi-events-alternative',
        'songkick-alternative' => '/songkick-alternative',

        // Replacement pages
        'replace' => '/replace',
        'mailchimp-replacement' => '/mailchimp-replacement',
        'linktree-replacement' => '/linktree-replacement',
        'google-sheets-replacement' => '/google-sheets-replacement',
        'calendly-replacement' => '/calendly-replacement',
        'doodle-replacement' => '/doodle-replacement',
        'qr-code-generator-replacement' => '/qr-code-generator-replacement',
        'squarespace-replacement' => '/squarespace-replacement',
        'notion-replacement' => '/notion-replacement',

        // Deployment options
        'selfhost' => '/selfhost',
        'saas' => '/saas',
        'open-source' => '/open-source',

        // Other
        'contact' => '/contact',
        'docs' => '/docs',
        'search' => '/search',
        'privacy' => '/privacy',
        'terms-of-service' => '/terms-of-service',
        'self-hosting-terms-of-service' => '/self-hosting-terms-of-service',
        'blog' => '/blog',
    ];

    public function handle(): int
    {
        $pages = self::PAGES;
        $singlePage = $this->option('page');
        if ($singlePage) {
            if (! isset($pages[$singlePage])) {
                $this->error("Unknown page: {$singlePage}. Available pages: ".implode(', ', array_keys($pages)));

                return 1;
            }
            $pages = [$singlePage => $pages[$singlePage]];
        }

        $force = $this->option('force');
        $outputDir = public_path('images/social');

        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        if ($this->option('convert-existing')) {
            return $this->convertExisting($outputDir, $force);
        }

        // Temporarily remove Vite hot file so @vite uses built assets
        $hotFile = public_path('hot');
        $hotFileBackup = null;
        if (file_exists($hotFile)) {
            $hotFileBackup = $hotFile.'.bak';
            rename($hotFile, $hotFileBackup);
            $this->line('Temporarily moved Vite hot file to use built assets.');
        }

        try {
            return $this->generate($pages, $force, $outputDir);
        } finally {
            if ($hotFileBackup && file_exists($hotFileBackup)) {
                rename($hotFileBackup, $hotFile);
            }
        }
    }

    private function generate(array $pages, bool $force, string $outputDir): int
    {
        // Start temporary server with IS_NEXUS=true so marketing routes work at root paths
        $port = $this->findAvailablePort();
        $this->info("Starting temporary server on port {$port}...");

        $serverProcess = $this->startServer($port);
        if (! $serverProcess) {
            $this->error('Failed to start temporary server.');

            return 1;
        }

        if (! $this->waitForServer($port)) {
            $this->error('Server failed to start within timeout.');
            $this->stopServer($serverProcess);

            return 1;
        }

        $this->info('Server ready.');

        // Start ChromeDriver on a dynamic port
        $chromePort = $this->findAvailablePort();
        $chromeProcess = (new ChromeProcess)->toProcess(["--port={$chromePort}"]);
        $chromeProcess->start();

        if (! $this->waitForServer($chromePort)) {
            $this->error('ChromeDriver failed to start. Run: php artisan dusk:chrome-driver');
            $this->error($chromeProcess->getErrorOutput());
            $this->stopServer($serverProcess);

            return 1;
        }

        $this->info("ChromeDriver ready on port {$chromePort}.");

        $baseUrl = "http://127.0.0.1:{$port}";

        // Create WebDriver with OG image dimensions
        $options = (new ChromeOptions)->addArguments([
            '--window-size='.self::WIDTH.','.self::HEIGHT,
            '--disable-gpu',
            // The homepage's sign is drawn with WebGL, here without a graphics card.
            '--enable-unsafe-swiftshader',
            '--headless=new',
            '--disable-search-engine-choice-screen',
            '--force-device-scale-factor=1',
            '--hide-scrollbars',
        ]);

        $driver = RemoteWebDriver::create(
            "http://localhost:{$chromePort}",
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options)
        );

        // Dusk can only write PNG, and the deliverable is a JPEG, so captures land in a scratch
        // directory and never in public/images/social - which is also what keeps the pre-JPEG
        // .png files there intact for links that were already shared.
        $captureDir = sys_get_temp_dir().'/eventschedule-social-'.getmypid();

        if (! is_dir($captureDir)) {
            mkdir($captureDir, 0755, true);
        }

        Browser::$baseUrl = $baseUrl;
        Browser::$storeScreenshotsAt = $captureDir;

        $browser = new Browser($driver);

        // --window-size sets the OUTER window. Headless Chrome still reserves its browser chrome
        // inside that box (143 px tall as of Chrome 152), so a 1200x630 window renders a 1200x487
        // VIEWPORT - and the W3C "Take Screenshot" command that Dusk uses returns the viewport.
        // That is why every generated image was 1200x491 while the meta tags said 1200x630.
        // Measure the chrome once and grow the window by it so the viewport is exactly the OG size.
        $chrome = $browser->script('return [window.outerWidth - window.innerWidth, window.outerHeight - window.innerHeight];')[0];
        $browser->resize(self::WIDTH + (int) $chrome[0], self::HEIGHT + (int) $chrome[1]);

        $viewport = $browser->script('return [window.innerWidth, window.innerHeight];')[0];
        if ((int) $viewport[0] !== self::WIDTH || (int) $viewport[1] !== self::HEIGHT) {
            $this->warn(sprintf(
                '  Viewport is %dx%d, expected %dx%d. Images will not match the og:image tags.',
                $viewport[0], $viewport[1], self::WIDTH, self::HEIGHT
            ));
        }

        try {
            $generated = 0;
            $skipped = 0;

            foreach ($pages as $slug => $urlPath) {
                if (! $force && file_exists("{$outputDir}/{$slug}.jpg")) {
                    $this->line("  Skipping {$slug} (already exists, use --force to overwrite)");
                    $skipped++;

                    continue;
                }

                $this->line("  Generating {$slug}...");

                $browser->visit($urlPath);

                // The temporary server runs with IS_NEXUS=true, so the homepage's headline test is
                // live and its picker swaps in a random variant. The card is what every shared link
                // previews, so it shows the default copy, whichever variant this visit drew.
                $heroCopy = json_encode(HeroExperiment::copyOf(HeroExperiment::DEFAULT));
                $browser->script("(function (copy) { var set = function (name, text) { var el = document.querySelector('[data-hero=\"' + name + '\"]'); if (el) { el.textContent = text; } }; set('l1', copy.line1); set('l2', copy.line2); set('sub', copy.subtitle); })({$heroCopy})");
                // Force dark mode
                $browser->script("document.documentElement.classList.add('dark')");

                // Drop the es-anim gate so the redesigned hero's scroll-in animations
                // (masked headline lines, fade-up copy) fall back to their fully-visible
                // static base state instead of freezing hidden when animations are disabled.
                $browser->script("document.documentElement.classList.remove('es-anim')");

                // Inject all screenshot overrides: disable animations, hide header/footer, center hero content.
                // The .mb-6:first-child rule hides a lead-in element above the headline; since 2026-09-22
                // the eyebrow sits INSIDE the h1 (x-marketing.hero-eyebrow), which makes the h1 itself the
                // first child, hence :not(h1) - without it the card is captured with no headline at all.
                // [data-cookie-consent] is the consent banner, which the capture server shows because
                // IS_NEXUS turns realtime on; since 2026-10-03 it sits centred along the bottom edge.
                $heroHeight = self::HEIGHT;
                // Pages in the house style (the layout's :hp flag, which is nearly every page but the
                // for-* ones) keep everything inside a wrapper with the id "hp", so the hero is that
                // wrapper's first section, not main's: the rules below name both parents for that
                // reason. The homepage and the five pages rebuilt around it (Features, Pricing, Use
                // Cases, Selfhost, the docs home) have a hero of their own shape (.hp-hero), which
                // these extra rules centre on the page's sky, without what means nothing on a card:
                // the name box, the film, the blank "your name" poster, the buttons, the chapter
                // index and the docs search.
                $browser->script("
                    var homeCard = ' #hp .hp-hero { height: {$heroHeight}px !important; min-height: unset !important; padding: 0 !important; overflow: hidden !important; --hp-col: 54rem !important; } #hp .hp-hero::after { display: none !important; } #hp .hp-hero-copy { position: absolute !important; top: 50% !important; left: 0 !important; right: 0 !important; transform: translateY(-50%) !important; margin: 0 auto !important; } #hp .hp-claimrow, #hp .hp-demo, #hp .hp-strip, #hp .hp-wall-label, #hp .hp-dock, #hp .hp-stage, #hp .hp-mine-plane, #hp .hp-mine-phone, #hp .hp-hero-actions, #hp .hp-toc, #hp .hp-hero-copy > div.es-d-3 { display: none !important; } #hp .hp-hero-sky { -webkit-mask-image: none !important; mask-image: none !important; } #hp .hp-h1 { font-size: 4.4rem !important; } #hp .hp-sub { font-size: 1.5rem !important; max-width: 46rem !important; } #hp .hp-hero-foot { font-size: 1.05rem !important; }';
                    var style = document.createElement('style');
                    style.textContent = '*, *::before, *::after { animation: none !important; transition: none !important; } .animate-reveal { opacity: 1 !important; } .es-mask .es-mask-line { transform: none !important; } .es-fade-up { opacity: 1 !important; transform: none !important; } header { display: none !important; } footer { display: none !important; } .es-dotnav { display: none !important; } :is(main, #hp) > section:first-of-type { height: {$heroHeight}px !important; min-height: unset !important; padding: 0 !important; overflow: hidden !important; } :is(main, #hp) > section:first-of-type .flex.justify-center.gap-4 { display: none !important; } :is(main, #hp) > section:first-of-type .relative.z-10 > .mb-6:first-child:not(h1) { display: none !important; } :is(main, #hp) > section:first-of-type nav[aria-label=\"Breadcrumb\"] { display: none !important; } :is(main, #hp) > section:first-of-type > .relative.z-10 { position: absolute !important; top: 50% !important; left: 0 !important; right: 0 !important; transform: translateY(-50%) !important; padding: 0 !important; margin: 0 auto !important; } :is(main, #hp) > section:first-of-type .relative.z-10.text-center { display: flex !important; flex-direction: column !important; align-items: center !important; gap: 2rem !important; } :is(main, #hp) > section:first-of-type .relative.z-10.text-center > * { margin-top: 0 !important; margin-bottom: 0 !important; } .fixed.bottom-4.right-4.z-50 { display: none !important; } [data-cookie-consent] { display: none !important; } main > .doc-accent-guide > section:first-of-type { height: {$heroHeight}px !important; min-height: unset !important; overflow: hidden !important; }' + homeCard;
                    document.head.appendChild(style);
                ");

                // /browse (since its 2026-10 redesign) keeps everything inside #bw, so like the
                // homepage its hero is not main's first section. Its card is its words, centred:
                // without the search box and the chips, which mean nothing on a card, and without
                // the wall, which on the capture database is whatever events it happens to hold
                // (the card before this one read "0 showing"). #bw exists on that page alone.
                $browser->script("
                    var browseCard = document.createElement('style');
                    browseCard.textContent = '#bw .bw-hero { display: flex !important; align-items: center !important; height: {$heroHeight}px !important; padding: 0 !important; } #bw .bw-hero-in { display: block !important; max-width: 66rem !important; text-align: center !important; } #bw .bw-hero-say { width: 100% !important; } #bw .bw-hero-do, #bw .bw-stage, #bw .bw-faq, #bw .bw-keep, #bw .bw-end, #bw .bw-eyebrow span { display: none !important; } #bw .bw-eyebrow { display: block !important; margin-bottom: 1.5rem !important; font-size: 1.3rem !important; } #bw .bw-h1 { font-size: 4.7rem !important; } #bw .bw-lede { font-size: 1.5rem !important; max-width: 44rem !important; margin: 1.75rem auto 0 !important; }';
                    document.head.appendChild(browseCard);
                ");

                // The homepage (since 2026-12-22) opens on a name lit up as a sign. Its card is the sign
                // and the headline, without the name box, which nobody can press on a picture. The
                // focus event stops the names the sign tries on by itself; the resize sets it again
                // in the card's own shape. .hm-hero exists on that page alone.
                $browser->script("
                    var lightsCard = document.createElement('style');
                    lightsCard.textContent = '#hp .hm-hero { height: {$heroHeight}px !important; min-height: 0 !important; } #hp .hm-hero .hm-claim, #hp .hm-bar { display: none !important; } #hp .hm-hero .hm-box { margin: 2.5rem 4rem 1.5rem !important; } #hp .hm-foh { display: block !important; padding: 0 4rem 2.75rem !important; text-align: center !important; } #hp .hm h1 { font-size: 3rem !important; } #hp .hm h1 span { display: inline !important; } #hp .hm-foh::before { inset: 0 !important; } #hp .hm-foh p { max-width: none !important; margin-inline: auto !important; font-size: 1.3rem !important; }';
                    document.head.appendChild(lightsCard);
                    if (document.getElementById('hm-name')) {
                        document.getElementById('hm-name').dispatchEvent(new Event('focus'));
                        window.dispatchEvent(new Event('resize'));
                    }
                ");

                // /saas (since its 2026-10 redesign) has a hero of two columns: its words, and
                // the stack they are about. The rules above centre a hero's words across the
                // frame, which printed this headline over the stack. Its card keeps the two side
                // by side, without the name box, the layer labels and the row of checks.
                // .sk-hero exists on that page alone.
                $browser->script("
                    var saasCard = document.createElement('style');
                    saasCard.textContent = '#hp .sk-hero .sk-hero-grid { display: grid !important; grid-template-columns: minmax(0, 0.92fr) minmax(0, 1.08fr) !important; align-items: center !important; width: auto !important; height: {$heroHeight}px !important; margin: 0 3.25rem !important; gap: 1rem !important; text-align: start !important; } #hp .sk-hero .sk-copy { display: block !important; position: static !important; transform: none !important; width: auto !important; margin: 0 !important; text-align: start !important; } #hp .sk-hero .hp-h1 { font-size: 3.7rem !important; } #hp .sk-hero .hp-sub { font-size: 1.3rem !important; margin-inline: 0 !important; } #hp .sk-hero .sk-chips, #hp .sk-hero .sk-tags { display: none !important; } #hp .sk-hero .sk-stage { max-width: none !important; } #hp .sk-hero .sk-rig { --u: 0.86rem !important; --dx: 0 !important; height: calc(var(--u) * 43) !important; padding-top: 0 !important; }';
                    document.head.appendChild(saasCard);
                ");

                $browser->pause(1500);

                // A hero taller than the frame clips at BOTH ends once it is centred, and the top
                // is where the eyebrow and the headline live. Anchor an oversized one to the top
                // so only its tail is lost. Pages that fit are untouched.
                $browser->script("
                    var hero = document.querySelector(':is(main, #hp) > section:first-of-type > .relative.z-10') || document.querySelector('#hp .hp-hero-copy');
                    if (hero && hero.getBoundingClientRect().height > {$heroHeight}) {
                        hero.style.setProperty('top', '0', 'important');
                        hero.style.setProperty('transform', 'none', 'important');
                    }
                ");

                $browser->screenshot($slug);

                $capturePath = "{$captureDir}/{$slug}.png";

                if (file_exists($capturePath) && $this->writeDerivatives($capturePath, $outputDir, $slug)) {
                    $generated++;
                    $this->line("    Generated {$slug}");
                } else {
                    $this->warn("    Failed to generate {$slug}");
                }

                if (file_exists($capturePath)) {
                    unlink($capturePath);
                }
            }

            $this->newLine();
            $this->info("Done! Generated: {$generated}, Skipped: {$skipped}");

            return 0;
        } finally {
            $browser->quit();
            $chromeProcess->stop();
            $this->stopServer($serverProcess);

            if (is_dir($captureDir)) {
                array_map('unlink', glob($captureDir.'/*') ?: []);
                @rmdir($captureDir);
            }
        }
    }

    /**
     * Turn one PNG capture into the file that ships: <slug>.jpg.
     *
     * Shared by the capture loop and --convert-existing so a converted image is byte-for-byte what
     * a fresh capture would have produced.
     */
    private function writeDerivatives(string $capturePath, string $outputDir, string $slug): bool
    {
        $image = @imagecreatefrompng($capturePath);

        if ($image === false) {
            return false;
        }

        try {
            // JPEG carries no alpha channel. Chrome's screenshots are opaque, so this fill only
            // ever shows through if a future capture does carry transparency, and black is what
            // the dark-mode hero sits on.
            $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($flat, 0, 0, imagecolorallocate($flat, 0, 0, 0));
            imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

            // Progressive: a scraper on a slow link gets a whole low-detail frame first rather
            // than the top third of a sharp one.
            imageinterlace($flat, true);

            $wroteJpeg = imagejpeg($flat, "{$outputDir}/{$slug}.jpg", self::JPEG_QUALITY);

            imagedestroy($flat);
        } finally {
            imagedestroy($image);
        }

        // No WebP twin. Nothing negotiates a format for these: they are only ever fetched by a
        // link-preview scraper following an og:image URL, and the ones that matter most here
        // (Facebook, WhatsApp, LinkedIn) do not reliably render WebP. See the class docblock.
        return $wroteJpeg;
    }

    /**
     * Re-encode every PNG already in the output directory as JPEG.
     *
     * A one-off for the 113 images captured before the format changed, kept in the command rather
     * than run as a throwaway script so the result is produced by exactly the code a fresh capture
     * uses. The PNGs are left where they are.
     */
    private function convertExisting(string $outputDir, bool $force): int
    {
        $converted = 0;
        $skipped = 0;
        $failed = 0;

        foreach (glob($outputDir.'/*.png') ?: [] as $png) {
            $slug = pathinfo($png, PATHINFO_FILENAME);

            if (! $force && file_exists("{$outputDir}/{$slug}.jpg")) {
                $skipped++;

                continue;
            }

            // Orphans from retired pages are still on disk at the pre-Phase-D 1200x491 crop.
            // Converting one would put a file on disk that contradicts the og:image:width /
            // og:image:height the layout declares, so leave it as the PNG it already is.
            $size = @getimagesize($png);

            if (! $size || $size[0] !== self::WIDTH || $size[1] !== self::HEIGHT) {
                $this->warn("  Skipping {$slug} (".($size ? "{$size[0]}x{$size[1]}" : 'unreadable').', not '.self::WIDTH.'x'.self::HEIGHT.')');
                $skipped++;

                continue;
            }

            if ($this->writeDerivatives($png, $outputDir, $slug)) {
                $converted++;
            } else {
                $failed++;
                $this->warn("  Failed to convert {$slug}");
            }
        }

        $this->info("Converted: {$converted}, skipped: {$skipped}, failed: {$failed}.");

        return $failed === 0 ? 0 : 1;
    }

    private function findAvailablePort(): int
    {
        $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        socket_bind($socket, '127.0.0.1', 0);
        socket_getsockname($socket, $addr, $port);
        socket_close($socket);

        return $port;
    }

    /**
     * @return resource|false
     */
    private function startServer(int $port)
    {
        $artisan = base_path('artisan');
        $cmd = sprintf(
            // exec is load-bearing: proc_open runs this through /bin/sh, so without it the pid
            // proc_get_status() reports is the SHELL's. Killing that left `artisan serve` running
            // on its random port for ever and hung proc_close() at the end of every run.
            'IS_NEXUS=true IS_HOSTED=false APP_TESTING=true DEBUGBAR_ENABLED=false PHP_CLI_SERVER_WORKERS=4 exec php %s serve --port=%d --host=127.0.0.1 --no-reload 2>/dev/null',
            escapeshellarg($artisan),
            $port
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($cmd, $descriptors, $pipes);

        if (is_resource($process)) {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $this->serverPipes = $pipes;

            return $process;
        }

        return false;
    }

    private function waitForServer(int $port, int $timeout = 10): bool
    {
        $start = time();
        while (time() - $start < $timeout) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
            if ($connection) {
                fclose($connection);

                return true;
            }
            usleep(200000);
        }

        return false;
    }

    /**
     * @param  resource  $process
     */
    private function stopServer($process): void
    {
        foreach ($this->serverPipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        $status = proc_get_status($process);
        if ($status['running']) {
            $pid = $status['pid'];
            if (PHP_OS_FAMILY === 'Windows') {
                exec("taskkill /F /T /PID {$pid} 2>/dev/null");
            } else {
                exec("kill {$pid} 2>/dev/null");
            }
        }

        proc_close($process);
    }
}
