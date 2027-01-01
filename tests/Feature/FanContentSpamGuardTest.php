<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NewFanContentNotification;
use App\Services\Accounts\Blocklist;
use App\Services\Accounts\SpamWatch;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Two guards on what a guest posts to an event (a comment, a photo, a video), asked for after a
 * payment scam ("here is the proof of payment as requested <link>, please deliver ASAP") reached an
 * event's queue of fan content.
 *
 * The operator's list (Blocklist): a signed-out poster whose address, its domain or the network
 * they post from is on it is refused before anything is stored. And a comment that carries a link
 * beside a watched word or the payment-proof sign (SpamWatch::commentSpamRule()) is dropped: not
 * stored, nobody told, and the poster answered as though it had been taken.
 */
class FanContentSpamGuardTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SCAM = 'Hi, I tried getting a hold of you but I could not here is the proof of payment as requested https://smallpdf.com/file#s=abc123 Please deliver ASAP';

    private const GUEST = ['guest_name' => 'Sam Sample', 'guest_email' => 'sam.sample@example-mail.test'];

    private User $owner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        Storage::fake(config('filesystems.default'));

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $this->role->users()->updateExistingPivot($this->owner->id, ['notification_settings' => json_encode(['new_fan_content' => true])]);
        $this->event = $this->createEvent($this->role);
    }

    private function url(string $kind): string
    {
        return route('event.submit_'.$kind, [
            'subdomain' => $this->role->subdomain,
            'event_hash' => UrlUtils::encodeId($this->event->id),
        ]);
    }

    private function body(string $kind): array
    {
        return match ($kind) {
            'comment' => ['comment' => 'Loved every minute'],
            'video' => ['youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            'photo' => ['photo' => UploadedFile::fake()->image('crowd.jpg', 400, 300)],
        };
    }

    private function send(string $kind, array $extra = [], array $server = []): TestResponse
    {
        return $this->withServerVariables($server + ['REMOTE_ADDR' => '198.51.100.7'])
            ->from('/')
            ->post($this->url($kind), $extra + $this->body($kind) + self::GUEST);
    }

    private function comment(string $text, array $guest = self::GUEST): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->from('/')
            ->post($this->url('comment'), ['comment' => $text] + $guest);
    }

    private function stored(): int
    {
        return EventComment::count() + EventPhoto::count() + EventVideo::count();
    }

    /** What the owner would hear: the cron that tells them of waiting posts. */
    private function assertNobodyTold(): void
    {
        $this->artisan('app:notify-fan-content-changes')->assertSuccessful();
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    // The operator's list

    public function test_a_blocklisted_address_is_refused_at_every_door(): void
    {
        Blocklist::add(Blocklist::EMAIL, 'sam.sample@example-mail.test');

        foreach (['comment', 'video', 'photo'] as $kind) {
            $this->send($kind)
                ->assertRedirect(url('/').'#fan-post-answer')
                ->assertSessionHas('error', __('messages.signup_refused_email'));
        }

        $this->assertSame(0, $this->stored());
        $this->assertNobodyTold();
    }

    public function test_an_address_is_compared_as_the_list_compares_it(): void
    {
        Blocklist::add(Blocklist::EMAIL, 'sam.sample@gmail.com');

        $this->comment('Great night', ['guest_name' => 'Sam', 'guest_email' => 'Sam.Sample+fans@googlemail.com'])
            ->assertSessionHas('error', __('messages.signup_refused_email'));

        $this->assertSame(0, $this->stored());
    }

    public function test_a_blocklisted_domain_is_refused(): void
    {
        Blocklist::add(Blocklist::DOMAIN, 'example-mail.test');

        foreach (['comment', 'video', 'photo'] as $kind) {
            $this->send($kind)->assertSessionHas('error', __('messages.signup_refused_email'));
        }

        $this->assertSame(0, $this->stored());
    }

    public function test_a_blocklisted_network_is_refused(): void
    {
        Blocklist::add(Blocklist::IP, '203.0.113.0/24');

        foreach (['comment', 'video', 'photo'] as $kind) {
            $this->send($kind, [], ['REMOTE_ADDR' => '203.0.113.77'])
                ->assertSessionHas('error', __('messages.fan_content_refused_address'));
        }

        $this->assertSame(0, $this->stored());
        $this->assertNobodyTold();

        // The next network along posts.
        $this->send('comment', [], ['REMOTE_ADDR' => '203.0.114.77'])->assertSessionHas('message', __('messages.comment_submitted'));
        $this->assertSame(1, EventComment::count());
    }

    public function test_the_network_is_read_where_the_list_reads_it(): void
    {
        Blocklist::add(Blocklist::IP, '198.51.100.20');

        // Behind Cloudflare the socket is an edge; the visitor is in the header the list reads.
        $this->send('comment', [], ['REMOTE_ADDR' => '172.70.0.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.20'])
            ->assertSessionHas('error', __('messages.fan_content_refused_address'));

        $this->assertSame(0, $this->stored());
    }

    public function test_an_address_off_the_list_posts(): void
    {
        Blocklist::add(Blocklist::DOMAIN, 'elsewhere.test');

        foreach (['comment', 'video', 'photo'] as $kind) {
            $this->send($kind)->assertSessionHas('message');
        }

        $this->assertSame(3, $this->stored());

        // The owner is told of what is kept, which is what makes assertNobodyTold() mean something.
        $this->artisan('app:notify-fan-content-changes')->assertSuccessful();
        Notification::assertSentTo($this->owner, NewFanContentNotification::class);
    }

    // Spam signs on a comment

    public function test_a_payment_proof_scam_with_a_link_is_dropped_and_answered_as_taken(): void
    {
        Log::spy();

        $taken = $this->comment('Loved every minute');
        EventComment::query()->delete();

        $dropped = $this->comment(self::SCAM);

        $dropped->assertRedirect($taken->headers->get('Location'))
            ->assertSessionHas('message', __('messages.comment_submitted'))
            ->assertSessionMissing('error');
        $this->assertSame(0, EventComment::count());
        $this->assertNobodyTold();

        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => str_contains($message, 'Fan content dropped')
            && $context === ['event_id' => $this->event->id, 'rule' => SpamWatch::COMMENT_PAYMENT_PROOF])->once();
    }

    public function test_the_same_words_without_a_link_are_kept(): void
    {
        $this->comment('Hi, here is the proof of payment as requested. Please deliver ASAP')
            ->assertSessionHas('message', __('messages.comment_submitted'));

        $this->assertSame(1, EventComment::count());
    }

    public function test_an_ordinary_comment_with_a_link_is_kept(): void
    {
        foreach ([
            'What a night! My photos are here: https://photos.example.org/album/123',
            'Wrote a review of the show, hope you like it https://blog.example.org/2026/12/review',
            'Got my receipt by email, thanks! Pictures at www.example.org/gallery',
            'Is there parking? I saw https://maps.example.org/venue mentions a garage. Will the merch be delivered to the door?',
        ] as $text) {
            $this->comment($text)->assertSessionHas('message', __('messages.comment_submitted'));
        }

        $this->assertSame(4, EventComment::count());
    }

    public function test_a_watched_word_with_a_link_is_dropped(): void
    {
        Log::spy();

        $this->comment('Earn bitcoin fast, join now https://earn.example.org')
            ->assertSessionHas('message', __('messages.comment_submitted'));

        $this->assertSame(0, EventComment::count());
        $this->assertNobodyTold();
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $context === ['event_id' => $this->event->id, 'rule' => SpamWatch::COMMENT_WATCHED_WORD])->once();
    }

    public function test_a_watched_word_without_a_link_is_kept(): void
    {
        $this->comment('Our bitcoin meetup loved this show')->assertSessionHas('message');

        $this->assertSame(1, EventComment::count());
    }

    public function test_the_operators_own_words_are_the_ones_watched(): void
    {
        Setting::set(SpamWatch::SETTING, 'free tickets');

        $this->comment('Free tickets here https://grab.example.org')->assertSessionHas('message');
        $this->comment('Bitcoin pays https://grab.example.org')->assertSessionHas('message');

        $this->assertSame(['Bitcoin pays https://grab.example.org'], EventComment::pluck('comment')->all());
    }

    public function test_a_signed_in_poster_is_held_to_the_signs_too(): void
    {
        $this->actingAs($this->createOwner())->from('/')->post($this->url('comment'), ['comment' => self::SCAM])
            ->assertSessionHas('message', __('messages.comment_submitted'));

        $this->assertSame(0, EventComment::count());
    }

    public function test_whoever_edits_the_event_is_not_held_to_the_signs(): void
    {
        $this->actingAs($this->owner)->from('/')->post($this->url('comment'), ['comment' => 'Bitcoin night tickets at https://tickets.example.org'])
            ->assertSessionHas('message', __('messages.comment_submitted_approved'));

        $this->assertSame(1, EventComment::count());
    }

    public function test_a_comment_that_waited_for_sign_in_is_held_to_the_signs(): void
    {
        $poster = $this->createOwner();
        $this->createRole($poster, 'talent');

        $this->actingAs($poster)->withSession(['pending_fan_content' => [
            'type' => 'comment',
            'comment' => self::SCAM,
            'subdomain' => $this->role->subdomain,
            'event_hash' => UrlUtils::encodeId($this->event->id),
            'event_part_id' => null,
            'event_date' => null,
            'return_url' => null,
        ]])->get(route('home'))->assertSessionHas('message', __('messages.comment_submitted'));

        $this->assertSame(0, EventComment::count());
        $this->assertNobodyTold();
    }

    public function test_the_payment_proof_sign_is_narrow(): void
    {
        foreach ([
            self::SCAM,
            'Payment proof attached http://files.example.org/x',
            'Here is the receipt, deliver the order ASAP https://docs.example.org/r',
            'proof of purchase: www.example.org/receipt please send now',
        ] as $scam) {
            $this->assertSame(SpamWatch::COMMENT_PAYMENT_PROOF, SpamWatch::commentSpamRule($scam), $scam);
        }

        foreach ([
            'proof of payment as requested, please deliver ASAP',
            'Great show! https://photos.example.org/album',
            'Kept my receipt as a souvenir https://photos.example.org/ticket',
            'Thanks for delivering such a show https://blog.example.org/review',
        ] as $fine) {
            $this->assertNull(SpamWatch::commentSpamRule($fine), $fine);
        }
    }
}
