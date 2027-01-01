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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a comment, video or photo posted on an event page stores and where it lands
 * (EventFanContentController's submitComment(), submitVideo() and submitPhoto()), and so the
 * duplicate check and the row of App\Actions\Events\AddFanContent, which they share with the post
 * that waits for sign-in (PendingFanContentCharacterizationTest). GuestFanContentTest holds the guest's name and address, HoneypotTest
 * and ThrottleRequestsTest the doors' guards.
 */
class FanContentSubmitCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    private function fixture(array $eventAttrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, $eventAttrs + ['creator_role_id' => $role->id]);

        return [$role, $event, $owner, $this->createOwner()];
    }

    private function submit(string $kind, $role, $event, array $data, $as = null)
    {
        if ($as) {
            $this->actingAs($as);
        }

        return $this->from('/came-from')->post(route('event.submit_'.$kind, [
            'subdomain' => $role->subdomain,
            'event_hash' => UrlUtils::encodeId($event->id),
        ]), $data);
    }

    public function test_a_signed_in_poster_waits_for_approval_and_lands_on_their_row(): void
    {
        [$role, $event, , $poster] = $this->fixture();

        $response = $this->submit('comment', $role, $event, ['comment' => '  <b>Great</b> night  '], $poster);

        $comment = EventComment::sole();
        $this->assertSame('Great night', $comment->comment);
        $this->assertSame($poster->id, $comment->user_id);
        $this->assertFalse((bool) $comment->is_approved);
        $this->assertNull($comment->event_part_id);
        $this->assertNull($comment->event_date);
        $this->assertNull($comment->guest_name);
        $response->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null))
            ->assertSessionHas('message', __('messages.comment_submitted'))
            ->assertSessionHas('scroll_to', 'pending-comment-'.$comment->id);
    }

    public function test_someone_who_edits_the_event_is_approved_at_once(): void
    {
        [$role, $event, $owner] = $this->fixture();

        $this->submit('comment', $role, $event, ['comment' => 'Ours'], $owner)
            ->assertSessionHas('message', __('messages.comment_submitted_approved'))
            ->assertSessionHas('scroll_to', 'gp-fan-content');
        $this->assertTrue((bool) EventComment::sole()->is_approved);

        $this->submit('video', $role, $event, ['youtube_url' => self::VIDEO], $owner)
            ->assertSessionHas('message', __('messages.video_submitted_approved'))
            ->assertSessionHas('scroll_to', 'gp-fan-content');
        $this->assertTrue((bool) EventVideo::sole()->is_approved);
    }

    public function test_a_guest_has_no_row_to_scroll_to(): void
    {
        [$role, $event] = $this->fixture();

        $this->submit('comment', $role, $event, ['comment' => 'Hello', 'guest_name' => 'Dana', 'guest_email' => 'Dana@Gmail.com'])
            ->assertSessionHas('message', __('messages.comment_submitted'))
            ->assertSessionMissing('scroll_to');

        $comment = EventComment::sole();
        $this->assertNull($comment->user_id);
        $this->assertSame('dana@gmail.com', $comment->guest_email);
    }

    public function test_a_video_is_kept_at_its_canonical_address_and_a_repeat_is_refused(): void
    {
        [$role, $event, , $poster] = $this->fixture();

        $response = $this->submit('video', $role, $event, ['youtube_url' => 'https://youtu.be/dQw4w9WgXcQ?t=42'], $poster);
        $video = EventVideo::sole();
        $this->assertSame(self::VIDEO, $video->youtube_url);
        $this->assertSame($poster->id, $video->user_id);
        $this->assertFalse((bool) $video->is_approved);
        $response->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null))
            ->assertSessionHas('message', __('messages.video_submitted'))
            ->assertSessionHas('scroll_to', 'pending-video-'.$video->id);

        $this->submit('video', $role, $event, ['youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&feature=share'], $poster)
            ->assertRedirect('/came-from#fan-post-answer')
            ->assertSessionHas('error', __('messages.video_already_submitted'));
        $this->assertSame(1, EventVideo::count());
    }

    public function test_only_a_video_can_be_a_repeat_of_one(): void
    {
        [$role, $event, , $poster] = $this->fixture();
        EventVideo::create(['event_id' => $event->id, 'youtube_url' => self::VIDEO]);

        $this->submit('comment', $role, $event, ['comment' => self::VIDEO], $poster)->assertSessionMissing('error');

        $this->assertSame(self::VIDEO, EventComment::sole()->comment);
    }

    public function test_a_repeat_is_counted_within_the_part_and_on_a_series_within_the_date(): void
    {
        [$role, $event, , $poster] = $this->fixture(['days_of_week' => '0000001']);
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'sort_order' => 1]);
        EventVideo::create(['event_id' => $event->id, 'event_date' => '2030-01-05', 'youtube_url' => self::VIDEO]);

        $this->submit('video', $role, $event, ['youtube_url' => self::VIDEO, 'event_date' => '2030-01-12'], $poster)->assertSessionMissing('error');
        $this->assertSame('2030-01-12', EventVideo::latest('id')->first()->event_date);
        $this->submit('video', $role, $event, ['youtube_url' => self::VIDEO, 'event_date' => '2030-01-12', 'event_part_id' => UrlUtils::encodeId($part->id)], $poster)->assertSessionMissing('error');
        $this->assertSame($part->id, EventVideo::latest('id')->first()->event_part_id);
        $this->assertSame(3, EventVideo::count());

        $this->submit('video', $role, $event, ['youtube_url' => self::VIDEO, 'event_date' => '2030-01-05'], $poster)
            ->assertSessionHas('error', __('messages.video_already_submitted'));
        $this->assertSame(3, EventVideo::count());
    }

    public function test_a_repeat_is_this_events_own_and_a_series_post_with_no_date_meets_every_date(): void
    {
        [$role, $event, , $poster] = $this->fixture();
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'sort_order' => 1]);
        EventVideo::create(['event_id' => $this->createEvent($role)->id, 'youtube_url' => self::VIDEO]);
        EventVideo::create(['event_id' => $event->id, 'event_part_id' => $part->id, 'youtube_url' => self::VIDEO]);

        // Another event's copy, and this event's copy on a part, do not count against the event itself.
        $this->submit('video', $role, $event, ['youtube_url' => self::VIDEO], $poster)->assertSessionMissing('error');
        $this->assertSame(3, EventVideo::count());

        // With no date on a series, a copy on any date is the same video.
        $series = $this->createEvent($role, ['days_of_week' => '0000001', 'creator_role_id' => $role->id]);
        EventVideo::create(['event_id' => $series->id, 'event_date' => '2030-01-05', 'youtube_url' => self::VIDEO]);
        $this->submit('video', $role, $series, ['youtube_url' => self::VIDEO], $poster)
            ->assertSessionHas('error', __('messages.video_already_submitted'));
        $this->assertSame(4, EventVideo::count());
    }

    public function test_a_comment_and_a_photo_keep_their_part_and_on_a_series_their_date(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, , $poster] = $this->fixture(['days_of_week' => '0000001']);
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'sort_order' => 1]);
        $where = ['event_date' => '2030-01-12', 'event_part_id' => UrlUtils::encodeId($part->id)];

        $this->submit('comment', $role, $event, ['comment' => 'Encore'] + $where, $poster);
        $comment = EventComment::sole();
        $this->assertSame($part->id, $comment->event_part_id);
        $this->assertSame('2030-01-12', $comment->event_date);

        $this->submit('photo', $role, $event, ['photo' => UploadedFile::fake()->image('stage.png', 400, 300)] + $where, $poster);
        $photo = EventPhoto::sole();
        $this->assertSame($part->id, $photo->event_part_id);
        $this->assertSame('2030-01-12', $photo->event_date);
    }

    public function test_a_date_is_kept_only_on_a_series_and_a_part_must_be_the_events(): void
    {
        [$role, $event, , $poster] = $this->fixture();
        $foreign = EventPart::create(['event_id' => $this->createEvent($role)->id, 'name' => 'Elsewhere', 'sort_order' => 1]);

        $this->submit('comment', $role, $event, ['comment' => 'Dated', 'event_date' => '2030-01-12'], $poster);
        $this->assertNull(EventComment::sole()->event_date);

        $this->submit('comment', $role, $event, ['comment' => 'Foreign', 'event_part_id' => UrlUtils::encodeId($foreign->id)], $poster)
            ->assertRedirect('/came-from#fan-post-answer')
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertSame(1, EventComment::count());
    }

    public function test_a_photo_is_stored_and_lands_on_its_row_or_back_in_the_gallery(): void
    {
        Storage::fake(config('filesystems.default'));
        [$role, $event, $owner, $poster] = $this->fixture();

        $response = $this->submit('photo', $role, $event, ['photo' => UploadedFile::fake()->image('stage.png', 400, 300)], $poster);
        $photo = EventPhoto::sole();
        $stored = $photo->getRawOriginal('photo_url');
        $this->assertMatchesRegularExpression('/^photo_[A-Za-z0-9]{32}\.png$/', $stored);
        Storage::assertExists(StoredFiles::path($stored));
        $this->assertSame($poster->id, $photo->user_id);
        $this->assertFalse((bool) $photo->is_approved);
        $response->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null))
            ->assertSessionHas('message', __('messages.photo_submitted'))
            ->assertSessionHas('scroll_to', 'pending-photo-'.$photo->id);

        $this->submit('photo', $role, $event, ['photo' => UploadedFile::fake()->image('stage.jpg', 400, 300), 'return_to' => 'gallery'], $owner)
            ->assertRedirect((new EventUrls($event))->fanContentReturnUrl($role->subdomain, null, gallery: true))
            ->assertSessionHas('message', __('messages.photo_submitted_approved'))
            ->assertSessionMissing('scroll_to');
        $this->assertTrue((bool) EventPhoto::latest('id')->first()->is_approved);
    }
}
