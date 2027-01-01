<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPart;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Events\EventUrls;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Who may post a comment, a video or a photo on an event page, and what turns a post away: the checks
 * EventFanContentController's three submit doors share, pinned for each of the three before they are
 * written once (lane 12g). What a post that gets through stores is FanContentSubmitCharacterizationTest's,
 * and the one finished after signing in PendingFanContentCharacterizationTest's.
 *
 * Signed-out requests come first in each test: actingAs() sticks for the rest of it.
 */
class FanContentDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const KINDS = ['comment', 'video', 'photo'];

    private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    private const GUEST = ['guest_name' => 'Dana Guest', 'guest_email' => 'dana@gmail.com'];

    private User $owner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Storage::fake(config('filesystems.default'));

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
    }

    private function good(string $kind): array
    {
        return match ($kind) {
            'comment' => ['comment' => 'Great night'],
            'video' => ['youtube_url' => self::VIDEO],
            'photo' => ['photo' => UploadedFile::fake()->image('stage.jpg', 40, 30)],
        };
    }

    private function send(string $kind, array $extra = [], ?Event $event = null, ?Role $role = null): TestResponse
    {
        return $this->sendTo(($role ?? $this->role)->subdomain, UrlUtils::encodeId(($event ?? $this->event)->id), $kind, $extra);
    }

    private function sendTo(string $subdomain, string $hash, string $kind, array $extra = []): TestResponse
    {
        return $this->from('/came-from')->post(
            route('event.submit_'.$kind, ['subdomain' => $subdomain, 'event_hash' => $hash]),
            $extra + $this->good($kind),
        );
    }

    private function model(string $kind): string
    {
        return ['comment' => EventComment::class, 'video' => EventVideo::class, 'photo' => EventPhoto::class][$kind];
    }

    private function stored(): int
    {
        return EventComment::count() + EventVideo::count() + EventPhoto::count();
    }

    private function assertRefused(TestResponse $response, string $message, string $kind): void
    {
        $response->assertRedirect('/came-from#fan-post-answer')
            ->assertSessionHas('error', __('messages.'.$message))
            ->assertSessionMissing('message');
        $this->assertSame(0, $this->stored(), $kind);
        $this->assertSame([], Storage::allFiles(), $kind.': no file is left behind');
    }

    private function assertHidden(TestResponse $response, string $kind): void
    {
        $response->assertNotFound();
        $this->assertSame(0, $this->stored(), $kind);
        $this->assertSame([], Storage::allFiles(), $kind.': no file is left behind');
    }

    /** The post went in: its row is there, and it is taken out again for the next one. */
    private function assertStored(TestResponse $response, string $kind): void
    {
        $response->assertRedirect((new EventUrls($this->event->fresh()))->fanContentReturnUrl($this->role->subdomain, null))
            ->assertSessionHas('message');
        $this->assertSame(1, $this->stored(), $kind);
        $this->model($kind)::sole()->delete();
        $this->app['session.store']->forget(['message', 'error']);
    }

    // -----------------------------------------------------------------
    // The schedule and the event
    // -----------------------------------------------------------------

    public function test_a_schedule_that_does_not_answer_a_visitor_takes_no_post(): void
    {
        $hash = UrlUtils::encodeId($this->event->id);

        foreach (self::KINDS as $kind) {
            $this->assertHidden($this->sendTo('nobody-here', $hash, $kind, self::GUEST), $kind);
        }

        $this->role->forceFill(['is_deleted' => true])->save();
        foreach (self::KINDS as $kind) {
            $this->assertHidden($this->send($kind, self::GUEST), $kind);
        }

        // Unpublished: its own people post, anybody else is told there is no such schedule.
        $this->role->forceFill(['is_deleted' => false, 'email_verified_at' => null])->save();
        foreach (self::KINDS as $kind) {
            $this->assertHidden($this->send($kind, self::GUEST), $kind);
        }
        $this->actingAs($this->createOwner());
        foreach (self::KINDS as $kind) {
            $this->assertHidden($this->send($kind), $kind);
        }
        $this->actingAs($this->owner);
        foreach (self::KINDS as $kind) {
            $this->assertStored($this->send($kind), $kind);
        }
    }

    public function test_the_demo_takes_no_post(): void
    {
        $this->owner->forceFill(['email' => DemoService::DEMO_EMAIL])->save();

        // Asked before the event is looked for.
        foreach (self::KINDS as $kind) {
            $this->assertRefused($this->send($kind, self::GUEST), 'not_authorized', $kind);
            $this->assertRefused($this->sendTo($this->role->subdomain, 'no-such-event', $kind, self::GUEST), 'not_authorized', $kind);
        }
    }

    public function test_an_event_that_is_not_there_takes_no_post(): void
    {
        foreach (self::KINDS as $kind) {
            $this->assertHidden($this->sendTo($this->role->subdomain, 'no-such-event', $kind, self::GUEST), $kind);
            $this->assertHidden($this->sendTo($this->role->subdomain, UrlUtils::encodeId($this->event->id + 1000), $kind, self::GUEST), $kind);
        }
    }

    public function test_only_a_schedule_that_accepted_the_event_takes_posts_for_it(): void
    {
        $elsewhere = $this->createRole($this->createOwner(), 'curator');
        foreach (self::KINDS as $kind) {
            $this->assertHidden($this->send($kind, self::GUEST, role: $elsewhere), $kind);
        }

        // Asked and not answered, then declined. The event's own schedule goes on taking them.
        foreach ([null, false] as $answer) {
            $this->event->roles()->detach($elsewhere->id);
            $this->event->roles()->attach($elsewhere->id, ['is_accepted' => $answer]);
            foreach (self::KINDS as $kind) {
                $this->assertHidden($this->send($kind, self::GUEST, role: $elsewhere), $kind);
                $this->assertStored($this->send($kind, self::GUEST), $kind);
            }
        }

        $this->event->roles()->updateExistingPivot($elsewhere->id, ['is_accepted' => true]);
        foreach (self::KINDS as $kind) {
            $this->send($kind, self::GUEST, role: $elsewhere)
                ->assertRedirect((new EventUrls($this->event->fresh()))->fanContentReturnUrl($elsewhere->subdomain, null))
                ->assertSessionHas('message');
            $this->model($kind)::sole()->delete();
        }
    }

    public function test_each_kind_is_taken_only_where_it_is_switched_on(): void
    {
        foreach (self::KINDS as $off) {
            $this->event->forceFill(['fan_comments_enabled' => true, 'fan_videos_enabled' => true, 'fan_photos_enabled' => true, 'fan_'.$off.'s_enabled' => false])->save();

            foreach (self::KINDS as $kind) {
                if ($kind === $off) {
                    $this->assertRefused($this->send($kind, self::GUEST), 'not_authorized', $kind);
                } else {
                    $this->assertStored($this->send($kind, self::GUEST), $kind);
                }
            }
        }

        // With no answer of the event's own, the schedule's.
        $this->event->forceFill(['fan_comments_enabled' => null, 'fan_videos_enabled' => null, 'fan_photos_enabled' => null])->save();
        $this->role->forceFill(['fan_comments_enabled' => false, 'fan_videos_enabled' => false, 'fan_photos_enabled' => false])->save();
        foreach (self::KINDS as $kind) {
            $this->assertRefused($this->send($kind, self::GUEST), 'not_authorized', $kind);
        }
    }

    public function test_a_free_schedule_takes_25_photos_and_any_number_of_the_rest(): void
    {
        config(['app.hosted' => true]);
        $this->role->forceFill(['plan_type' => 'free', 'plan_expires' => now()->subYear()->format('Y-m-d'), 'trial_ends_at' => null])->save();
        for ($i = 0; $i < 24; $i++) {
            EventPhoto::create(['event_id' => $this->event->id, 'photo_url' => 'photo_'.$i.'.jpg', 'is_approved' => true]);
        }

        // The last place is taken, and after it there is none.
        $this->send('photo', self::GUEST)->assertSessionHas('message', __('messages.photo_submitted'));
        $this->assertSame(25, EventPhoto::count());
        $files = Storage::allFiles();

        $this->send('photo', self::GUEST)->assertRedirect('/came-from#fan-post-answer')->assertSessionHas('error', __('messages.photo_limit_reached'));
        $this->assertSame(25, EventPhoto::count());
        $this->assertSame($files, Storage::allFiles());

        $this->send('comment', self::GUEST)->assertSessionHas('message', __('messages.comment_submitted'));
        $this->send('video', self::GUEST)->assertSessionHas('message', __('messages.video_submitted'));

        // Said before a draft is, and after "photos are off".
        $this->event->forceFill(['is_draft' => true])->save();
        $this->send('photo', self::GUEST)->assertSessionHas('error', __('messages.photo_limit_reached'));
        $this->event->forceFill(['fan_photos_enabled' => false])->save();
        $this->send('photo', self::GUEST)->assertSessionHas('error', __('messages.not_authorized'));
    }

    public function test_a_draft_and_a_booking_take_posts_from_the_schedules_own_people_alone(): void
    {
        $type = $this->createAppointmentType($this->role);
        $stranger = $this->createOwner();
        $follower = $this->createOwner();
        $this->role->users()->attach($follower->id, ['level' => 'follower']);
        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);

        // Somebody of another schedule the event is on is a stranger to this one.
        $theirs = $this->createRole($this->createOwner(), 'venue');
        $this->event->roles()->attach($theirs->id, ['is_accepted' => true]);

        foreach ([['is_draft' => true, 'appointment_type_id' => null], ['is_draft' => false, 'appointment_type_id' => $type->id]] as $state) {
            $this->event->forceFill($state)->save();
            auth()->logout();

            foreach (self::KINDS as $kind) {
                $this->assertHidden($this->send($kind, self::GUEST), $kind);
            }
            foreach ([$stranger, $follower, $theirs->owner()] as $user) {
                $this->actingAs($user);
                foreach (self::KINDS as $kind) {
                    $this->assertHidden($this->send($kind), $kind);
                }
            }
            foreach ([$viewer, $this->owner, $this->createOwner(admin: true)] as $user) {
                $this->actingAs($user);
                foreach (self::KINDS as $kind) {
                    $this->assertStored($this->send($kind), $kind);
                }
            }
        }
    }

    /** Its page opens to anybody with the link, with the forms on it, and every post used to answer 404. */
    public function test_an_unlisted_event_takes_posts_from_anybody_with_its_link(): void
    {
        $this->event->forceFill(['is_private' => true])->save();

        $page = $this->get((new EventUrls($this->event->fresh()))->getGuestUrl($this->role->subdomain))->assertOk();
        foreach (self::KINDS as $kind) {
            $page->assertSee(route('event.submit_'.$kind, ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)]), false);
            $this->assertStored($this->send($kind, self::GUEST), $kind);
        }
        $this->actingAs($this->createOwner());
        foreach (self::KINDS as $kind) {
            $this->assertStored($this->send($kind), $kind);
        }
    }

    /** On a row from before only an unlisted event kept a password, too. */
    public function test_an_event_behind_a_password_takes_posts_from_who_gave_it(): void
    {
        foreach ([true, false] as $unlisted) {
            $this->event->forceFill(['is_private' => $unlisted, 'event_password' => 'opensesame'])->save();
            $this->assertTrue($this->event->fresh()->isPasswordProtected(), 'fixture');

            auth()->logout();
            foreach (self::KINDS as $kind) {
                $this->assertHidden($this->send($kind, self::GUEST), $kind);
                $this->withSession(['event_password_'.$this->event->id => true]);
                $this->assertStored($this->send($kind, self::GUEST), $kind);
                $this->flushSession();
            }

            $this->actingAs($this->owner);
            foreach (self::KINDS as $kind) {
                $this->assertStored($this->send($kind), $kind);
            }
        }

        // The password opens no draft.
        $this->event->forceFill(['is_draft' => true])->save();
        auth()->logout();
        foreach (self::KINDS as $kind) {
            $this->withSession(['event_password_'.$this->event->id => true]);
            $this->assertHidden($this->send($kind, self::GUEST), $kind);
        }
    }

    // -----------------------------------------------------------------
    // What was posted
    // -----------------------------------------------------------------

    public function test_a_video_has_to_be_youtubes(): void
    {
        $this->assertRefused($this->send('video', self::GUEST + ['youtube_url' => 'https://vimeo.com/123']), 'invalid_youtube_url', 'video');

        // Asked before the visitor is sent to sign in.
        $this->role->forceFill(['fan_content_require_account' => true])->save();
        $this->assertRefused($this->send('video', ['youtube_url' => 'https://vimeo.com/123']), 'invalid_youtube_url', 'video');
        $this->assertNull(session('pending_fan_content'));
    }

    /** strip_tags() alone takes "<3" for a tag that never closes, and keeps "I " of it. */
    public function test_a_comment_keeps_its_words_and_loses_its_tags(): void
    {
        $this->actingAs($this->createOwner());

        foreach ([
            'I <3 this band' => 'I <3 this band',
            'We <3 <b>you</b> <script>alert(1)</script>!' => 'We <3 you alert(1)!',
            'doors < 8pm, ages <= 12, see you <- here' => 'doors < 8pm, ages <= 12, see you <- here',
            'hugs <' => 'hugs <',
            '  <i> Great night </i>  ' => 'Great night',
            'Great <b' => 'Great',
            '0' => '0',
        ] as $posted => $kept) {
            $this->send('comment', ['comment' => (string) $posted])->assertSessionHas('message', __('messages.comment_submitted'));
            $this->assertSame($kept, EventComment::sole()->comment);
            EventComment::sole()->delete();
        }
    }

    /** It was stored as an empty comment, or carried through a sign-up and dropped there without a word. */
    public function test_a_comment_of_nothing_but_tags_is_refused(): void
    {
        foreach ([false, true] as $account) {
            $this->role->forceFill(['fan_content_require_account' => $account])->save();

            foreach (['<b></b>', '<img src=x> <br>'] as $comment) {
                $this->send('comment', ['comment' => $comment] + self::GUEST)->assertRedirect('/came-from#fan-post-answer')->assertSessionHasErrors('comment');
                $this->assertSame(0, $this->stored());
                $this->assertNull(session('pending_fan_content'));
            }
        }

        $this->send('comment', ['comment' => ['an array']] + self::GUEST)->assertSessionHasErrors('comment');
    }

    public function test_a_photo_has_to_be_a_picture_under_a_pictures_name(): void
    {
        $image = UploadedFile::fake()->image('stage.jpg', 40, 30);
        $named = fn (string $name) => new UploadedFile($image->getPathname(), $name, 'image/jpeg', null, true);

        foreach (['stage.bmp', 'stage.html', 'stage'] as $name) {
            $this->assertRefused($this->send('photo', self::GUEST + ['photo' => $named($name)]), 'invalid_photo', $name);
        }

        // The first bytes of a JPEG and nothing after them: the type reads as a picture, and it is none.
        $broken = tempnam(sys_get_temp_dir(), 'fan');
        file_put_contents($broken, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01");
        $this->assertRefused($this->send('photo', self::GUEST + ['photo' => new UploadedFile($broken, 'stage.jpg', 'image/jpeg', null, true)]), 'invalid_photo', 'broken');
        unlink($broken);

        // Asked before the visitor is sent to sign in.
        $this->role->forceFill(['fan_content_require_account' => true])->save();
        $this->assertRefused($this->send('photo', ['photo' => $named('stage.bmp')]), 'invalid_photo', 'stage.bmp');
        $this->assertNull(session('pending_fan_content'));
        $this->role->forceFill(['fan_content_require_account' => false])->save();

        // A name in capitals is the same name, and is stored in small letters.
        foreach (['jpg', 'jpeg', 'png', 'gif', 'webp'] as $extension) {
            $this->send('photo', self::GUEST + ['photo' => $named('STAGE.'.strtoupper($extension))])->assertSessionHas('message', __('messages.photo_submitted'));
            $this->assertStringEndsWith('.'.$extension, EventPhoto::latest('id')->first()->getRawOriginal('photo_url'));
        }
    }

    public function test_a_part_of_another_event_is_refused_before_anything_is_stored(): void
    {
        $foreign = EventPart::create(['event_id' => $this->createEvent($this->role)->id, 'name' => 'Elsewhere', 'sort_order' => 1]);

        foreach (self::KINDS as $kind) {
            foreach ([UrlUtils::encodeId($foreign->id), 'no-such-part'] as $part) {
                $this->assertRefused($this->send($kind, self::GUEST + ['event_part_id' => $part]), 'not_authorized', $kind);
            }
        }
    }

    // -----------------------------------------------------------------
    // A visitor with no account
    // -----------------------------------------------------------------

    public function test_a_visitor_gives_a_name_and_an_address(): void
    {
        $bad = [
            ['guest_name' => '   '] + self::GUEST,
            ['guest_email' => ''] + self::GUEST,
            ['guest_email' => 'dana at gmail'] + self::GUEST,
            ['guest_name' => str_repeat('é', 256)] + self::GUEST,
            [],
        ];

        foreach (self::KINDS as $kind) {
            foreach ($bad as $guest) {
                $this->assertRefused($this->send($kind, $guest), 'fan_content_guest_details_required', $kind);
            }

            $this->send($kind, ['guest_name' => ' '.str_repeat('é', 255).' ', 'guest_email' => ' Dana@Gmail.com '])
                ->assertSessionHas('message', __('messages.'.$kind.'_submitted'));
            $row = $this->model($kind)::sole();
            $this->assertSame(str_repeat('é', 255), $row->guest_name);
            $this->assertSame('dana@gmail.com', $row->guest_email);
            $this->assertNull($row->user_id);
            $this->assertFalse($row->is_approved);
            $row->delete();
            $this->flushSession();
        }
    }

    public function test_a_filled_honeypot_is_turned_away_with_what_was_typed_kept(): void
    {
        foreach (['comment', 'video'] as $kind) {
            $response = $this->send($kind, self::GUEST + ['website' => 'http://spam.example']);
            $this->assertRefused($response, 'invalid_request', $kind);
            $response->assertSessionHasInput('guest_name', 'Dana Guest');
        }

        // Before the name is looked at, and before the upload is stored.
        $this->assertRefused($this->send('photo', ['website' => 'http://spam.example']), 'invalid_request', 'photo');
    }

    public function test_a_visitor_passes_the_captcha_where_there_is_one(): void
    {
        // No token: TurnstileUtils::verify() refuses it without asking Cloudflare.
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret', 'app.is_testing' => false]);

        foreach (self::KINDS as $kind) {
            $this->assertRefused($this->send($kind, self::GUEST), 'turnstile_verification_failed', $kind);
        }

        // The name and address are asked for first.
        $this->assertRefused($this->send('comment'), 'fan_content_guest_details_required', 'comment');
    }

    public function test_somebody_signed_in_is_asked_for_none_of_it(): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret', 'app.is_testing' => false]);
        $this->role->forceFill(['fan_content_require_account' => true])->save();
        $poster = $this->createOwner();
        $this->actingAs($poster);

        foreach (self::KINDS as $kind) {
            $this->send($kind, ['website' => 'http://spam.example'] + self::GUEST)->assertSessionHas('message', __('messages.'.$kind.'_submitted'));
            $row = $this->model($kind)::sole();
            $this->assertSame($poster->id, $row->user_id);
            $this->assertNull($row->guest_name);
            $this->assertNull($row->guest_email);
        }
    }

    // -----------------------------------------------------------------
    // A schedule that asks for an account
    // -----------------------------------------------------------------

    public function test_a_post_that_waits_for_an_account_carries_what_was_posted(): void
    {
        $this->role->forceFill(['fan_content_require_account' => true])->save();
        // The part is not looked at here (FilePendingFanContent does), and neither is the honeypot,
        // which is not on a page that asks for an account.
        $foreign = EventPart::create(['event_id' => $this->createEvent($this->role)->id, 'name' => 'Elsewhere', 'sort_order' => 1]);
        $on = ['event_part_id' => UrlUtils::encodeId($foreign->id), 'event_date' => '2030-01-12', 'website' => 'http://spam.example'];
        $waiting = [
            'subdomain' => $this->role->subdomain,
            'event_hash' => UrlUtils::encodeId($this->event->id),
            'event_part_id' => $on['event_part_id'],
            'event_date' => '2030-01-12',
            'return_url' => url('/came-from'),
        ];
        $page = app_url(route(public_registration_enabled() ? 'sign_up' : 'login', [], false));

        $this->send('comment', $on + ['comment' => '  <b>Great</b> night  '])->assertRedirect($page);
        $this->assertEquals($waiting + ['type' => 'comment', 'comment' => 'Great night'], session('pending_fan_content'));

        $this->send('video', $on + ['youtube_url' => 'https://youtu.be/dQw4w9WgXcQ?t=42'])->assertRedirect($page);
        $this->assertEquals($waiting + ['type' => 'video', 'youtube_url' => self::VIDEO], session('pending_fan_content'));

        $this->assertSame([], Storage::allFiles());
        foreach (['gallery', null] as $returnTo) {
            $this->send('photo', $on + ['return_to' => $returnTo, 'photo' => UploadedFile::fake()->image('STAGE.PNG', 40, 30)])->assertRedirect($page);
            $pending = session('pending_fan_content');
            $this->assertMatchesRegularExpression('/^photo_[A-Za-z0-9]{32}\.png$/', $pending['temp_filename']);
            $this->assertEquals($waiting + ['type' => 'photo', 'temp_filename' => $pending['temp_filename'], 'extension' => 'png', 'return_to' => $returnTo], $pending);
            Storage::assertExists('temp/'.$pending['temp_filename']);
        }

        $this->assertSame(0, $this->stored());
    }

    public function test_a_post_on_a_schedules_own_domain_waits_under_a_token(): void
    {
        $this->role->forceFill(['fan_content_require_account' => true])->save();
        // Stands in for ResolveCustomDomain, which says a request came in on a schedule's own domain.
        $this->app['events']->listen(RouteMatched::class, fn ($matched) => $matched->request->attributes->set('custom_domain_host', 'events.band.test'));

        foreach (self::KINDS as $kind) {
            $location = $this->send($kind)->headers->get('Location');
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
            $this->assertSame($kind, Cache::get('pending_action:'.($query['pa'] ?? ''))['pending_fan_content']['type'] ?? null, (string) $location);
        }
    }

    // -----------------------------------------------------------------
    // What a post that went in says
    // -----------------------------------------------------------------

    public function test_what_is_said_to_a_visitor_a_poster_and_an_editor(): void
    {
        $back = (new EventUrls($this->event))->fanContentReturnUrl($this->role->subdomain, null);

        foreach (self::KINDS as $kind) {
            $this->send($kind, self::GUEST)->assertRedirect($back)
                ->assertSessionHas('message', __('messages.'.$kind.'_submitted'))
                ->assertSessionMissing('scroll_to');
            $this->model($kind)::sole()->delete();
        }

        $this->actingAs($this->createOwner());
        foreach (self::KINDS as $kind) {
            $response = $this->send($kind);
            $row = $this->model($kind)::sole();
            $this->assertFalse($row->is_approved);
            $response->assertRedirect($back)
                ->assertSessionHas('message', __('messages.'.$kind.'_submitted'))
                ->assertSessionHas('scroll_to', 'pending-'.$kind.'-'.$row->id);
            $row->delete();
        }

        $this->actingAs($this->owner);
        foreach (self::KINDS as $kind) {
            $response = $this->send($kind);
            $this->assertTrue($this->model($kind)::sole()->is_approved);
            $response->assertRedirect($back)
                ->assertSessionHas('message', __('messages.'.$kind.'_submitted_approved'))
                ->assertSessionHas('scroll_to', 'gp-fan-content');
        }
    }

    public function test_only_a_photo_goes_back_to_the_gallery(): void
    {
        $this->actingAs($this->createOwner());
        $this->send('photo', ['return_to' => 'gallery'])
            ->assertRedirect((new EventUrls($this->event))->fanContentReturnUrl($this->role->subdomain, null, gallery: true))
            ->assertSessionHas('message', __('messages.photo_submitted'))
            ->assertSessionMissing('scroll_to');
        EventPhoto::sole()->delete();

        foreach (['comment', 'video'] as $kind) {
            $this->assertStored($this->send($kind, ['return_to' => 'gallery']), $kind);
        }
    }

    public function test_on_a_series_the_way_back_is_the_night_posted_from(): void
    {
        $start = now()->addDays(7)->setTime(17, 0);
        $series = $this->createEvent($this->role, ['starts_at' => $start->format('Y-m-d H:i:s'), 'days_of_week' => '1111111', 'creator_role_id' => $this->role->id]);
        $night = $start->copy()->addDays(7)->format('Y-m-d');
        $urls = new EventUrls($series->fresh());
        $this->assertNotSame($urls->fanContentReturnUrl($this->role->subdomain, null), $urls->fanContentReturnUrl($this->role->subdomain, $night), 'fixture: the night has an address of its own');

        foreach (self::KINDS as $kind) {
            $this->send($kind, self::GUEST + ['event_date' => $night], $series)->assertRedirect($urls->fanContentReturnUrl($this->role->subdomain, $night));
            $this->assertSame($night, $this->model($kind)::sole()->event_date);
        }
        $this->send('photo', self::GUEST + ['event_date' => $night, 'return_to' => 'gallery'], $series)
            ->assertRedirect($urls->fanContentReturnUrl($this->role->subdomain, $night, gallery: true));
    }

    public function test_a_one_off_keeps_no_date_of_a_post(): void
    {
        foreach (self::KINDS as $kind) {
            $this->send($kind, self::GUEST + ['event_date' => '2030-01-12'])->assertSessionHas('message');
            $this->assertNull($this->model($kind)::sole()->event_date, $kind);
        }
    }

    /** The organizer hears of it later (NotifyFanContentChanges), and posting follows nobody. */
    public function test_a_post_mails_nobody_and_makes_no_follower(): void
    {
        $poster = $this->createOwner();
        foreach (self::KINDS as $kind) {
            $this->send($kind, self::GUEST);
        }
        $this->actingAs($poster);
        foreach (['comment', 'photo'] as $kind) {
            $this->send($kind);
        }

        $this->assertSame(5, $this->stored());
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        $this->assertFalse($poster->roles()->exists());
    }
}
