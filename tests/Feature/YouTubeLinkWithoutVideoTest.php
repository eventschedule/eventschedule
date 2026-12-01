<?php

namespace Tests\Feature;

use App\Rules\YouTubeUrl;
use App\Services\Links\YouTubeLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A youtu.be address with nothing after the host names no video. YouTubeLinks read its path
 * without asking whether there was one, and PHP's "undefined array key" is an exception under
 * Laravel, so the curator's Save video answered a 500 where it refuses any other address that is
 * no video, and so did anything else that asks YouTubeLinks about such an address.
 */
class YouTubeLinkWithoutVideoTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_youtu_be_address_with_no_path_is_no_video(): void
    {
        foreach (['https://youtu.be', 'https://youtu.be?si=x', 'http://YOUTU.BE'] as $url) {
            $this->assertNull(YouTubeLinks::extractYouTubeVideoId($url), $url);
            $this->assertFalse(YouTubeLinks::getYouTubeEmbed($url), $url);
            $this->assertFalse((new YouTubeUrl)->passes('video_url', $url), $url);
        }
    }

    public function test_save_video_refuses_it_as_it_refuses_any_address_that_is_no_video(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $talent = $this->createRole($this->createOwner(), 'talent', ['youtube_links' => json_encode([]), 'email_verified_at' => null]);
        $event = $this->createEvent($curator);
        $event->roles()->attach($talent->id, ['is_accepted' => true]);

        $this->actingAs($owner)->postJson(route('role.save_video', ['subdomain' => $curator->subdomain]), [
            'role_id' => $talent->id,
            'video_url' => 'https://youtu.be',
            'video_title' => 'Live Set',
        ])->assertStatus(422)->assertJsonValidationErrors('video_url');

        $this->assertSame([], json_decode($talent->fresh()->youtube_links, true));
    }
}
