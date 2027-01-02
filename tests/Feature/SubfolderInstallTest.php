<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An install in a folder of its site (example.com/events, App\Support\FolderInstall).
 *
 * route(..., false), the form a page is given its addresses in so that they stay on whatever host it
 * is on (a custom domain), leaves the folder out: the booking form asked example.com for its times,
 * a ticket page for its payment's status, the App Update page how far the update had got.
 * route_path() is that form with the folder in.
 */
class SubfolderInstallTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /** Requests and pages from here on are at example.com/events. */
    private function inFolder(): void
    {
        $this->app->instance('request', Request::create('https://example.com/events/dashboard', 'GET', [], [], [], [
            'SCRIPT_NAME' => '/events/index.php', 'SCRIPT_FILENAME' => '/var/www/events/index.php',
        ]));
    }

    public function test_a_path_keeps_the_folder_and_is_the_same_as_ever_without_one(): void
    {
        $params = ['event_id' => 'abc', 'secret' => 'x y', 'q' => 'a&b'];
        $this->assertSame(route('ticket.status', $params, false), route_path('ticket.status', $params));
        $this->assertSame('/dashboard', route_path('home'));
        $this->assertSame('/', route_path('marketing.index'));
        $this->assertSame('/?a=1', route_path('marketing.index', ['a' => 1]));

        $this->inFolder();

        $this->assertSame('/events'.route('ticket.status', $params, false), route_path('ticket.status', $params));
        $this->assertSame('/events/dashboard', route_path('home'));
        $this->assertSame('/events', route_path('marketing.index'));
    }

    public function test_the_booking_form_asks_the_install(): void
    {
        $role = $this->createRole($this->createOwner());
        $type = $this->createAppointmentType($role);
        $params = ['subdomain' => $role->subdomain, 'typeSlug' => $type->slug];
        $page = parse_url(route('appointments.book_type', $params));

        // As a web server hands it over: the test client takes the folder from SCRIPT_NAME.
        $html = $this->call('GET', $page['scheme'].'://'.$page['host'].'/events/index.php'.$page['path'], [], [], [], [
            'SCRIPT_NAME' => '/events/index.php', 'SCRIPT_FILENAME' => '/var/www/events/index.php', 'PHP_SELF' => '/events/index.php',
        ])->assertOk()->getContent();

        $this->assertStringContainsString('"slotsUrl":"/events/index.php'.route('appointments.slots', $params, false).'"', html_entity_decode(stripslashes($html)));
    }

    public function test_the_update_page_asks_the_install(): void
    {
        $this->inFolder();

        $html = html_entity_decode(view('partials.app-update-progress')->render());

        $this->assertStringContainsString('"url":"/events/dashboard/app-update/status"', stripslashes($html));
    }

    /** A page's address that leaves the folder out works everywhere but there, so nobody notices. */
    public function test_no_page_is_given_a_path_without_the_folder(): void
    {
        // app_url() and canonical_url() put the folder in themselves.
        $bare = '/(?<!app_url\()(?<!canonical_url\()(?<![\w>:$])route(?<call>\((?:[^()]|(?&call))*\))/';

        $allowed = [
            'app/helpers.php' => 'what route_path() and sitemap_url() are made of',
            'app/Support/SiteDefaults.php' => 'put after the address of the site',
            'app/Http/Controllers/ProfileController.php' => 'compared with the end of a webhook address',
            'app/Http/Controllers/InvoiceNinjaController.php' => 'compared with the end of a webhook address',
            'app/Services/Docs/DocsUtils.php' => 'the key of a marketing page (nexus)',
            'app/Services/Events/EventUrls.php' => 'put after a custom domain, which has no folder',
            'app/Services/Feeds/FeedNotifier.php' => 'made absolute by the mail, with app_url()',
            'app/Http/Controllers/SupportChatGuestController.php' => 'nexus only',
            'app/View/Setups/SetupSays.php' => 'nexus only, and made absolute with app_url()',
            'app/View/Setups/SetupProgress.php' => 'nexus only, and made absolute with app_url()',
            'resources/views/partials/support-presence.blade.php' => 'nexus only',
            'resources/views/partials/support-chat-widget.blade.php' => 'hosted only',
        ];

        $found = [];
        foreach (['app', 'resources/views', 'resources/js'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = substr($file->getPathname(), strlen(base_path()) + 1);
                $code = preg_replace(['#^\s*(//|\*|/\*).*$#m', '#\{\{--.*?--\}\}#s'], '', file_get_contents($file->getPathname()));

                preg_match_all($bare, $code, $calls);
                $calls = array_filter($calls[0], fn ($call) => preg_match('/,\s*false\)$/', $call));

                // Or written out: fetch('/settings/...').
                preg_match_all('#\bfetch\([\'"`]/\w[^\'"`]*#', $code, $written);

                foreach (isset($allowed[$path]) ? [] : [...$calls, ...$written[0]] as $call) {
                    $found[] = $path.': '.$call;
                }
            }
        }

        $this->assertSame([], $found, 'Use route_path(), which keeps the folder of an install in a folder of its site.');
    }
}
