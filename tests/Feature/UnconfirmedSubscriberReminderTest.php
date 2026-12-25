<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedEmail;
use App\Mail\SubscriptionConfirmation;
use App\Models\NewsletterUnsubscribe;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Services\Audience\SubscriberConfirmation;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * One reminder for a sign-up nobody confirmed (app:remind-unconfirmed-subscribers). Most of what
 * matters is who is NOT mailed: anybody can type somebody else's address into the form.
 */
class UnconfirmedSubscriberReminderTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['mail.default' => 'smtp']);
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00', 'UTC'));
        $this->role = $this->createRole($this->createOwner(), 'venue', ['name' => 'The Blue Note']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A sign-up whose confirmation went out this many hours ago. */
    private function signUp(string $email = 'fan@fans.test', int $hoursAgo = 25, array $attrs = [], ?Role $role = null): RoleSubscriber
    {
        $subscriber = RoleSubscriber::create([
            'role_id' => ($role ?? $this->role)->id, 'email' => $email, 'name' => 'A Fan', 'locale' => 'en',
            'token' => RoleSubscriber::newToken(), 'confirm_token' => RoleSubscriber::newToken(),
        ]);
        DB::table('role_subscribers')->where('id', $subscriber->id)->update($attrs + [
            'created_at' => now()->subHours($hoursAgo), 'updated_at' => now()->subHours($hoursAgo),
        ]);

        return $subscriber->fresh();
    }

    private function remind(array $options = ['--apply' => true]): void
    {
        $this->artisan('app:remind-unconfirmed-subscribers', $options)->assertSuccessful();
    }

    /** @return array<int, array{string, SubscriptionConfirmation}> */
    private function sent(): array
    {
        $read = fn ($job, $name) => (new \ReflectionProperty($job, $name))->getValue($job);

        return Queue::pushed(SendQueuedEmail::class)
            ->map(fn ($job) => [$read($job, 'recipient'), $read($job, 'mailable')])->values()->all();
    }

    public function test_a_sign_up_nobody_confirmed_is_reminded_once_with_the_same_link(): void
    {
        $subscriber = $this->signUp();

        $this->remind();
        $this->remind();
        Carbon::setTestNow(now()->addDays(2));
        $this->remind();

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        [$recipient, $mail] = $sent[0];
        $this->assertSame('fan@fans.test', $recipient);
        $this->assertTrue($mail->reminder);
        // Whichever of the two mails is opened has to work.
        $this->assertSame($subscriber->confirm_token, $subscriber->fresh()->confirm_token);
        $this->assertStringEndsWith($subscriber->confirm_token, $mail->confirmUrl);

        // The retention rule is 30 days after the LAST confirmation email, and this was one.
        $this->assertSame('2026-12-25 12:00:00', $subscriber->fresh()->updated_at->format('Y-m-d H:i:s'));
        $this->assertNull($subscriber->fresh()->confirmed_at);
    }

    public function test_it_waits_a_day_and_gives_up_after_a_week(): void
    {
        $this->signUp('early@fans.test', 23);
        $this->signUp('late@fans.test', 24 * 7 + 1);

        $this->remind();

        $this->assertSame([], array_column($this->sent(), 0));
    }

    public function test_without_apply_nothing_is_sent_or_claimed(): void
    {
        $subscriber = $this->signUp();

        $this->artisan('app:remind-unconfirmed-subscribers')->expectsOutputToContain('Would queue 1')->assertSuccessful();

        $this->assertSame([], array_column($this->sent(), 0));
        $this->assertNull($subscriber->fresh()->confirm_reminded_at);
    }

    public function test_who_is_left_alone(): void
    {
        $this->signUp('confirmed@fans.test', 25, ['confirmed_at' => now()]);
        $this->signUp('held@fans.test', 25, ['held_at' => now()]);
        $this->signUp('nolink@fans.test', 25, ['confirm_token' => null]);
        $this->signUp('left@fans.test');
        NewsletterUnsubscribe::create(['role_id' => $this->role->id, 'email' => 'left@fans.test', 'unsubscribed_at' => now()]);

        $gone = $this->createRole($this->createOwner(), 'venue', ['is_deleted' => true]);
        $this->signUp('gone@fans.test', 25, [], $gone);

        config(['app.hosted' => true, 'app.is_testing' => false]);
        $pausedOwner = $this->createOwner();
        $pausedOwner->forceFill(['mail_disabled_at' => now()])->save();
        $this->signUp('paused@fans.test', 25, [], $this->createRole($pausedOwner, 'venue'));
        $this->signUp('told@fans.test', 25, ['confirm_reminded_at' => now()->subDays(20)]);

        // Not picked at all, and (the run itself) not claimed either.
        $this->artisan('app:remind-unconfirmed-subscribers')->expectsOutputToContain('Would queue 0')->assertSuccessful();
        $this->remind();

        $this->assertSame([], array_column($this->sent(), 0));
    }

    public function test_an_address_signed_up_everywhere_gets_one_reminder_a_week(): void
    {
        $others = collect(range(1, 3))->map(fn () => $this->createRole($this->createOwner(), 'venue'));
        $this->signUp('victim@fans.test');
        $others->each(fn ($role) => $this->signUp('victim@fans.test', 26, [], $role));

        $this->remind();
        $this->remind();
        $this->assertCount(1, $this->sent());

        // Not an address reminded longer ago than that.
        $this->signUp('back@fans.test', 24 * 20, ['confirm_reminded_at' => now()->subDays(19)]);
        $this->signUp('back@fans.test', 25, [], $others->first());
        $this->remind();
        $this->assertCount(2, $this->sent());
    }

    public function test_signing_up_again_does_not_earn_a_second_reminder(): void
    {
        $subscriber = $this->signUp();
        $this->remind();

        SubscriberConfirmation::send($this->role, $subscriber->fresh());
        Carbon::setTestNow(now()->addDays(8));
        DB::table('role_subscribers')->where('id', $subscriber->id)->update(['updated_at' => now()->subHours(25)]);
        $this->remind();

        $this->assertSame([true, false], array_map(fn ($sent) => $sent[1]->reminder, $this->sent()));
    }

    public function test_an_install_with_no_mail_server_claims_nothing(): void
    {
        config(['app.hosted' => false, 'mail.default' => 'log']);
        $subscriber = $this->signUp();

        $this->remind();

        $this->assertNull($subscriber->fresh()->confirm_reminded_at);
    }

    public function test_the_two_mails_say_which_one_they_are_and_offer_the_mail_apps_own_unsubscribe(): void
    {
        $subscriber = $this->signUp();
        $mail = fn () => new SubscriptionConfirmation($this->role, $subscriber, 'https://x.test/sub/c/a', 'https://x.test/sub/u/'.$subscriber->token);

        $first = $mail();
        $reminder = $mail()->asReminder();

        // The first may be followed by one more, so only the reminder promises to be the last.
        $first->assertSeeInHtml(__('messages.subscription_confirm_ignore_first'))->assertSeeInText(__('messages.subscription_confirm_ignore_first'));
        $first->assertHasSubject(__('messages.subscription_confirm_subject', ['schedule' => 'The Blue Note']));
        $reminder->assertSeeInHtml(__('messages.subscription_confirm_ignore'))->assertDontSeeInHtml(__('messages.subscription_confirm_ignore_first'));
        $reminder->assertSeeInText(__('messages.subscription_reminder_body', ['schedule' => 'The Blue Note']));
        $reminder->assertHasSubject(__('messages.subscription_reminder_subject', ['schedule' => 'The Blue Note']));

        foreach ([$first, $reminder] as $each) {
            $this->assertSame([
                'List-Unsubscribe' => '<https://x.test/sub/u/'.$subscriber->token.'>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ], $each->headers()->text);
        }
    }

    public function test_the_mail_apps_unsubscribe_stops_the_reminder(): void
    {
        $subscriber = $this->signUp();

        // What a mail app posts: no session and no token of ours.
        $this->post('/sub/u/'.$subscriber->token, ['List-Unsubscribe' => 'One-Click'])->assertSuccessful();
        $this->assertNull($subscriber->fresh()->confirm_token);

        DB::table('role_subscribers')->where('id', $subscriber->id)->update(['updated_at' => now()->subHours(25)]);
        $this->remind();

        $this->assertSame([], array_column($this->sent(), 0));
    }
}
