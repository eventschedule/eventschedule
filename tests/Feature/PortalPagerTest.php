<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * The page numbers under every list of the admin portal (partials/pager). Laravel's own pager says
 * "Showing 1 to 10 of 50 results" in English in every language, and its arrows do not turn round in a
 * right-to-left page, so links() draws ours unless a page names another.
 */
class PortalPagerTest extends TestCase
{
    private function pager(string $language, int $page = 2): string
    {
        $this->app->setLocale($language);

        return (string) (new LengthAwarePaginator(range(1, 10), 50, 10, $page, ['path' => '/list']))->links();
    }

    public function test_it_speaks_the_readers_language(): void
    {
        $english = $this->pager('en');
        $this->assertStringContainsString('Showing 11 to 20 of 50 results', $english);

        foreach (array_diff(array_keys(config('app.supported_languages')), ['en']) as $language) {
            $html = $this->pager($language);

            $this->assertStringContainsString(__('messages.pager_showing', ['first' => 11, 'last' => 20, 'total' => 50]), $html, $language);

            foreach (['Showing', 'results', 'Previous', 'Next', 'Go to page'] as $word) {
                $this->assertStringNotContainsString($word, $html, $language);
            }
        }
    }

    public function test_it_leads_to_the_pages_beside_this_one(): void
    {
        $html = $this->pager('en');

        $this->assertMatchesRegularExpression('~href="/list\?page=1" rel="prev"~', $html);
        $this->assertMatchesRegularExpression('~href="/list\?page=3" rel="next"~', $html);
        $this->assertStringContainsString('aria-current="page">2<', $html);

        $this->assertStringNotContainsString('rel="prev"', $this->pager('en', 1));
        $this->assertStringNotContainsString('rel="next"', $this->pager('en', 5));
    }

    /** The Sales page pages its waitlist and its feedback in place, and finds their links by this name. */
    public function test_the_sales_page_finds_its_links(): void
    {
        $script = file_get_contents(resource_path('js/pages/sales.js'));

        $this->assertStringContainsString('#waitlist-table .ap-pager a', $script);
        $this->assertStringContainsString('#feedback-table .ap-pager a', $script);
        $this->assertStringContainsString('<nav class="ap-pager"', $this->pager('en'));
    }
}
