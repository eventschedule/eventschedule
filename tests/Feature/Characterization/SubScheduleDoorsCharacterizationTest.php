<?php

namespace Tests\Feature\Characterization;

use App\Models\Group;
use App\Models\Role;
use App\Models\TranslationGlossaryEntry;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Translation\TranslationGlossary;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The doors that write a sub-schedule: the schedule's settings (SaveSubSchedules) and the API
 * (ApiGroupController). A new schedule's own (CreateSchedule) is held by
 * ScheduleCreateDoorsCharacterizationTest. They share App\Actions\Schedules\SaveSubSchedule.
 *
 * What differs by design: over the API a new name gives a new address, as the developer guide says;
 * in the settings the address is a field of its own and stays until it is changed there.
 */
class SubScheduleDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    /** @var list<string> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        TranslationGlossary::forget();
        config(['app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'curator', ['language_code' => 'es', 'translation_language_code' => 'en']);
        $this->translator(['Música' => 'Music', 'Teatro' => 'Theatre', 'Cine' => 'Cinema']);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        TranslationGlossary::forget();
        parent::tearDown();
    }

    /** @param  array<string, string>|null  $words  null when the translator cannot be reached */
    private function translator(?array $words): void
    {
        GeminiClient::fakeResponses(function ($prompt) use ($words) {
            $this->asked[] = $prompt;

            return $words === null ? null : [$words];
        });
    }

    private function api(string $method, array $data = [], ?Group $group = null, ?User $as = null): TestResponse
    {
        $user = $as ?? $this->owner;
        $raw = 'testapikey_'.Str::random(24);
        $user->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();

        return $this->json($method, '/api/schedules/'.$this->role->subdomain.'/groups'.($group ? '/'.UrlUtils::encodeId($group->id) : ''), $data, ['X-API-Key' => $raw]);
    }

    private function saveSettings(array $groups): TestResponse
    {
        return $this->actingAs($this->owner)->from(route('role.edit', ['subdomain' => $this->role->subdomain]))
            ->put(route('role.update', ['subdomain' => $this->role->subdomain]), [
                'name' => $this->role->name, 'email' => $this->role->email, 'timezone' => $this->role->timezone,
                'language_code' => 'es', 'translation_enabled' => '1', 'translation_language_code' => 'en',
                'new_subdomain' => $this->role->subdomain, 'groups_submitted' => '1', 'groups' => $groups,
            ]);
    }

    /** @return list<array{0: string, 1: ?string, 2: string, 3: ?string}> each sub-schedule's name, translated name, address and colour */
    private function rows(): array
    {
        return $this->role->groups()->orderBy('id')->get()->map(fn (Group $group) => [$group->name, $group->name_en, $group->slug, $group->color])->all();
    }

    public function test_the_api_makes_one(): void
    {
        $response = $this->api('POST', ['name' => 'Música', 'color' => '#FF5733'])->assertCreated();

        $group = $this->role->groups()->sole();
        $response->assertExactJson(['data' => ['id' => UrlUtils::encodeId($group->id), 'name' => 'Música', 'slug' => 'music', 'color' => '#FF5733']]);
        $this->assertSame([['Música', 'Music', 'music', '#FF5733']], $this->rows());
        $this->assertCount(1, $this->asked);

        // No colour, and a translator that does not answer.
        $this->translator(null);
        $this->api('POST', ['name' => 'Teatro'])->assertCreated()->assertJsonPath('data.slug', 'teatro');
        $this->assertSame(['Teatro', null, 'teatro', null], $this->rows()[1]);

        // A schedule that offers no second language asks for none.
        $this->asked = [];
        $this->role->forceFill(['translation_language_code' => 'es'])->save();
        $this->api('POST', ['name' => 'Cine'])->assertCreated()->assertJsonPath('data.slug', 'cine');
        $this->assertSame([], $this->asked);
    }

    public function test_the_api_renames_one_and_its_address_with_it(): void
    {
        $group = $this->createGroup($this->role, ['name' => 'Música', 'name_en' => 'Music', 'slug' => 'music', 'color' => '#111111']);

        $this->api('PUT', ['name' => 'Teatro'], $group)->assertOk()
            ->assertExactJson(['data' => ['id' => UrlUtils::encodeId($group->id), 'name' => 'Teatro', 'slug' => 'theatre', 'color' => '#111111']]);
        $this->assertSame([['Teatro', 'Theatre', 'theatre', '#111111']], $this->rows());

        // The colour alone, and taken off.
        $this->asked = [];
        $this->api('PUT', ['color' => '#222222'], $group)->assertOk()->assertJsonPath('data.color', '#222222');
        $this->api('PUT', ['color' => null], $group)->assertOk();
        $this->assertSame([['Teatro', 'Theatre', 'theatre', null]], $this->rows());
        $this->assertSame([], $this->asked);
    }

    /** Until 2026-12-29 the old name's translation stayed, and the new address was made from it. */
    public function test_a_new_name_does_not_keep_the_old_names_translation(): void
    {
        $group = $this->createGroup($this->role, ['name' => 'Música', 'name_en' => 'Music', 'slug' => 'music']);
        $this->translator(null);

        $this->api('PUT', ['name' => 'Teatro'], $group)->assertOk()->assertJsonPath('data.slug', 'teatro');

        $this->assertSame([['Teatro', null, 'teatro', null]], $this->rows());
    }

    /** Until 2026-12-29 sending the name it already has made the address anew, over one the owner had chosen. */
    public function test_the_same_name_sent_again_changes_nothing_else(): void
    {
        $group = $this->createGroup($this->role, ['name' => 'Música', 'name_en' => 'Live music', 'slug' => 'on-stage']);

        $this->api('PUT', ['name' => 'Música', 'color' => '#333333'], $group)->assertOk()->assertJsonPath('data.slug', 'on-stage');

        $this->assertSame([['Música', 'Live music', 'on-stage', '#333333']], $this->rows());
        $this->assertSame([], $this->asked);
    }

    /** Until 2026-12-29 an empty name was a 500. */
    public function test_the_api_refuses_a_name_that_is_none(): void
    {
        $group = $this->createGroup($this->role, ['name' => 'Música', 'slug' => 'musica']);

        foreach ([['name' => null], ['name' => ''], ['name' => '   '], ['name' => str_repeat('a', 256)], ['name' => ['x']]] as $data) {
            $this->api('PUT', $data, $group)->assertStatus(422)->assertJsonPath('error', 'Validation failed')->assertJsonStructure(['errors' => ['name']]);
            $this->api('POST', $data)->assertStatus(422)->assertJsonPath('error', 'Validation failed')->assertJsonStructure(['errors' => ['name']]);
        }
        $this->api('POST')->assertStatus(422)->assertJsonStructure(['errors' => ['name']]);
        // The column holds seven characters, and until 2026-12-29 fifty were let through to it.
        $this->api('PUT', ['color' => '#FF5733AA'], $group)->assertStatus(422)->assertJsonStructure(['errors' => ['color']]);
        $this->api('POST', ['name' => 'Teatro', 'color' => '#FF5733AA'])->assertStatus(422)->assertJsonStructure(['errors' => ['color']]);

        $this->assertSame([['Música', null, 'musica', null]], $this->rows());
    }

    public function test_the_api_deletes_one(): void
    {
        $group = $this->createGroup($this->role, ['name' => 'Música', 'slug' => 'musica']);

        $this->api('DELETE', [], $group)->assertOk()->assertExactJson(['data' => ['message' => 'Sub-schedule deleted successfully']]);
        $this->assertSame([], $this->rows());
        $this->api('DELETE', [], $group)->assertNotFound()->assertExactJson(['error' => 'Sub-schedule not found']);
    }

    public function test_who_the_api_answers(): void
    {
        $group = $this->createGroup($this->role, ['name' => 'Música', 'slug' => 'musica']);
        $elsewhere = $this->createGroup($this->createRole($this->owner, 'venue'), ['name' => 'Other', 'slug' => 'other']);
        $calls = [['GET', null], ['POST', null], ['PUT', $group], ['DELETE', $group]];

        foreach (['PUT', 'DELETE'] as $method) {
            $this->api($method, ['name' => 'Mine now'], $elsewhere)->assertNotFound()->assertExactJson(['error' => 'Sub-schedule not found']);
        }

        // A stranger, and somebody who only reads the schedule.
        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);
        foreach ([$this->createOwner(), $viewer] as $user) {
            foreach ($calls as [$method, $on]) {
                $this->api($method, ['name' => 'Teatro'], $on, $user)->assertNotFound()->assertExactJson(['error' => 'Schedule not found']);
            }
        }

        // An admin of a schedule whose plan has no team, then its owner on the free plan.
        $admin = $this->createOwner();
        $this->role->users()->attach($admin->id, ['level' => 'admin']);
        Role::whereKey($this->role->id)->update(['plan_type' => 'free', 'plan_expires' => now()->subDay()->format('Y-m-d'), 'trial_ends_at' => null]);
        foreach ($calls as [$method, $on]) {
            $this->api($method, ['name' => 'Teatro'], $on, $admin)->assertForbidden()->assertExactJson(['error' => 'Unauthorized']);
            $this->api($method, ['name' => 'Teatro'], $on)->assertForbidden()->assertExactJson(['error' => 'API usage is limited to Pro accounts']);
        }

        Role::whereKey($this->role->id)->update(['is_deleted' => true]);
        $this->api('GET')->assertNotFound()->assertExactJson(['error' => 'Schedule not found']);
        $this->assertSame([['Música', null, 'musica', null]], $this->rows());
    }

    public function test_the_settings_make_change_and_remove_them(): void
    {
        $kept = $this->createGroup($this->role, ['name' => 'Música', 'name_en' => 'Music', 'slug' => 'music']);
        $gone = $this->createGroup($this->role, ['name' => 'Viejo', 'slug' => 'viejo']);

        $this->saveSettings([
            // Renamed: its address and its typed second name are fields of their own, and stay.
            $kept->id => ['name' => 'Conciertos', 'name_en' => 'Music', 'slug' => 'music', 'color' => '#111111'],
            'new_0' => ['name' => 'Teatro', 'name_en' => '', 'color' => ''],
            'new_1' => ['name' => 'Cine', 'name_en' => 'The movies', 'color' => '#222222', 'slug' => 'Our Movies!'],
            'new_2' => ['name' => ''],
        ])->assertSessionHasNoErrors();

        $this->assertSame([
            ['Conciertos', 'Music', 'music', '#111111'],
            ['Teatro', 'Theatre', 'theatre', null],
            ['Cine', 'The movies', 'our-movies', '#222222'],
        ], $this->rows());
        $this->assertNull($gone->fresh());
        $this->assertCount(1, $this->asked, 'the names that had none are asked about at once');
        $this->assertStringNotContainsString('Cine', $this->asked[0]);
        $this->assertStringNotContainsString('Conciertos', $this->asked[0]);

        // The second name left empty on one that has it: kept, as before.
        $this->saveSettings([$kept->id => ['name' => 'Conciertos', 'name_en' => '', 'slug' => 'music']])->assertSessionHasNoErrors();
        $this->assertSame([['Conciertos', 'Music', 'music', null]], $this->rows());
        $this->assertCount(1, $this->asked, 'nothing new to ask about');

        // Its address emptied: made anew, from the second name first.
        $this->role->groups()->update(['slug' => 'on-stage']);
        $this->saveSettings([$kept->id => ['name' => 'Conciertos', 'slug' => '']])->assertSessionHasNoErrors();
        $this->assertSame([['Conciertos', 'Music', 'music', null]], $this->rows());
    }

    /**
     * An English page shows no field for the second name, so a rename there sends none. Until
     * 2026-12-29 the old name's translation stayed beside the new name.
     */
    public function test_a_name_changed_in_the_settings_is_translated_again(): void
    {
        $kept = $this->createGroup($this->role, ['name' => 'Música', 'name_en' => 'Music', 'slug' => 'music']);

        $this->saveSettings([$kept->id => ['name' => 'Teatro', 'slug' => 'music'], 'new_0' => ['name' => 'Cine']])->assertSessionHasNoErrors();
        $this->assertSame([['Teatro', 'Theatre', 'music', null], ['Cine', 'Cinema', 'cinema', null]], $this->rows());
        $this->assertCount(1, $this->asked);

        // The address emptied: made from the name again. And a translator that does not answer is
        // asked once for the list, not again for each name.
        $this->translator(null);
        $this->asked = [];
        $this->saveSettings([$kept->id => ['name' => 'Música', 'slug' => ''], 'new_0' => ['name' => 'Danza']])->assertSessionHasNoErrors();
        $this->assertSame([['Música', null, 'musica', null], ['Danza', null, 'danza', null]], $this->rows());
        $this->assertCount(1, $this->asked);
    }

    public function test_the_schedules_glossary_goes_with_the_question(): void
    {
        TranslationGlossaryEntry::create(['role_id' => $this->role->id, 'term' => 'Teatro', 'translation' => 'Playhouse', 'position' => 0]);

        $this->api('POST', ['name' => 'Teatro'])->assertCreated();
        $this->saveSettings(['new_0' => ['name' => 'Teatro']])->assertSessionHasNoErrors();

        $this->assertCount(2, $this->asked);
        foreach ($this->asked as $prompt) {
            $this->assertStringContainsString('Playhouse', $prompt);
        }
    }

    public function test_the_settings_never_touch_another_schedules(): void
    {
        $elsewhere = $this->createGroup($this->createRole($this->createOwner(), 'venue'), ['name' => 'Other', 'slug' => 'other']);

        $this->saveSettings([$elsewhere->id => ['name' => 'Teatro', 'slug' => 'taken']])->assertSessionHasNoErrors();

        $this->assertSame(['Other', 'other'], [$elsewhere->fresh()->name, $elsewhere->fresh()->slug]);
        $this->assertSame('Teatro', $this->role->groups()->sole()->name);
    }

    /** Until 2026-12-29 each was a 500. */
    public function test_the_settings_refuse_what_the_columns_cannot_hold(): void
    {
        $long = str_repeat('a', 256);

        foreach (['name' => $long, 'name_en' => $long, 'slug' => $long, 'color' => '#FF5733AA'] as $field => $value) {
            $this->saveSettings(['new_0' => [$field => $value] + ['name' => 'Teatro']])
                ->assertRedirect(route('role.edit', ['subdomain' => $this->role->subdomain]))
                ->assertSessionHasErrors('groups.new_0.'.$field);
        }
        $this->assertSame([], $this->rows());

        // Said on the page, in the pane the list is in.
        $message = session('errors')->first('groups.new_0.color');
        $this->get(route('role.edit', ['subdomain' => $this->role->subdomain]))->assertOk()->assertSeeInOrder(['id="group-items"', $message]);
    }
}
