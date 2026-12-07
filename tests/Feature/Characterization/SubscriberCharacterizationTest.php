<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Models\AudienceSetting;
use App\Models\AuditLog;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterUnsubscribe;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Demo\DemoService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A schedule's list, before its rules leave RoleSubscriberController: how often an address or a
 * schedule may ask for a confirmation, what a row is made of, the account a confirmation makes, the
 * first password it may be given, and the ways off the list. RoleSubscriberTest holds the rest.
 */
class SubscriberCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Queue::fake();
        $this->role = $this->schedule();
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }

    private function schedule(array $columns = []): Role
    {
        $role = $this->createRole($this->createOwner());
        if ($columns) {
            DB::table('roles')->where('id', $role->id)->update($columns);
        }

        return $role->fresh();
    }

    private function join(array $data = [], ?Role $role = null, string $route = 'role.audience.join')
    {
        return $this->post(route($route, ['subdomain' => ($role ?? $this->role)->subdomain]), $data + ['email' => 'fan@fans.test', 'name' => 'A Fan']);
    }

    private function mails(): int
    {
        return Queue::pushed(SendQueuedEmail::class)->count();
    }

    private function row(string $email = 'fan@fans.test', ?Role $role = null): ?RoleSubscriber
    {
        return RoleSubscriber::where('role_id', ($role ?? $this->role)->id)->where('email', $email)->first();
    }

    private function subscriber(array $attrs = [], ?Role $role = null): RoleSubscriber
    {
        $subscriber = new RoleSubscriber;
        $subscriber->forceFill($attrs + [
            'role_id' => ($role ?? $this->role)->id, 'email' => 'fan@fans.test', 'name' => 'A Fan', 'locale' => 'en', 'source' => 'guest_panel',
            'token' => RoleSubscriber::newToken(), 'confirm_token' => 'confirm-'.uniqid(),
        ])->save();

        return $subscriber->fresh();
    }

    private function confirm(RoleSubscriber $subscriber, array $data = [])
    {
        return $this->post(route('subscriber.confirm', ['token' => $subscriber->confirm_token]), $data);
    }

    /** Five schedules an hour, for one address, whoever asks; and the sixth is told the same. */
    public function test_an_address_is_mailed_five_times_an_hour(): void
    {
        $roles = [];
        for ($i = 0; $i < 6; $i++) {
            $roles[] = $role = $this->schedule();
            $this->join(['email' => $i % 2 ? 'FAN@fans.test' : 'fan@fans.test'], $role)->assertSessionHas('subscribe_done', $role->subdomain);
        }
        $this->assertSame(5, $this->mails());
        $this->assertNull($this->row(role: $roles[5]));

        $this->travel(61)->minutes();
        $this->join([], $roles[5])->assertSessionHas('subscribe_done');
        $this->assertSame(6, $this->mails());
    }

    /** Asking again counts as asking. */
    public function test_a_second_ask_counts_against_the_hour(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->join()->assertSessionHas('subscribe_done');
        }
        $this->assertSame(5, $this->mails());
        $this->assertSame(1, RoleSubscriber::count());
    }

    /** Five hundred a day for one schedule, whoever the addresses are, and another's are its own. */
    public function test_a_schedule_mails_five_hundred_a_day(): void
    {
        for ($i = 0; $i < 499; $i++) {
            RateLimiter::hit('audience-join-role:'.$this->role->id, 86400);
        }
        $this->join(['email' => 'one@fans.test']);
        $this->assertNotNull($this->row('one@fans.test'));
        $this->join(['email' => 'two@fans.test'])->assertSessionHas('subscribe_done');
        $this->assertNull($this->row('two@fans.test'));
        $other = $this->schedule();
        $this->join(['email' => 'two@fans.test'], $other);
        $this->assertNotNull($this->row('two@fans.test', $other));

        // The whole day: an hour is not enough.
        $this->travel(2)->hours();
        $this->join(['email' => 'three@fans.test']);
        $this->assertNull($this->row('three@fans.test'));
    }

    public function test_a_new_ask_counts_for_a_whole_day(): void
    {
        $this->join();
        $this->assertSame(1, RateLimiter::attempts('audience-join-role:'.$this->role->id));
        $this->travel(2)->hours();
        $this->assertSame(1, RateLimiter::attempts('audience-join-role:'.$this->role->id));
    }

    public function test_what_a_row_is_made_of(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->join(['email' => ' Fan@Fans.TEST ', 'source' => 'anything']);
        $this->join(['email' => 'modal@fans.test', 'source' => 'modal']);
        $this->join(['email' => 'embed@fans.test', 'source' => 'modal', 'lang' => 'fr'], null, 'role.audience.join_embed');

        $row = $this->row();
        $this->assertSame(['A Fan', 'en', 'guest_panel', '203.0.113.9', null, null], [$row->name, $row->locale, $row->source, $row->ip_address, $row->held_at, $row->confirmed_at]);
        $this->assertSame('guest_modal', $this->row('modal@fans.test')->source);
        $this->assertSame(['embed', 'fr'], [$this->row('embed@fans.test')->source, $this->row('embed@fans.test')->locale]);
    }

    /** The embedded form has no session to carry a language: it posts one, or has the schedule's. */
    public function test_the_embedded_form_speaks_the_schedules_language(): void
    {
        DB::table('roles')->where('id', $this->role->id)->update(['language_code' => 'de']);

        foreach (['one@fans.test' => [], 'two@fans.test' => ['lang' => 'xx'], 'three@fans.test' => ['lang' => ['fr']]] as $email => $data) {
            $this->join($data + ['email' => $email], null, 'role.audience.join_embed');
            $this->assertSame('de', $this->row($email)->locale, $email);
        }
    }

    public function test_a_demo_schedule_takes_nobody(): void
    {
        DB::table('roles')->where('id', $this->role->id)->update(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);

        $this->post(route('role.audience.join', ['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]), ['email' => 'fan@fans.test', 'name' => 'A Fan'])->assertNotFound();
        $subscriber = $this->subscriber();
        $this->get(route('subscriber.show_manage', ['token' => $subscriber->token]))->assertNotFound();
        $this->post(route('subscriber.send_set_password', ['token' => $subscriber->token]))->assertNotFound();
    }

    /** A schedule that reviews its sign-ups mails nobody, and says so. */
    public function test_a_sign_up_waits_for_the_owner_where_the_owner_reviews(): void
    {
        AudienceSetting::storeReviewSignups($this->role, true);
        $again = $this->subscriber(['email' => 'again@fans.test']);

        $this->postJson(route('role.audience.join', ['subdomain' => $this->role->subdomain]), ['email' => 'fan@fans.test', 'name' => 'A Fan'])
            ->assertExactJson(['success' => true, 'message' => __('messages.subscription_awaiting_review')]);
        $this->join(['email' => 'again@fans.test']);
        $this->assertNotNull($this->row()->held_at);
        $this->assertNotNull($again->fresh()->held_at);
        $this->assertSame(0, $this->mails());
    }

    /** Confirming keeps the day it was first confirmed, and lifts an opt-out from this schedule alone. */
    public function test_confirming_keeps_its_day_and_lifts_this_schedules_opt_out(): void
    {
        $first = now()->subDays(9)->startOfSecond();
        $subscriber = $this->subscriber(['confirmed_at' => $first, 'held_at' => now()]);
        $other = $this->schedule();
        foreach ([$this->role, $other] as $role) {
            NewsletterUnsubscribe::create(['role_id' => $role->id, 'email' => 'fan@fans.test', 'unsubscribed_at' => now()]);
        }

        $this->confirm($subscriber)->assertRedirect(route('subscriber.confirmed'));
        $row = $subscriber->fresh();
        $this->assertTrue($row->confirmed_at->equalTo($first));
        $this->assertNull($row->confirm_token);
        $this->assertNull($row->held_at);
        $this->assertSame([$other->id], NewsletterUnsubscribe::pluck('role_id')->all());
    }

    public function test_the_account_a_confirmation_makes(): void
    {
        config(['app.hosted' => true]);
        DB::table('roles')->where('id', $this->role->id)->update(['language_code' => 'de']);

        $this->confirm($this->subscriber(['locale' => 'fr']));
        $this->confirm($this->subscriber(['email' => 'nolang@fans.test', 'locale' => 'xx', 'name' => null]));

        $user = User::where('email', 'fan@fans.test')->firstOrFail();
        $this->assertSame(['A Fan', 'fr', 'subscriber', null], [$user->name, $user->language_code, $user->signup_intent, $user->email_verified_at]);
        $this->assertTrue((bool) $user->is_subscribed);
        $this->assertTrue($user->isStub());
        $pivot = RoleUser::where('role_id', $this->role->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('follower', $pivot->level);
        $this->assertNotNull($pivot->created_at);

        $other = User::where('email', 'nolang@fans.test')->firstOrFail();
        $this->assertSame(['', 'de'], [$other->name, $other->language_code]);
    }

    /** What the page after confirming offers, by whose account it is and who is looking. */
    public function test_what_is_offered_after_confirming(): void
    {
        config(['app.hosted' => true]);
        $state = function (?User $as, string $email) {
            Auth::forgetGuards();
            $this->flushSession();
            if ($as) {
                $this->actingAs($as);
            }
            $subscriber = $this->subscriber(['email' => $email]);
            $offer = $this->get(route('subscriber.show_confirm', ['token' => $subscriber->confirm_token]))->assertOk()->viewData('offerPassword');
            $this->confirm($subscriber);
            $kept = session('subscriber_confirmed');

            return [$offer, (bool) $kept['claim_token'], $kept['claim_email'], $kept['existing_email'], $kept['claim_name'] ?? null];
        };
        $real = $this->createOwner();
        $mine = $this->createOwner();

        $this->assertSame([true, true, 'new@fans.test', null, 'A Fan'], $state(null, 'new@fans.test'));
        $this->assertSame([false, false, null, $real->email, null], $state(null, $real->email));
        $this->assertSame([false, false, null, null, null], $state($mine, $mine->email));
        // Signed in as somebody else: never that other person's account.
        $this->assertSame([false, false, null, null, null], $state($mine, 'another@fans.test'));
    }

    public function test_nothing_is_offered_where_nobody_may_register(): void
    {
        config(['app.hosted' => true]);
        $subscriber = $this->subscriber();
        config(['app.hosted' => false, 'app.allow_registration' => false]);
        $this->assertFalse(public_registration_enabled());

        $this->assertFalse($this->get(route('subscriber.show_confirm', ['token' => $subscriber->confirm_token]))->viewData('offerPassword'));
        $this->confirm($subscriber);
        $this->assertNull(session('subscriber_confirmed')['claim_token']);
        $this->post(route('subscriber.claim_account'), ['password' => 'correct horse'])->assertNotFound();
    }

    /** The first password: where the account is, how it writes the time, whose name, and the record. */
    public function test_what_a_first_password_sets(): void
    {
        config(['app.hosted' => true]);
        $set = function (array $account, array $data, string $email) {
            Auth::forgetGuards();
            $this->flushSession();
            $user = (new User)->forceFill($account + ['email' => $email, 'name' => '', 'language_code' => 'en']);
            $user->save();
            $this->assertTrue($user->fresh()->isStub());
            $this->confirm($this->subscriber(['email' => $email]), $data + ['password' => 'correct horse']);
            $user = $user->fresh();
            $this->assertAuthenticatedAs($user);
            $this->assertFalse($user->isStub());
            $this->assertNotNull($user->remember_token);

            return [$user->timezone, $user->use_24_hour_time === null ? null : (bool) $user->use_24_hour_time, $user->name];
        };

        $this->assertSame(['America/New_York', detect_24_hour_time('America/New_York', 'en'), 'A Fan'], $set([], [], 'a@fans.test'));
        $this->assertSame(['Europe/Paris', detect_24_hour_time('Europe/Paris', 'fr'), 'A Fan'], $set(['language_code' => 'fr'], ['timezone' => 'Europe/Paris'], 'b@fans.test'));
        $this->assertSame('Asia/Kolkata', $set([], ['timezone' => 'Asia/Calcutta'], 'c@fans.test')[0]);
        $this->assertSame('America/New_York', $set([], ['timezone' => ['x']], 'd@fans.test')[0]);
        $this->assertSame(['Asia/Tokyo', 'Own Name'], array_values(array_diff_key($set(['timezone' => 'Asia/Tokyo', 'name' => 'Own Name'], ['timezone' => 'Europe/Paris'], 'e@fans.test'), [1 => 0])));

        $user = User::where('email', 'a@fans.test')->first();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame([1, 1], [AuditLog::where('user_id', $user->id)->where('action', AuditService::AUTH_REGISTER)->count(), AuditLog::where('user_id', $user->id)->where('action', AuditService::AUTH_LOGIN)->count()]);
        $this->assertSame('e@fans.test', session('subscriber_confirmed')['claimed_email']);
    }

    /** The form one step later sets the same, and spends its one chance whether it works or not. */
    public function test_the_one_shot_form_sets_the_same(): void
    {
        config(['app.hosted' => true]);
        $this->confirm($this->subscriber(['name' => 'From The List']));
        $user = User::where('email', 'fan@fans.test')->firstOrFail();
        $user->forceFill(['name' => ''])->save();

        $this->post(route('subscriber.claim_account'), ['password' => 'correct horse', 'timezone' => 'Europe/Paris']);
        $user = $user->fresh();
        $this->assertSame(['From The List', 'Europe/Paris'], [$user->name, $user->timezone]);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(1, AuditLog::where('user_id', $user->id)->where('action', AuditService::AUTH_REGISTER)->count());
        $this->assertNull(session('subscriber_confirmed')['claim_token']);
    }

    /** An account that got a password in the meantime keeps it. */
    public function test_the_one_shot_form_never_changes_a_password(): void
    {
        config(['app.hosted' => true]);
        $this->confirm($this->subscriber());
        $user = User::where('email', 'fan@fans.test')->firstOrFail();
        $user->forceFill(['password' => 'its-own-hash'])->save();
        $kept = $user->fresh()->password;

        $this->post(route('subscriber.claim_account'), ['password' => 'correct horse'])->assertRedirect(route('password.request'));
        $this->assertSame($kept, $user->fresh()->password);
        $this->assertGuest();
        $this->assertNull(session('subscriber_confirmed')['claim_token']);
    }

    public function test_the_manage_page_knows_whose_mail_it_came_in(): void
    {
        DB::table('roles')->where('id', $this->role->id)->update(['language_code' => 'de']);
        $fromCheckout = $this->subscriber(['source' => 'checkout', 'locale' => 'fr']);
        DB::table('role_subscribers')->where('id', $fromCheckout->id)->update(['email' => 'Fan@Fans.test']);
        (new User)->forceFill(['email' => 'fan@fans.test', 'name' => '', 'language_code' => 'en'])->save();

        $page = $this->get(route('subscriber.show_manage', ['token' => $fromCheckout->token]))->assertOk();
        $this->assertSame(['fan@fans.test', true, true, true, 'fr'], [$page->viewData('email'), $page->viewData('isStub'), $page->viewData('hasAccount'), $page->viewData('fromCheckout'), app()->getLocale()]);

        $newsletter = Newsletter::create(['role_id' => $this->role->id, 'user_id' => $this->role->user_id, 'subject' => 'News', 'blocks' => [], 'status' => 'sent']);
        $recipient = new NewsletterRecipient;
        $recipient->forceFill(['newsletter_id' => $newsletter->id, 'email' => ' Other@Fans.test', 'token' => str_repeat('n', 40), 'status' => 'sent'])->save();
        $page = $this->get(route('subscriber.show_manage', ['token' => $recipient->token]))->assertOk();
        $this->assertSame(['other@fans.test', false, false, false, 'de'], [$page->viewData('email'), $page->viewData('isStub'), $page->viewData('hasAccount'), $page->viewData('fromCheckout'), app()->getLocale()]);
        $this->assertTrue($page->viewData('role')->is($this->role));

        $this->get(route('subscriber.show_manage', ['token' => 'nobody']))->assertStatus(410);
        DB::table('roles')->where('id', $this->role->id)->update(['is_deleted' => true]);
        $this->get(route('subscriber.show_manage', ['token' => $fromCheckout->token]))->assertNotFound();
        $this->post(route('subscriber.send_set_password', ['token' => $fromCheckout->token]))->assertNotFound();
    }

    public function test_a_link_to_a_schedule_that_is_gone_confirms_nothing(): void
    {
        $subscriber = $this->subscriber();
        DB::table('roles')->where('id', $this->role->id)->update(['is_deleted' => true]);

        $this->get(route('subscriber.show_confirm', ['token' => $subscriber->confirm_token]))->assertNotFound();
        $this->confirm($subscriber)->assertNotFound();
        $this->assertNull($subscriber->fresh()->confirmed_at);

        $this->withSession(['subscriber_confirmed' => ['role_id' => $this->role->id]])->get(route('subscriber.confirmed'))->assertRedirect('/');
    }

    /** Off one list, or off every list the address is on or follows, and a spent link either way. */
    public function test_the_ways_off(): void
    {
        $fan = $this->createOwner();
        $fan->forceFill(['email' => 'fan@fans.test'])->save();
        $followed = $this->schedule();
        $followed->users()->attach($fan->id, ['level' => 'follower']);
        $helped = $this->schedule();
        $helped->users()->attach($fan->id, ['level' => 'admin']);
        $listed = $this->schedule();
        $this->subscriber([], $listed);
        $subscriber = $this->subscriber();
        DB::table('role_subscribers')->where('id', $subscriber->id)->update(['email' => 'Fan@fans.test']);

        $this->post(route('subscriber.unsubscribe', ['token' => $subscriber->token]))->assertOk();
        $off = fn () => NewsletterUnsubscribe::orderBy('role_id')->get()->map(fn ($row) => [$row->role_id, $row->email])->all();
        $this->assertSame([[$this->role->id, 'fan@fans.test']], $off());
        $this->assertNull($subscriber->fresh()->confirm_token);

        $this->post(route('subscriber.unsubscribe', ['token' => $subscriber->token]), ['all' => 1])->assertOk();
        $this->assertSame(collect([$this->role, $followed, $listed])->pluck('id')->sort()->map(fn ($id) => [$id, 'fan@fans.test'])->values()->all(), $off());
    }

    /** The owner takes one off: theirs, and the follow that confirming made, here and nowhere else. */
    public function test_an_owner_takes_one_off(): void
    {
        $fan = $this->createOwner();
        $elsewhere = $this->schedule();
        $this->role->users()->attach($fan->id, ['level' => 'follower', 'created_at' => now()]);
        $elsewhere->users()->attach($fan->id, ['level' => 'follower', 'created_at' => now()]);
        $subscriber = $this->subscriber(['email' => $fan->email, 'confirmed_at' => now()->subDay()]);
        $others = $this->subscriber(['email' => 'x@fans.test'], $elsewhere);
        $remove = fn (RoleSubscriber $s) => $this->from('/back')->delete(route('role.subscribers.remove', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($s->id)]));

        $this->actingAs($this->createOwner());
        $remove($subscriber)->assertForbidden();
        $this->actingAs($this->role->user);
        $remove($others)->assertRedirect('/back')->assertSessionHas('message', __('messages.deleted_subscriber'));
        $this->assertNotNull($others->fresh());
        $remove($subscriber)->assertRedirect('/back');
        $this->assertNull($subscriber->fresh());
        $this->assertSame([$elsewhere->id], RoleUser::where('user_id', $fan->id)->pluck('role_id')->all());
    }
}
