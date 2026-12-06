<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\AppUpdateService;
use App\Services\Demo\DemoService;
use App\Services\Promotions\PromotionBillingService;
use App\Utils\UrlUtils;
use Codedge\Updater\UpdaterManager;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The AdminController routes no test requested (S0.6's list on 2026-11-29), each requested once
 * before S2.1 splits the controller by area (docs/REFACTOR_PLAN.md). A split moves the method and
 * changes only the class in the route, so what these hold is that each address still reaches its
 * method, with the redirect and the one effect it had.
 *
 * Queue retry, delete, retry-all and clear-failed; flush-pending (stopped before its TRUNCATE,
 * which would commit the test's transaction); logs clear and download (on a storage path of the
 * test's own, never the checkout's log); boost approve and refund, sale refund; schedule verify
 * email and phone; translation retry; app update run and check.
 */
class AdminUnrequestedRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createOwner(true);
    }

    private function asAdmin(?User $user = null)
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($user ?? $this->admin);
    }

    /** A failed_jobs row queue:retry can push back without unserializing anything (as QueueFailureHandlingTest seeds one). */
    private function failedJob(string $uuid): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'Tests\Support\BenignProbe', 'job' => 'Illuminate\Queue\CallQueuedHandler@call', 'data' => []]),
            'exception' => 'seeded for test',
            'failed_at' => now(),
        ]);
    }

    public function test_queue_retry_and_delete_act_on_one_failed_job(): void
    {
        $this->failedJob('retry-me');
        $this->failedJob('delete-me');

        $this->asAdmin()->post(route('admin.queue.retry', ['id' => 'retry-me']))
            ->assertRedirect(route('admin.queue'))->assertSessionHas('success', 'Job queued for retry.');
        $this->assertFalse(DB::table('failed_jobs')->where('uuid', 'retry-me')->exists());
        $this->assertSame(1, DB::table('jobs')->count());

        $this->asAdmin()->post(route('admin.queue.delete', ['id' => 'delete-me']))
            ->assertRedirect(route('admin.queue'))->assertSessionHas('success', 'Failed job deleted.');
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_queue_retry_all_and_clear_failed_act_on_every_failed_job(): void
    {
        $this->failedJob('one');
        $this->failedJob('two');

        $this->asAdmin()->post(route('admin.queue.retry-all'))
            ->assertRedirect(route('admin.queue'))->assertSessionHas('success', 'All failed jobs queued for retry.');
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(2, DB::table('jobs')->count());

        $this->failedJob('three');
        $this->asAdmin()->post(route('admin.queue.clear-failed'))
            ->assertRedirect(route('admin.queue'))->assertSessionHas('success', 'All failed jobs cleared.');
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /**
     * TRUNCATE is an implicit commit in MySQL and would end the transaction RefreshDatabase
     * rolls back, so it is stopped on its way to the server: the test holds that the button asks
     * for exactly that statement, and the error the method gives when it fails.
     */
    public function test_flush_pending_truncates_the_jobs_table(): void
    {
        $asked = [];
        DB::connection()->beforeExecuting(function (string $query) use (&$asked) {
            if (str_starts_with(strtolower($query), 'truncate')) {
                $asked[] = $query;
                throw new \RuntimeException('stopped before the implicit commit');
            }
        });

        $this->asAdmin()->post(route('admin.queue.flush-pending'))
            ->assertRedirect(route('admin.queue'))->assertSessionHas('error', 'Failed to flush pending jobs.');

        $this->assertSame(['truncate table `jobs`'], $asked);
    }

    public function test_the_log_is_cleared_and_downloaded_from_storage(): void
    {
        $storage = sys_get_temp_dir().'/admin-logs-'.Str::random(8);
        mkdir($storage.'/logs', 0777, true);
        $this->app->useStoragePath($storage);

        $this->asAdmin()->get(route('admin.logs.download'))
            ->assertRedirect(route('admin.logs'))->assertSessionHas('error', 'Log file not found.');

        file_put_contents($storage.'/logs/laravel.log', "[2026-07-15 12:00:00] testing.ERROR: something\n");

        $download = $this->asAdmin()->get(route('admin.logs.download'))->assertOk();
        $this->assertStringStartsWith('attachment; filename=laravel-', $download->headers->get('content-disposition'));
        $this->assertSame($storage.'/logs/laravel.log', $download->baseResponse->getFile()->getPathname());

        $this->asAdmin()->post(route('admin.logs.clear'))
            ->assertRedirect(route('admin.logs'))->assertSessionHas('success', 'Log file cleared.');
        $this->assertSame('', file_get_contents($storage.'/logs/laravel.log'));

        @unlink($storage.'/logs/laravel.log');
        @rmdir($storage.'/logs');
        @rmdir($storage);
    }

    private function campaign(string $billingStatus): BoostCampaign
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role);

        return BoostCampaign::create([
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $owner->id,
            'channel' => 'network',
            'name' => 'Promo',
            'status' => 'active',
            'moderation_status' => 'approved',
            'billing_status' => $billingStatus,
            'user_budget' => 100,
            'total_charged' => 100,
            'pricing_model' => 'cpm',
            'unit_rate_micros' => PromotionBillingService::toMicros(2.00),
            'budget_micros' => PromotionBillingService::toMicros(100),
        ]);
    }

    public function test_a_boost_that_was_charged_the_wrong_amount_is_approved_and_another_is_not_refunded(): void
    {
        $mismatch = $this->campaign('amount_mismatch');

        $this->asAdmin()->post(route('admin.boost.approve', ['campaign' => $mismatch->id]))
            ->assertSessionHas('success', __('messages.boost_approved'));
        $this->assertSame('charged', $mismatch->fresh()->billing_status);
        $this->assertTrue(AuditLog::where('action', AuditService::ADMIN_UPDATE)->where('model_type', 'BoostCampaign')->where('model_id', $mismatch->id)->exists());

        $charged = $this->campaign('charged');

        $this->asAdmin()->post(route('admin.boost.refund', ['campaign' => $charged->id]))
            ->assertSessionHas('error', __('messages.boost_not_found'));
        $this->assertSame('charged', $charged->fresh()->billing_status);
    }

    public function test_only_a_sale_paid_the_wrong_amount_can_be_refunded_here(): void
    {
        $role = $this->createRole($this->createOwner());
        $sale = $this->createSale($this->createEvent($role), $role, ['status' => 'paid', 'transaction_reference' => 'pi_test']);

        $this->asAdmin()->post(route('admin.sale.refund', ['sale' => $sale->id]))
            ->assertSessionHas('error', __('messages.sale_not_found'));
        $this->assertSame('paid', $sale->fresh()->status);
    }

    public function test_an_admin_verifies_a_schedules_email_and_phone_by_hand(): void
    {
        Event::fake([Verified::class]);
        $role = $this->createRole($this->createOwner(), 'talent', ['email_verified_at' => null, 'phone' => '+14155550100', 'phone_verified_at' => null]);
        $edit = route('admin.schedules.edit', ['role' => UrlUtils::encodeId($role->id)]);

        $this->asAdmin()->post(route('admin.schedules.verify_email', ['role' => UrlUtils::encodeId($role->id)]))
            ->assertRedirect($edit)->assertSessionHas('success', 'Email verified for '.$role->name.'.');
        $this->assertNotNull($role->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
        $this->assertTrue(AuditLog::where('action', AuditService::ADMIN_EMAIL_VERIFY)->where('model_id', $role->id)->exists());

        $this->asAdmin()->post(route('admin.schedules.verify_phone', ['role' => UrlUtils::encodeId($role->id)]))
            ->assertRedirect($edit)->assertSessionHas('success', 'Phone verified for '.$role->name.'.');
        $this->assertNotNull($role->fresh()->phone_verified_at);
        $this->assertTrue(AuditLog::where('action', AuditService::ADMIN_PHONE_VERIFY)->where('model_id', $role->id)->exists());
    }

    public function test_a_stuck_translation_is_given_its_attempts_back(): void
    {
        $role = $this->createRole($this->createOwner());
        $role->forceFill(['translation_attempts' => 3])->saveQuietly();

        $this->asAdmin()->postJson(route('admin.translation.retry'), ['type' => 'role', 'id' => $role->id])
            ->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame(0, (int) $role->fresh()->translation_attempts);

        $this->asAdmin()->postJson(route('admin.translation.retry'), ['type' => 'nothing', 'id' => $role->id])
            ->assertNotFound()->assertExactJson(['error' => 'Record not found']);
    }

    public function test_app_update_run_and_check_are_not_on_the_nexus(): void
    {
        config(['app.is_nexus' => true]);

        $this->asAdmin()->post(route('admin.app_update.run'))->assertNotFound();
        $this->asAdmin()->post(route('admin.app_update.check'))->assertNotFound();
    }

    public function test_app_update_run_refuses_the_demo_account_and_check_reports_what_it_found(): void
    {
        config(['app.is_nexus' => false, 'app.is_testing' => false, 'app.hosted' => true, 'app.env' => 'local']);

        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
        $demo->is_admin = true;
        $demo->save();

        $this->asAdmin($demo)->post(route('admin.app_update.run'))
            ->assertRedirect(route('admin.app_update'))->assertSessionHas('app_update_refused', __('messages.demo_mode_restriction'));

        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            public ?string $answer = 'v9.9.9';

            public function versionAvailable(UpdaterManager $updater, bool $refresh = false): ?string
            {
                return $refresh ? $this->answer : null;
            }
        });

        $this->asAdmin()->post(route('admin.app_update.check'))
            ->assertRedirect(route('admin.app_update'))->assertSessionHas('app_update_said', __('messages.version_checked'));

        app(AppUpdateService::class)->answer = null;

        $this->asAdmin()->post(route('admin.app_update.check'))
            ->assertRedirect(route('admin.app_update'))->assertSessionHas('app_update_refused', __('messages.version_check_failed'));
    }
}
