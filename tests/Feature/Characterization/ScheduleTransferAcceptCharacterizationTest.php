<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Mail\ScheduleTransferCompleted;
use App\Models\AppointmentType;
use App\Models\EventFeed;
use App\Models\Role;
use App\Models\RoleTransfer;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Appointments\AppointmentHostService;
use App\Services\Promotions\BoostPartnerService;
use App\Services\Schedules\ScheduleTransferService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * ScheduleTransferService::accept(), held before it is cut into steps (lane 14k): what a handover
 * writes and to whom, who keeps a seat, what is refused before anything happens and what is refused
 * under the lock after the subscription was already cancelled, and the two mails. The service's own
 * calls to Stripe and the calendars are recorded, never made. ScheduleTransferTest holds the
 * handover as the two people meet it.
 */
class ScheduleTransferAcceptCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private User $newOwner;

    private Role $role;

    /** @var ScheduleTransferService&object{calls: array, hadSubscription: bool, meanwhile: ?\Closure} */
    private ScheduleTransferService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        Exceptions::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        config(['app.hosted' => true]);

        $this->owner = $this->createOwner();
        $this->owner->forceFill(['email' => 'old@gmail.com', 'language_code' => 'fr'])->save();
        $this->newOwner = $this->createOwner();
        $this->newOwner->forceFill(['email' => 'new@gmail.com', 'language_code' => 'es'])->save();
        $this->role = $this->createRole($this->owner, 'venue', ['name' => 'The Cellar']);

        $this->service = new class extends ScheduleTransferService
        {
            public array $calls = [];

            public bool $hadSubscription = false;

            public ?\Closure $meanwhile = null;

            protected function cancelSubscription(Role $role): bool
            {
                $this->calls[] = ['cancelSubscription', $role->id];
                ($this->meanwhile ?? fn () => null)();

                return $this->hadSubscription;
            }

            protected function forgetPaymentMethods(Role $role): void
            {
                $this->calls[] = ['forgetPaymentMethods', $role->id, $role->user_id];
            }

            protected function releaseCalendarWebhooks(Role $role, User $previousOwner, array $webhooks): void
            {
                $this->calls[] = ['releaseCalendarWebhooks', $previousOwner->id, $webhooks];
            }
        };
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function offer(array $attrs = []): RoleTransfer
    {
        $transfer = new RoleTransfer($attrs + ['role_id' => $this->role->id, 'from_user_id' => $this->owner->id, 'to_email' => 'new@gmail.com']);
        $transfer->save();

        return $transfer->fresh();
    }

    private function accept(?RoleTransfer $transfer = null): bool
    {
        return $this->service->accept($transfer ?? $this->offer(), $this->newOwner->fresh());
    }

    /** @return array<string, string> who is on the schedule's team, and at what level */
    private function team(): array
    {
        $names = [$this->owner->id => 'old', $this->newOwner->id => 'new'];
        $rows = RoleUser::where('role_id', $this->role->id)->get()
            ->mapWithKeys(fn ($row) => [$names[$row->user_id] ?? 'member' => $row->level])->all();
        ksort($rows);

        return $rows;
    }

    /** The mails that were sent off, as [to whom, in which language, for the previous owner, subscription cancelled]. */
    private function mails(): array
    {
        return Queue::pushed(SendQueuedEmail::class)->map(function ($job) {
            [$mail, $to, $role, $locale] = (fn () => [$this->mailable, $this->recipient, $this->roleId, $this->locale])->call($job);
            if (! $mail instanceof ScheduleTransferCompleted) {
                return null;
            }
            $this->assertNull($role, 'sent by the platform, not the schedule');

            return [$to, $locale, $mail->forPreviousOwner, $mail->subscriptionCancelled, $mail->transfer->status, $mail->transfer->role->user_id];
        })->filter()->values()->all();
    }

    private function feed(Role $role): EventFeed
    {
        $url = 'https://feeds.gmail.com/'.Str::random(8).'.ics';

        return EventFeed::create(['role_id' => $role->id, 'name' => 'Feed', 'url' => $url, 'url_hash' => EventFeed::hashOf($url), 'host' => 'feeds.gmail.com',
            'kind' => EventFeed::KIND_CALENDAR, 'source_timezone' => 'Europe/Vienna', 'next_check_at' => now()]);
    }

    public function test_what_a_handover_changes(): void
    {
        $other = $this->createRole($this->newOwner, 'venue', ['name' => 'Their own']);
        $this->role->users()->attach($this->newOwner->id, ['level' => 'follower']);
        $this->role->users()->attach(User::factory()->create()->id, ['level' => 'admin']);
        $this->owner->forceFill(['default_role_id' => $this->role->id])->save();
        $this->role->forceFill(['pm_type' => 'visa', 'pm_last_four' => '4242', 'sync_direction' => 'both', 'google_webhook_id' => 'chan', 'google_webhook_resource_id' => 'res',
            'microsoft_webhook_id' => 'sub', 'notification_email' => 'team@gmail.com', 'notification_email_verified_at' => now()])->saveQuietly();
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $type = $this->createAppointmentType($this->role, ['host_user_id' => $this->owner->id]);
        [$feed, $elsewhere] = [$this->feed($this->role), $this->feed($other)];
        $this->service->hadSubscription = true;
        $locked = [];
        DB::listen(function ($query) use (&$locked) {
            if (preg_match('/from `(\w+)` .*for update$/', $query->sql, $m)) {
                $locked[] = $m[1];
            }
        });

        $this->assertTrue($this->accept($transfer = $this->offer()));
        $mails = $this->mails();

        $role = $this->role->fresh();
        $this->assertSame([$this->newOwner->id, null, null], [$role->user_id, $role->pm_type, $role->pm_last_four]);
        $this->assertSame(['member' => 'admin', 'new' => 'owner'], $this->team());
        $this->assertSame('owner', RoleUser::where('role_id', $other->id)->where('user_id', $this->newOwner->id)->value('level'), 'what else they run is theirs still');
        $this->assertSame(['to', null, null, null, null], [$role->sync_direction, $role->google_webhook_id, $role->google_webhook_resource_id, $role->microsoft_webhook_id, $role->notification_email]);
        $this->assertSame([EventFeed::PAUSED_TRANSFER, null], [$feed->fresh()->pause_reason, $elsewhere->fresh()->pause_reason]);
        $this->assertSame($this->newOwner->id, $event->fresh()->user_id);
        $this->assertNotNull(AppointmentType::find($type->id)->host_released_at);
        $this->assertSame([null, $this->role->id], [$this->owner->fresh()->default_role_id, $this->newOwner->fresh()->default_role_id]);

        $transfer->refresh();
        $this->assertSame(['accepted', $this->newOwner->id, '2026-12-02 15:00:00'], [$transfer->status, $transfer->to_user_id, $transfer->responded_at->format('Y-m-d H:i:s')]);
        $audit = DB::table('audit_logs')->where('action', 'schedule.transfer_accept')->first();
        $this->assertSame([$this->newOwner->id, 'Role', $this->role->id, 'from user_id:'.$this->owner->id], [$audit->user_id, $audit->model_type, $audit->model_id, $audit->metadata]);

        // The billing first, the cards and the calendars last, with the ids they had; both rows read under a lock.
        $this->assertSame([
            ['cancelSubscription', $this->role->id],
            ['forgetPaymentMethods', $this->role->id, $this->newOwner->id],
            ['releaseCalendarWebhooks', $this->owner->id, ['google_id' => 'chan', 'google_resource' => 'res', 'microsoft_id' => 'sub']],
        ], $this->service->calls);
        $this->assertSame(['role_transfers', 'roles'], array_slice($locked, 0, 2));
        $this->assertSame([
            ['new@gmail.com', 'es', false, true, 'accepted', $this->newOwner->id],
            ['old@gmail.com', 'fr', true, true, 'accepted', $this->newOwner->id],
        ], $mails);
        Exceptions::assertNothingReported();
    }

    public function test_the_previous_owner_kept_on_as_an_admin(): void
    {
        $this->role->users()->attach(User::factory()->create()->id, ['level' => 'viewer']);
        $this->role->forceFill(['google_webhook_id' => 'chan', 'notification_email' => 'team@gmail.com'])->saveQuietly();
        $type = $this->createAppointmentType($this->role, ['host_user_id' => $this->owner->id]);

        $this->assertTrue($this->accept($this->offer(['keep_previous_owner' => true])));

        $this->assertSame(['member' => 'viewer', 'new' => 'owner', 'old' => 'admin'], $this->team());
        $role = $this->role->fresh();
        $this->assertSame(['chan', 'team@gmail.com'], [$role->google_webhook_id, $role->notification_email]);
        $this->assertNull(AppointmentType::find($type->id)->host_released_at);
        $this->assertSame(['cancelSubscription', 'forgetPaymentMethods'], array_column($this->service->calls, 0));
        $this->assertSame([['new@gmail.com', false], ['old@gmail.com', false]], array_map(fn ($mail) => [$mail[0], $mail[3]], $this->mails()));
    }

    /** An admin who stays may host, so their appointment types are not even looked at. */
    public function test_the_appointments_of_an_owner_who_stays_are_left_alone(): void
    {
        $this->mock(AppointmentHostService::class)->shouldNotReceive('releaseHost');

        $this->assertTrue($this->accept($this->offer(['keep_previous_owner' => true])));
    }

    public function test_who_may_be_kept_on(): void
    {
        $kept = function (int $others, array $config = ['app.hosted' => true], array $attrs = [], bool $asked = true): bool {
            config($config);
            $this->role = $this->createRole($this->owner, 'venue', $attrs);
            foreach (User::factory()->count($others)->create() as $member) {
                $this->role->users()->attach($member->id, ['level' => 'viewer']);
            }
            $this->assertTrue($this->accept($this->offer(['keep_previous_owner' => $asked])));
            $this->assertSame($others, RoleUser::where('role_id', $this->role->id)->where('level', 'viewer')->count());

            return isset($this->team()['old']);
        };

        $this->assertTrue($kept(3), 'five with the two of them');
        $this->assertFalse($kept(4), 'one too many on hosted');
        $this->assertTrue($kept(4, ['app.hosted' => false]), 'an install of your own has no such limit');
        $this->assertFalse($kept(0, asked: false));
        $this->assertFalse($kept(0, ['app.hosted' => true], ['plan_type' => 'pro']));
    }

    public function test_an_offer_that_is_dead_already_touches_nothing(): void
    {
        $refused = function (RoleTransfer $transfer, string $why) {
            $this->assertFalse($this->accept($transfer), $why);
            $this->assertSame([], $this->service->calls, $why);
        };

        $refused($this->offer(['expires_at' => now()->subMinute()]), 'expired');
        $refused($this->offer(['status' => 'cancelled']), 'cancelled');
        $refused($this->offer(['to_email' => 'pat@gmail.com']), 'for somebody else');
        $refused($this->offer(['from_user_id' => User::factory()->create()->id]), 'from somebody who no longer owns it');
        $this->role->forceFill(['is_deleted' => true])->saveQuietly();
        $refused($this->offer(), 'the schedule is gone');

        $this->assertSame($this->owner->id, $this->role->fresh()->user_id);
        $this->assertSame([], $this->mails());
        Exceptions::assertNothingReported();
    }

    /**
     * Every guard again under the lock: here each stops holding while Stripe is being asked to
     * cancel. Nothing moves, and only where a subscription was really cancelled is it reported.
     */
    public function test_an_offer_that_dies_while_the_subscription_is_being_cancelled(): void
    {
        $dies = function (string $why, \Closure $meanwhile, bool $hadSubscription = true) {
            $this->role = $this->createRole($this->owner, 'venue', ['name' => $why]);
            $transfer = $this->offer();
            $this->service->hadSubscription = $hadSubscription;
            $this->service->calls = [];
            $this->service->meanwhile = fn () => $meanwhile($transfer);
            $reported = count(Exceptions::reported());

            $this->assertFalse($this->accept($transfer), $why);

            $this->assertSame(['cancelSubscription'], array_column($this->service->calls, 0), $why);
            $this->assertCount($reported + ($hadSubscription ? 1 : 0), Exceptions::reported(), $why);
            $this->assertSame('owner', $this->team()['old'], $why);
            if ($hadSubscription) {
                $this->assertStringContainsString('Schedule transfer '.$transfer->id.' (role '.$this->role->id.') aborted after its', collect(Exceptions::reported())->last()->getMessage());
            }
        };
        $row = fn (RoleTransfer $transfer, array $values) => DB::table('role_transfers')->where('id', $transfer->id)->update($values);
        $schedule = fn (array $values) => DB::table('roles')->where('id', $this->role->id)->update($values);

        $dies('cancelled', fn ($t) => $row($t, ['status' => 'cancelled']));
        $dies('cancelled, with no subscription', fn ($t) => $row($t, ['status' => 'cancelled']), false);
        $dies('gone', fn ($t) => $row($t, ['role_id' => $this->createRole($this->createOwner(), 'venue', ['is_deleted' => true, 'user_id' => $this->owner->id])->id]));
        $dies('somebody else\'s', fn ($t) => $row($t, ['to_email' => 'pat@gmail.com']));
        $dies('deleted', fn () => $schedule(['is_deleted' => true]));
        $dies('with another owner', fn () => $schedule(['user_id' => User::factory()->create()->id]));
        $dies('already theirs', function ($t) use ($row, $schedule) {
            $schedule(['user_id' => $this->newOwner->id]);
            $row($t, ['from_user_id' => $this->newOwner->id]);
        });
        $this->assertSame([], $this->mails());
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'schedule.transfer_accept')->count());
    }

    /** A schedule leaving or joining a boost partner's account has its open boost requests declined. */
    public function test_open_boost_requests_are_declined_when_either_side_is_a_partner(): void
    {
        $partner = fn (User $user) => DB::table('boost_partners')->insert(['user_id' => $user->id, 'enabled_at' => now()]);
        $declined = [];
        $this->mock(BoostPartnerService::class)->shouldReceive('declineOpenRequestsForRole')
            ->andReturnUsing(function (Role $role) use (&$declined) {
                $declined[] = $role->name;
                if ($role->name === 'fails') {
                    throw new \RuntimeException('boost');
                }
            });
        $handOver = function (string $name) {
            $this->role = $this->createRole($this->owner, 'venue', ['name' => $name]);
            $this->assertTrue($this->accept(), $name);
        };

        $handOver('neither');
        $partner($this->owner);
        $handOver('from a partner');
        DB::table('boost_partners')->delete();
        $partner($this->newOwner);
        $handOver('to a partner');
        Exceptions::assertNothingReported();

        // One that fails is reported and costs the handover nothing.
        $handOver('fails');
        $this->assertSame(['from a partner', 'to a partner', 'fails'], $declined);
        Exceptions::assertReportedCount(1);
        $this->assertCount(8, $this->mails());
    }
}
