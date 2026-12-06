<?php

namespace Tests\Feature;

use App\Mail\AppUpdateAvailable;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminAlertService;
use App\Services\AppUpdateService;
use App\Services\Updates\PageVersionCheck;
use App\Services\Updates\UpdateMail;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * How a selfhost install's admins learn that a new version is out without going to look: an email
 * once for each version, a badge on the sidebar's Admin link, and, on an install whose cron does not
 * run, a look at GitHub after one of their pages. Never on the nexus, which deploys from git.
 * (The dashboard's card is AdminAppUpdateTest's.)
 */
class AppUpdateNoticesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    /** How often GitHub was asked. */
    private int $asked = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.is_nexus' => false, 'app.is_testing' => false, 'app.hosted' => false,
            'app.url' => config('app.url') ?: 'http://localhost',
            'self-update.version_installed' => 'v1.0.100',
            'self-update.finish_updates' => true,
            // The suite's own mailer is one that keeps mail and sends none, which is no mail at all.
            'mail.default' => 'smtp',
        ]);

        Mail::fake();
        Http::preventStrayRequests();
        $this->githubHas('v1.0.101');
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });
        AdminAlertService::flush();

        $this->admin = $this->createOwner(true);
        $this->createRole($this->admin, 'talent');
    }

    private function githubHas(string $version): void
    {
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        Http::preventStrayRequests();
        Http::fake(['api.github.com/*' => function () use ($version) {
            $this->asked++;

            return Http::response([['tag_name' => $version, 'assets' => []]]);
        }]);
    }

    private function member(): User
    {
        $member = $this->createOwner();
        $this->createRole($member, 'talent');

        return $member;
    }

    private function dailyCheck(): void
    {
        $this->artisan('app:check-version')->assertSuccessful();
    }

    private function page(string $url, ?User $user = null): TestResponse
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($user ?? $this->admin)->get($url)->assertOk();
    }

    public function test_the_daily_check_mails_each_admin_once_for_each_version(): void
    {
        $other = $this->createOwner(true);
        $member = $this->createOwner();

        $this->dailyCheck();
        $this->dailyCheck();

        Mail::assertSent(AppUpdateAvailable::class, 2);
        foreach ([$this->admin, $other] as $admin) {
            Mail::assertSent(AppUpdateAvailable::class, fn (AppUpdateAvailable $mail) => $mail->hasTo($admin->email) && $mail->version === 'v1.0.101' && $mail->installed === 'v1.0.100');
        }
        Mail::assertNotSent(AppUpdateAvailable::class, fn (AppUpdateAvailable $mail) => $mail->hasTo($member->email));

        // An admin made since is told of the version that is waiting, and nobody is told twice.
        $member->forceFill(['is_admin' => true])->save();
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 3);

        $this->githubHas('v1.0.102');
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 6);
    }

    public function test_an_install_that_is_up_to_date_mails_nobody(): void
    {
        config(['self-update.version_installed' => 'v1.0.101']);

        $this->dailyCheck();

        Mail::assertNothingSent();
    }

    public function test_the_nexus_mails_nobody(): void
    {
        config(['app.is_nexus' => true]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);

        $this->dailyCheck();
        $this->assertSame(0, app(UpdateMail::class)->send());

        Mail::assertNothingSent();
        $this->assertSame(0, $this->asked);
    }

    /** It would be marked as told, and the day its mail works it would never hear of that version. */
    public function test_an_install_that_sends_no_mail_is_not_marked_as_told(): void
    {
        config(['mail.default' => 'log']);
        $this->dailyCheck();
        Mail::assertNothingSent();
        $this->page(route('admin.app_update'))->assertSee(__('messages.app_update_mail_not_set_up'));

        config(['mail.default' => 'smtp']);
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 1);
        $this->page(route('admin.app_update'))->assertDontSee(__('messages.app_update_mail_not_set_up'));
    }

    /** A mail server that is down today is tried again tomorrow, and does not keep it from the others. */
    public function test_a_mail_that_could_not_be_sent_is_tried_again(): void
    {
        $other = $this->createOwner(true);
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);
        $real = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->andReturnUsing(fn ($address) => $address === $this->admin->email ? throw new \RuntimeException('connection refused') : $real->to($address));

        $this->dailyCheck();
        Mail::swap($real);
        Mail::assertSent(AppUpdateAvailable::class, 1);
        Mail::assertSent(AppUpdateAvailable::class, fn ($mail) => $mail->hasTo($other->email));

        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 2);
        Mail::assertSent(AppUpdateAvailable::class, fn ($mail) => $mail->hasTo($this->admin->email));
    }

    public function test_a_blocked_account_is_not_mailed(): void
    {
        $this->admin->forceFill(['blocked_at' => now()])->save();

        $this->dailyCheck();

        Mail::assertNothingSent();
    }

    /** On unless they turn it off, on either page, and it is theirs alone. */
    public function test_an_admin_turns_the_mail_off_and_on(): void
    {
        $other = $this->createOwner(true);
        $switch = fn (TestResponse $page) => preg_match('/<input type="checkbox" id="app-update-mail"[^>]*\schecked\s/', $page->getContent()) === 1;

        foreach ([[route('admin.app_update'), 'admin', route('admin.app_update')], [route('profile.edit'), 'settings', route('profile.edit').'#section-app']] as [$page, $from, $back]) {
            $this->assertTrue($switch($this->page($page)), $page);
            $this->actingAs($this->admin)->post(route('app.update.mail'), ['from' => $from, 'email_updates' => '0'])->assertRedirect($back);
            $this->assertFalse($switch($this->page($page)), $page);
            $this->assertTrue($switch($this->page($page, $other)), $page);
            $this->actingAs($this->admin)->post(route('app.update.mail'), ['from' => $from, 'email_updates' => '1'])->assertRedirect($back);
        }

        $this->actingAs($this->admin)->post(route('app.update.mail'), ['email_updates' => '0']);
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 1);
        Mail::assertSent(AppUpdateAvailable::class, fn ($mail) => $mail->hasTo($other->email));

        // Switched back on, they hear of the version that is still waiting.
        $this->actingAs($this->admin)->post(route('app.update.mail'), ['email_updates' => '1']);
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 2);
    }

    /** An account that takes no optional mail starts out with this off too, and may ask for it. */
    public function test_an_account_without_email_updates_starts_with_it_off(): void
    {
        $this->admin->forceFill(['is_subscribed' => false])->save();
        $this->dailyCheck();
        Mail::assertNothingSent();

        app(UpdateMail::class)->want($this->admin->fresh(), true);
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, 1);
    }

    /** The switch is an admin's: on an old install with none, everybody has the page and nobody is mailed. */
    public function test_only_an_admin_has_the_switch(): void
    {
        User::query()->update(['is_admin' => false]);
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $member = $this->admin->fresh();

        $this->actingAs($member)->get(route('profile.edit'))->assertOk()
            ->assertSee('data-app-update-panel', false)
            ->assertDontSee('id="app-update-mail"', false);
        // Refused: a 404, or, where the route carries the admin middleware (registered under
        // IS_HOSTED=true, as a developer's .env may say), sent to the dashboard.
        $refused = $this->actingAs($member)->post(route('app.update.mail'), ['email_updates' => '1']);
        $this->assertTrue($refused->isNotFound() || $refused->isRedirect(route('home')));
        $this->assertNull(Setting::get(UpdateMail::SETTING));

        $this->dailyCheck();
        Mail::assertNothingSent();
    }

    /** In the admin's own language, with the way to the page and the way to turn it off. */
    public function test_what_the_mail_says(): void
    {
        $this->admin->forceFill(['language_code' => 'he'])->save();
        $this->dailyCheck();
        Mail::assertSent(AppUpdateAvailable::class, fn ($mail) => $mail->locale === 'he');

        foreach (['en', 'he'] as $locale) {
            app()->setLocale($locale);
            $mail = new AppUpdateAvailable('v1.0.101', 'v1.0.100', 'https://github.com/eventschedule/eventschedule/releases/tag/v1.0.101');
            $html = $mail->render();
            $this->assertSame(1, substr_count($html, '<h1'));
            $this->assertStringNotContainsString('messages.', $html);
            $this->assertSame($locale === 'he', str_contains($html, 'dir="rtl"'));
            foreach ([app_url(route('admin.app_update', [], false)), app_url(route('profile.edit', [], false)).'#section-app', 'releases/tag/v1.0.101', 'v1.0.100', parse_url(config('app.url'), PHP_URL_HOST)] as $said) {
                $this->assertStringContainsString($said, $html, $locale);
            }
            $mail->assertSeeInText('v1.0.101');
        }
    }

    /** Everything inside /admin that says a release is waiting is behind this link. */
    public function test_the_sidebars_admin_link_says_an_update_is_waiting(): void
    {
        $badge = '<span class="sr-only">'.__('messages.app_update_available').'</span>';

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        $this->page(route('home'))->assertSee($badge, false);
        $this->page(route('home'), $this->member())->assertDontSee($badge, false);

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.100', 600);
        $this->page(route('home'))->assertDontSee($badge, false);

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        config(['app.is_nexus' => true]);
        $this->page(route('home'))->assertDontSee($badge, false);
    }

    public function test_the_admin_dashboards_row_names_the_version(): void
    {
        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);

        $row = AdminAlertService::items()->firstWhere('type', 'app_update_available');

        $this->assertSame(__('messages.app_update_available').': v1.0.101', $row['title']);
    }

    /** No cron, so no daily check: an admin's page looks, once it has been sent, and then nobody for an hour. */
    public function test_an_install_without_cron_learns_of_a_release_from_an_admins_page(): void
    {
        $this->assertNull(app(AppUpdateService::class)->cachedVersionAvailable());

        $this->page(route('home'), $this->member());
        $this->assertSame(0, $this->asked, 'a page of somebody else\'s');

        $this->page(route('home'))->assertDontSee(__('messages.app_update_card_action'));
        $this->assertSame(1, $this->asked);
        $this->page(route('home'))->assertSee(__('messages.app_update_card_action'));
        $this->page(route('home'));
        $this->assertSame(1, $this->asked, 'it knows');

        Cache::forget(AppUpdateService::CACHE_KEY);
        $this->page(route('home'));
        $this->assertSame(1, $this->asked, 'at most once an hour');

        Cache::forget(PageVersionCheck::KEY);
        $this->page(route('home'));
        $this->assertSame(2, $this->asked);
    }

    public function test_the_nexus_never_asks_from_a_page(): void
    {
        config(['app.is_nexus' => true]);

        $this->page(route('home'));

        $this->assertSame(0, $this->asked);
    }
}
