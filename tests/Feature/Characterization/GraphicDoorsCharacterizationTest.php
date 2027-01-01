<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Graphics\EventGraphicGenerator;
use App\Services\Graphics\GraphicEmailService;
use App\Services\Graphics\GraphicLink;
use App\Services\Schedules\ScheduleMailServer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the Events graphic page's doors (GraphicController) read from the request, what from the
 * stored settings, and what from neither, before its reads and its rules left the controller
 * (docs/REFACTOR_PLAN.md, lane C2). The pictures are compared with the generator's own, drawn in
 * the same run with the options named here: never with a stored hash, which differs by machine.
 */
class GraphicDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['language_code' => 'en', 'background' => 'solid', 'background_color' => '#eeeeee']);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function settings(array $settings): void
    {
        $this->role->graphic_settings = $settings;
        $this->role->save();
        $this->role = $this->role->fresh();
    }

    private function night(string $name, int $days, array $attrs = []): Event
    {
        return $this->createEvent($this->role, array_merge([
            'name' => $name,
            'starts_at' => Carbon::now('UTC')->startOfDay()->addDays($days)->setTime(18, 0)->format('Y-m-d H:i:s'),
            'creator_role_id' => $this->role->id,
        ], $attrs));
    }

    private function flyered(string $name, int $days, array $attrs = []): Event
    {
        return $this->night($name, $days, $attrs + ['flyer_image_url' => Str::slug($name).'.jpg']);
    }

    private function data(string $query)
    {
        return $this->actingAs($this->owner)->getJson(route('event.generate_graphic_data', ['subdomain' => $this->role->subdomain]).'?'.$query);
    }

    private function download(string $query = '')
    {
        return $this->actingAs($this->owner)->get(route('event.download_graphic', ['subdomain' => $this->role->subdomain]).'?'.$query);
    }

    /** The picture of these events with these options, as the generator draws it. */
    private function drawn(array $events, array $options = [], string $layout = 'grid'): string
    {
        $events = Event::with(['roles', 'tickets', 'venue', 'creatorRole'])->whereIn('id', array_map(fn ($e) => $e->id, $events))->orderBy('starts_at')->get();

        return (new EventGraphicGenerator($this->role, $events, $layout, $this->role->direct_registration ?? false, $options))->generate();
    }

    private function assertPreview(string $query, array $events, array $options, string $layout = 'grid', ?array $unlike = []): void
    {
        $expected = $this->drawn($events, $options, $layout);

        if ($unlike !== null) {
            $this->assertNotSame($this->drawn($events, $unlike, $layout), $expected, 'control: '.$query.' changes the picture');
        }

        $this->assertTrue(base64_encode($expected) === $this->data('type=image&'.$query)->assertOk()->json('image'), 'the preview of '.$query);
    }

    public function test_the_preview_is_drawn_with_what_the_page_sends(): void
    {
        $events = [$this->flyered('One', 1), $this->flyered('Two', 2), $this->flyered('Three', 3)];

        $this->assertPreview('', $events, [], 'grid', null);
        $this->assertPreview('layout=nonsense', $events, [], 'grid', null);
        $this->assertPreview('layout=row', $events, [], 'row', null);
        $this->assertPreview('layout=list', $events, [], 'list', null);
        $this->assertPreview('date_position=above', $events, ['date_position' => 'above']);
        $this->assertPreview('max_per_row=1', $events, ['max_per_row' => 1]);
        $this->assertPreview('image_size=story', $events, ['image_size' => 'story']);
        $this->assertPreview('overlay_text=Doors+at+eight&date_position=overlay', $events, ['overlay_text' => 'Doors at eight', 'date_position' => 'overlay']);
        $this->assertPreview('header_text=This+week', $events, ['header_text' => 'This week']);
        $this->assertPreview('footer_text=See+you+there', $events, ['footer_text' => 'See you there']);
        $this->assertPreview('number_events=1', $events, ['number_events' => true]);
        $this->assertPreview('event_count=2', array_slice($events, 0, 2), [], 'grid', null);

        // Only a layout of flyers has a place for a date or a number of flyers to a row.
        $this->assertPreview('layout=list&date_position=above&max_per_row=1', $events, [], 'list', null);
    }

    /** A list of flyers has no place for a date, so what is asked of the generator says so. */
    public function test_the_preview_says_nothing_of_a_date_or_a_row_to_the_list(): void
    {
        $events = [$this->flyered('One', 1), $this->flyered('Two', 2)];

        $this->assertPreview('layout=list&date_position=above', $events, ['date_position' => null], 'list', null);
    }

    public function test_the_preview_falls_back_to_what_is_stored_only_where_it_always_did(): void
    {
        $events = [$this->flyered('One', 1), $this->flyered('Two', 2), $this->flyered('Three', 3)];
        $header = url('images/light_logo.png');

        $this->settings([
            'layout' => 'row',
            'header_text' => 'Stored heading',
            'footer_text' => 'Stored footer',
            'number_events' => true,
            'header_image_url' => $header,
            // Read from the request alone: the preview shows the control as it stands.
            'image_size' => 'story',
            'overlay_text' => 'Stored overlay',
            'date_position' => 'above',
            'max_per_row' => 1,
            'max_per_schedule' => 1,
            'event_count' => 1,
        ]);

        $stored = ['header_text' => 'Stored heading', 'footer_text' => 'Stored footer', 'number_events' => true, 'header_image_url' => $header];

        $this->assertPreview('', $events, $stored, 'row', array_diff_key($stored, ['header_image_url' => 1]));
        $this->assertPreview('layout=grid&header_text=&footer_text=&number_events=0', $events, ['header_image_url' => $header], 'grid', []);
    }

    public function test_the_profile_image_is_the_pages_choice_and_otherwise_the_stored_one(): void
    {
        $events = [$this->flyered('One', 1)];
        DB::table('roles')->where('id', $this->role->id)->update(['profile_image_url' => 'demo_flyer_comedy-card.webp']);
        $this->role = $this->role->fresh();
        $with = $this->drawn($events, ['profile_image' => true]);
        $this->assertNotSame($this->drawn($events), $with, 'control: the picture is drawn');

        $this->settings(['profile_image' => true]);
        $this->assertTrue(base64_encode($with) === $this->data('type=image')->json('image'));
        $this->assertFalse(base64_encode($with) === $this->data('type=image&profile_image=0')->json('image'));

        $this->settings(['profile_image' => false]);
        $this->assertTrue(base64_encode($with) === $this->data('type=image&profile_image=1')->json('image'));
    }

    public function test_the_text_and_the_picture_can_be_asked_for_apart(): void
    {
        $this->flyered('One', 1);

        // 'shown': which events are on it, for the count in "Choose the events"; 'date_color': what
        // "Automatic" comes to for its dates
        $this->assertEqualsCanonicalizing(['image', 'date_color', 'shown'], array_keys($this->data('type=image')->json()));
        $this->assertEqualsCanonicalizing(['text', 'ai_prompt_enabled', 'download_url'], array_keys($this->data('type=text&layout=row')->json()));
        $this->assertSame(
            route('event.download_graphic', ['subdomain' => $this->role->subdomain, 'layout' => 'row']),
            $this->data('type=text&layout=row')->json('download_url')
        );
        $this->assertEqualsCanonicalizing(['image', 'date_color', 'shown', 'text', 'ai_prompt_enabled', 'download_url'], array_keys($this->data('')->json()));
    }

    public function test_nothing_to_draw_is_said_with_its_reason(): void
    {
        $this->data('type=image')->assertOk()->assertExactJson(['error' => __('messages.no_events_found'), 'error_type' => 'no_events_found']);
        $this->data('type=text')->assertOk()->assertExactJson(['error' => __('messages.no_events_found'), 'error_type' => 'no_events_found']);

        $this->night('No Flyer', 2);

        $this->data('type=image')->assertOk()->assertExactJson(['error' => __('messages.no_events_with_flyers'), 'error_type' => 'no_events_with_flyers']);
        // A numbered caption lists the poster's events, and there are none.
        $this->data('type=text&number_events=1')->assertExactJson(['error' => __('messages.no_events_with_flyers'), 'error_type' => 'no_events_with_flyers']);

        // Both at once: the picture's reason rides beside the caption.
        $both = $this->data('')->assertOk()->json();
        $this->assertSame(__('messages.no_events_with_flyers'), $both['image_error']);
        $this->assertSame('no_events_with_flyers', $both['image_error_type']);
        $this->assertStringContainsString('No Flyer', $both['text']);
    }

    public function test_only_a_member_is_answered(): void
    {
        $this->flyered('One', 1);
        $stranger = $this->createOwner();
        $at = ['subdomain' => $this->role->subdomain];

        $this->actingAs($stranger)->getJson(route('event.generate_graphic_data', $at))->assertStatus(403);
        $this->actingAs($stranger)->getJson(route('event.graphic_settings', $at))->assertStatus(403);
        $this->actingAs($stranger)->postJson(route('event.save_graphic_settings', $at), ['layout' => 'row'])->assertStatus(403);
        $this->actingAs($stranger)->postJson(route('event.graphic_ai_text', $at), ['text' => 'x', 'ai_prompt' => 'y'])->assertStatus(403);
        $this->actingAs($stranger)->getJson(route('event.graphic_ai_poll', $at + ['requestId' => 'abc']))->assertStatus(403);
        $this->actingAs($stranger)->postJson(route('event.graphic_upload_header_image', $at), ['header_image' => UploadedFile::fake()->image('h.png')])->assertStatus(403);
        $this->actingAs($stranger)->deleteJson(route('event.graphic_delete_header_image', $at))->assertStatus(403);
        $this->actingAs($stranger)->get(route('event.download_graphic', $at))->assertRedirect()->assertSessionHas('error', __('messages.not_authorized'));
        $this->actingAs($stranger)->get(route('event.generate_graphic', $at))->assertRedirect()->assertSessionHas('error', __('messages.not_authorized'));

        // A viewer may look and try, reads no settings and changes nothing.
        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);
        $this->actingAs($viewer)->getJson(route('event.graphic_settings', $at))->assertStatus(403);
        $this->actingAs($this->owner)->getJson(route('event.graphic_settings', $at))->assertOk()
            ->assertJson(['is_pro' => true, 'is_enterprise' => true])
            ->assertJsonStructure(['settings']);
        $this->actingAs($viewer)->postJson(route('event.save_graphic_settings', $at), ['layout' => 'row'])->assertStatus(403);
        $this->actingAs($viewer)->deleteJson(route('event.graphic_delete_header_image', $at))->assertStatus(403);
    }

    /** The caption's events, without the "Add your event:" line a schedule that takes requests opens it with (5f324a2d7). */
    private function events(string $caption): string
    {
        return trim(preg_replace('/^'.preg_quote(__('messages.add_your_event_link'), '/').'.*\n/u', '', $caption));
    }

    public function test_the_caption_is_written_with_what_the_page_sends(): void
    {
        $this->flyered('One', 1);
        $this->night('Two', 2);
        $this->flyered('Three', 3);

        $this->settings(['text_template' => 'stored {event_name}', 'url_include_https' => true, 'url_include_id' => true, 'number_events' => true, 'text_show_all' => true, 'ai_prompt' => 'Stored prompt']);

        // The wording is the page's, and an empty one the default: never the stored one.
        $this->assertStringNotContainsString('stored', $this->data('type=text')->json('text'));
        $this->assertSame("1 One\n\n2 Three", $this->events($this->data('type=text&text_template='.urlencode('{number} {event_name}'))->json('text')));
        $this->assertSame("1 One\n\n2 Two\n\n3 Three", $this->events($this->data('type=text&number_events=0&text_template='.urlencode('{number} {event_name}'))->json('text')));
        $this->assertSame("1 One\n\n2 Three", $this->events($this->data('type=text&number_events=0&event_count=1&exclude_recurring=0&number_events=1&event_count=2&text_template='.urlencode('{number} {event_name}'))->json('text')));

        // Show all is stored, so one event does not cut the list; sent off, it does.
        $two = fn (string $query) => substr_count($this->data('type=text&number_events=0&event_count=1&text_template='.urlencode('-{event_name}-').'&'.$query)->json('text'), '-');
        $this->assertSame(6, $two(''));
        $this->assertSame(2, $two('text_show_all=0'));
        $this->settings(['text_show_all' => false]);
        $this->assertSame(2, $two(''));
        $this->assertSame(6, $two('text_show_all=1'));
    }

    public function test_the_captions_links_and_its_ai_mark(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        $this->flyered('One', 1);
        $url = fn (string $query) => $this->data('type=text&number_events=0&text_template='.urlencode('[{url}]').'&'.$query)->json('text');

        $this->settings(['url_include_https' => true, 'url_include_id' => true, 'ai_prompt' => 'Stored prompt']);
        $stored = $url('');
        $this->assertStringContainsString('[http', $stored);
        $this->assertStringNotContainsString('[http', $url('url_include_https=0'));
        $this->assertNotSame($stored, $url('url_include_id=0'));
        $this->assertTrue($this->data('type=text')->json('ai_prompt_enabled'));
        $this->assertFalse($this->data('type=text&ai_prompt=')->json('ai_prompt_enabled'));

        $this->settings([]);
        $bare = $url('');
        $this->assertStringNotContainsString('[http', $bare);
        $this->assertStringContainsString('[http', $url('url_include_https=1'));
        $this->assertNotSame($bare, $url('url_include_id=1'));
        $this->assertFalse($this->data('type=text')->json('ai_prompt_enabled'));
        $this->assertTrue($this->data('type=text&ai_prompt=Shout')->json('ai_prompt_enabled'));

        // The rewrite is the Enterprise plan's.
        config(['app.hosted' => true]);
        DB::table('roles')->where('id', $this->role->id)->update(['plan_type' => 'pro']);
        $this->assertFalse($this->data('type=text&ai_prompt=Shout')->json('ai_prompt_enabled'));
    }

    public function test_english_is_written_only_where_english_is_the_translation(): void
    {
        $event = $this->flyered('Hebrew name', 1);
        DB::table('events')->where('id', $event->id)->update(['name_en' => 'English name']);
        DB::table('roles')->where('id', $this->role->id)->update(['language_code' => 'he', 'translation_language_code' => 'en']);
        $this->role = $this->role->fresh();
        $this->assertTrue($this->role->canForceEnglish());

        $text = fn (string $query = '') => $this->data('type=text&text_template='.urlencode('{event_name}').'&'.$query)->json('text');

        $this->assertStringContainsString('Hebrew name', $text());
        $this->assertStringContainsString('English name', $text('force_english=1'));
        $this->settings(['force_english' => true, 'date_position' => 'above']);
        $this->assertStringContainsString('English name', $text());
        $this->assertStringContainsString('Hebrew name', $text('force_english=0'));
        $this->assertSame(true, $this->page()['pageSettings']['force_english']);

        $prompt = $this->rewritePrompt(['force_english' => true]);
        $this->assertStringContainsString('name="English name"', $prompt);
        $this->assertStringContainsString('name="Hebrew name"', $this->rewritePrompt([]));

        $this->assertTrue($this->drawn([$event], ['force_english' => true, 'date_position' => 'above']) === $this->download()->getContent());

        DB::table('roles')->where('id', $this->role->id)->update(['translation_language_code' => 'fr']);
        $this->role = $this->role->fresh();
        $this->assertStringContainsString('Hebrew name', $text('force_english=1'));
        $this->assertStringContainsString('name="Hebrew name"', $this->rewritePrompt(['force_english' => true]));
        $this->assertSame(false, $this->page()['pageSettings']['force_english']);
        $this->assertFalse($this->drawn([$event], ['force_english' => true, 'date_position' => 'above']) === $this->download()->getContent());
    }

    public function test_the_download_is_the_saved_graphic(): void
    {
        $events = [$this->flyered('One', 1), $this->flyered('Two', 2), $this->flyered('Three', 3)];
        $header = url('images/light_logo.png');
        $look = ['date_position' => 'above', 'max_per_row' => 1, 'image_size' => 'portrait', 'overlay_text' => 'Doors', 'header_image_url' => $header, 'header_text' => 'This week', 'footer_text' => 'See you', 'number_events' => true];

        foreach (array_keys($look) as $key) {
            $one = [$key => $look[$key]] + ($key === 'overlay_text' ? ['date_position' => 'overlay'] : []);
            $this->settings($one);
            $expected = $this->drawn($events, $one);
            $this->assertNotSame($this->drawn($events), $expected, 'control: '.$key.' changes the picture');
            $this->assertTrue($expected === $this->download()->assertOk()->getContent(), 'the download with '.$key);
        }

        $this->settings(['layout' => 'row', 'event_count' => 2] + $look);
        $this->assertTrue($this->drawn(array_slice($events, 0, 2), $look, 'row') === $this->download()->getContent());
        $this->assertTrue($this->drawn(array_slice($events, 0, 2), $look, 'grid') === $this->download('layout=grid')->getContent());
        $this->assertTrue($this->drawn(array_slice($events, 0, 2), $look, 'grid') === $this->download('layout=nonsense')->getContent());
        $this->assertTrue($this->drawn(array_slice($events, 0, 2), array_diff_key($look, ['date_position' => 1, 'max_per_row' => 1]), 'list') === $this->download('layout=list')->getContent());

        $response = $this->download();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('Content-Disposition', 'attachment; filename="'.$this->role->subdomain.'-upcoming-events.png"');
        $response->assertHeader('Pragma', 'no-cache');
        $response->assertHeader('Expires', '0');
        foreach (['no-store', 'no-cache', 'must-revalidate', 'max-age=0'] as $word) {
            $this->assertStringContainsString($word, $response->headers->get('Cache-Control'));
        }
    }

    public function test_the_download_lists_under_the_saved_cap_and_without_the_series(): void
    {
        $talent = $this->createRole($this->owner, 'talent', ['name' => 'The Kays']);
        $events = [$this->flyered('One', 1), $this->flyered('Two', 2)];
        foreach ($events as $event) {
            $event->roles()->attach($talent->id, ['is_accepted' => true]);
        }

        $this->settings(['max_per_schedule' => 1]);
        $this->assertTrue($this->drawn([$events[0]]) === $this->download()->getContent());

        $series = $this->flyered('Series', 3);
        DB::table('events')->where('id', $series->id)->update(['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);
        $this->settings(['exclude_recurring' => true]);
        $this->assertTrue($this->drawn($events) === $this->download()->getContent());
    }

    public function test_a_download_with_nothing_to_draw_says_why(): void
    {
        $this->download()->assertRedirect()->assertSessionHas('error', __('messages.no_events_found'));

        $series = $this->night('No Flyer', 1);
        DB::table('events')->where('id', $series->id)->update(['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);
        $this->settings(['exclude_recurring' => true]);

        // Whatever the settings leave out: the schedule does have something coming up.
        $this->download()->assertRedirect()->assertSessionHas('error', __('messages.no_events_with_flyers'));
        // The preview asks under the same switch, and there is nothing.
        $this->data('type=image&exclude_recurring=1')->assertJson(['error_type' => 'no_events_found']);
    }

    /** The prompt the rewrite sends, for a post of these fields. */
    private function rewritePrompt(array $fields): string
    {
        $prompts = [];
        GeminiClient::fakeResponses(function ($prompt, $image = null, $purpose = null, $options = []) use (&$prompts) {
            $prompts[] = [$prompt, $options];

            return [['text' => 'rewritten']];
        });

        $this->rewrite($fields)->assertOk();
        GeminiClient::fakeResponses(null);

        // The last: a test's app keeps what an earlier request left to do after its response, and
        // does it again after each later one.
        $this->assertNotSame([], $prompts, 'the model was asked');
        [$prompt, $this->lastOptions] = end($prompts);

        return $prompt;
    }

    private array $lastOptions = [];

    private function rewrite(array $fields)
    {
        return $this->actingAs($this->owner)->postJson(route('event.graphic_ai_text', ['subdomain' => $this->role->subdomain]), $fields + ['text' => 'The list', 'ai_prompt' => 'Add emoji.']);
    }

    public function test_the_rewrite_is_told_of_the_events_the_caption_lists(): void
    {
        $talent = $this->createRole($this->owner, 'talent', ['name' => 'The Kays']);
        $one = $this->night('One', 1);
        $two = $this->flyered('Two', 2);
        $three = $this->flyered('Three', 3);
        $four = $this->flyered('Four', 4);
        foreach ([$one, $two, $three] as $event) {
            $event->roles()->attach($talent->id, ['is_accepted' => true]);
        }
        DB::table('events')->where('id', $four->id)->update(['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);

        $listed = function (array $fields) {
            preg_match_all('/^Event (\d+): name="([^"]*)"/m', $this->rewritePrompt($fields), $found);

            return array_combine($found[1], $found[2]);
        };

        $this->assertSame([1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four'], $listed([]));
        $this->assertSame([1 => 'One', 2 => 'Two', 3 => 'Three'], $listed(['exclude_recurring' => true]));
        $this->assertSame([1 => 'One', 2 => 'Two'], $listed(['event_count' => 2]));
        $this->assertSame([1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four'], $listed(['event_count' => 2, 'text_show_all' => true]));
        // Numbered: the poster's events, which are those with a flyer.
        $this->assertSame([1 => 'Two', 2 => 'Three'], $listed(['event_count' => 2, 'number_events' => true]));
        $this->assertSame([1 => 'Two', 2 => 'Four'], $listed(['max_per_schedule' => 1, 'number_events' => true]));
        // Capped: what the poster shows spends the quota first.
        $this->assertSame([1 => 'Two', 2 => 'Four'], $listed(['max_per_schedule' => 1]));
        $this->assertSame([1 => 'Two', 2 => 'Four'], $listed(['max_per_schedule' => 1, 'text_show_all' => true]));
    }

    public function test_the_rewrites_prompt(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['name' => 'The Cellar', 'city' => 'Haifa', 'address1' => '1 Side St']);
        $curator = $this->createRole($this->owner, 'curator');
        $this->role = $curator;
        $event = $this->night('One', 1, ['short_description' => 'Bring your horn.']);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $prompt = $this->rewritePrompt(['ai_prompt' => "Shout\x07 it".str_repeat('x', 3000)]);

        $this->assertStringContainsString('<user_instruction>'."\n".'Shout it', $prompt);
        $this->assertSame(2000, mb_strlen(Str::between($prompt, "<user_instruction>\n", "\n</user_instruction>")));
        $this->assertStringContainsString('short_description="Bring your horn."', $prompt);
        $this->assertStringContainsString('venue="The Cellar"', $prompt);
        $this->assertStringContainsString('city="Haifa"', $prompt);
        $this->assertStringContainsString('address="1 Side St"', $prompt);
        $this->assertStringContainsString("Event List:\nThe list\n", $prompt);
        $this->assertStringNotContainsString('Numbering is enabled', $prompt);
        $this->assertSame('gemini-3.6-flash', $this->lastOptions['model']);
        $this->assertSame(120, $this->lastOptions['timeout']);

        $event->flyer_image_url = 'one.jpg';
        $event->save();
        $this->assertStringContainsString('Numbering is enabled', $this->rewritePrompt(['number_events' => true]));

        $this->rewritePrompt(['ai_model' => 'a-model-nobody-offers']);
        $this->assertSame('gemini-3.6-flash', $this->lastOptions['model']);
    }

    public function test_the_rewrites_answer_is_kept_for_the_page_to_ask_for(): void
    {
        $this->night('One', 1);
        $poll = fn (string $id) => $this->actingAs($this->owner)->getJson(route('event.graphic_ai_poll', ['subdomain' => $this->role->subdomain, 'requestId' => $id]));
        $used = fn () => (int) UsageDaily::where('role_id', $this->role->id)->sum('count');

        GeminiClient::fakeResponses(fn () => null);
        $poll($this->rewrite([])->json('request_id'))->assertExactJson(['status' => 'failed']);

        GeminiClient::fakeResponses(function () {
            throw new \RuntimeException('no answer');
        });
        $poll($this->rewrite([])->json('request_id'))->assertExactJson(['status' => 'failed']);

        $this->assertSame(0, $used());

        // A model of the other provider, which has no key here.
        config(['services.ai.graphic_models' => ['gpt-x' => ['name' => 'X', 'provider' => 'openai']], 'services.openai.api_key' => null]);
        GeminiClient::fakeResponses(fn () => [['text' => 'from the wrong one']]);
        $poll($this->rewrite(['ai_model' => 'gpt-x'])->json('request_id'))->assertExactJson(['status' => 'failed']);

        GeminiClient::fakeResponses(fn () => [['text' => 'rewritten']]);
        $poll($this->rewrite([])->json('request_id'))->assertOk()->assertExactJson(['status' => 'completed', 'text' => 'rewritten']);
        $this->assertGreaterThan(0, $used());

        $poll('never-asked')->assertStatus(404)->assertExactJson(['status' => 'not_found']);

        GeminiClient::fakeResponses(function () {
            $this->fail('nothing to rewrite');
        });
        $this->rewrite(['text' => ''])->assertOk()->assertExactJson(['error' => __('messages.graphic_ai_failed')]);
        $this->rewrite(['ai_prompt' => '  '])->assertOk()->assertExactJson(['error' => __('messages.graphic_ai_failed')]);
    }

    public function test_the_rewrite_is_the_enterprise_plans_and_has_a_daily_limit(): void
    {
        $this->night('One', 1);
        config(['app.hosted' => true, 'usage.ai_content_daily_limit_enterprise' => 0]);
        GeminiClient::fakeResponses(fn () => [['text' => 'rewritten']]);

        $this->rewrite([])->assertStatus(422)->assertExactJson(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => 0])]);

        DB::table('roles')->where('id', $this->role->id)->update(['plan_type' => 'pro']);
        $this->rewrite([])->assertStatus(403)->assertExactJson(['error' => __('messages.enterprise_feature_ai_prompt')]);
    }

    /** What the page is drawn from. */
    private function page(string $query = ''): array
    {
        return $this->actingAs($this->owner)->get(route('event.generate_graphic', ['subdomain' => $this->role->subdomain]).'?'.$query)->assertOk()->original->getData();
    }

    public function test_what_the_page_is_drawn_from(): void
    {
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null]);
        $page = $this->page();
        $this->assertSame('grid', $page['layout']);
        $this->assertFalse($page['hasRecurringEvents']);
        $this->assertNull($page['headerImagePreviewUrl']);
        $this->assertNull($page['lastSent']);
        $this->assertSame(0, $page['timezoneMismatchCount']);
        $this->assertTrue($page['canEdit']);
        $this->assertTrue($page['isPro']);
        $this->assertTrue($page['isEnterprise']);
        $this->assertFalse((bool) $page['aiReady']);

        config(['services.google.gemini_key' => 'test-key']);
        $this->assertTrue((bool) $this->page()['aiReady']);
        $this->assertSame('row', $this->page('layout=row')['layout']);
        $this->assertSame('grid', $this->page('layout=nonsense')['layout']);

        $series = $this->night('Series', 1);
        DB::table('events')->where('id', $series->id)->update(['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);
        $this->settings([
            'header_image_url' => 'graphic_header_x.png',
            'last_sent_at' => '2026-06-01T12:30:00Z',
            'layout' => 'sideways', 'image_size' => 'story', 'send_hour' => 0,
        ]);
        $page = $this->page();
        $this->assertTrue($page['hasRecurringEvents']);
        $this->assertStringEndsWith('graphic_header_x.png', $page['headerImagePreviewUrl']);
        $this->assertStringContainsString('1 Jun', $page['lastSent']);
        $this->assertStringContainsString('8:30 AM', $page['lastSent']);
        $this->assertSame('grid', $page['pageSettings']['layout']);
        $this->assertSame('story', $page['pageSettings']['image_size']);
        $this->assertSame(0, $page['pageSettings']['send_hour']);
        $this->assertNotSame('', $page['pageSettings']['text_template']);

        $this->role->use_24_hour_time = true;
        $this->settings(['last_sent_at' => '2026-06-01T22:30:00Z']);
        $this->assertStringContainsString('18:30', $this->page()['lastSent']);
        $this->settings(['last_sent_at' => 'the day before yesterdayish']);
        $this->assertNull($this->page()['lastSent']);

        // The rewrite is offered to Enterprise alone, whatever key is set.
        config(['app.hosted' => true]);
        DB::table('roles')->where('id', $this->role->id)->update(['plan_type' => 'pro']);
        $this->assertFalse((bool) $this->page()['aiReady']);
    }

    public function test_the_page_counts_the_events_kept_in_another_timezone(): void
    {
        DB::table('roles')->where('id', $this->role->id)->update(['timezone' => 'America/New_York']);
        $this->role = $this->role->fresh();
        $there = $this->createRole($this->owner, 'curator');

        $this->night('Here', 1);
        $off = fn (array $attrs = []) => $this->night('There', 2, ['timezone' => 'Asia/Tokyo', 'creator_role_id' => $there->id] + $attrs);
        $off();
        $off(['is_private' => true]);
        $off(['is_draft' => true]);
        $off(['event_password' => 'secret']);
        $waiting = $off();
        $waiting->roles()->updateExistingPivot($this->role->id, ['is_accepted' => null]);

        $this->assertSame(1, $this->page()['timezoneMismatchCount']);
    }

    public function test_a_save_keeps_what_it_was_not_sent(): void
    {
        $save = fn (array $fields) => $this->actingAs($this->owner)->postJson(route('event.save_graphic_settings', ['subdomain' => $this->role->subdomain]), $fields);

        $save(['layout' => 'row', 'overlay_text' => 'Doors'])->assertOk()
            ->assertJson(['success' => true, 'message' => __('messages.settings_saved'), 'settings' => ['layout' => 'row', 'overlay_text' => 'Doors']])
            ->assertJsonStructure(['link_url', 'link_ready']);
        $save(['layout' => 'grid'])->assertOk();
        $this->assertSame('Doors', $this->role->fresh()->graphic_settings['overlay_text']);
        $this->assertSame('grid', $this->role->fresh()->graphic_settings['layout']);

        // An email nobody can receive, and a week with no day.
        $save(['enabled' => true, 'recipient_emails' => ' '])->assertStatus(422)->assertJsonPath('errors.recipient_emails.0', __('messages.email_required'));
        $save(['enabled' => true, 'recipient_emails' => 'nobody, nowhere'])->assertStatus(422)->assertJsonPath('errors.recipient_emails.0', __('messages.email_required'));
        $save(['enabled' => true, 'recipient_emails' => 'nobody, some@body.org', 'frequency' => 'weekly', 'send_days' => []])->assertStatus(422)->assertJsonPath('errors.send_days.0', __('messages.send_days_required'));
        $this->assertArrayNotHasKey('recipient_emails', array_filter($this->role->fresh()->graphic_settings, fn ($v) => $v !== ''));
        $save(['enabled' => true, 'recipient_emails' => 'nobody, some@body.org', 'frequency' => 'weekly', 'send_days' => [2]])->assertOk();
    }

    /** A picture that cannot be drawn again leaves the save that did go through. */
    public function test_a_save_outlives_a_picture_that_cannot_be_drawn(): void
    {
        Storage::fake();
        $this->app->bind(GraphicEmailService::class, fn () => new class extends GraphicEmailService
        {
            public function posterImage(Role $role): ?string
            {
                throw new \RuntimeException('no gd today');
            }
        });

        $this->actingAs($this->owner)->postJson(route('event.save_graphic_settings', ['subdomain' => $this->role->subdomain]), ['link_enabled' => true])->assertOk();
        $this->assertTrue($this->role->fresh()->graphic_settings['link_enabled']);
        $this->assertNotNull(GraphicLink::url($this->role->fresh()));
    }

    public function test_sending_it_now(): void
    {
        $send = fn () => $this->actingAs($this->owner)->postJson(route('event.graphic_test_email', ['subdomain' => $this->role->subdomain]));
        $this->app->bind(GraphicEmailService::class, fn () => new GraphicEmailService);

        $send()->assertStatus(400)->assertExactJson(['success' => false, 'message' => __('messages.email_required')]);
        $this->settings(['recipient_emails' => 'nobody']);
        $send()->assertStatus(400)->assertExactJson(['success' => false, 'message' => __('messages.email_required')]);

        $this->settings(['recipient_emails' => 'some@body.org']);
        $send()->assertStatus(400)->assertExactJson(['success' => false, 'message' => __('messages.graphic_nothing_to_send')]);

        Mail::fake();
        $this->flyered('One', 1);
        $send()->assertOk()->assertExactJson(['success' => true, 'message' => __('messages.test_email_sent')]);

        DB::table('roles')->where('id', $this->role->id)->update(['email_settings' => encrypt(json_encode([])), 'email_settings_failed_at' => now()]);
        if ((new ScheduleMailServer($this->role->fresh()))->isEmailSettingsFailureActive()) {
            $send()->assertOk()->assertJson(['message' => __('messages.test_email_sent_fallback')]);
        }

        config(['app.hosted' => true]);
        DB::table('roles')->where('id', $this->role->id)->update(['plan_type' => 'pro']);
        $send()->assertStatus(403)->assertExactJson(['success' => false, 'message' => __('messages.enterprise_feature_email_scheduling')]);
    }

    public function test_the_header_pictures_doors(): void
    {
        Storage::fake(config('filesystems.default'));
        $upload = fn ($file) => $this->actingAs($this->owner)->postJson(route('event.graphic_upload_header_image', ['subdomain' => $this->role->subdomain]), $file ? ['header_image' => $file] : []);

        $upload(null)->assertStatus(400)->assertExactJson(['error' => __('messages.no_file_uploaded')]);
        $upload(UploadedFile::fake()->create('h.pdf', 10, 'image/png'))->assertStatus(400)->assertExactJson(['error' => __('messages.invalid_file_type')]);
        $upload(new UploadedFile($this->textFile(), 'h.png', null, null, true))->assertStatus(400)->assertExactJson(['error' => __('messages.invalid_file_type')]);

        $first = $upload(UploadedFile::fake()->image('H.PNG', 1200, 200))->assertOk()->json();
        $this->assertTrue($first['success']);
        $this->assertMatchesRegularExpression('/^graphic_header_[a-z0-9]{32}\.png$/', $first['filename']);
        $this->assertStringEndsWith($first['filename'], $first['url']);
        $this->assertSame($first['filename'], $this->role->fresh()->graphic_settings['header_image_url']);
    }

    private function textFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'header');
        file_put_contents($path, 'not a picture');

        return $path;
    }

    /** Both header doors draw the picture at the public link again. */
    public function test_a_new_header_picture_draws_the_public_picture_again(): void
    {
        Storage::fake();
        $drawn = (object) ['times' => 0];
        $this->app->bind(GraphicEmailService::class, fn () => new class($drawn) extends GraphicEmailService
        {
            public function __construct(private object $drawn) {}

            public function posterImage(Role $role): ?string
            {
                return 'picture '.(++$this->drawn->times);
            }
        });

        $at = ['subdomain' => $this->role->subdomain];
        $this->actingAs($this->owner)->postJson(route('event.save_graphic_settings', $at), ['link_enabled' => true])->assertOk();
        $before = $drawn->times;
        $this->postJson(route('event.graphic_upload_header_image', $at), ['header_image' => UploadedFile::fake()->image('h.png', 1200, 200)])->assertOk();
        $this->assertSame($before + 1, $drawn->times);
        Cache::flush();
    }
}
