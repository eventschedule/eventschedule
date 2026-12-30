<?php

namespace Tests\Feature\RouteAccess;

use App\Models\FederatedEvent;
use App\Models\FederatedInstance;
use App\Models\User;
use App\Services\Admin\AdminReauthUtils;
use App\Services\AppUpdateService;
use App\Utils\UrlUtils;
use Mockery\MockInterface;
use Tests\Support\RouteAccess\World;

/** What only the person who runs the install may do, outside /admin (which RouteAccessListTest holds to one rule). */
class OperatorRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config(['app.is_testing' => config('app.hosted')]); // an install under test is never offered an update
        $this->mock(AppUpdateService::class, function (MockInterface $updates): void {
            $updates->shouldReceive('startUpdate')->andReturn(['status' => 'queued', 'message' => 'Started']);
            $updates->shouldReceive('versionAvailable', 'cachedVersionAvailable')->andReturn('9.9.9');
            $updates->shouldReceive('progressForPage')->andReturn(['active' => true, 'label' => 'Copying', 'detail' => '', 'percent' => 5]);
            $updates->shouldReceive('isUpdateAvailable')->andReturn(true);
            $updates->shouldReceive('readNewFiles', 'forgetFilesCheck');
            $updates->shouldReceive('hideCardFor')->andReturnUsing(fn (User $user) => $user->forceFill(['name' => 'Hid it'])->save());
        });
    }

    protected function furnish(World $world): void
    {
        $install = FederatedInstance::create(['instance_id' => (string) str()->uuid(), 'secret' => str_repeat('a', 40), 'site_url' => "https://{$world->name}.example.org", 'name' => 'Elsewhere', 'status' => 'approved']);
        $world->listing = FederatedEvent::create(['federated_instance_id' => $install->id, 'external_id' => 'one', 'name' => 'Far away', 'url' => "https://{$world->name}.example.org/one", 'starts_at' => now()->addWeek()]);
    }

    public static function asks(): array
    {
        $update = fn (array $more = []) => fn () => ['on' => 'selfhost', 'session' => [AdminReauthUtils::SESSION_KEY => now()->timestamp]] + $more;
        $browse = fn (string $row, array $with, array $more = []) => fn (World $at, World $its) => [
            'to' => ['hash' => UrlUtils::encodeId($its->{$row}->id)], 'with' => $with, 'session' => [AdminReauthUtils::SESSION_KEY => now()->timestamp],
        ] + $more;

        return [
            'GET /admin/confirm-password' => fn () => ['gives' => 'type="password"'],
            'POST /admin/confirm-password' => fn () => ['with' => ['password' => 'password'], 'gives' => '/admin'],
            'POST /browse/event/{hash}/toggle-discovery' => $browse('event', ['hide' => 1]),
            'POST /browse/schedule/{hash}/toggle-discovery' => $browse('role', ['hide' => 1]),
            'POST /browse/federated/{hash}/block' => $browse('listing', [], ['on' => 'hosted']),
            'POST /update' => $update(['json' => true, 'gives' => '"status"']),
            'POST /update/check-files' => $update(['gives' => '#section-app']),
            'POST /update/check' => $update(['gives' => '#section-app']),
            'POST /update/mail' => $update(['with' => ['email_updates' => 0]]),
            'POST /update/automatic' => $update(['with' => ['automatic_updates' => 1], 'first' => fn () => config(['self-update.finish_updates' => true])]),
            'POST /dashboard/app-update/hide' => $update(['with' => ['version' => '9.9.9']]),
            'GET /dashboard/app-update/status' => $update(['json' => true, 'gives' => 'Copying']),
        ];
    }
}
