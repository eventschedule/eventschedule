<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** The event form's search for a venue or a performer, by the email or the phone somebody typed. */
class ScheduleSearchTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @return list<string> the names answered */
    private function found(User $user, string $query): array
    {
        return array_column($this->actingAs($user)->getJson('/search-roles?'.$query)->assertOk()->json(), 'name');
    }

    public function test_only_a_search_is_answered(): void
    {
        $me = $this->createOwner();
        foreach (['venue', 'talent'] as $type) {
            $this->createRole($this->createOwner(), $type, ['name' => "The {$type}", 'email' => "{$type}@people.dev", 'phone' => null]);

            foreach (['', '&search', '&search=', '&search=%20%20', '&search=%09', '&search[]=x', '&search[]=', '&search[a][b]=', '&search=0', '&search=--', '&search=+', '&search=abc', '&search=null'] as $none) {
                $this->assertSame([], $this->found($me, "type={$type}{$none}"), "{$type}{$none}");
            }
            $this->assertSame(["The {$type}"], $this->found($me, "type={$type}&search={$type}@people.dev"));
        }

        foreach (['', 'type=&', 'type[]=venue&', 'type=curator&'] as $type) {
            $this->assertSame([], $this->found($me, $type.'search='), 'type: '.$type);
            $this->assertSame([], $this->found($me, $type), 'type: '.$type);
        }
    }

    public function test_a_phone_number_finds_its_schedule(): void
    {
        $this->createRole($this->createOwner(), 'venue', ['name' => 'The Hall', 'phone' => '+15555550123']);

        $this->assertSame(['The Hall'], $this->found($this->createOwner(), 'type=venue&search='.urlencode('+1 (555) 555-0123')));
    }

    public function test_a_deleted_schedule_is_not_offered(): void
    {
        $gone = $this->createRole($this->createOwner(), 'venue', ['email' => 'gone@people.dev']);
        $gone->forceFill(['is_deleted' => true])->save();

        $this->assertSame([], $this->found($this->createOwner(), 'type=venue&search=gone@people.dev'));
    }

    public function test_an_account_is_slowed_down_and_nobody_else_is(): void
    {
        // The suite's own flag switches every throttle off. The limit is the route's, on hosted and selfhost alike.
        config(['app.hosted' => false, 'app.is_testing' => false]);
        $busy = $this->createOwner();
        for ($i = 0; $i < 30; $i++) {
            $this->found($busy, 'type=venue&search=nobody@people.dev');
        }

        $this->actingAs($busy)->getJson('/search-roles?type=venue&search=nobody@people.dev')->assertStatus(429);
        $this->found($this->createOwner(), 'type=venue&search=nobody@people.dev');
    }
}
