<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Models\Role;
use App\Models\User;
use App\Utils\SlugUtils;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The fan content routes an organizer moderates with (approve and reject a video, a comment or a
 * photo, clear an unclaimed act's videos, download the approved photos) and the photo gallery's
 * address by slug alone, which only Dusk or nothing requested before S2.8 splits EventController
 * (docs/REFACTOR_PLAN.md). Approving a photo is held by EventCurationModerationCharacterizationTest.
 * A split changes only the class in each route, so these hold that each address still reaches its
 * method, with its redirect, its effect and who it turns away.
 */
class EventFanContentRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    private string $from;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $this->event = $this->createEvent($this->role, ['fan_photos_enabled' => true]);
        $this->from = url('/'.$this->role->subdomain.'/edit-event/'.UrlUtils::encodeId($this->event->id));
    }

    private function moderate(string $route, $row)
    {
        return route($route, ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($row->id)]);
    }

    public function test_a_video_is_approved_and_rejected_by_the_events_editor_only(): void
    {
        $video = EventVideo::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'is_approved' => false]);

        $this->actingAs($this->createOwner())->from($this->from)
            ->post($this->moderate('event.approve_video', $video))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertFalse($video->fresh()->is_approved);

        $this->actingAs($this->owner)->from($this->from)
            ->post($this->moderate('event.approve_video', $video))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('message', __('messages.video_approved'));
        $this->assertTrue($video->fresh()->is_approved);

        $this->actingAs($this->createOwner())->from($this->from)
            ->delete($this->moderate('event.reject_video', $video))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertNotNull($video->fresh());

        $this->actingAs($this->owner)->from($this->from)
            ->delete($this->moderate('event.reject_video', $video))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('message', __('messages.video_rejected'));
        $this->assertNull(EventVideo::find($video->id));
    }

    public function test_a_comment_is_approved_and_rejected_by_the_events_editor_only(): void
    {
        $comment = EventComment::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'comment' => 'Great night', 'is_approved' => false]);

        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->actingAs($viewer)->from($this->from)
            ->post($this->moderate('event.approve_comment', $comment))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertFalse($comment->fresh()->is_approved);

        $this->actingAs($this->owner)->from($this->from)
            ->post($this->moderate('event.approve_comment', $comment))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('message', __('messages.comment_approved'));
        $this->assertTrue($comment->fresh()->is_approved);

        $this->actingAs($viewer)->from($this->from)
            ->delete($this->moderate('event.reject_comment', $comment))
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertNotNull($comment->fresh());

        $this->actingAs($this->owner)->from($this->from)
            ->delete($this->moderate('event.reject_comment', $comment))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('message', __('messages.comment_rejected'));
        $this->assertNull(EventComment::find($comment->id));

        $this->actingAs($this->owner)
            ->delete($this->moderate('event.reject_comment', $comment))
            ->assertNotFound();
    }

    public function test_a_photo_is_rejected_by_the_events_editor_only(): void
    {
        $photo = EventPhoto::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'photo_url' => 'photos/pending.jpg', 'is_approved' => false]);

        $this->actingAs($this->createOwner())->from($this->from)
            ->delete($this->moderate('event.reject_photo', $photo))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertNotNull($photo->fresh());

        $this->actingAs($this->owner)->from($this->from)
            ->delete($this->moderate('event.reject_photo', $photo))
            ->assertRedirect($this->from.'#section-fan-content')
            ->assertSessionHas('message', __('messages.photo_rejected'));
        $this->assertNull(EventPhoto::find($photo->id));
    }

    public function test_moderation_sends_a_signed_out_visitor_to_sign_in(): void
    {
        $video = EventVideo::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'is_approved' => false]);

        $this->post($this->moderate('event.approve_video', $video))->assertRedirect(route('login'));
        $this->assertFalse($video->fresh()->is_approved);
    }

    public function test_clear_videos_empties_only_the_named_unclaimed_act_on_the_event(): void
    {
        $links = json_encode([['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']]);

        $unclaimed = $this->createRole($this->createOwner(), 'talent', ['email_verified_at' => null, 'youtube_links' => $links]);
        $otherUnclaimed = $this->createRole($this->createOwner(), 'talent', ['email_verified_at' => null, 'youtube_links' => $links]);
        $claimed = $this->createRole($this->createOwner(), 'talent', ['youtube_links' => $links]);
        // Nobody runs the two unclaimed acts: no owner on their teams (VideoUtils::isPlaceholder()).
        DB::table('role_user')->whereIn('role_id', [$unclaimed->id, $otherUnclaimed->id])->delete();
        foreach ([$unclaimed, $otherUnclaimed, $claimed] as $act) {
            $this->event->roles()->attach($act->id, ['is_accepted' => true]);
        }

        $url = fn (Role $act) => route('event.clear_videos', [
            'subdomain' => $this->role->subdomain,
            'event_hash' => UrlUtils::encodeId($this->event->id),
            'role_hash' => UrlUtils::encodeId($act->id),
        ]);

        $this->actingAs($this->createOwner())->from($this->from)
            ->post($url($unclaimed))
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.not_authorized'));
        $this->assertNotNull($unclaimed->fresh()->youtube_links);

        $this->actingAs($this->owner)->from($this->from)
            ->post($url($unclaimed))
            ->assertRedirect($this->from)
            ->assertSessionHas('message', __('messages.videos_cleared'));
        $this->assertNull($unclaimed->fresh()->youtube_links);
        $this->assertNotNull($otherUnclaimed->fresh()->youtube_links);

        // A claimed act curates its own videos: the same address leaves them alone, and still says cleared.
        $this->actingAs($this->owner)->from($this->from)
            ->post($url($claimed))
            ->assertSessionHas('message', __('messages.videos_cleared'));
        $this->assertNotNull($claimed->fresh()->youtube_links);
    }

    public function test_download_photos_zips_the_approved_photos_for_an_editor(): void
    {
        $disk = config('filesystems.default');
        $prefix = $disk == 'local' ? 'public/' : '';
        Storage::disk($disk)->put($prefix.'photos/one.jpg', 'jpeg-bytes');

        $url = route('event.download_photos', ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)]);

        // Nothing approved yet.
        EventPhoto::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'photo_url' => 'photos/one.jpg', 'is_approved' => false]);
        $this->actingAs($this->owner)->from($this->from)
            ->get($url)
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.no_photos_to_download'));

        EventPhoto::query()->update(['is_approved' => true]);

        $this->actingAs($this->createOwner())->from($this->from)
            ->get($url)
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.not_authorized'));

        $name = 'photos-'.SlugUtils::slugOrRomanize($this->event->name, 'event').'-'.now()->format('Y-m-d').'.zip';
        $response = $this->actingAs($this->owner)->get($url)->assertOk()->assertDownload($name);

        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $this->assertSame(1, $zip->numFiles);
        $this->assertSame('1-'.SlugUtils::slugOrRomanize($this->event->name, 'event').'.jpg', $zip->getNameIndex(0));
        $this->assertSame('jpeg-bytes', $zip->getFromIndex(0));
        $zip->close();
        @unlink($path);
    }

    public function test_download_photos_answers_404_for_an_event_that_is_not_on_the_schedule(): void
    {
        $elsewhere = $this->createEvent($this->createRole($this->createOwner()));

        $this->actingAs($this->owner)
            ->get(route('event.download_photos', ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($elsewhere->id)]))
            ->assertNotFound();
    }

    public function test_the_photo_gallery_by_slug_alone_shows_the_approved_photos(): void
    {
        EventPhoto::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'photo_url' => 'photos/shown.jpg', 'is_approved' => true]);
        EventPhoto::create(['event_id' => $this->event->id, 'user_id' => $this->owner->id, 'photo_url' => 'photos/waiting.jpg', 'is_approved' => false]);

        $response = $this->get('/'.$this->role->subdomain.'/'.$this->event->slug.'/photos')
            ->assertOk()
            ->assertViewIs('event.photo-gallery');

        $this->assertSame([$this->event->id], $response->viewData('allPhotos')->pluck('event_id')->all());
        $response->assertSee('photos/shown.jpg', false)->assertDontSee('photos/waiting.jpg', false);
    }

    public function test_the_photo_gallery_sends_a_visitor_to_the_event_when_photos_are_off_and_404s_an_unknown_slug(): void
    {
        $this->event->fan_photos_enabled = false;
        $this->event->save();

        $this->get('/'.$this->role->subdomain.'/'.$this->event->slug.'/photos')
            ->assertRedirect($this->event->fresh()->getGuestUrl($this->role->subdomain, false));

        $this->get('/'.$this->role->subdomain.'/no-such-event/photos')->assertNotFound();
    }
}
