<?php

namespace Tests\Feature\Characterization;

use App\Models\EventComment;
use App\Models\EventPart;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Services\Events\EventUrls;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A comment, video or photo posted to a schedule that asks for an account first waits in the session
 * (`pending_fan_content`, EventFanContentController) and is filed when the poster lands on the
 * dashboard after signing in (HomeController::home()). Pinned before that step moves (lane 12e):
 * what is stored, where the browser goes, and what is flashed, for each of the three kinds and each
 * way one is dropped.
 */
class PendingFanContentCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    private function fixture(array $eventAttrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, $eventAttrs);
        $poster = $this->createOwner();
        // A schedule of the poster's own, so a visit that files nothing renders the dashboard
        // rather than bouncing a brand-new account to /getting-started.
        $this->createRole($poster, 'talent');

        return [$role, $event, $poster];
    }

    private function pending($role, $event, array $extra): array
    {
        return $extra + [
            'subdomain' => $role->subdomain,
            'event_hash' => UrlUtils::encodeId($event->id),
            'event_part_id' => null,
            'event_date' => null,
            'return_url' => null,
        ];
    }

    private function land($poster, array $pending)
    {
        return $this->actingAs($poster)->withSession(['pending_fan_content' => $pending])->get(route('home'));
    }

    public function test_a_comment_is_filed_for_the_poster_waiting_for_approval_and_lands_on_its_row(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $response = $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => 'Great night', 'return_url' => url('/elsewhere'),
        ]));

        $comment = EventComment::sole();
        $this->assertSame($event->id, $comment->event_id);
        $this->assertNull($comment->event_part_id);
        $this->assertNull($comment->event_date);
        $this->assertSame($poster->id, $comment->user_id);
        $this->assertSame('Great night', $comment->comment);
        $this->assertFalse((bool) $comment->is_approved);
        $this->assertNull($comment->guest_name);
        $this->assertNull($comment->guest_email);

        $response->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null));
        $response->assertSessionHas('message', __('messages.comment_submitted'));
        $response->assertSessionHas('scroll_to', 'pending-comment-'.$comment->id);
        $this->assertNull(session('pending_fan_content'), 'the pending post is taken out of the session');
    }

    /** As posted signed in (EventFanContentController): what its editors post is up at once. */
    public function test_what_someone_who_edits_the_event_posted_is_approved_at_once(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event] = $this->fixture();
        $owner = $role->owner();
        Storage::put('temp/photo_waiting.jpg', 'jpeg bytes');
        Storage::put('temp/photo_gallery.jpg', 'jpeg bytes');
        $url = (new EventUrls($event))->fanContentReturnUrl($role->subdomain, null);

        foreach ([
            'comment' => ['comment' => 'Mine'],
            'video' => ['youtube_url' => self::VIDEO],
            'photo' => ['temp_filename' => 'photo_waiting.jpg', 'extension' => 'jpg'],
        ] as $type => $post) {
            $this->land($owner, $this->pending($role, $event, ['type' => $type] + $post))
                ->assertRedirect($url)
                ->assertSessionHas('message', __('messages.'.$type.'_submitted_approved'))
                ->assertSessionHas('scroll_to', 'gp-fan-content');
        }

        $this->assertSame([true, true, true], [(bool) EventComment::sole()->is_approved, (bool) EventVideo::sole()->is_approved, (bool) EventPhoto::sole()->is_approved]);

        $this->flushSession();
        $this->land($owner, $this->pending($role, $event, ['type' => 'photo', 'temp_filename' => 'photo_gallery.jpg', 'extension' => 'jpg', 'return_to' => 'gallery']))
            ->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null, gallery: true))
            ->assertSessionHas('message', __('messages.photo_submitted_approved'))
            ->assertSessionMissing('scroll_to');
    }

    public function test_an_empty_comment_files_nothing_and_goes_back_where_it_came_from(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => url('/back-here'),
        ]))->assertRedirect(url('/back-here'))->assertSessionMissing('message')->assertSessionMissing('scroll_to');

        $this->assertSame(0, EventComment::count());
    }

    public function test_a_comment_of_one_zero_is_a_comment(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, ['type' => 'comment', 'comment' => '0']))
            ->assertSessionHas('message', __('messages.comment_submitted'));

        $this->assertSame('0', EventComment::sole()->comment);
    }

    public function test_with_no_way_back_an_empty_comment_falls_through_to_the_dashboard(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, ['type' => 'comment', 'comment' => '']))
            ->assertOk()->assertViewIs('home');
    }

    public function test_a_video_is_filed_at_its_canonical_address_and_lands_on_its_row(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $response = $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ?t=42&si=tracking',
        ]));

        $video = EventVideo::sole();
        $this->assertSame(self::VIDEO, $video->youtube_url);
        $this->assertSame($poster->id, $video->user_id);
        $this->assertFalse((bool) $video->is_approved);
        $this->assertNull($video->event_part_id);
        $this->assertNull($video->event_date);

        $response->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null));
        $response->assertSessionHas('message', __('messages.video_submitted'));
        $response->assertSessionHas('scroll_to', 'pending-video-'.$video->id);
    }

    public function test_a_video_already_there_in_another_form_is_not_filed_twice_and_says_so(): void
    {
        [$role, $event, $poster] = $this->fixture();
        EventVideo::create(['event_id' => $event->id, 'youtube_url' => self::VIDEO, 'is_approved' => true]);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'return_url' => url('/came-from'),
        ]))->assertRedirect(url('/came-from'))
            ->assertSessionHas('error', __('messages.video_already_submitted'))
            ->assertSessionMissing('message')
            ->assertSessionMissing('scroll_to');

        $this->assertSame(1, EventVideo::count());
    }

    public function test_the_same_video_on_another_part_is_filed(): void
    {
        [$role, $event, $poster] = $this->fixture();
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'sort_order' => 1]);
        $other = EventPart::create(['event_id' => $event->id, 'name' => 'Closing', 'sort_order' => 2]);
        EventVideo::create(['event_id' => $event->id, 'event_part_id' => $other->id, 'youtube_url' => self::VIDEO]);
        EventVideo::create(['event_id' => $event->id, 'youtube_url' => self::VIDEO]);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => self::VIDEO, 'event_part_id' => UrlUtils::encodeId($part->id),
        ]));

        $this->assertSame(3, EventVideo::count());
        $this->assertSame($part->id, EventVideo::latest('id')->first()->event_part_id);

        // And the same part again is a repeat.
        $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => self::VIDEO, 'event_part_id' => UrlUtils::encodeId($part->id),
        ]));
        $this->assertSame(3, EventVideo::count());
    }

    public function test_on_a_series_the_same_video_on_another_date_is_filed_and_on_the_same_date_is_not(): void
    {
        [$role, $event, $poster] = $this->fixture(['days_of_week' => '0000001']);
        EventVideo::create(['event_id' => $event->id, 'event_date' => '2030-01-05', 'youtube_url' => self::VIDEO]);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => self::VIDEO, 'event_date' => '2030-01-12',
        ]));
        $this->assertSame(2, EventVideo::count());
        $this->assertSame('2030-01-12', EventVideo::latest('id')->first()->event_date);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => self::VIDEO, 'event_date' => '2030-01-05',
        ]));
        $this->assertSame(2, EventVideo::count());
    }

    public function test_a_video_on_a_part_is_no_repeat_of_one_posted_without_a_part(): void
    {
        [$role, $event, $poster] = $this->fixture();
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'sort_order' => 1]);
        EventVideo::create(['event_id' => $event->id, 'event_part_id' => $part->id, 'youtube_url' => self::VIDEO]);

        $this->land($poster, $this->pending($role, $event, ['type' => 'video', 'youtube_url' => self::VIDEO]));

        $this->assertSame(2, EventVideo::count());
        $this->assertNull(EventVideo::latest('id')->first()->event_part_id);
    }

    public function test_on_a_series_each_kind_is_filed_on_its_date_and_part(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $poster] = $this->fixture(['days_of_week' => '0000001']);
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'sort_order' => 1]);
        $on = ['event_date' => '2030-01-12', 'event_part_id' => UrlUtils::encodeId($part->id)];

        $this->land($poster, $this->pending($role, $event, $on + ['type' => 'comment', 'comment' => 'Dated']));
        Storage::put('temp/photo_waiting.jpg', 'jpeg bytes');
        $this->land($poster, $this->pending($role, $event, $on + ['type' => 'photo', 'temp_filename' => 'photo_waiting.jpg', 'extension' => 'jpg']));
        $this->land($poster, $this->pending($role, $event, $on + ['type' => 'video', 'youtube_url' => self::VIDEO]));

        foreach ([EventComment::sole(), EventPhoto::sole(), EventVideo::sole()] as $row) {
            $this->assertSame('2030-01-12', $row->event_date, $row::class);
            $this->assertSame($part->id, $row->event_part_id, $row::class);
        }
    }

    public function test_a_date_is_kept_only_on_a_series(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => 'One night only', 'event_date' => '2030-01-12',
        ]));

        $this->assertNull(EventComment::sole()->event_date);
    }

    public function test_a_part_of_another_event_is_dropped_and_the_post_is_filed_on_the_event(): void
    {
        [$role, $event, $poster] = $this->fixture();
        $elsewhere = $this->createEvent($role);
        $foreign = EventPart::create(['event_id' => $elsewhere->id, 'name' => 'Not here', 'sort_order' => 1]);
        $own = EventPart::create(['event_id' => $event->id, 'name' => 'Here', 'sort_order' => 1]);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => 'Foreign part', 'event_part_id' => UrlUtils::encodeId($foreign->id),
        ]));
        $this->assertNull(EventComment::sole()->event_part_id);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => 'Own part', 'event_part_id' => UrlUtils::encodeId($own->id),
        ]));
        $this->assertSame($own->id, EventComment::latest('id')->first()->event_part_id);
    }

    public function test_an_address_that_is_not_youtube_files_nothing(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'video', 'youtube_url' => 'https://vimeo.com/123', 'return_url' => url('/came-from'),
        ]))->assertRedirect(url('/came-from'))->assertSessionMissing('message');

        $this->assertSame(0, EventVideo::count());
    }

    public function test_a_photo_is_moved_from_temp_to_its_stored_place_and_lands_on_its_row(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $poster] = $this->fixture();
        Storage::put('temp/photo_waiting.jpg', 'jpeg bytes');

        $response = $this->land($poster, $this->pending($role, $event, [
            'type' => 'photo', 'temp_filename' => 'photo_waiting.jpg', 'extension' => 'jpg',
        ]));

        $photo = EventPhoto::sole();
        $stored = $photo->getRawOriginal('photo_url');
        $this->assertMatchesRegularExpression('/^photo_[A-Za-z0-9]{32}\.jpg$/', $stored);
        $this->assertSame($poster->id, $photo->user_id);
        $this->assertFalse((bool) $photo->is_approved);
        Storage::assertMissing('temp/photo_waiting.jpg');
        $this->assertSame('jpeg bytes', Storage::get(StoredFiles::path($stored)));

        $response->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null));
        $response->assertSessionHas('message', __('messages.photo_submitted'));
        $response->assertSessionHas('scroll_to', 'pending-photo-'.$photo->id);
    }

    public function test_a_photo_posted_from_the_gallery_goes_back_to_the_gallery_without_a_row_to_scroll_to(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $poster] = $this->fixture();
        Storage::put('temp/photo_waiting.png', 'png bytes');

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'photo', 'temp_filename' => 'photo_waiting.png', 'extension' => 'png', 'return_to' => 'gallery',
        ]))->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null, gallery: true))
            ->assertSessionHas('message', __('messages.photo_submitted'))
            ->assertSessionMissing('scroll_to');

        $this->assertStringEndsWith('.png', EventPhoto::sole()->getRawOriginal('photo_url'));
    }

    public function test_a_photo_over_the_schedules_limit_is_thrown_away_and_says_so(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $poster] = $this->fixture();
        config(['app.hosted' => true]);
        $role->forceFill(['plan_type' => 'free', 'plan_expires' => now()->subYear()->format('Y-m-d'), 'trial_ends_at' => null])->save();
        for ($i = 0; $i < 25; $i++) {
            EventPhoto::create(['event_id' => $event->id, 'photo_url' => 'photo_'.$i.'.jpg', 'is_approved' => true]);
        }
        Storage::put('temp/photo_waiting.jpg', 'jpeg bytes');

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'photo', 'temp_filename' => 'photo_waiting.jpg', 'extension' => 'jpg', 'return_url' => url('/came-from'),
        ]))->assertRedirect(url('/came-from'))
            ->assertSessionHas('error', __('messages.photo_limit_reached'))
            ->assertSessionMissing('message');

        $this->assertSame(25, EventPhoto::count());
        Storage::assertMissing('temp/photo_waiting.jpg');

        // The limit is the photos' alone.
        $this->flushSession();
        $this->land($poster, $this->pending($role, $event, ['type' => 'comment', 'comment' => 'No photo, then']))
            ->assertSessionHas('message', __('messages.comment_submitted'));
        $this->assertSame(1, EventComment::count());
    }

    public function test_a_post_lands_on_the_schedule_it_was_made_on(): void
    {
        [, $event, $poster] = $this->fixture();
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->land($poster, $this->pending($venue, $event, ['type' => 'comment', 'comment' => 'From the venue']))
            ->assertRedirect((new EventUrls($event->fresh()))->fanContentReturnUrl($venue->subdomain, null));
    }

    public function test_a_photo_with_no_extension_is_thrown_away(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $poster] = $this->fixture();
        Storage::put('temp/photo_waiting.jpg', 'jpeg bytes');

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'photo', 'temp_filename' => 'photo_waiting.jpg', 'extension' => '', 'return_url' => url('/came-from'),
        ]))->assertRedirect(url('/came-from'))->assertSessionMissing('message')->assertSessionMissing('error');

        $this->assertSame(0, EventPhoto::count());
        Storage::assertMissing('temp/photo_waiting.jpg');
    }

    public function test_a_photo_whose_upload_is_gone_files_nothing(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'photo', 'temp_filename' => 'photo_gone.jpg', 'extension' => 'jpg', 'return_url' => url('/came-from'),
        ]))->assertRedirect(url('/came-from'))->assertSessionMissing('message');

        $this->assertSame(0, EventPhoto::count());
    }

    public function test_a_way_back_off_this_install_is_dropped(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => 'https://evil.test/phish',
        ]))->assertOk()->assertViewIs('home');
    }

    public function test_a_way_back_that_is_a_script_is_dropped(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => ' JavaScript:alert(1)',
        ]))->assertOk()->assertViewIs('home');

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => 'data:text/html,hi',
        ]))->assertOk()->assertViewIs('home');
    }

    public function test_a_way_back_on_a_subdomain_or_an_active_custom_domain_is_kept(): void
    {
        [$role, $event, $poster] = $this->fixture();
        $host = parse_url(config('app.url'), PHP_URL_HOST);

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => 'https://band.'.$host.'/night',
        ]))->assertRedirect('https://band.'.$host.'/night');

        $role->forceFill(['custom_domain_host' => 'events.band.test', 'custom_domain_mode' => 'direct', 'custom_domain_status' => 'active'])->save();
        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => 'https://events.band.test/night',
        ]))->assertRedirect('https://events.band.test/night');

        // Not yet answering: dropped.
        $role->forceFill(['custom_domain_status' => 'pending'])->save();
        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => 'https://events.band.test/night',
        ]))->assertOk()->assertViewIs('home');

        // A host that merely ends in the app's name without the dot is not a subdomain.
        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => '', 'return_url' => 'https://evil'.$host.'/night',
        ]))->assertOk()->assertViewIs('home');
    }

    public function test_an_unknown_event_or_kind_files_nothing(): void
    {
        [$role, $event, $poster] = $this->fixture();

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => 'Lost', 'event_hash' => 'not-a-hash', 'return_url' => url('/came-from'),
        ]))->assertOk()->assertViewIs('home');

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'comment', 'comment' => 'Lost', 'event_hash' => UrlUtils::encodeId($event->id + 1000), 'return_url' => url('/came-from'),
        ]))->assertOk()->assertViewIs('home');

        $this->land($poster, $this->pending($role, $event, [
            'type' => 'poem', 'comment' => 'Lost', 'return_url' => url('/came-from'),
        ]))->assertRedirect(url('/came-from'))->assertSessionMissing('message');

        $this->assertSame(0, EventComment::count());
    }
}
