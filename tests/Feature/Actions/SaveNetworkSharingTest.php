<?php

namespace Tests\Feature\Actions;

use App\Actions\Admin\SaveNetworkSharing;
use App\Actions\Admin\SaveNetworkSharingInput;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * SaveNetworkSharing on its own, without a door: what switching sharing on, keeping it on and
 * switching it off stores, sends and reports, that it lists only the ticked schedules the card
 * offered, and that listing them asks the same queries however many there are. The door's words
 * are held by FederationSettingsCardTest and AdminSettingsPageCharacterizationTest.
 */
class SaveNetworkSharingTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const REGISTER = 'https://eventschedule.com/api/federation/register';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.is_nexus' => false]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['status' => 'pending', 'registered' => true], 201)]);
        $this->admin = $this->createOwner(true);
        $this->actingAs($this->admin);
    }

    private function input(bool $enabled, mixed $email = null, ?array $list = [], bool $demoMode = false): SaveNetworkSharingInput
    {
        return new SaveNetworkSharingInput(admin: $this->admin, enabled: $enabled, contactEmail: $email, listSchedules: $list, demoMode: $demoMode);
    }

    private function schedule(User $owner, string $name): Role
    {
        $role = $this->createRole($owner, 'venue', ['name' => $name]);
        $this->createEvent($role, ['name' => $name.' Night', 'flyer_image_url' => 'flyer.jpg', 'creator_role_id' => $role->id]);

        return $role;
    }

    public function test_switching_on_stores_the_choice_introduces_the_install_and_reports_it(): void
    {
        Setting::set('federation_withdraw_pending', '1');

        $saved = app(SaveNetworkSharing::class)->handle($this->input(true, ' ops@operator.test '));

        $this->assertSame('1', Setting::get('federation_enabled'));
        $this->assertSame(' ops@operator.test ', Setting::get('federation_contact_email'));
        $this->assertNull(Setting::get('federation_withdraw_pending'));
        Http::assertSent(fn ($request) => $request->url() === self::REGISTER);
        $this->assertFalse($saved->wasEnabled);
        $this->assertTrue($saved->nowEnabled);
        $this->assertSame('ops@operator.test', $saved->newEmail);
        $this->assertTrue($saved->listed->isEmpty());
    }

    public function test_switching_off_clears_the_switch_and_lists_nothing(): void
    {
        Setting::set('federation_enabled', '1');
        $mine = $this->schedule($this->admin, 'Harbour Hall');

        $saved = app(SaveNetworkSharing::class)->handle($this->input(false, null, [UrlUtils::encodeId($mine->id)]));

        $this->assertNull(Setting::get('federation_enabled'));
        $this->assertTrue($saved->wasEnabled);
        $this->assertFalse($saved->nowEnabled);
        $this->assertSame('', $saved->newEmail);
        $this->assertTrue($saved->listed->isEmpty());
        $this->assertNull($mine->fresh()->federation_enabled);
    }

    public function test_it_lists_only_the_ticked_schedules_the_card_offered(): void
    {
        $ticked = $this->schedule($this->admin, 'Harbour Hall');
        $unticked = $this->schedule($this->admin, 'Riverside Stage');
        $shared = $this->schedule($this->createOwner(), 'Shared Space');
        $shared->users()->attach($this->admin->id, ['level' => 'admin']);

        $saved = app(SaveNetworkSharing::class)->handle($this->input(true, 'ops@operator.test',
            [UrlUtils::encodeId($ticked->id), UrlUtils::encodeId($shared->id), 'not-a-hash']));

        $this->assertSame(['Harbour Hall'], $saved->listed->pluck('name')->all());
        $this->assertTrue($ticked->fresh()->federation_enabled);
        $this->assertNull($unticked->fresh()->federation_enabled);
        $this->assertNull($shared->fresh()->federation_enabled);
    }

    public function test_the_demo_account_lists_nothing(): void
    {
        $mine = $this->schedule($this->admin, 'Harbour Hall');

        $saved = app(SaveNetworkSharing::class)->handle($this->input(true, null, [UrlUtils::encodeId($mine->id)], demoMode: true));

        $this->assertTrue($saved->listed->isEmpty());
        $this->assertNull($mine->fresh()->federation_enabled);
    }

    public function test_listing_asks_the_same_queries_however_many_are_ticked(): void
    {
        Setting::set('federation_enabled', '1');
        $made = [];

        $this->assertQueriesDoNotGrow(
            function (int $schedules) use (&$made) {
                while (count($made) < $schedules) {
                    $made[] = $this->schedule($this->admin, 'Hall '.count($made));
                }
                Role::whereIn('id', collect($made)->pluck('id'))->update(['federation_enabled' => null]);
            },
            fn () => app(SaveNetworkSharing::class)->handle($this->input(true, 'ops@operator.test',
                collect($made)->map(fn ($role) => UrlUtils::encodeId($role->id))->all())),
            label: 'SaveNetworkSharing',
        );
    }
}
