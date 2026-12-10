<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Hide performers' videos" (Schedule form > Page content > Videos) took the strip off the
 * schedule's own page and left every performer's videos on its event pages, which is where a
 * wrong act's video was seen. It now hides them on an event page too, but only one shown under
 * the address of the schedule that switched it on: the same event under the venue's address
 * keeps them, and nobody's stored videos change.
 */
class HidePerformerVideosOnEventPageTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const VIDEO_ID = 'dQw4w9WgXcQ';

    /** @return array{0: Role, 1: Role, 2: Role, 3: Event} */
    private function curatorEventWithPerformer(bool $hide): array
    {
        $curator = $this->createRole($this->createOwner(), 'curator', ['hide_videos' => $hide]);
        $venue = $this->createRole($this->createOwner(), 'venue');
        $links = json_encode([
            ['url' => 'https://www.youtube.com/watch?v='.self::VIDEO_ID, 'name' => 'Live set'],
            ['url' => 'https://www.youtube.com/watch?v=9bZkp7q19f0', 'name' => 'Another'],
        ]);
        $performer = $this->createRole($this->createOwner(), 'talent', ['youtube_links' => $links]);

        $event = $this->createEvent($curator, ['creator_role_id' => $curator->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $event->roles()->attach($performer->id, ['is_accepted' => true]);

        return [$curator, $venue, $performer, $event->fresh()];
    }

    public function test_the_schedule_that_hides_them_shows_no_performer_video_on_its_event_page(): void
    {
        [$curator, , $performer, $event] = $this->curatorEventWithPerformer(true);

        $html = $this->get($this->guestEventUrl($curator, $event))->assertOk()->getContent();

        $this->assertStringContainsString(e($performer->name), $html);
        $this->assertStringNotContainsString(self::VIDEO_ID, $html);

        // Nobody's stored videos were touched.
        $this->assertCount(2, json_decode($performer->fresh()->youtube_links, true));
    }

    public function test_a_schedule_that_does_not_hide_them_shows_them(): void
    {
        [$curator, , , $event] = $this->curatorEventWithPerformer(false);

        $html = $this->get($this->guestEventUrl($curator, $event))->assertOk()->getContent();

        $this->assertStringContainsString(self::VIDEO_ID, $html);
    }

    public function test_the_same_event_under_another_schedule_on_it_still_shows_them(): void
    {
        [$curator, $venue, , $event] = $this->curatorEventWithPerformer(true);

        $html = $this->get($this->guestEventUrl($venue, $event))->assertOk()->getContent();

        $this->assertStringContainsString(self::VIDEO_ID, $html);
    }

    public function test_the_clear_videos_button_is_left_out_with_the_videos(): void
    {
        [$curator, , $performer, $event] = $this->curatorEventWithPerformer(true);
        // An unclaimed act, which is when the event's editors are offered Clear videos.
        $performer->forceFill(['email_verified_at' => null, 'user_id' => null])->save();
        $owner = $curator->user;

        $this->actingAs($owner)->get($this->guestEventUrl($curator, $event))->assertOk()
            ->assertDontSee('data-clear-url=', false);

        $curator->forceFill(['hide_videos' => false])->save();
        $this->actingAs($owner)->get($this->guestEventUrl($curator, $event))->assertOk()
            ->assertSee('data-clear-url=', false);
    }
}
