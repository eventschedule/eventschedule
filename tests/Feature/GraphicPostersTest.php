<?php

namespace Tests\Feature;

use App\Mail\GraphicEmail;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Queries\Events\GraphicEvents;
use App\Services\Graphics\GraphicEmailService;
use App\Services\Graphics\GraphicLink;
use App\Services\Graphics\SavedGraphic;
use App\Utils\UrlUtils;
use App\View\Schedules\GraphicPage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Choose the events" on the Events graphic page: what is stored is what was taken OFF
 * (graphic_settings.events_off), so next week's events are on by themselves, or behind the word
 * 'only' what is ON, where they are not to be; and it holds for everything made from the settings.
 */
class GraphicPostersTest extends TestCase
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
        $this->role = $this->createRole($this->owner, 'curator', ['background' => 'solid', 'background_color' => '#eeeeee']);
    }

    private function night(string $name, int $days, array $attrs = []): Event
    {
        return $this->createEvent($this->role, $attrs + [
            'name' => $name,
            'starts_at' => Carbon::now('UTC')->startOfDay()->addDays($days)->setTime(18, 0)->format('Y-m-d H:i:s'),
            'creator_role_id' => $this->role->id,
            'flyer_image_url' => 'demo_flyer_jazz-card.webp',
        ]);
    }

    private function id(Event $event): string
    {
        return UrlUtils::encodeId($event->id);
    }

    private function save(array $settings)
    {
        return $this->actingAs($this->owner)->postJson(route('event.save_graphic_settings', ['subdomain' => $this->role->subdomain]), $settings);
    }

    private function data(array $query)
    {
        return $this->actingAs($this->owner)->getJson(route('event.generate_graphic_data', ['subdomain' => $this->role->subdomain] + $query));
    }

    private function onTheGraphic(): array
    {
        return GraphicEvents::saved($this->role->fresh())->poster()->pluck('name')->all();
    }

    public function test_the_list_is_every_coming_event_with_a_flyer_well_past_the_limit(): void
    {
        foreach (range(1, 30) as $i) {
            $this->night('Night '.$i, $i);
        }
        $this->night('No flyer', 2, ['flyer_image_url' => null]);
        $this->night('Draft', 2, ['is_draft' => true]);
        $this->night('Asked for', 2, ['is_accepted' => false]);

        $answer = $this->actingAs($this->owner)->getJson(route('event.graphic_events', ['subdomain' => $this->role->subdomain]))->assertOk();
        $events = $answer->json('events');

        $this->assertSame(1, $answer->json('without_flyer'), 'the one without a flyer is told of, the ones nobody sees are not');
        $this->assertSame(array_map(fn ($i) => 'Night '.$i, range(1, 30)), array_column($events, 'name'));
        $this->assertSame(['id', 'name', 'when', 'where', 'image', 'series'], array_keys($events[0]));
        $this->assertStringContainsString('demo_flyer_jazz-card', $events[0]['image']);

        // Nobody has chosen anything: the picture is the first twenty, as it was.
        $shown = $this->data(['type' => 'image'])->assertOk()->json('shown');
        $this->assertSame(array_slice(array_column($events, 'id'), 0, 20), $shown);
    }

    public function test_a_repeating_event_is_one_choice_under_its_next_date(): void
    {
        $first = Carbon::now('UTC')->subWeeks(4)->addDays(2)->setTime(18, 0);
        $series = $this->night('Weekly quiz', 1, ['starts_at' => $first->format('Y-m-d H:i:s'), 'days_of_week' => str_repeat('0', $first->dayOfWeek).'1'.str_repeat('0', 6 - $first->dayOfWeek)]);

        $events = $this->actingAs($this->owner)->getJson(route('event.graphic_events', ['subdomain' => $this->role->subdomain]))->json('events');

        $this->assertCount(1, $events);
        $this->assertSame([$this->id($series), true], [$events[0]['id'], $events[0]['series']]);
        $this->assertStringContainsString($first->copy()->addWeeks(4)->translatedFormat('j M'), $events[0]['when']);

        $this->save(['events_off' => [$this->id($series)]])->assertOk();
        $this->assertSame([], $this->onTheGraphic());
    }

    public function test_an_event_taken_off_makes_room_for_the_next_and_a_new_one_comes_by_itself(): void
    {
        $nights = collect(range(1, 5))->map(fn ($i) => $this->night('Night '.$i, $i));
        $this->save(['event_count' => 3, 'events_off' => [$this->id($nights[0]), $this->id($nights[2])]])->assertOk();
        $this->assertSame(['Night 2', 'Night 4', 'Night 5'], $this->onTheGraphic());

        $this->night('Added later', 3);
        $this->assertSame(['Night 2', 'Added later', 'Night 4'], $this->onTheGraphic());
    }

    public function test_an_event_taken_off_uses_none_of_its_venues_share(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'The Cellar']);
        $nights = collect(range(1, 3))->map(function ($i) use ($venue) {
            $night = $this->night('Night '.$i, $i);
            $night->roles()->attach($venue->id, ['is_accepted' => true]);

            return $night;
        });

        $this->assertSame(['The Cellar'], array_values(array_unique(array_column($this->actingAs($this->owner)->getJson(route('event.graphic_events', ['subdomain' => $this->role->subdomain]))->json('events'), 'where'))));
        $this->save(['max_per_schedule' => 1, 'events_off' => [$this->id($nights[0])]])->assertOk();

        $this->assertSame(['Night 2'], $this->onTheGraphic());
    }

    public function test_the_choice_holds_for_the_preview_the_caption_the_download_the_link_and_the_email(): void
    {
        Storage::fake(config('filesystems.default'));
        Mail::fake();
        $nights = collect(range(1, 3))->map(fn ($i) => $this->night('Night '.$i, $i));
        $off = $this->id($nights[1]);
        $expected = (new SavedGraphic($this->role))->draw(Event::with(['roles', 'tickets', 'venue', 'creatorRole'])->whereIn('id', [$nights[0]->id, $nights[2]->id])->orderBy('starts_at')->get());

        // Tried on the page, before anything is saved.
        $preview = $this->data(['type' => 'image', 'events_off' => $off])->assertOk();
        $this->assertSame([$this->id($nights[0]), $this->id($nights[2])], $preview->json('shown'));
        $this->assertTrue(base64_encode($expected) === $preview->json('image'));
        $text = $this->data(['type' => 'text', 'events_off' => $off, 'text_template' => '{event_name}'])->json('text');
        $this->assertStringContainsString('Night 1', $text);
        $this->assertStringNotContainsString('Night 2', $text);
        // "Include every upcoming event" in the caption is for what is not on the image, this one too.
        $this->assertStringContainsString('Night 2', $this->data(['type' => 'text', 'events_off' => $off, 'text_template' => '{event_name}', 'text_show_all' => 1])->json('text'));

        $this->save(['events_off' => [$off], 'text_template' => '{event_name}', 'recipient_emails' => 'owner@gmail.com', 'link_enabled' => true])->assertOk();
        $this->role->refresh();

        $this->assertTrue($expected === $this->actingAs($this->owner)->get(route('event.download_graphic', ['subdomain' => $this->role->subdomain]))->assertOk()->getContent(), 'the download');
        $this->assertTrue($expected === $this->get(GraphicLink::url($this->role))->assertOk()->getContent(), 'the public link');
        (new GraphicEmailService)->sendGraphicEmail($this->role, 'owner@gmail.com');
        Mail::assertSent(GraphicEmail::class, fn (GraphicEmail $mail) => ! str_contains($mail->render(), 'Night 2') && str_contains($mail->render(), 'Night 3'));
    }

    public function test_only_this_schedules_own_coming_events_are_kept_as_left_off(): void
    {
        $mine = $this->night('Mine', 2);
        $past = $this->night('Past', -4);
        $asked = $this->night('Asked for', 2, ['is_accepted' => false]);
        $other = $this->createRole($this->createOwner(), 'venue');
        $theirs = $this->createEvent($other, ['name' => 'Theirs', 'flyer_image_url' => 'demo_flyer_jazz-card.webp']);

        $this->save(['events_off' => [$this->id($theirs), $this->id($past), $this->id($asked), 'nonsense', $this->id($mine), (string) $mine->id]])->assertOk();

        $this->assertSame([$this->id($mine)], $this->role->fresh()->graphic_settings['events_off']);
        $this->save(['events_off' => array_fill(0, 202, $this->id($mine))])->assertStatus(422);
        $this->save(['events_off' => [['x']]])->assertStatus(422);

        // A save that does not mention the events keeps them.
        $this->save(['layout' => 'row'])->assertOk();
        $this->assertSame([$this->id($mine)], $this->role->fresh()->graphic_settings['events_off']);

        // And once it has passed, the page no longer counts it.
        $this->travel(5)->days();
        $this->assertSame([], GraphicPage::build($this->role->fresh(), 'grid', true)['pageSettings']['events_off']);
    }

    public function test_with_new_events_not_to_come_by_themselves_the_ticked_ones_are_on_and_no_others(): void
    {
        $nights = collect(range(1, 4))->map(fn ($i) => $this->night('Night '.$i, $i * 2));
        $only = ['only', $this->id($nights[1]), $this->id($nights[3])];
        $this->assertSame([$this->id($nights[1]), $this->id($nights[3])], $this->data(['type' => 'image', 'events_off' => implode(',', $only)])->json('shown'), 'tried before it is saved');
        $this->assertStringNotContainsString('Night 3', $this->data(['type' => 'text', 'events_off' => implode(',', $only), 'text_template' => '{event_name}'])->json('text'));

        $theirs = $this->createEvent($this->createRole($this->createOwner(), 'venue'), ['name' => 'Theirs', 'flyer_image_url' => 'demo_flyer_jazz-card.webp']);
        $this->save(['events_off' => array_merge($only, [$this->id($theirs)])])->assertOk();
        $this->assertSame($only, $this->role->fresh()->graphic_settings['events_off']);
        $this->assertSame(['Night 2', 'Night 4'], $this->onTheGraphic());

        $this->night('Added later', 1);
        $this->assertSame(['Night 2', 'Night 4'], $this->onTheGraphic(), 'a new one waits to be ticked');
        $sorted = [$this->id($nights[1]), $this->id($nights[3])];
        sort($sorted);
        $this->assertSame(['only', ...$sorted], GraphicPage::build($this->role->fresh(), 'grid', true)['pageSettings']['events_off'], 'in the order the page writes them in');
    }

    public function test_a_chosen_event_that_is_gone_leaves_its_place_empty_and_never_fills_the_graphic(): void
    {
        $nights = collect(range(1, 4))->map(fn ($i) => $this->night('Night '.$i, $i * 2));
        $this->save(['events_off' => ['only', $this->id($nights[0]), $this->id($nights[1])]])->assertOk();

        $nights[1]->delete();
        $this->assertSame(['Night 1'], $this->onTheGraphic());
        $this->travel(4)->days();
        $this->assertSame([], $this->onTheGraphic());
        $this->assertSame('graphic_unchosen_text', $this->data(['type' => 'image', 'events_off' => 'only'])->assertOk()->json('error_type'));
        $this->assertSame(['only'], GraphicPage::build($this->role->fresh(), 'grid', true)['pageSettings']['events_off']);

        // And the switch turned back on holds what is off again.
        $this->save(['events_off' => []])->assertOk();
        $this->assertSame(['Night 3', 'Night 4'], $this->onTheGraphic());
    }

    public function test_with_every_event_unticked_the_page_says_so_and_not_that_there_are_no_flyers(): void
    {
        $night = $this->night('Only', 1);

        $this->assertSame('graphic_unchosen_text', $this->data(['type' => 'image', 'events_off' => $this->id($night)])->assertOk()->json('error_type'));
        DB::table('events')->where('id', $night->id)->update(['flyer_image_url' => null]);
        $this->assertSame('no_events_with_flyers', $this->data(['type' => 'image', 'events_off' => $this->id($night)])->json('error_type'));
    }

    public function test_the_page_hands_its_list_to_the_script(): void
    {
        $this->night('Only', 1);

        $this->actingAs($this->owner)->get(route('event.generate_graphic', ['subdomain' => $this->role->subdomain]))->assertOk()
            ->assertSee('<graphic-posters v-if="postersOpened" v-model="s.events_off"', false)
            ->assertSee(':limit="parseInt(s.event_count, 10) || 20"', false)
            ->assertSee(json_encode(__('messages.graphic_choose_events'), JSON_HEX_TAG), false);

        $script = file_get_contents(resource_path('js/pages/graphic.js'));
        // The picture, the caption, the AI's rewrite and the save are all told.
        $this->assertSame(1, substr_count($script, "q.set('events_off', s.events_off.join(','))"));
        $this->assertStringContainsString("events_off: s.events_off.join(','), text_show_all", $script);
        $this->assertStringContainsString('events_off: s.events_off, date_position', $script);
        $this->assertSame(2, substr_count($script, 's.exclude_recurring, s.events_off,'));
    }
}
