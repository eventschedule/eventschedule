<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * PUT /api/schedules/{subdomain} (ApiScheduleController::update()), a door around UpdateSchedule
 * since S2.10 (docs/REFACTOR_PLAN.md), held as it answered before it was one: who may call it and the
 * answer each of the others gets, the twelve fields it writes, the validation it answers with
 * 422, the fields it ignores, the response it returns, and its audit entry.
 */
class ApiScheduleUpdateCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const FIELDS = [
        'name' => 'The Renamed Venue',
        'email' => 'box-office@example.org',
        'description' => 'A room for **music**.',
        'short_description' => 'A room for music',
        'timezone' => 'Europe/Berlin',
        'language_code' => 'de',
        'website' => 'https://renamed.example.org',
        'address1' => '1 Main Street',
        'city' => 'Berlin',
        'state' => 'Berlin',
        'postal_code' => '10115',
        'country_code' => 'de',
    ];

    private function keyFor(User $user): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $user->api_key = substr(hash('sha256', $raw), 0, 8);
        $user->api_key_hash = Hash::make($raw);
        $user->save();

        return ['X-API-Key' => $raw];
    }

    private function apiPut(User $user, string $subdomain, array $body)
    {
        return $this->putJson('/api/schedules/'.$subdomain, $body, $this->keyFor($user));
    }

    public function test_each_of_the_twelve_fields_is_written_and_the_schedule_is_answered(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $response = $this->apiPut($owner, $role->subdomain, self::FIELDS)->assertOk();

        $role = $role->fresh();
        foreach (self::FIELDS as $field => $value) {
            $this->assertSame($value, $role->getAttributes()[$field], $field);
        }
        $role->load('groups');
        $this->assertSame(json_decode(json_encode(['data' => $role->toApiData()]), true), $response->json());
        $this->assertSame($role->subdomain, $response->json('data.subdomain'));
        $this->assertStringContainsString("\n    ", $response->getContent(), 'pretty printed');
    }

    public function test_a_field_left_out_is_left_alone(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['city' => 'Haifa', 'website' => 'https://kept.example.org']);

        $this->apiPut($owner, $role->subdomain, ['name' => 'Only The Name'])->assertOk();

        $role = $role->fresh();
        $this->assertSame('Only The Name', $role->name);
        $this->assertSame('Haifa', $role->city);
        $this->assertSame('https://kept.example.org', $role->website);
    }

    public function test_an_empty_body_changes_nothing_and_answers_the_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $before = $role->fresh()->getAttributes();

        $this->apiPut($owner, $role->subdomain, [])->assertOk()->assertJsonPath('data.name', $role->name);

        $after = $role->fresh()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
    }

    public function test_what_it_does_not_accept_is_ignored(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['custom_css' => 'body { color: red; }']);
        $group = $role->groups()->create(['name' => 'Main Stage', 'slug' => 'main-stage']);
        $subdomain = $role->subdomain;
        $before = $role->fresh()->getAttributes();

        $this->apiPut($owner, $subdomain, [
            'subdomain' => 'taken-over',
            'new_subdomain' => 'taken-over',
            'type' => 'curator',
            'user_id' => 999999,
            'plan_type' => 'enterprise',
            'is_deleted' => true,
            'custom_domain' => 'https://evil.example.org',
            'custom_css' => 'body { display: none; }',
            'sync_direction' => 'from',
            'notification_email' => 'someone@example.org',
            'event_custom_fields' => ['new_0' => ['name' => 'Room', 'type' => 'string']],
            'event_custom_fields_submitted' => '1',
            'groups' => [],
            'groups_submitted' => '1',
            'sponsor_logos' => '[]',
            'background' => 'image',
            'show_venues_map' => '1',
        ])->assertOk();

        $after = $role->fresh()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertNotNull(Group::find($group->id), 'the sub-schedules are left alone');
        $this->assertSame($subdomain, $role->fresh()->subdomain);
    }

    public function test_the_save_is_audited_under_the_caller(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->apiPut($admin->fresh(), $role->subdomain, ['name' => 'Renamed By The Admin'])->assertOk();

        $log = AuditLog::where('action', AuditService::SCHEDULE_UPDATE)->where('model_id', $role->id)->get();
        $this->assertCount(1, $log);
        $this->assertSame($admin->id, (int) $log->first()->user_id);
    }

    public function test_the_refusals_and_their_answers(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->apiPut($owner, 'no-such-schedule', ['name' => 'X'])->assertNotFound()->assertExactJson(['error' => 'Schedule not found']);

        foreach (['follower', 'viewer'] as $level) {
            $member = $this->createOwner();
            $role->users()->attach($member->id, ['level' => $level]);
            $this->apiPut($member->fresh(), $role->subdomain, ['name' => 'X'])->assertNotFound()->assertExactJson(['error' => 'Schedule not found']);
        }

        $stranger = $this->createOwner();
        $this->apiPut($stranger, $role->subdomain, ['name' => 'X'])->assertNotFound();

        $deleted = $this->createRole($owner, 'venue');
        $deleted->forceFill(['is_deleted' => true])->save();
        $this->apiPut($owner, $deleted->subdomain, ['name' => 'X'])->assertNotFound();

        $this->assertSame($role->name, $role->fresh()->name, 'nothing was written');
    }

    /** On hosted: the API is a Pro feature, and a team belongs to Enterprise. */
    public function test_the_plan_refusals_on_hosted(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();

        $free = $this->createRole($owner, 'venue', ['plan_type' => 'free', 'plan_expires' => null]);
        $this->assertFalse($free->fresh()->isPro(), 'sanity check');
        $this->apiPut($owner, $free->subdomain, ['name' => 'X'])->assertForbidden()->assertExactJson(['error' => 'API usage is limited to Pro accounts']);

        $pro = $this->createRole($owner, 'venue', ['plan_type' => 'pro']);
        $this->assertTrue($pro->fresh()->isPro(), 'sanity check');
        $this->assertFalse($pro->fresh()->isEnterprise(), 'sanity check');
        $admin = $this->createOwner();
        $pro->users()->attach($admin->id, ['level' => 'admin']);
        $this->apiPut($admin->fresh(), $pro->subdomain, ['name' => 'X'])->assertForbidden()->assertExactJson(['error' => 'Unauthorized']);

        $this->apiPut($owner, $pro->subdomain, ['name' => 'Renamed On Pro'])->assertOk();
        $this->assertSame('Renamed On Pro', $pro->fresh()->name);
        $this->assertNotSame('X', $free->fresh()->name);
    }

    public function test_validation_answers_422_with_the_fields_at_fault(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        foreach ([
            ['name' => ''],
            ['email' => 'not-an-email'],
            ['timezone' => 'Mars/Olympus'],
            ['language_code' => 'xx'],
            ['short_description' => str_repeat('a', 201)],
            ['postal_code' => str_repeat('1', 21)],
        ] as $body) {
            $field = array_key_first($body);
            $this->apiPut($owner, $role->subdomain, $body)
                ->assertStatus(422)
                ->assertJsonPath('error', 'Validation failed')
                ->assertJsonStructure(['error', 'errors' => [$field]]);
        }

        $this->assertSame($role->name, $role->fresh()->name, 'nothing was written');
    }

    public function test_an_old_timezone_name_is_stored_by_its_current_name(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->apiPut($owner, $role->subdomain, ['timezone' => 'Asia/Calcutta'])->assertOk();

        $this->assertSame('Asia/Kolkata', $role->fresh()->timezone);
    }

    public function test_a_member_saving_leaves_their_own_settings_as_they_were(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $pivot = RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->first();
        $before = $pivot->getAttributes();

        $this->apiPut($owner, $role->subdomain, ['name' => 'Renamed'])->assertOk();

        $after = RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->first()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
    }

    /**
     * The demo account's timezone and language are held over the API as on the schedule form
     * (ScheduleSaveGuard). Until the API became a door around UpdateSchedule (S2.10, 2026-11-30)
     * it asked nothing of the guard, and the demo account changed both here.
     */
    public function test_the_demo_account_cannot_change_its_timezone_or_language_over_the_api(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'venue', ['timezone' => 'America/New_York', 'language_code' => 'en']);

        $this->apiPut($demo, $role->subdomain, ['timezone' => 'Europe/Berlin', 'language_code' => 'de', 'name' => 'Demo Renamed'])->assertOk();

        $role = $role->fresh();
        $this->assertSame('America/New_York', $role->timezone);
        $this->assertSame('en', $role->language_code);
        $this->assertSame('Demo Renamed', $role->name, 'the other fields still save');
    }
}
