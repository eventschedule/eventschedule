<?php

namespace Tests\Feature;

use App\Services\Docs\HelpUtils;
use App\Support\HelpLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** Where Help leads from each page of the portal, and the parts of a page it follows. */
class HelpLinkTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    /** The request a page is drawn for, its route found as the app finds it. */
    private function open(string $path): void
    {
        $request = Request::create('/'.$path);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        $this->app->instance('request', $request);
    }

    private function url(): string
    {
        return HelpLink::url();
    }

    /** @return array<string, string> */
    private function anchors(): array
    {
        return HelpLink::anchorMap();
    }

    public static function pages(): array
    {
        return [
            'a schedule\'s form' => ['the-attic/edit', '/docs/creating-schedules', 'section-details'],
            'its event form' => ['the-attic/edit-event/abc', null, 'section-tickets'],
            'a tab of its page' => ['the-attic/team', '/docs/managing-schedules#team', null],
            'a page under a tab' => ['the-attic/team/transfer', '/docs/managing-schedules#transfer-ownership', null],
            'settings' => ['settings', null, 'section-profile'],
            'sales' => ['sales', '/docs/tickets#managing-sales', 'tab-waitlist'],
            'the dashboard' => ['dashboard', '/docs/getting-started#dashboard', null],
            'a newsletter' => ['newsletters/abc/edit', '/docs/newsletters#newsletter-builder', null],
            'a newsletter template' => ['newsletter-templates/abc/edit', '/docs/newsletters#saved-templates', null],
            'a boost partner\'s request' => ['boost/abc/edit', '/docs/boost#partners-requests', null],
            'merging followed venues' => ['following/merge-venues', '/docs/creating-schedules#merge', null],
            'a page nobody mapped' => ['admin/plans', '/docs', null],
        ];
    }

    #[DataProvider('pages')]
    public function test_help_opens_the_guide_of_the_page(string $path, ?string $doc, ?string $anchor): void
    {
        $this->open($path);

        if ($doc) {
            $this->assertSame(marketing_url($doc), $this->url());
        }
        if ($anchor) {
            $this->assertStringContainsString('/docs/', $this->anchors()[$anchor] ?? '');
            $this->assertStringStartsWith(marketing_url(), $this->anchors()[$anchor]);
        } else {
            $this->assertSame([], $this->anchors());
        }
    }

    public static function flatPages(): array
    {
        return [
            'importing attendees' => ['sales/import', '/docs/tickets#importing-attendees'],
            'the audit log' => ['admin/audit-log', '/docs/selfhost/admin#system-audit-log'],
            'a schedule\'s plan' => ['admin/schedules/1/edit', '/docs/selfhost/admin#manage-plans'],
            'the platform\'s newsletter' => ['admin/newsletters/abc/edit', '/docs/selfhost/admin#manage-newsletters'],
            'its segment' => ['admin/newsletter-segments/abc/edit', '/docs/selfhost/admin#manage-newsletters'],
            'its template' => ['admin/newsletter-templates/abc/edit', '/docs/selfhost/admin#manage-newsletters'],
            'a blog post' => ['admin/blog/1/edit', '/docs/selfhost/admin#manage-blog'],
        ];
    }

    /**
     * Their addresses end as a schedule's pages do (/edit, /import, /audit-log), and until 2026-12
     * Help opened the guide of the schedule's page on each.
     */
    #[DataProvider('flatPages')]
    public function test_a_page_under_no_schedule_is_not_taken_for_a_schedules(string $path, string $doc): void
    {
        $this->open($path);

        $this->assertSame(marketing_url($doc), $this->url());
        $this->assertSame([], $this->anchors());
    }

    /** A page that names its own part of the guide: that, and nothing the address would add. */
    public function test_a_page_that_names_its_guide_is_followed(): void
    {
        $this->open('settings');
        $this->assertNotSame([], $this->anchors());

        HelpLink::useDoc(HelpUtils::BOOST_PARTNER_REQUESTS);

        $this->assertSame(marketing_url('/docs/boost#partners-requests'), $this->url());
        $this->assertSame([], $this->anchors());

        $this->open('settings');
        $this->assertNotSame([], $this->anchors(), 'the next page is its own');
    }

    /** The links and the map of a page as it is really served. */
    public function test_the_page_prints_its_own_links_and_map(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);

        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'href="'.marketing_url('/docs/creating-schedules').'"'), 'the footer\'s, in the rail and in the phone\'s menu, and the About dialog\'s');
        $this->assertStringContainsString('var baseUrl = '.json_encode(marketing_url('/docs/creating-schedules'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $html);
        $this->assertStringContainsString('var anchorMap = {"section-details":', $html);

        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('var anchorMap = [];', $html);
        $this->assertStringContainsString('href="'.marketing_url('/docs/getting-started#dashboard').'"', $html);
    }
}
