<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\Role;
use App\Services\Events\EventUrls;
use App\Services\Events\FanContentLanding;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Sending a comment, a photo or a video ended at the top of the page with a toast that was gone in
 * three seconds, and a refused one lost what was typed. The answer stands where the form was.
 */
class FanContentAnswerTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const GUEST = ['guest_name' => 'Dana Guest', 'guest_email' => 'dana@gmail.com'];

    private const ANSWER = '#'.FanContentLanding::ANSWER;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        $this->role = $this->createRole($this->createOwner(), 'venue', ['language_code' => 'he']);
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'starts_at' => now()->addWeek()->format('Y-m-d H:i:s')]);
    }

    private function send(string $kind, array $with, string $from): TestResponse
    {
        return $this->from($from)->post(route('event.submit_'.$kind, ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)]), $with);
    }

    private function eventPage(): string
    {
        return $this->guestEventUrl($this->role, $this->event);
    }

    /** The words of the one note on the page, in the element the address names, and the page around it. */
    private function answerOn(TestResponse $sent): array
    {
        $this->assertStringEndsWith(self::ANSWER, $sent->headers->get('Location'));
        $page = $this->get($sent->headers->get('Location'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, 'id="'.FanContentLanding::ANSWER.'"'), 'one answer');
        $this->assertSame(1, preg_match('~id="'.FanContentLanding::ANSWER.'" tabindex="-1" role="(\w+)".*?<p[^>]*>(.*?)</p>~s', $page, $found));

        return [$found[1], html_entity_decode(trim(strip_tags($found[2])), ENT_QUOTES), $page];
    }

    /** The event, or a part of it, whose forms the answer stands among. */
    private function opensBeside(string $page): array
    {
        $at = strpos($page, 'id="'.FanContentLanding::ANSWER.'"');
        $forms = strrpos(substr($page, 0, $at), 'class="fan-forms');
        preg_match('~x-data="\{ showVideo: (\w+), showComment: (\w+), showPhoto: (\w+)~', substr($page, $forms, 400), $open);

        return array_combine(['video', 'comment', 'photo'], array_map(fn ($is) => $is === 'true', array_slice($open, 1)));
    }

    public function test_a_post_that_was_taken_is_answered_where_its_form_was(): void
    {
        foreach (['comment' => ['comment' => 'Great night'], 'video' => ['youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], 'photo' => ['photo' => UploadedFile::fake()->image('stage.jpg', 40, 30)]] as $kind => $with) {
            [$role, $said, $page] = $this->answerOn($this->send($kind, $with + self::GUEST, $this->eventPage()));

            $this->assertSame('status', $role);
            $this->assertSame(__('messages.'.$kind.'_submitted', [], 'he'), $said);
            $this->assertSame([false, false, false], array_values($this->opensBeside($page)), 'the form is not open again');
            $this->assertStringNotContainsString(json_encode($said, JSON_UNESCAPED_UNICODE), $page, 'no toast beside it');
            $this->assertStringContainsString('answer.focus({ preventScroll: true })', $page);
        }
    }

    public function test_a_refused_post_keeps_what_was_typed(): void
    {
        $sent = $this->send('comment', ['comment' => 'Loved "every" minute', 'guest_name' => 'Dana Guest', 'guest_email' => 'not an address'], $this->eventPage());
        [$role, $said, $page] = $this->answerOn($sent);

        $this->assertSame('alert', $role);
        $this->assertSame(__('messages.fan_content_guest_details_required', [], 'he'), $said);
        $this->assertSame(['video' => false, 'comment' => true, 'photo' => false], $this->opensBeside($page));
        $this->assertStringContainsString('required>Loved &quot;every&quot; minute</textarea>', $page);
        $this->assertStringContainsString('name="guest_email" value="not an address"', $page);
        $this->assertStringNotContainsString(json_encode($said, JSON_UNESCAPED_UNICODE), $page, 'no toast beside it');
    }

    public function test_a_post_that_breaks_a_rule_is_answered_there_too(): void
    {
        [$role, $said, $page] = $this->answerOn($this->send('comment', ['comment' => str_repeat('long ', 300)] + self::GUEST, $this->eventPage()));

        $this->assertSame('alert', $role);
        $this->assertNotSame('', $said);
        $this->assertTrue($this->opensBeside($page)['comment']);
        $this->assertStringNotContainsString('esSayOnPage("', $page, 'not toasted as well');

        [, , $page] = $this->answerOn($this->send('photo', ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')] + self::GUEST, $this->eventPage()));
        $this->assertTrue($this->opensBeside($page)['photo']);
    }

    /** Each part of an agenda has forms of its own. */
    public function test_a_post_to_a_part_is_answered_at_that_part(): void
    {
        $parts = collect(['First set', 'Second set'])->map(fn ($name, $i) => $this->event->parts()->create(['name' => $name, 'sort_order' => $i]));
        $to = ['event_part_id' => UrlUtils::encodeId($parts[1]->id)];

        foreach ([['comment' => 'The best one'] + self::GUEST, ['comment' => 'The best one']] as $with) {
            [, , $page] = $this->answerOn($this->send('comment', $with + $to, $this->eventPage()));
            $answer = strpos($page, 'id="'.FanContentLanding::ANSWER.'"');
            $fields = array_map(fn ($part) => strpos($page, 'name="event_part_id" value="'.UrlUtils::encodeId($part->id).'"'), $parts->all());
            $this->assertGreaterThan($fields[0], $answer, 'after the first part\'s forms');
            $this->assertLessThan($fields[1], $answer, 'and before the second\'s own');
        }
    }

    public function test_a_photo_sent_from_the_gallery_is_answered_in_the_gallery(): void
    {
        $gallery = (new EventUrls($this->event))->getPhotoGalleryUrl($this->role->subdomain, false);

        [$role, $said] = $this->answerOn($this->send('photo', ['photo' => UploadedFile::fake()->image('stage.jpg', 40, 30), 'return_to' => 'gallery'] + self::GUEST, $gallery));
        $this->assertSame(['status', __('messages.photo_submitted', [], 'he')], [$role, $said]);

        [$role, , $page] = $this->answerOn($this->send('photo', ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'return_to' => 'gallery'] + self::GUEST, $gallery));
        $this->assertSame('alert', $role);
        $this->assertStringContainsString('Vue.reactive({ showUpload: true })', $page);
    }

    /** The event page names whoever sent a photo; the gallery called everybody without an account "User". */
    public function test_the_gallery_names_a_visitor_who_sent_a_photo(): void
    {
        EventPhoto::create(['event_id' => $this->event->id, 'photo_url' => 'stage.jpg', 'is_approved' => true] + self::GUEST);

        $page = $this->get((new EventUrls($this->event))->getPhotoGalleryUrl($this->role->subdomain, false))->assertOk()->getContent();

        $this->assertSame(1, preg_match('~class="gk-p-photo-who"[^>]*>([^<]*)<~', $page, $who));
        $this->assertSame('Dana Guest', $who[1]);
        $this->assertStringNotContainsString(self::GUEST['guest_email'], $page);
    }

    /** The buttons that open the forms need script; without it the forms are simply there. */
    public function test_without_script_the_forms_are_shown(): void
    {
        $page = $this->get($this->eventPage())->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<noscript><style[^>]*>([^<]*fan-forms[^<]*)</style></noscript>~', $page, $found));
        $this->assertStringContainsString('.fan-forms [x-cloak]', $found[1]);
        $this->assertStringNotContainsString('id="'.FanContentLanding::ANSWER.'"', $page);
    }
}
