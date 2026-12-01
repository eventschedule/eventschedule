<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Remove button beside an event's flyer and agenda picture (EventController::deleteImage()),
 * pinned before its two copies of "delete the stored file, clear the column, save" become
 * App\Actions\Media\RemovePicture (docs/REFACTOR_PLAN.md, lane 13): which file goes, which column
 * is cleared and nothing else, the two answers (JSON for the page's script, a redirect to the
 * event's form otherwise), the refusal, and the two separate checks, which a JSON `true` passes
 * both of.
 */
class EventDeleteImageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
    }

    private function stored(string $name): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$name : $name;
    }

    /** @return array{0: Role, 1: Event} */
    private function eventWithPictures(User $owner): array
    {
        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role, [
            'flyer_image_url' => 'f_one.png',
            'agenda_image_url' => 'a_one.png',
        ]);

        foreach (['f_one.png', 'a_one.png'] as $file) {
            Storage::put($this->stored($file), 'x');
        }

        return [$role, $event];
    }

    private function url(Role $role, Event $event, mixed $type = null): string
    {
        $params = ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)];
        if ($type !== null) {
            $params['image_type'] = $type;
        }

        return route('event.delete_image', $params);
    }

    public static function types(): array
    {
        return [
            'flyer' => ['flyer', 'flyer_image_url', 'f_one.png', 'agenda_image_url', 'a_one.png'],
            'agenda' => ['agenda', 'agenda_image_url', 'a_one.png', 'flyer_image_url', 'f_one.png'],
        ];
    }

    #[DataProvider('types')]
    public function test_one_picture_goes_and_the_other_stays(string $type, string $column, string $file, string $otherColumn, string $otherFile): void
    {
        $owner = $this->createOwner();
        [$role, $event] = $this->eventWithPictures($owner);

        $this->actingAs($owner)
            ->deleteJson($this->url($role, $event, $type))
            ->assertOk()
            ->assertExactJson(['message' => __('messages.deleted_image')]);

        Storage::assertMissing($this->stored($file));
        Storage::assertExists($this->stored($otherFile));
        $fresh = $event->fresh();
        $this->assertNull($fresh->getRawOriginal($column));
        $this->assertSame($otherFile, $fresh->getRawOriginal($otherColumn));
    }

    public function test_a_page_request_is_sent_back_to_the_events_form(): void
    {
        $owner = $this->createOwner();
        [$role, $event] = $this->eventWithPictures($owner);
        $hash = UrlUtils::encodeId($event->id);

        $this->actingAs($owner)
            ->delete($this->url($role, $event, 'agenda'))
            ->assertRedirect(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => $hash]))
            ->assertSessionHas('message', __('messages.deleted_image'));

        $this->assertNull($event->fresh()->getRawOriginal('agenda_image_url'));
        $this->assertSame('f_one.png', $event->fresh()->getRawOriginal('flyer_image_url'));
    }

    public function test_an_unknown_type_or_an_empty_column_changes_nothing_and_still_answers(): void
    {
        $owner = $this->createOwner();
        [$role, $event] = $this->eventWithPictures($owner);
        Event::where('id', $event->id)->update(['agenda_image_url' => null]);
        $stamp = $event->fresh()->updated_at;
        $this->travel(5)->minutes();

        foreach (['profile', 'agenda', ''] as $type) {
            $this->actingAs($owner)
                ->deleteJson($this->url($role, $event, $type))
                ->assertOk()
                ->assertExactJson(['message' => __('messages.deleted_image')]);
        }

        $this->actingAs($owner)->deleteJson($this->url($role, $event))->assertOk();

        $fresh = $event->fresh();
        $this->assertEquals($stamp, $fresh->updated_at, 'nothing was saved');
        $this->assertSame('f_one.png', $fresh->getRawOriginal('flyer_image_url'));
        Storage::assertExists($this->stored('f_one.png'));
        Storage::assertExists($this->stored('a_one.png'));
    }

    public function test_a_json_true_passes_both_checks_and_removes_both_pictures(): void
    {
        $owner = $this->createOwner();
        [$role, $event] = $this->eventWithPictures($owner);

        $this->actingAs($owner)
            ->deleteJson(route('event.delete_image', ['subdomain' => $role->subdomain]), [
                'hash' => UrlUtils::encodeId($event->id),
                'image_type' => true,
            ])
            ->assertOk();

        Storage::assertMissing($this->stored('f_one.png'));
        Storage::assertMissing($this->stored('a_one.png'));
        $fresh = $event->fresh();
        $this->assertNull($fresh->getRawOriginal('flyer_image_url'));
        $this->assertNull($fresh->getRawOriginal('agenda_image_url'));
    }

    public function test_a_member_who_may_not_edit_is_sent_back_with_an_error(): void
    {
        $owner = $this->createOwner();
        [$role, $event] = $this->eventWithPictures($owner);
        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->actingAs($viewer)
            ->from('/somewhere')
            ->delete($this->url($role, $event, 'flyer'))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.not_authorized'));

        Storage::assertExists($this->stored('f_one.png'));
        $this->assertSame('f_one.png', $event->fresh()->getRawOriginal('flyer_image_url'));
    }

    public function test_an_admin_member_may(): void
    {
        $owner = $this->createOwner();
        [$role, $event] = $this->eventWithPictures($owner);
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->actingAs($admin)
            ->deleteJson($this->url($role, $event, 'flyer'))
            ->assertOk();

        Storage::assertMissing($this->stored('f_one.png'));
        $this->assertNull($event->fresh()->getRawOriginal('flyer_image_url'));
    }

    public function test_an_unknown_event_is_404(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->actingAs($owner)
            ->deleteJson(route('event.delete_image', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId(999999), 'image_type' => 'flyer']))
            ->assertNotFound();
    }
}
