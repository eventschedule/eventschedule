<?php

namespace Tests\Feature;

use App\Mail\AppAutoUpdated;
use App\Mail\AppUpdateAvailable;
use App\Models\Setting;
use App\Services\AppUpdateService;
use App\Services\Scheduler\ScheduledTask;
use App\Services\Updates\AutomaticUpdates;
use App\Services\Updates\BackgroundUpdate;
use App\Services\Updates\UpdateMail;
use App\Services\Updates\UpdateObstacle;
use App\Services\Updates\UpdateProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * Automatic updates (App\Services\Updates\AutomaticUpdates): an option, off until an admin turns it
 * on; never on hosted, a git checkout or Docker; once a day in its hour of the night, through the
 * same startUpdate() a click runs, handed to the scheduler's last entry where the scheduler runs;
 * and the admins told afterwards what version it moved to, or why it did not.
 */
class AutomaticUpdatesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** The update service the automatic updates see: what it answers, and what it was asked. */
    private object $updates;

    private bool $schedulerHere = true;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.is_nexus' => false, 'app.is_testing' => false, 'app.hosted' => false,
            'app.url' => config('app.url') ?: 'http://localhost',
            'app.timezone' => 'UTC',
            'self-update.version_installed' => 'v1.0.100',
            'self-update.finish_updates' => true,
            'mail.default' => 'smtp',
        ]);
        Http::preventStrayRequests();
        Mail::fake();

        $this->updates = new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            public string $installed = 'v1.0.100';

            public ?string $latest = 'v1.0.101';

            public ?UpdateObstacle $obstacle = null;

            public array $result = ['status' => 'queued', 'message' => ''];

            public array $started = [];

            public bool $unfinished = false;

            public function versionInstalled(): string
            {
                return $this->installed;
            }

            public function versionAvailable(bool $refresh = false): ?string
            {
                return $this->latest;
            }

            public function cachedVersionAvailable(): ?string
            {
                return $this->latest;
            }

            public function isUpdateAvailable(): bool
            {
                return $this->latest !== null && version_compare(ltrim($this->installed, 'v'), ltrim($this->latest, 'v'), '<');
            }

            public function obstacleForPage(): ?UpdateObstacle
            {
                return $this->obstacle;
            }

            public function startUpdate(): array
            {
                $this->started[] = $this->latest;

                return $this->result;
            }

            public function unfinishedUpdate(): ?array
            {
                return $this->unfinished ? ['state' => 'pending', 'version' => $this->installed] : null;
            }
        };
        $this->app->instance(AppUpdateService::class, $this->updates);

        $background = Mockery::mock(BackgroundUpdate::class)->makePartial();
        $background->shouldReceive('available')->andReturnUsing(fn () => $this->schedulerHere);
        $this->app->instance(BackgroundUpdate::class, $background);

        $this->travelTo(Carbon::parse('2026-12-11 03:10:00', 'UTC'));
    }

    private function turnOn(): void
    {
        app(AutomaticUpdates::class)->set(true);
    }

    private function tick(): string
    {
        return app(AutomaticUpdates::class)->tick();
    }

    private function asWebRequest(): void
    {
        (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    public function test_it_is_off_until_an_admin_turns_it_on(): void
    {
        $this->assertNull(Setting::get(AutomaticUpdates::SETTING));

        $this->assertSame('off', $this->tick());
        $this->assertSame([], $this->updates->started);
        Mail::assertNothingSent();
    }

    public function test_never_on_hosted_the_nexus_a_git_checkout_or_docker(): void
    {
        $this->turnOn();

        foreach ([['app.hosted' => true], ['app.is_nexus' => true], ['self-update.finish_updates' => false]] as $setting) {
            config(['app.hosted' => false, 'app.is_nexus' => false, 'self-update.finish_updates' => true]);
            config($setting);
            Cache::flush();

            $this->assertFalse(AutomaticUpdates::possible(), json_encode($setting));
            $this->assertFalse(app(AutomaticUpdates::class)->on());
            $this->assertSame('not on this install', $this->tick());
        }

        $this->assertSame([], $this->updates->started);
    }

    public function test_in_its_hour_it_starts_the_update_a_click_starts_once_a_day(): void
    {
        $this->turnOn();

        $this->assertSame('queued', $this->tick());
        $this->assertSame(['v1.0.101'], $this->updates->started);
        $this->assertSame(['from' => 'v1.0.100', 'to' => 'v1.0.101'], array_intersect_key(json_decode(Setting::get(AutomaticUpdates::ATTEMPT_SETTING), true), ['from' => 1, 'to' => 1]));

        // The other rail in the same hour, and the same rail tomorrow at noon: nothing more.
        $this->assertSame('not now', $this->tick());
        $this->travelTo(Carbon::parse('2026-12-11 12:00:00', 'UTC'));
        $this->assertSame('not now', $this->tick());
        $this->assertSame(['v1.0.101'], $this->updates->started);
    }

    public function test_outside_its_hour_nothing_starts(): void
    {
        $this->turnOn();

        foreach (['2026-12-11 02:59:00', '2026-12-11 04:00:00', '2026-12-11 14:30:00'] as $at) {
            $this->travelTo(Carbon::parse($at, 'UTC'));
            $this->assertSame('not now', $this->tick(), $at);
        }

        $this->assertSame([], $this->updates->started);
    }

    public function test_nothing_waiting_or_a_failed_check_starts_nothing_and_tells_nobody(): void
    {
        $this->turnOn();
        $this->updates->latest = 'v1.0.100';
        $this->assertSame('up to date', $this->tick());

        Cache::flush();
        $this->updates->latest = null;
        $this->assertSame('the check failed', $this->tick());

        $this->assertSame([], $this->updates->started);
        Mail::assertNothingSent();
    }

    /**
     * The scheduler only asks: an update it cannot hand to its own last entry would copy a release in
     * the middle of its run. It is not started, and the admins are told once for the version.
     */
    public function test_the_scheduler_that_cannot_hand_it_over_starts_nothing_and_says_so_once(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->schedulerHere = false;

        $this->assertSame('refused: messages.app_update_auto_scheduler', $this->tick());
        $this->assertSame([], $this->updates->started);
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated && $mail->reason === 'messages.app_update_auto_scheduler' && $mail->toVersion === 'v1.0.101');

        // Tomorrow, the same refusal for the same version is not mailed again (nor the available
        // mail that followed it the first night).
        $this->travelTo(Carbon::parse('2026-12-12 03:05:00', 'UTC'));
        $this->tick();
        Mail::assertSent(AppAutoUpdated::class, 1);
        Mail::assertSent(AppUpdateAvailable::class, 1);
    }

    /** The HTTP cron, with no scheduler to hand it to, runs it itself, as the button does. */
    public function test_the_http_cron_runs_it_itself_where_no_scheduler_takes_it(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->schedulerHere = false;
        $this->asWebRequest();
        $this->updates->result = ['status' => 'updated', 'message' => ''];

        $this->assertSame('updated', $this->tick());
        $this->assertSame(['v1.0.101'], $this->updates->started);
        // Told by a later run, never by the process that copied the files in.
        Mail::assertNothingSent();
    }

    public function test_what_would_stop_a_click_stops_it_and_is_told(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->updates->obstacle = new UpdateObstacle('php', 'messages.app_update_needs_newer_php', 'needs PHP 9.0', ['version' => 'v1.0.101', 'required' => '9.0.0', 'current' => '8.2.0']);

        $this->assertSame('refused: messages.app_update_needs_newer_php', $this->tick());
        $this->assertSame([], $this->updates->started);
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated && $mail->reasonWith === ['version' => 'v1.0.101', 'required' => '9.0.0', 'current' => '8.2.0']);
    }

    public function test_the_next_run_tells_the_admins_the_version_it_moved_to(): void
    {
        $admin = $this->createOwner(true);
        $this->createOwner();
        $this->turnOn();
        $this->tick();

        // The next hour, from a process on the new version, while its last steps still hold the lock.
        $this->updates->installed = 'v1.0.101';
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, now()->timestamp, 7200);
        $this->travelTo(Carbon::parse('2026-12-11 04:00:00', 'UTC'));
        $this->tick();

        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => $mail->hasTo($admin->email) && $mail->updated && $mail->fromVersion === 'v1.0.100' && $mail->toVersion === 'v1.0.101' && ! $mail->unfinished);
        Mail::assertSentCount(1);
        $this->assertNull(Setting::get(AutomaticUpdates::ATTEMPT_SETTING));

        $this->tick();
        Mail::assertSentCount(1);
    }

    public function test_one_that_did_not_go_through_is_told_with_its_reason(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->tick();
        app(UpdateProgress::class)->end('failed', 'messages.app_update_files_not_writable', ['user' => 'www-data']);

        $this->travelTo(Carbon::parse('2026-12-11 04:00:00', 'UTC'));
        $this->tick();

        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated && $mail->reason === 'messages.app_update_files_not_writable' && $mail->reasonWith === ['user' => 'www-data']);

        // It says when it is tried again by itself, a week on, and how to try it sooner: a reason
        // such as "Try again in a few minutes" read as though the site would, and it waits a week.
        Mail::assertSent(AppAutoUpdated::class, function (AppAutoUpdated $mail) {
            $html = $mail->render();
            $text = view('emails.app_auto_updated_text', $mail->content()->with + ['updated' => false, 'unfinished' => false])->render();

            return str_contains($html, 'December 18, 2026') && str_contains($text, 'December 18, 2026');
        });
    }

    /**
     * On the night of an automatic update an admin had two mails: "vX is available" from the daily
     * check, then "updated itself". While automatic updates are on the daily check sends nothing.
     */
    public function test_while_on_the_daily_check_does_not_send_the_available_mail(): void
    {
        $this->createOwner(true);
        $this->assertSame(1, app(UpdateMail::class)->send(), 'off: the daily check mails as it always has');
        Mail::assertSent(AppUpdateAvailable::class, 1);

        $this->updates->latest = 'v1.0.102';
        $this->turnOn();
        $this->assertSame(0, app(UpdateMail::class)->send());
        Mail::assertSent(AppUpdateAvailable::class, 1);

        // It went through: one mail, "updated itself", and no available mail after it.
        $this->tick();
        $this->updates->installed = 'v1.0.102';
        $this->travelTo(Carbon::parse('2026-12-11 04:00:00', 'UTC'));
        $this->tick();
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => $mail->updated);
        Mail::assertSent(AppUpdateAvailable::class, 1);
    }

    /** An automatic update that is refused leaves the version waiting: the available mail is still owed. */
    public function test_a_refusal_is_followed_by_the_available_mail_it_held_back_once(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->assertSame(0, app(UpdateMail::class)->send());
        $this->updates->obstacle = new UpdateObstacle('php', 'messages.app_update_needs_newer_php', 'needs PHP 9.0', ['version' => 'v1.0.101', 'required' => '9.0.0', 'current' => '8.2.0']);

        $this->tick();

        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated);
        Mail::assertSent(AppUpdateAvailable::class, fn (AppUpdateAvailable $mail) => true);
        Mail::assertSent(AppUpdateAvailable::class, 1);

        // The next night the same refusal is not told again, and neither is the version.
        $this->travelTo(Carbon::parse('2026-12-12 03:10:00', 'UTC'));
        $this->tick();
        $this->assertSame(0, app(UpdateMail::class)->send(true));
        Mail::assertSent(AppUpdateAvailable::class, 1);
    }

    /** One begun and not gone through is a reason mail too, and is followed by the available mail. */
    public function test_one_that_did_not_go_through_is_followed_by_the_available_mail(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->tick();
        app(UpdateProgress::class)->end('failed', 'messages.app_update_files_not_writable', ['user' => 'www-data']);
        Mail::assertNotSent(AppUpdateAvailable::class);

        $this->travelTo(Carbon::parse('2026-12-11 04:00:00', 'UTC'));
        $this->tick();

        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated);
        Mail::assertSent(AppUpdateAvailable::class, 1);
    }

    /**
     * An update that fails for a reason that stands (a file it may not write) failed the same way
     * every night: the release downloaded again each time, and the same mail every morning. It is
     * told once for the version and the reason, and that version is tried again a week later; a
     * newer one at once.
     */
    public function test_a_failure_that_stands_is_told_once_and_tried_again_a_week_later(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $night = function (string $date, ?string $fails) {
            $this->travelTo(Carbon::parse($date.' 03:10:00', 'UTC'));
            $said = $this->tick();

            if ($fails !== null) {
                app(UpdateProgress::class)->end('failed', $fails, ['user' => 'www-data']);
            }

            $this->travelTo(Carbon::parse($date.' 04:00:00', 'UTC'));
            $this->tick();

            return $said;
        };

        $this->assertSame('queued', $night('2026-12-11', 'messages.app_update_files_not_writable'));
        Mail::assertSent(AppAutoUpdated::class, 1);

        // The next six nights the same version is not started again, and nothing more is mailed.
        foreach (['2026-12-12', '2026-12-13', '2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17'] as $date) {
            $this->assertSame('waiting after a failed update to v1.0.101', $night($date, null), $date);
        }
        $this->assertSame(['v1.0.101'], $this->updates->started);
        Mail::assertSent(AppAutoUpdated::class, 1);

        // A week on it is tried again; failing the same way, it is not told again.
        $this->assertSame('queued', $night('2026-12-18', 'messages.app_update_files_not_writable'));
        $this->assertSame(['v1.0.101', 'v1.0.101'], $this->updates->started);
        Mail::assertSent(AppAutoUpdated::class, 1);
        Mail::assertSent(AppUpdateAvailable::class, 1);

        // A newer release is tried the next night, and its failure is told.
        $this->updates->latest = 'v1.0.102';
        $this->assertSame('queued', $night('2026-12-19', 'messages.app_update_files_not_writable'));
        $this->assertSame(['v1.0.101', 'v1.0.101', 'v1.0.102'], $this->updates->started);
        Mail::assertSent(AppAutoUpdated::class, 2);
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => $mail->toVersion === 'v1.0.102' && ! $mail->updated);

        // Tried again a week later and failing for another reason, that reason is told.
        $this->assertSame('waiting after a failed update to v1.0.102', $night('2026-12-25', null));
        $this->assertSame('queued', $night('2026-12-26', 'messages.app_update_no_room'));
        Mail::assertSent(AppAutoUpdated::class, 3);
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => $mail->reason === 'messages.app_update_no_room');
    }

    public function test_one_still_running_is_waited_for_and_then_given_up_on(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->tick();
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, now()->timestamp, 7200);

        $this->travelTo(Carbon::parse('2026-12-11 04:00:00', 'UTC'));
        $this->tick();
        Mail::assertNothingSent();

        $this->travelTo(Carbon::parse('2026-12-11 07:00:00', 'UTC'));
        Cache::put(AppUpdateService::RUNNING_SINCE_KEY, now()->timestamp, 7200);
        $this->tick();
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated && $mail->reason === 'messages.app_update_interrupted');
    }

    /** Refused at once (one already running, a lock): nothing was replaced, so it is told now. */
    public function test_an_update_refused_at_once_is_told_at_once(): void
    {
        $this->createOwner(true);
        $this->turnOn();
        $this->updates->result = ['status' => 'error', 'message' => ''];
        app(UpdateProgress::class)->end('failed', 'messages.app_update_already_running');

        $this->assertSame('error', $this->tick());
        Mail::assertSent(AppAutoUpdated::class, fn (AppAutoUpdated $mail) => ! $mail->updated && $mail->reason === 'messages.app_update_already_running');
    }

    public function test_the_mail_reads_in_each_admins_language(): void
    {
        foreach (['en', 'he', 'de'] as $locale) {
            app()->setLocale($locale);

            foreach ([new AppAutoUpdated('v1.0.100', 'v1.0.101', true, unfinished: true), new AppAutoUpdated('v1.0.100', 'v1.0.101', false, reason: 'messages.app_update_needs_newer_php', reasonWith: ['version' => 'v1.0.101', 'required' => '9.0.0', 'current' => '8.2.0'], retryOn: '2026-12-18')] as $mail) {
                $html = $mail->render();
                $this->assertStringContainsString('v1.0.101', $html);
                $this->assertStringNotContainsString('messages.', $html, $locale);
                $this->assertStringNotContainsString(':host', $html);
                $this->assertStringNotContainsString(':version', $html);
                $this->assertStringNotContainsString(':date', $html);
            }
        }

        app()->setLocale('en');
        $this->assertStringContainsString('9.0.0', (new AppAutoUpdated('v1.0.100', 'v1.0.101', false, reason: 'messages.app_update_needs_newer_php', reasonWith: ['version' => 'v1.0.101', 'required' => '9.0.0', 'current' => '8.2.0']))->render());
    }

    public function test_an_admin_turns_it_on_from_either_page_and_nobody_else_can(): void
    {
        $admin = $this->createOwner(true);
        $member = $this->createOwner();

        foreach ([route('admin.app_update'), route('profile.edit')] as $page) {
            $html = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin)->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('id="app-update-automatic"', $html, $page);
        }

        $this->actingAs($member)->get(route('profile.edit'))->assertOk()->assertDontSee('id="app-update-automatic"', false);
        // Refused: a 404 from the controller, or, where the routes were registered as hosted (CI's
        // .env), the admin middleware's redirect before it.
        $this->assertContains($this->actingAs($member)->post(route('app.update.automatic'), ['automatic_updates' => '1'])->status(), [302, 404]);
        $this->assertNull(Setting::get(AutomaticUpdates::SETTING));

        $this->actingAs($admin)->post(route('app.update.automatic'), ['automatic_updates' => '1', 'from' => 'settings'])->assertRedirect();
        $this->assertTrue(app(AutomaticUpdates::class)->on());
        $this->actingAs($admin)->post(route('app.update.automatic'), ['from' => 'settings'])->assertRedirect();
        $this->assertFalse(app(AutomaticUpdates::class)->on());

        // Not offered where it could not run.
        config(['self-update.finish_updates' => false]);
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin)->get(route('admin.app_update'))->assertOk()->assertDontSee('id="app-update-automatic"', false);
        $this->actingAs($admin)->post(route('app.update.automatic'), ['automatic_updates' => '1'])->assertNotFound();
    }

    public function test_the_command_runs_the_hourly_tick(): void
    {
        $this->turnOn();

        Artisan::call('app:auto-update');

        $this->assertStringContainsString('Automatic updates: queued', Artisan::output());
        $this->assertSame(['v1.0.101'], $this->updates->started);
    }

    /**
     * On the HTTP rail the update may run in the request itself, whose process then holds the old
     * classes: it is the very last thing translateData() does. On the scheduler it only asks, and
     * the entry that runs it stays last (SchedulerHealthTest).
     */
    public function test_the_http_rail_runs_it_last_of_all(): void
    {
        $controller = (string) file_get_contents(app_path('Http/Controllers/AppController.php'));
        $method = function (string $name) use ($controller) {
            $start = strpos($controller, 'function '.$name.'(');
            $this->assertNotFalse($start, $name);

            return substr($controller, $start, strpos($controller, "\n    }\n", $start) - $start);
        };
        $after = function (string $body, string $call) {
            $this->assertStringContainsString($call, $body);

            return substr($body, strpos($body, $call) + strlen($call));
        };

        // translateData(): nothing after the step that ends the chain but releasing its lock.
        $this->assertDoesNotMatchRegularExpression('/\$this->\w+\(|Artisan::call|::tick\(|::touch\(/', $after($method('translateData'), '$this->runAfterTheChain($rail);'));
        // And that step ends with the automatic update.
        $this->assertSame('', trim($after($method('runAfterTheChain'), '$rail->runLast();')));
        // Which is that and nothing else.
        $this->assertSame(['app-auto-update'], array_keys(array_filter(ScheduledTask::all(), fn ($task) => ($task['http'] ?? null) === 'last')));
    }
}
