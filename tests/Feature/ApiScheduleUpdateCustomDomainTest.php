<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Since the API's schedule update became a door around UpdateSchedule (S2.10), it also ran the
 * save's custom domain step, which tries a failed direct-mode domain again on every save. The API
 * sends no domain, so an integration that updated a schedule's name every hour rewrote the
 * DigitalOcean app spec every hour, and every spec write is a deployment. The schedule form, the
 * door that shows the domain, keeps trying it again.
 */
class ApiScheduleUpdateCustomDomainTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true,
            'services.digitalocean.api_token' => 'test-token',
            'services.digitalocean.app_id' => 'app-123',
        ]);

        Http::fake([
            'api.digitalocean.com/v2/apps/*' => fn ($request) => $request->method() === 'PUT'
                ? Http::response(['app' => ['spec' => ['domains' => $request->data()['spec']['domains'] ?? []]]], 200)
                : Http::response(['app' => [
                    'spec' => ['name' => 'eventschedule', 'domains' => [['domain' => 'eventschedule.com', 'type' => 'PRIMARY', 'zone' => '']]],
                    'domains' => [],
                ]], 200),
        ]);
    }

    private function specWrites(): int
    {
        return Http::recorded(fn ($request) => $request->method() === 'PUT')->count();
    }

    private function failedDomainSchedule(User $owner): Role
    {
        return $this->createRole($owner, 'venue', [
            'name' => 'Custom Domain Venue',
            'custom_domain' => 'https://tenant-domain.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'failed',
        ]);
    }

    public function test_an_api_update_leaves_a_failed_domain_and_the_app_spec_alone(): void
    {
        $owner = $this->createOwner();
        $role = $this->failedDomainSchedule($owner);

        $raw = 'testapikey_'.Str::random(24);
        $owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $owner->api_key_hash = Hash::make($raw);
        $owner->save();

        $this->putJson('/api/schedules/'.$role->subdomain, ['name' => 'Renamed Venue'], ['X-API-Key' => $raw])
            ->assertOk();

        $this->assertSame(0, $this->specWrites());
        $role->refresh();
        $this->assertSame('Renamed Venue', $role->name);
        $this->assertSame('failed', $role->custom_domain_status);
    }

    public function test_the_schedule_form_still_tries_a_failed_domain_again(): void
    {
        $owner = $this->createOwner();
        $role = $this->failedDomainSchedule($owner);

        $this->actingAs($owner)
            ->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->put(route('role.update', ['subdomain' => $role->subdomain]), [
                'name' => $role->name,
                'email' => $role->email,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
                'custom_domain' => 'https://tenant-domain.test',
                'custom_domain_mode' => 'direct',
            ])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->specWrites());
        $this->assertSame('pending', $role->fresh()->custom_domain_status);
    }
}
