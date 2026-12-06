<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Remove button beside a schedule's profile, header and background picture
 * (RoleController::deleteImage()), pinned before its three copies of "delete the stored file, clear
 * the column, save" become one (docs/REFACTOR_PLAN.md, lane 12): which file goes, which column is
 * cleared and nothing else, the two answers (JSON for the page's script, a redirect otherwise), and
 * the refusals.
 */
class ScheduleDeleteImageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const COLUMNS = [
        'profile' => 'profile_image_url',
        'header' => 'header_image_url',
        'background' => 'background_image_url',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
    }

    private function stored(string $name): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$name : $name;
    }

    private function scheduleWithPictures(User $owner): Role
    {
        $role = $this->createRole($owner, 'venue', [
            'profile_image_url' => 'p_one.png',
            'header_image_url' => 'h_one.png',
            'background_image_url' => 'b_one.png',
        ]);

        foreach (['p_one.png', 'h_one.png', 'b_one.png'] as $file) {
            Storage::put($this->stored($file), 'x');
        }

        return $role;
    }

    public static function types(): array
    {
        return [
            'profile' => ['profile', 'p_one.png'],
            'header' => ['header', 'h_one.png'],
            'background' => ['background', 'b_one.png'],
        ];
    }

    #[DataProvider('types')]
    public function test_one_picture_goes_and_the_others_stay(string $type, string $file): void
    {
        $owner = $this->createOwner();
        $role = $this->scheduleWithPictures($owner);

        $this->actingAs($owner)
            ->deleteJson(route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => $type]))
            ->assertOk()
            ->assertExactJson(['message' => __('messages.deleted_image')]);

        Storage::assertMissing($this->stored($file));
        $fresh = $role->fresh();
        foreach (self::COLUMNS as $other => $column) {
            if ($other === $type) {
                $this->assertNull($fresh->getRawOriginal($column));
            } else {
                $this->assertNotNull($fresh->getRawOriginal($column), $column);
            }
        }
        foreach (self::types() as [$otherType, $otherFile]) {
            if ($otherType !== $type) {
                Storage::assertExists($this->stored($otherFile));
            }
        }
    }

    public function test_a_page_request_is_sent_back_to_the_form(): void
    {
        $owner = $this->createOwner();
        $role = $this->scheduleWithPictures($owner);

        $this->actingAs($owner)
            ->delete(route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'header']))
            ->assertRedirect(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertSessionHas('message', __('messages.deleted_image'));

        $this->assertNull($role->fresh()->getRawOriginal('header_image_url'));
    }

    public function test_an_unknown_type_or_an_empty_column_changes_nothing_and_still_answers(): void
    {
        $owner = $this->createOwner();
        $role = $this->scheduleWithPictures($owner);
        $role->forceFill(['header_image_url' => null])->saveQuietly();
        $stamp = $role->fresh()->updated_at;
        $this->travel(5)->minutes();

        foreach (['flyer', 'header', ''] as $type) {
            $this->actingAs($owner)
                ->deleteJson(route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => $type]))
                ->assertOk();
        }

        $fresh = $role->fresh();
        $this->assertEquals($stamp, $fresh->updated_at, 'nothing was saved');
        $this->assertSame('p_one.png', $fresh->getRawOriginal('profile_image_url'));
        $this->assertSame('b_one.png', $fresh->getRawOriginal('background_image_url'));
        Storage::assertExists($this->stored('h_one.png'));
    }

    public function test_a_member_who_may_not_edit_is_refused(): void
    {
        $owner = $this->createOwner();
        $role = $this->scheduleWithPictures($owner);
        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->actingAs($viewer)
            ->deleteJson(route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'profile']))
            ->assertForbidden();

        Storage::assertExists($this->stored('p_one.png'));
        $this->assertSame('p_one.png', $role->fresh()->getRawOriginal('profile_image_url'));
    }

    public function test_an_admin_member_may(): void
    {
        $owner = $this->createOwner();
        $role = $this->scheduleWithPictures($owner);
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->actingAs($admin)
            ->deleteJson(route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'profile']))
            ->assertOk();

        Storage::assertMissing($this->stored('p_one.png'));
    }

    public function test_demo_mode_is_refused_before_the_lookup(): void
    {
        $demo = $this->createOwner();
        // Straight to the row: a changed address un-verifies the account through the model.
        DB::table('users')->where('id', $demo->id)->update(['email' => DemoService::DEMO_EMAIL]);
        $demo->refresh();

        $this->actingAs($demo)
            ->deleteJson(route('role.delete_image', ['subdomain' => 'no-such-schedule', 'image_type' => 'profile']))
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.demo_mode_restriction')]);
    }

    public function test_an_unknown_schedule_is_404(): void
    {
        $this->actingAs($this->createOwner())
            ->deleteJson(route('role.delete_image', ['subdomain' => 'no-such-schedule', 'image_type' => 'profile']))
            ->assertNotFound();
    }
}
