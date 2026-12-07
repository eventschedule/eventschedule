<?php

namespace Tests\Feature\Characterization;

use App\Models\BlogPost;
use App\Models\Event;
use App\Models\Role;
use App\View\SitemapXml;
use Illuminate\Cache\ArrayStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * How the sitemap is divided, and what happens at its edges. SitemapTest and its siblings hold what
 * it lists.
 */
class SitemapCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function event(Role $role, string $name, array $columns = []): Event
    {
        $event = $this->createEvent($role, ['name' => $name, 'creator_role_id' => $role->id]);
        if ($columns) {
            DB::table('events')->where('id', $event->id)->update($columns);
        }

        return $event->fresh();
    }

    /** @return array<string, string|null> each <loc>'s path => its <lastmod> */
    private function entries(string $path): array
    {
        $parsed = simplexml_load_string($this->get($path)->assertOk()->streamedContent());
        $out = [];
        foreach ($parsed->getName() === 'sitemapindex' ? $parsed->sitemap : $parsed->url as $node) {
            $out[parse_url((string) $node->loc, PHP_URL_PATH) ?: '/'] = isset($node->lastmod) ? (string) $node->lastmod : null;
        }

        return $out;
    }

    private function lists(string $path, Event $event): bool
    {
        return (bool) array_filter(array_keys($this->entries($path)), fn ($loc) => str_contains($loc, $event->slug));
    }

    /** One schedule's own sitemap is a single file, and says in the log when it is too small. */
    public function test_a_schedules_own_sitemap_stops_at_the_cap_and_says_so(): void
    {
        $role = $this->createRole($this->createOwner());
        foreach (['One', 'Two', 'Three'] as $name) {
            $this->event($role, $name);
        }
        Log::spy();

        config(['app.sitemap_urls_per_file' => 3]);
        $this->assertCount(3, $this->entries('/'.$role->subdomain.'/sitemap.xml'));
        Log::shouldHaveReceived('warning')->withArgs(fn ($said) => is_string($said) && str_contains($said, $role->subdomain.' hit the 3-URL cap'))->once();

        config(['app.sitemap_urls_per_file' => 5]);
        $this->assertCount(4, $this->entries('/'.$role->subdomain.'/sitemap.xml'));
    }

    /** The newest events are in the first file, and the index dates each file by its newest row. */
    public function test_the_newest_events_come_first_and_date_their_file(): void
    {
        config(['app.sitemap_urls_per_file' => 2]);
        $role = $this->createRole($this->createOwner());
        $old = $this->event($role, 'Old', ['updated_at' => '2026-03-01 10:00:00']);
        $events = [
            $this->event($role, 'Middle', ['updated_at' => '2026-05-01 10:00:00']),
            $this->event($role, 'New', ['updated_at' => '2026-04-01 10:00:00']),
        ];

        $index = $this->entries('/sitemap.xml');
        $this->assertStringStartsWith('2026-05-01T10:00:00', $index['/sitemap-events-1.xml']);
        $this->assertStringStartsWith('2026-03-01T10:00:00', $index['/sitemap-events-2.xml']);
        foreach ($events as $event) {
            $this->assertTrue($this->lists('/sitemap-events-1.xml', $event), $event->name);
        }
        $this->assertTrue($this->lists('/sitemap-events-2.xml', $old));
        $this->assertFalse($this->lists('/sitemap-events-1.xml', $old));
    }

    /** A row older than any that was listed, public since the list was made, is in the last file. */
    public function test_an_older_row_that_becomes_public_is_listed_at_once(): void
    {
        $role = $this->createRole($this->createOwner());
        $hidden = $this->event($role, 'Hidden', ['is_private' => true]);
        $this->event($role, 'Shown');
        $this->assertArrayHasKey('/sitemap-events-1.xml', $this->entries('/sitemap.xml'));
        $this->assertFalse($this->lists('/sitemap-events-1.xml', $hidden));

        DB::table('events')->where('id', $hidden->id)->update(['is_private' => false]);
        $this->assertTrue($this->lists('/sitemap-events-1.xml', $hidden));
    }

    /** With the cache down there is still an index, of the pages that need no database. */
    public function test_an_index_that_cannot_be_worked_out_lists_the_pages(): void
    {
        Exceptions::fake();
        Cache::extend('sections-down', fn ($app) => Cache::repository(new class extends ArrayStore
        {
            public function many(array $keys)
            {
                foreach ($keys as $key) {
                    if (str_starts_with($key, 'sitemap:sections:')) {
                        throw new \RuntimeException('cache store down');
                    }
                }

                return parent::many($keys);
            }
        }));
        config(['cache.stores.sections-down' => ['driver' => 'sections-down'], 'cache.default' => 'sections-down']);
        $role = $this->createRole($this->createOwner());
        $this->event($role, 'Shown');

        $this->assertSame(['/sitemap-pages.xml'], array_keys($this->entries('/sitemap.xml')));
        $this->get('/sitemap-events-1.xml')->assertNotFound();
        $this->get('/sitemap-pages.xml')->assertOk();
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'cache store down');
    }

    /** A section of the blog is listed once it has the posts for a page of its own, and once. */
    public function test_the_blogs_sections_are_listed_once(): void
    {
        config(['app.sitemap_urls_per_file' => 2]);
        foreach (['promotion', 'promotion', 'promotion', 'selling-tickets', 'selling-tickets'] as $i => $category) {
            $post = new BlogPost;
            $post->forceFill(['title' => 'Post '.$i, 'slug' => 'post-'.$i, 'content' => 'Body', 'category' => $category, 'is_published' => true, 'published_at' => now()->subDays($i + 1)])->save();
        }

        $files = array_filter(array_keys($this->entries('/sitemap.xml')), fn ($path) => str_contains($path, 'sitemap-blog'));
        $this->assertCount(3, $files);
        $all = array_merge(...array_map(fn ($path) => array_keys($this->entries($path)), array_values($files)));
        $sections = fn (string $section) => count(array_filter($all, fn ($loc) => str_ends_with($loc, '/topics/'.$section)));
        $this->assertSame([1, 0], [$sections('promotion'), $sections('selling-tickets')]);
    }

    /** A schedule is listed while it has something to show: an event it took that anybody may see. */
    public function test_a_schedule_is_listed_with_an_event_to_show(): void
    {
        $columns = [
            'shown' => [], 'private' => ['is_private' => true], 'draft' => ['is_draft' => true], 'cancelled' => ['is_cancelled' => true],
            'locked' => ['event_password' => 'sesame'], 'pulled' => ['is_hidden_from_discovery' => true], 'long gone' => ['starts_at' => '2020-01-01 10:00:00'],
            'nameless' => ['slug' => ''], 'asked' => [], 'declined' => [],
        ];
        $roles = [];
        foreach ($columns as $kind => $change) {
            $roles[$kind] = $this->createRole($this->createOwner());
            $event = $this->event($roles[$kind], 'An event', $change);
            if (in_array($kind, ['asked', 'declined'], true)) {
                DB::table('event_role')->where('event_id', $event->id)->update(['is_accepted' => $kind === 'asked' ? null : false]);
            }
        }
        $this->createRole($this->createOwner());

        $this->assertSame(['/'.$roles['shown']->subdomain], array_keys($this->entries('/sitemap-schedules-1.xml')));
        $this->assertCount(1, $this->entries('/sitemap-events-1.xml'));
    }

    /** A file that breaks off half way is still a whole document. */
    public function test_a_file_that_breaks_off_is_still_a_document(): void
    {
        Exceptions::fake();
        $this->event($this->createRole($this->createOwner()), 'Shown');
        $this->assertCount(1, $this->entries('/sitemap-events-1.xml'));

        Event::retrieved(fn () => throw new \RuntimeException('broke off'));
        $this->assertSame([], $this->entries('/sitemap-events-1.xml'));
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'broke off');
    }

    /** A post is dated by its last edit, or by the day it came out when that is later. */
    public function test_a_post_is_dated_by_the_later_of_its_two_days(): void
    {
        foreach (['edited' => ['2026-02-01 08:00:00', '2026-03-01 08:00:00'], 'scheduled' => ['2026-03-05 08:00:00', '2026-01-01 08:00:00']] as $slug => [$published, $updated]) {
            $post = new BlogPost;
            $post->forceFill(['title' => $slug, 'slug' => $slug, 'content' => 'Body', 'is_published' => true, 'published_at' => $published])->save();
            DB::table('blog_posts')->where('id', $post->id)->update(['updated_at' => $updated]);
        }

        $entries = $this->entries('/sitemap-blog-1.xml');
        $dates = [];
        foreach ($entries as $loc => $date) {
            $dates[basename($loc)] = substr((string) $date, 0, 10);
        }
        $this->assertSame(['edited' => '2026-03-01', 'scheduled' => '2026-03-05'], $dates);
    }

    /** Whatever an address holds, the document it is written in is still XML. */
    public function test_an_address_cannot_break_the_document(): void
    {
        $address = "https://tenant.test/a&b<c>\"d\"'\x07/e";
        $node = simplexml_load_string(SitemapXml::urlNode($address, '2026-03-01 10:00:00'));

        $this->assertSame("https://tenant.test/a&b<c>\"d\"'/e", (string) $node->loc);
        $this->assertStringStartsWith('2026-03-01T10:00:00', (string) $node->lastmod);
        $this->assertStringNotContainsString('lastmod', SitemapXml::urlNode('https://tenant.test'));
    }
}
