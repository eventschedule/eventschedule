<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\UsageDaily;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\GeminiClient;
use App\Services\Imports\FullDescription;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A link to one event imports its whole description, not the sentence its event data carries.
 *
 * Ticket sites publish a one-line summary as the schema.org description and keep the full text in
 * the page; the import read the event data, ran no AI, and gave one sentence. A page wrapped in a
 * form (ASP.NET WebForms) lost its whole body to the model as well. FullDescription looks in the
 * markup first and asks the model only for a page about one event whose markup has no more, and
 * the model's answer is used only when it is the page's own text.
 *
 * Every address is an IP literal, as in LinkImportParseTest, so Http::fake() sees every request.
 */
class LinkImportDescriptionTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const PAGE = 'https://93.184.216.34/whats-on';

    private const SUMMARY = 'An evening of live jazz at the Hall.';

    private const FULL = 'An evening of live jazz at the Hall. The quartet returns after a sold-out spring tour with music from its new record and a few old favourites.';

    private const SECOND = 'Doors open at seven. The bar serves local beer and soft drinks all night, and the kitchen stays open until nine for anyone who wants a proper dinner before the band.';

    private User $owner;

    private Role $role;

    private array $prompts = [];

    private array $stages = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-10 16:00:00', 'UTC'));
        Http::preventStrayRequests();
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null, 'app.hosted' => true]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'curator', ['timezone' => 'America/New_York']);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function servePage(string $html): void
    {
        Http::fake(['93.184.216.34/whats-on' => Http::response($html, 200, ['Content-Type' => 'text/html; charset=utf-8'])]);
    }

    private function ldEvent(array $overrides = []): array
    {
        return array_merge(['@context' => 'https://schema.org', '@type' => 'MusicEvent', 'name' => 'Jazz Night',
            'startDate' => '2026-10-20T20:00:00-04:00', 'description' => self::SUMMARY], $overrides);
    }

    private function page(string $body, array ...$events): string
    {
        $blocks = implode('', array_map(fn ($event) => '<script type="application/ld+json">'.json_encode($event).'</script>', $events));

        return '<html><head><title>Jazz Night</title><meta name="description" content="'.self::SUMMARY.'">'.$blocks.'</head>'
            .'<body><nav>Home About Contact</nav>'.$body.'<footer>Copyright the Hall</footer></body></html>';
    }

    /** The model answers a description request with $description, and a page read with one row. */
    private function withAi(?string $description = null): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(function ($prompt, $image = null, $purpose = 'content', $options = []) use ($description) {
            $this->prompts[] = $prompt;
            $this->stages[] = $options['stage'] ?? 'parse';

            if (($options['stage'] ?? null) === 'event_description') {
                return [['description' => $description ?? '']];
            }

            return [['event_name' => 'Jazz Night', 'event_date_time' => '2026-10-20 20:00', 'event_details' => self::SUMMARY]];
        });
    }

    private function parse(array $extra = [])
    {
        return $this->postJson(route('event.parse', ['subdomain' => $this->role->subdomain]), ['source_url' => self::PAGE] + $extra);
    }

    private function aiRequests(): int
    {
        return (int) UsageDaily::where('operation', UsageTrackingService::GEMINI_PARSE_EVENT)
            ->where('role_id', $this->role->id)->sum('count');
    }

    public function test_a_description_block_in_the_markup_replaces_the_one_sentence_summary_without_ai(): void
    {
        $this->servePage($this->page(
            '<main><div itemscope itemtype="https://schema.org/MusicEvent"><div itemprop="description"><p>'.self::FULL.'</p><p>'.self::SECOND.'</p></div></div></main>',
            $this->ldEvent(),
        ));
        $this->withAi('should not be asked');

        $response = $this->parse()->assertOk();

        $this->assertSame('page', $response->json('meta.source'));
        $this->assertSame(self::FULL."\n\n".self::SECOND, $response->json('parsed.0.event_details'));
        $this->assertFalse($response->json('parsed.0.summary_only'));
        $this->assertSame([], $this->stages);
        $this->assertSame(0, $this->aiRequests());
    }

    public function test_a_description_that_belongs_to_the_organizer_is_not_taken(): void
    {
        $this->servePage($this->page(
            '<div itemscope itemtype="https://schema.org/Organization"><p itemprop="description">'.self::SUMMARY.' And much more about the people who run the Hall, '
            .'their history, their other rooms and their mailing list.</p></div>',
            $this->ldEvent(),
        ));

        $this->parse()->assertOk()->assertJsonPath('parsed.0.event_details', self::SUMMARY);
    }

    public function test_with_no_fuller_block_the_model_copies_the_description_once_and_it_is_counted(): void
    {
        $this->servePage($this->page('<main><h1>Jazz Night</h1><p>'.self::FULL.'</p><p>'.self::SECOND.'</p></main>', $this->ldEvent()));
        $this->withAi("## Jazz Night\n\n".self::FULL."\n\n".self::SECOND);

        $response = $this->parse()->assertOk();

        $this->assertSame(['event_description'], $this->stages);
        $this->assertSame(1, $this->aiRequests());
        $this->assertStringContainsString('word for word', $this->prompts[0]);
        $this->assertStringContainsString(self::SECOND, $this->prompts[0]);
        $this->assertSame("## Jazz Night\n\n".self::FULL."\n\n".self::SECOND, $response->json('parsed.0.event_details'));
        // The rest of the row is the event data's, which is exact.
        $this->assertSame('2026-10-20 20:00', $response->json('parsed.0.event_date_time'));
        $this->assertFalse($response->json('parsed.0.summary_only'));
    }

    public function test_a_description_the_model_wrote_rather_than_copied_is_not_used(): void
    {
        $this->servePage($this->page('<main><p>'.self::FULL.'</p><p>'.self::SECOND.'</p></main>', $this->ldEvent()));
        $this->withAi(self::FULL."\n\nAn unforgettable night that will elevate your weekend, with surprise guests and a free drink for everyone who comes early.");

        $response = $this->parse()->assertOk();

        $this->assertSame(1, $this->aiRequests());
        $this->assertSame(self::SUMMARY, $response->json('parsed.0.event_details'));
        $this->assertTrue($response->json('parsed.0.summary_only'));
    }

    public function test_an_empty_answer_keeps_the_summary_and_says_so(): void
    {
        $this->servePage($this->page('<main><p>'.self::FULL.'</p><p>'.self::SECOND.'</p></main>', $this->ldEvent()));
        $this->withAi('');

        $response = $this->parse()->assertOk();

        $this->assertSame(self::SUMMARY, $response->json('parsed.0.event_details'));
        $this->assertTrue($response->json('parsed.0.summary_only'));
    }

    public function test_a_page_with_no_more_text_than_the_summary_is_not_sent_to_the_model(): void
    {
        $this->servePage($this->page('<main><p>'.self::SUMMARY.' Tickets at the door.</p></main>', $this->ldEvent()));
        $this->withAi(self::FULL);

        $response = $this->parse()->assertOk();

        $this->assertSame([], $this->stages);
        $this->assertSame(0, $this->aiRequests());
        $this->assertTrue($response->json('parsed.0.summary_only'));
    }

    public function test_with_the_allowance_used_up_no_call_is_made_and_the_summary_is_kept(): void
    {
        UsageDaily::create(['date' => now()->toDateString(), 'operation' => UsageTrackingService::GEMINI_PARSE_EVENT,
            'role_id' => $this->role->id, 'count' => 5000]);
        $this->servePage($this->page('<main><p>'.self::FULL.'</p><p>'.self::SECOND.'</p></main>', $this->ldEvent()));
        $this->withAi(self::FULL."\n\n".self::SECOND);

        $response = $this->parse()->assertOk();

        $this->assertSame([], $this->stages);
        $this->assertSame(self::SUMMARY, $response->json('parsed.0.event_details'));
        $this->assertTrue($response->json('parsed.0.summary_only'));
    }

    public function test_a_page_listing_several_events_makes_no_extra_call(): void
    {
        $this->servePage($this->page(
            '<main><p>'.self::FULL.'</p><p>'.self::SECOND.'</p></main>',
            $this->ldEvent(),
            $this->ldEvent(['name' => 'Second Night', 'startDate' => '2026-10-21T20:00:00-04:00']),
        ));
        $this->withAi(self::FULL);

        $response = $this->parse()->assertOk();

        $this->assertCount(2, $response->json('parsed'));
        $this->assertSame([], $this->stages);
        $this->assertSame(0, $this->aiRequests());
        $this->assertNull($response->json('parsed.0.summary_only'));
    }

    public function test_a_long_description_in_the_event_data_is_left_alone(): void
    {
        $long = self::FULL."\n\n".self::SECOND."\n\n".self::FULL;
        $this->servePage($this->page('<main><p>'.$long.'</p><p>'.self::SECOND.'</p></main>', $this->ldEvent(['description' => $long])));
        $this->withAi('should not be asked');

        $response = $this->parse()->assertOk();

        $this->assertSame([], $this->stages);
        $this->assertSame($long, $response->json('parsed.0.event_details'));
        $this->assertFalse($response->json('parsed.0.summary_only'));
    }

    public function test_a_page_wrapped_in_a_form_gives_its_body_to_the_model(): void
    {
        // ASP.NET WebForms: one form around the whole page, its state in a hidden field.
        $this->servePage('<html><head><title>Jazz Night</title></head><body><form method="post" action="./whats-on" id="form1">'
            .'<input type="hidden" name="__VIEWSTATE" value="dDwtMTA4MzE0MjEwNTs7Pg==">'
            .'<nav>Home About Contact</nav>'
            .'<article><header><h1>Jazz Night</h1><p>'.self::FULL.'</p></header><p>'.self::SECOND.'</p>'
            .'<p>'.str_repeat('The Hall has step-free access and a hearing loop. ', 6).'</p>'
            .'<button type="submit">Buy tickets</button><select name="qty"><option>Choose a quantity</option></select></article>'
            .'<footer>Copyright the Hall</footer></form></body></html>');
        $this->withAi();

        $response = $this->parse()->assertOk();

        $this->assertSame('page_ai', $response->json('meta.source'));
        $this->assertSame(['parse'], $this->stages);
        $prompt = $this->prompts[0];
        // The article's own header holds the introduction, and stays.
        $this->assertStringContainsString(self::FULL, $prompt);
        $this->assertStringContainsString(self::SECOND, $prompt);
        // The form's controls, the page's navigation and its footer do not.
        $this->assertStringNotContainsString('dDwtMTA4', $prompt);
        $this->assertStringNotContainsString('Choose a quantity', $prompt);
        $this->assertStringNotContainsString('Buy tickets', $prompt);
        $this->assertStringNotContainsString('Home About Contact', $prompt);
        $this->assertStringNotContainsString('Copyright the Hall', $prompt);
        // And the model is told to copy, not summarise.
        $this->assertStringContainsString('Never summarise, shorten or rewrite', $prompt);
        $this->assertStringContainsString('When the page is about one event, event_details is its whole description.', $prompt);
        // Its one row says the summary is all it gave.
        $this->assertTrue($response->json('parsed.0.summary_only'));
    }

    /**
     * A page's meta description is often the site's tagline. It may stand in for the event's
     * description only when it holds the summary the event data gave; with none, it proves nothing.
     */
    public function test_with_no_description_in_the_event_data_the_sites_meta_description_is_not_taken(): void
    {
        $tagline = 'Buy tickets for concerts, comedy and theatre across the city, every night of the week.';
        $this->servePage('<html><head><title>Jazz Night</title><meta name="description" content="'.$tagline.'">'
            .'<meta property="og:description" content="'.$tagline.'">'
            .'<script type="application/ld+json">'.json_encode($this->ldEvent(['description' => ''])).'</script></head>'
            .'<body><main><h1>Jazz Night</h1></main></body></html>');

        $response = $this->parse()->assertOk();

        $this->assertSame('', (string) $response->json('parsed.0.event_details'));
    }

    /** An article in the footer or a sidebar is not the page's main content, however long it is. */
    public function test_an_article_in_the_footer_is_not_taken_for_the_page(): void
    {
        $news = str_repeat('Our newsletter has the latest news from the venue and its partners. ', 10);
        $this->servePage('<html><head><title>Whats on</title></head><body>'
            .'<div><h1>Jazz Night 20 October</h1><p>'.self::FULL.'</p><p>'.self::SECOND.'</p><p>'.self::SECOND.'</p></div>'
            .'<footer><article><h2>Latest news</h2><p>'.$news.'</p></article></footer></body></html>');
        $this->withAi();

        $this->parse()->assertOk();

        $this->assertSame(['parse'], $this->stages);
        $this->assertStringContainsString('Jazz Night 20 October', $this->prompts[0]);
        $this->assertStringContainsString(self::FULL, $this->prompts[0]);
        $this->assertStringNotContainsString('Our newsletter has the latest news', $this->prompts[0]);
    }

    public function test_the_copy_check_reads_words_not_markup(): void
    {
        $page = "Jazz Night\n".self::FULL."\n".self::SECOND;

        $this->assertTrue(FullDescription::isCopiedFrom("**Jazz Night**\n\n- ".self::FULL."\n\n[".self::SECOND.'](https://example.com)', $page));
        $this->assertFalse(FullDescription::isCopiedFrom('A night you will never forget, with the best jazz in town and a free drink at the door.', $page));
        $this->assertFalse(FullDescription::isCopiedFrom('', $page));
    }

    public function test_the_preview_says_when_only_a_summary_was_on_the_page(): void
    {
        $view = file_get_contents(resource_path('views/event/import.blade.php'));

        $this->assertStringContainsString('v-if="preview.parsed[idx].summary_only"', $view);
        $this->assertStringContainsString("__('messages.import_summary_only')", $view);
        $this->assertSame('Missing events or details? Read the whole page', __('messages.import_read_whole_page'));
    }
}
