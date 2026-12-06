<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the "Submit your event" and import request pages write (EventSubmissionController::
 * guestImport() and its account path), beyond what GuestSubmitProtectionTest, TwoFactorDoorsTest,
 * GuestSubmitPageTest and the rest hold, before the part after the sign-in becomes
 * App\Actions\Events\SubmitEventRequest (docs/REFACTOR_PLAN.md, Stage 4 for events). Breaks
 * planted there that those files missed are each caught here.
 *
 * Where the schedule requires an account: the schedule picked to post as, the one made for a
 * submitter who has none (in the curator's timezone) or refused at fifty, the follow and its
 * consent flag, the curator's sub-schedule (and only its own), the posting schedule's own
 * curators, the flyer, a failed save, and what the answer lists. Where it does not: its default
 * curators, the flyer, the session, and the status read from this schedule's own row. At the door:
 * the demo account, a required sub-schedule that is not this one's, an optional account that
 * names an address with an account, and a blocked account's password.
 *
 * One plant is not caught: reading the status from the event's first schedule row instead of this
 * schedule's. saveEvent() attaches this schedule's row first, so the two agree in every fixture
 * built here (the venue case below pins the answer anyway).
 */
class EventRequestSubmitCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/temp/char_flyer_*')) ?: [] as $left) {
            @unlink($left);
        }

        parent::tearDown();
    }

    private function curator(array $attrs = []): Role
    {
        return $this->createCurator($this->createOwner(), $attrs + [
            'accept_requests' => true,
            'require_account' => true,
            'require_approval' => true,
            'timezone' => 'Asia/Tokyo',
            'country_code' => 'jp',
        ]);
    }

    private function body(array $over = []): array
    {
        return $over + [
            'name' => 'Jazz Night',
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00',
            'duration' => 2,
            'ticket_currency_code' => 'USD',
            'coupon_discount_type' => Event::DEFAULT_COUPON_DISCOUNT_TYPE,
            'custom_field_values' => [],
            'website' => '',
        ];
    }

    private function submit(Role $role, array $over = [])
    {
        return $this->postJson(route('event.guest_import.store', ['subdomain' => $role->subdomain]), $this->body($over));
    }

    /** A temp flyer the page's reader left behind, and the disk it is copied to. */
    private function flyer(): string
    {
        Storage::fake(config('filesystems.default'));
        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = 'char_flyer_'.uniqid().'.png';
        file_put_contents($dir.'/'.$name, 'png-bytes');

        return $name;
    }

    // ---- where the schedule requires an account ---------------------------------------------------

    public function test_a_signed_in_submitter_posts_as_the_schedule_they_pick_and_the_answer_lists_theirs(): void
    {
        $curator = $this->curator();
        $user = $this->createOwner();
        $first = $this->createRole($user, 'talent', ['name' => 'First Act']);
        $second = $this->createRole($user, 'talent', ['name' => 'Second Act']);

        $response = $this->actingAs($user)->submit($curator, ['selected_talent_id' => UrlUtils::encodeId($second->id)])->assertOk();

        $event = Event::where('name', 'Jazz Night')->sole();
        $this->assertSame($second->id, $event->creator_role_id);
        $response->assertJsonPath('posted_as', UrlUtils::encodeId($second->id));
        $this->assertEqualsCanonicalizing(
            [['id' => UrlUtils::encodeId($first->id), 'name' => 'First Act'], ['id' => UrlUtils::encodeId($second->id), 'name' => 'Second Act']],
            $response->json('talents')
        );
    }

    public function test_a_submitter_with_no_schedule_gets_one_in_the_curators_timezone_and_follows_the_curator(): void
    {
        $curator = $this->curator();
        $user = $this->createOwner();
        $user->forceFill(['follow_consent_dismissed' => false])->save();

        $this->actingAs($user)->submit($curator, ['schedule_name' => 'Night Owls'])->assertOk();

        $talent = Role::where('name', 'Night Owls')->sole();
        $this->assertSame('Asia/Tokyo', $talent->timezone);
        $this->assertTrue($user->roles()->where('roles.id', $curator->id)->wherePivot('level', 'follower')->exists());
        $this->assertTrue((bool) $user->fresh()->follow_consent_dismissed);
    }

    public function test_on_hosted_a_submitter_who_owns_fifty_schedules_and_no_act_is_refused_after_the_sign_in(): void
    {
        $curator = $this->curator();
        $user = $this->createOwner();
        for ($i = 0; $i < 50; $i++) {
            $this->createRole($user, 'venue');
        }
        config(['app.hosted' => true]);

        $this->actingAs($user)->submit($curator)
            ->assertStatus(422)
            ->assertExactJson(['message' => __('messages.schedule_limit')]);

        $this->assertSame(0, Event::where('name', 'Jazz Night')->count());
    }

    public function test_the_curators_own_sub_schedule_is_kept_and_another_schedules_is_not(): void
    {
        $curator = $this->curator();
        $group = Group::forceCreate(['role_id' => $curator->id, 'name' => 'Main Stage', 'slug' => 'main-stage']);
        $elsewhere = Group::forceCreate(['role_id' => $this->createCurator($this->createOwner())->id, 'name' => 'Other', 'slug' => 'other']);
        $user = $this->createOwner();
        $this->createRole($user, 'talent');

        $this->actingAs($user)->submit($curator, ['curator_group_id' => UrlUtils::encodeId($group->id)])->assertOk();
        $this->actingAs($user)->submit($curator, ['name' => 'Second Night', 'curator_group_id' => UrlUtils::encodeId($elsewhere->id)])->assertOk();

        $this->assertSame($group->id, Event::where('name', 'Jazz Night')->sole()->roles()->where('roles.id', $curator->id)->first()->pivot->group_id);
        $this->assertNull(Event::where('name', 'Second Night')->sole()->roles()->where('roles.id', $curator->id)->first()->pivot->group_id);
    }

    public function test_a_required_sub_schedule_must_be_the_curators_own(): void
    {
        $curator = $this->curator(['import_config' => ['required_fields' => ['group_id' => true]]]);
        Group::forceCreate(['role_id' => $curator->id, 'name' => 'Main Stage', 'slug' => 'main-stage']);
        $elsewhere = Group::forceCreate(['role_id' => $this->createCurator($this->createOwner())->id, 'name' => 'Other', 'slug' => 'other']);
        $user = $this->createOwner();

        $this->actingAs($user)->submit($curator, ['curator_group_id' => UrlUtils::encodeId($elsewhere->id)])
            ->assertStatus(422)->assertJsonValidationErrors('curator_group_id');

        $this->assertSame(0, Event::count());
    }

    public function test_the_posting_schedules_own_curators_get_the_event_too(): void
    {
        $curator = $this->curator();
        $own = $this->createCurator($this->createOwner(), ['accept_requests' => true]);
        $user = $this->createOwner();
        $this->createRole($user, 'talent', ['default_curator_ids' => [$own->id]]);

        $this->actingAs($user)->submit($curator)->assertOk();

        $this->assertTrue(Event::where('name', 'Jazz Night')->sole()->roles()->where('roles.id', $own->id)->exists());
    }

    public function test_the_flyer_the_page_read_becomes_the_events_on_both_paths(): void
    {
        $curator = $this->curator();
        $user = $this->createOwner();
        $this->createRole($user, 'talent');
        $this->actingAs($user)->submit($curator, ['social_image' => $this->flyer()])->assertOk();
        $this->assertNotNull(Event::where('name', 'Jazz Night')->sole()->getRawOriginal('flyer_image_url'));

        $open = $this->curator(['require_account' => false]);
        $this->actingAs($user)->submit($open, ['name' => 'Open Night', 'social_image' => $this->flyer()])->assertOk();
        $this->assertNotNull(Event::where('name', 'Open Night')->sole()->getRawOriginal('flyer_image_url'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function flyerDisks(): array
    {
        return [
            'local' => ['local', 'public/'],
            's3' => ['s3', ''],
        ];
    }

    #[DataProvider('flyerDisks')]
    public function test_the_flyer_is_copied_to_where_the_default_disk_keeps_stored_files(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        $curator = $this->curator();
        $user = $this->createOwner();
        $this->createRole($user, 'talent');

        $this->actingAs($user)->submit($curator, ['social_image' => $this->flyer()])->assertOk();

        $file = Event::where('name', 'Jazz Night')->sole()->getRawOriginal('flyer_image_url');
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', $file);
        $this->assertSame('png-bytes', Storage::get($prefix.$file));
    }

    public function test_a_save_that_fails_in_the_database_answers_500_and_keeps_the_account(): void
    {
        $curator = $this->curator();
        $user = $this->createOwner();
        $this->createRole($user, 'talent');
        // The database refuses the event row, whichever way the save writes it.
        Event::creating(fn () => throw new QueryException('mysql', 'insert into events', [], new \Exception('refused')));

        $this->actingAs($user)->submit($curator)
            ->assertStatus(500)
            ->assertExactJson(['message' => __('messages.error_saving_event')]);

        $this->assertNotNull(User::find($user->id));
    }

    public function test_the_demo_account_cannot_post_to_a_schedule_that_requires_an_account(): void
    {
        $curator = $this->curator();
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);

        $this->actingAs($demo)->submit($curator)
            ->assertStatus(403)
            ->assertExactJson(['message' => __('messages.not_authorized')]);

        $this->assertSame(0, Event::count());
    }

    public function test_a_blocked_accounts_password_does_not_sign_it_in(): void
    {
        $curator = $this->curator();
        $blocked = User::factory()->create(['email' => 'blocked.person@gmail.com', 'password' => bcrypt('password123'), 'email_verified_at' => now()]);
        $blocked->forceFill(['blocked_at' => now()])->save();

        $this->submit($curator, ['account_mode' => 'login', 'account_email' => 'blocked.person@gmail.com', 'account_password' => 'password123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('account_password');

        $this->assertGuest();
        $this->assertSame(0, Event::count());
    }

    // ---- where the schedule does not -------------------------------------------------------------

    public function test_a_request_reaches_the_schedules_default_curators_and_clears_the_session(): void
    {
        $other = $this->createCurator($this->createOwner(), ['accept_requests' => true]);
        $open = $this->curator(['require_account' => false, 'default_curator_ids' => [$other->id]]);

        $this->withSession(['pending_request' => $open->subdomain, 'pending_request_allow_guest' => true, 'pending_request_form' => 'submit'])
            ->submit($open)
            ->assertOk()
            ->assertSessionMissing(['pending_request', 'pending_request_allow_guest', 'pending_request_form']);

        $this->assertTrue(Event::where('name', 'Jazz Night')->sole()->roles()->where('roles.id', $other->id)->exists());
    }

    public function test_a_default_curator_accepts_on_its_own_rule_for_whoever_is_signed_in(): void
    {
        $member = $this->createOwner();
        $other = $this->createCurator($member, ['accept_requests' => true, 'require_approval' => true]);
        $open = $this->curator(['require_account' => false, 'default_curator_ids' => [$other->id]]);

        // The default curator's own owner sends it: that curator lists it at once, this schedule waits.
        $this->actingAs($member)->submit($open)->assertOk();

        $event = Event::where('name', 'Jazz Night')->sole();
        $this->assertSame(1, (int) $event->roles()->where('roles.id', $other->id)->first()->pivot->is_accepted);
    }

    public function test_the_status_is_this_schedules_answer_whatever_the_venue_says(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['name' => 'The Blue Room', 'accept_requests' => true, 'require_approval' => false]);
        $open = $this->curator(['require_account' => false]);

        $this->actingAs($owner)->submit($open, ['venue_id' => UrlUtils::encodeId($venue->id)])
            ->assertOk()
            ->assertJsonPath('event.status', 'pending');
    }

    public function test_an_optional_account_cannot_take_an_address_that_has_one(): void
    {
        $open = $this->curator(['require_account' => false]);
        User::factory()->create(['email' => 'taken@gmail.com']);

        $this->submit($open, ['create_account' => true, 'name' => 'Jazz Night', 'email' => 'taken@gmail.com', 'password' => 'password123', 'account_name' => 'Sam', 'account_email' => 'taken@gmail.com', 'account_password' => 'password123', 'terms' => true])
            ->assertStatus(422)
            ->assertJsonValidationErrors('account_email');

        $this->assertSame(0, Event::count());
    }
}
