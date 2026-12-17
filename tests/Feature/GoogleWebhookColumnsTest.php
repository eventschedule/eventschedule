<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Schedules\ScheduleCalendars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The google_webhook_* columns name the push channel Google pings for a schedule, and
 * GoogleCalendarWebhookController finds the schedule by that id. They are not fillable, and every
 * place that made, replaced or deleted a channel wrote them with update(), which dropped them
 * without a word: a new channel was never recorded (so its pings found no schedule and the next
 * save made another), and a deleted one stayed named. Each writer goes through
 * writeOperationalColumns() now; these tests hold all three.
 */
class GoogleWebhookColumnsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function connectedOwner(): User
    {
        $owner = $this->createOwner();
        $owner->forceFill(['google_token' => 'token', 'google_refresh_token' => 'refresh', 'google_token_expires_at' => now()->addHour()])->save();

        return $owner->fresh();
    }

    private function googleMakes(string $id, string $resourceId, bool $expectsDelete = false): void
    {
        $this->mock(GoogleCalendarService::class, function ($mock) use ($id, $resourceId, $expectsDelete) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('setAccessToken');
            if ($expectsDelete) {
                $mock->shouldReceive('deleteWebhook')->once();
            }
            $mock->shouldReceive('createWebhook')->once()->andReturn([
                'id' => $id,
                'resourceId' => $resourceId,
                'expiration' => now()->addDays(7)->getTimestamp() * 1000,
            ]);
            $mock->shouldIgnoreMissing();
        });
    }

    public function test_a_schedule_save_that_starts_reading_records_the_new_channel(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'to'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->googleMakes('hook-new', 'res-new');

        $this->actingAs($owner)->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->put(route('role.update', ['subdomain' => $role->subdomain]), [
                'name' => $role->name, 'email' => $role->email, 'timezone' => $role->timezone, 'new_subdomain' => $role->subdomain,
                'google_integration_submitted' => '1', 'sync_direction' => 'from', 'google_calendar_id' => 'cal-owner',
            ])->assertSessionHasNoErrors();

        $role = $role->fresh();
        $this->assertSame('hook-new', $role->google_webhook_id);
        $this->assertSame('res-new', $role->google_webhook_resource_id);
        $this->assertTrue((new ScheduleCalendars($role))->hasActiveWebhook());
    }

    public function test_the_sync_button_that_starts_reading_records_the_new_channel(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner, 'talent');
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->googleMakes('hook-button', 'res-button');

        $this->actingAs($owner)->postJson(route('google.calendar.sync', ['subdomain' => $role->subdomain]), ['sync_direction' => 'from']);

        $this->assertSame('hook-button', $role->fresh()->google_webhook_id);
    }

    public function test_the_refresh_command_records_the_channel_that_replaces_the_old_one(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'from'])->save();
        $role->writeOperationalColumns(['google_webhook_id' => 'hook-old', 'google_webhook_resource_id' => 'res-old', 'google_webhook_expires_at' => now()->addDay()]);
        $this->googleMakes('hook-fresh', 'res-fresh', expectsDelete: true);

        $this->artisan('google:refresh-webhooks', ['--role' => $role->id])->assertSuccessful();

        $role = Role::find($role->id);
        $this->assertSame('hook-fresh', $role->google_webhook_id);
        $this->assertSame('res-fresh', $role->google_webhook_resource_id);
    }

    /**
     * Role::users() counts followers and sorts by name, so a follower with a Google connection
     * of their own used to renew the owner's channel: the watch was opened on the FOLLOWER's
     * calendar. The channel is the owner's.
     */
    public function test_the_refresh_command_renews_with_the_owners_token_never_a_followers(): void
    {
        $owner = $this->connectedOwner();
        $owner->forceFill(['name' => 'Zoe Owner'])->save();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'from'])->save();
        $role->writeOperationalColumns(['google_webhook_id' => 'hook-old', 'google_webhook_resource_id' => 'res-old', 'google_webhook_expires_at' => now()->addDay()]);

        $follower = User::factory()->create(['name' => 'Aaron Follower']);
        $follower->forceFill(['google_token' => 'follower-token', 'google_refresh_token' => 'refresh', 'google_token_expires_at' => now()->addHour()])->save();
        $this->followRole($follower, $role);
        $this->assertSame($follower->id, $role->users()->first()->id);

        $usedBy = [];
        $this->mock(GoogleCalendarService::class, function ($mock) use (&$usedBy) {
            $mock->shouldReceive('ensureValidToken')->andReturnUsing(function (User $user) use (&$usedBy) {
                $usedBy[] = $user->id;

                return true;
            });
            $mock->shouldReceive('createWebhook')->andReturn([
                'id' => 'hook-fresh', 'resourceId' => 'res-fresh', 'expiration' => now()->addDays(7)->getTimestamp() * 1000,
            ]);
            $mock->shouldIgnoreMissing();
        });

        $this->artisan('google:refresh-webhooks', ['--role' => $role->id])->assertSuccessful();

        $this->assertSame([$owner->id], $usedBy);
    }
}
