<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's performer row carries the performer's details, and a schedule somebody runs keeps its
 * own, whether or not its contact is verified: changing a schedule's address clears that mark on
 * hosted. Its own people still change it from the event form.
 */
class EventPerformerDetailsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        Notification::fake();
    }

    /** A schedule with an owner whose contact waits to be confirmed. */
    private function waiting(string $type, ?User $owner = null): Role
    {
        $role = $this->createRole($owner ?? $this->createOwner(), $type, ['name' => 'The Trio', 'email' => 'trio@gmail.com']);
        DB::table('roles')->where('id', $role->id)->update(['email_verified_at' => null, 'phone_verified_at' => null]);

        return $role->fresh();
    }

    private function row(Role $role): array
    {
        return ['members' => [UrlUtils::encodeId($role->id) => ['name' => 'Another name', 'email' => 'another@gmail.com', 'phone' => '+12125550100']]];
    }

    private function details(Role $role): object
    {
        return DB::table('roles')->where('id', $role->id)->first(['name', 'email', 'phone', 'youtube_links']);
    }

    /** @return array<string, array{0: string}> */
    public static function types(): array
    {
        return ['a performer' => ['talent'], 'a venue' => ['venue'], 'a curator' => ['curator']];
    }

    #[DataProvider('types')]
    public function test_the_event_form_leaves_a_schedule_somebody_else_runs_as_it_is(string $type): void
    {
        $role = $this->waiting($type);
        $before = $this->details($role);
        $owner = $this->createOwner();

        $this->postCreateEvent($owner, $this->createRole($owner, 'venue'), $this->row($role))->assertRedirect();

        $this->assertEquals($before, $this->details($role));
        Notification::assertNothingSent();
        $this->assertTrue($this->latestEvent()->roles->contains('id', $role->id));
    }

    #[DataProvider('types')]
    public function test_a_submitted_event_leaves_it_as_it_is_too(string $type): void
    {
        foreach ([false, true] as $needsAccount) {
            $role = $this->waiting($type);
            $before = $this->details($role);
            $host = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_approval' => true, 'require_account' => $needsAccount]);
            if ($needsAccount) {
                $this->actingAs($this->createOwner());
            }

            $this->postJson(route('event.guest_import.store', ['subdomain' => $host->subdomain]), $this->row($role) + [
                'name' => 'Night', 'starts_at' => now()->addDays(9)->format('Y-m-d H:i:s'), 'duration' => 2,
            ])->assertOk();

            $this->assertEquals($before, $this->details($role));
        }
    }

    public function test_its_own_people_still_change_it_from_the_event_form(): void
    {
        $owner = $this->createOwner();
        $role = $this->waiting('talent', $owner);

        $this->postCreateEvent($owner, $this->createRole($owner, 'venue'), $this->row($role))->assertRedirect();

        $this->assertSame(['Another name', 'another@gmail.com'], [$role->fresh()->name, $role->fresh()->email]);
    }
}
