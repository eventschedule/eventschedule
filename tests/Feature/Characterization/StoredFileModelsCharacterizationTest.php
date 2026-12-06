<?php

namespace Tests\Feature\Characterization;

use App\Models\BoostAdVersion;
use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\FederatedEvent;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Media\ImageUtils;
use App\View\Events\EventSponsors;
use App\View\Schedules\ScheduleLook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Where the models and their hooks say a stored file is served from and which file they delete,
 * on the local disk and on another default disk, pinned before the rule moved into one class
 * (App\Services\Storage\StoredFiles, REFACTOR_PLAN.md lane 11).
 */
class StoredFileModelsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const CDN = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/';

    /**
     * Each disk the URL rule distinguishes, and what a plain stored name becomes on it.
     *
     * @return array<string, array{0: bool, 1: string, 2: \Closure(string): string}>
     */
    public static function urlDisks(): array
    {
        return [
            'local' => [false, 'local', fn (string $v) => url('/storage/'.$v)],
            'public' => [false, 'public', fn (string $v) => url('/storage/'.$v)],
            'hosted spaces' => [true, 'do_spaces', fn (string $v) => self::CDN.$v],
            'spaces off hosted' => [false, 'do_spaces', fn (string $v) => $v],
            's3' => [false, 's3', fn (string $v) => $v],
        ];
    }

    #[DataProvider('urlDisks')]
    public function test_an_events_flyer_and_agenda_pictures_are_served_by_the_disk_rule(bool $hosted, string $disk, \Closure $expect): void
    {
        config(['app.hosted' => $hosted, 'filesystems.default' => $disk]);

        $event = new Event;
        $event->setRawAttributes(['flyer_image_url' => 'flyer_abc.png', 'agenda_image_url' => 'agenda_abc.png']);
        $this->assertSame($expect('flyer_abc.png'), $event->flyer_image_url);
        $this->assertSame($expect('agenda_abc.png'), $event->agenda_image_url);

        $event->setRawAttributes(['flyer_image_url' => 'demo_flyer_jazz.jpg', 'agenda_image_url' => 'demo_agenda.jpg']);
        $this->assertSame(url('/images/demo/demo_flyer_jazz.jpg'), $event->flyer_image_url);
        $this->assertSame(url('/images/demo/demo_agenda.jpg'), $event->agenda_image_url);

        $event->setRawAttributes(['flyer_image_url' => null, 'agenda_image_url' => '']);
        $this->assertSame('', $event->flyer_image_url);
        $this->assertSame('', $event->agenda_image_url);
    }

    #[DataProvider('urlDisks')]
    public function test_the_image_helpers_follow_the_same_rule(bool $hosted, string $disk, \Closure $expect): void
    {
        config(['app.hosted' => $hosted, 'filesystems.default' => $disk]);

        $this->assertSame($expect('flyer_abc.png'), ImageUtils::storedUrl('flyer_abc.png'));
        $this->assertSame($expect('flyer_abc_w480.webp'), ImageUtils::variantUrl('flyer_abc_w480.webp'));
        $this->assertSame(url('/images/demo/demo_flyer_jazz.jpg'), ImageUtils::storedUrl('demo_flyer_jazz.jpg'));
        $this->assertSame('', ImageUtils::storedUrl(null));
        $this->assertSame($disk === 'local' ? 'public/flyer_abc.png' : 'flyer_abc.png', ImageUtils::storagePathFor('flyer_abc.png'));
    }

    #[DataProvider('deleteDisks')]
    public function test_image_data_is_saved_where_stored_files_live(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
        ob_start();
        imagepng(imagecreatetruecolor(4, 4));
        $png = ob_get_clean();

        $name = ImageUtils::saveImageData($png, 'https://example.com/picture.png', 'header_');

        $this->assertMatchesRegularExpression('/^header_[a-z0-9]{32}\.png$/', $name);
        $this->assertSame($png, Storage::get($prefix.$name));
    }

    #[DataProvider('urlDisks')]
    public function test_a_schedules_three_pictures_and_its_sponsor_logos_are_served_by_the_disk_rule(bool $hosted, string $disk, \Closure $expect): void
    {
        config(['app.hosted' => $hosted, 'filesystems.default' => $disk]);

        $role = new Role;
        $role->setRawAttributes([
            'profile_image_url' => 'profile_abc.png',
            'header_image_url' => 'header_abc.png',
            'background_image_url' => 'background_abc.png',
            'sponsor_logos' => json_encode([
                ['name' => 'A', 'logo' => 'sponsor_a.png'],
                ['name' => 'Demo', 'logo' => 'demo_sponsor.png'],
                ['name' => 'None', 'logo' => ''],
            ]),
        ]);

        $this->assertSame($expect('profile_abc.png'), $role->profile_image_url);
        $this->assertSame($expect('header_abc.png'), $role->header_image_url);
        $this->assertSame($expect('background_abc.png'), $role->background_image_url);
        $this->assertSame(
            [$expect('sponsor_a.png'), url('/images/demo/demo_sponsor.png'), ''],
            array_column((new ScheduleLook($role))->getSponsorLogos(), 'logo_url')
        );

        $role->setRawAttributes(['profile_image_url' => 'demo_p.jpg', 'header_image_url' => 'demo_h.jpg', 'background_image_url' => null]);
        $this->assertSame(url('/images/demo/demo_p.jpg'), $role->profile_image_url);
        $this->assertSame(url('/images/demo/demo_h.jpg'), $role->header_image_url);
        $this->assertSame('', $role->background_image_url);
    }

    #[DataProvider('urlDisks')]
    public function test_an_events_own_sponsor_logos_are_served_by_the_disk_rule(bool $hosted, string $disk, \Closure $expect): void
    {
        config(['app.hosted' => $hosted, 'filesystems.default' => $disk]);

        $event = new Event;
        $event->sponsor_logos = json_encode([
            ['name' => 'A', 'logo' => 'sponsor_a.png'],
            ['name' => 'Demo', 'logo' => 'demo_sponsor.png'],
        ]);

        $this->assertSame(
            [$expect('sponsor_a.png'), url('/images/demo/demo_sponsor.png')],
            array_column((new EventSponsors($event))->getSponsorLogos(), 'logo_url')
        );
    }

    #[DataProvider('urlDisks')]
    public function test_a_photo_an_add_on_and_a_persons_picture_are_served_by_the_disk_rule(bool $hosted, string $disk, \Closure $expect): void
    {
        config(['app.hosted' => $hosted, 'filesystems.default' => $disk]);

        $photo = new EventPhoto;
        $photo->setRawAttributes(['photo_url' => 'photo_abc.jpg']);
        $this->assertSame($expect('photo_abc.jpg'), $photo->photo_url);
        $photo->setRawAttributes(['photo_url' => null]);
        $this->assertSame('', $photo->photo_url);

        $ticket = new Ticket;
        $ticket->setRawAttributes(['image_url' => 'addon_abc.png']);
        $this->assertSame($expect('addon_abc.png'), $ticket->image_url);
        $ticket->setRawAttributes(['image_url' => '']);
        $this->assertSame('', $ticket->image_url);

        $user = new User;
        $user->setRawAttributes(['profile_image_url' => 'profile_abc.png']);
        $this->assertSame($expect('profile_abc.png'), $user->profile_image_url);
        $user->setRawAttributes(['profile_image_url' => 'https://lh3.googleusercontent.com/a/abc']);
        $this->assertSame('https://lh3.googleusercontent.com/a/abc', $user->profile_image_url, 'an outside avatar is its own address');
        $user->setRawAttributes(['profile_image_url' => null]);
        $this->assertSame('', $user->profile_image_url);

        $version = new BoostAdVersion;
        $version->setRawAttributes(['image_path' => 'boost/v1-abc.jpg']);
        $this->assertSame($expect('boost/v1-abc.jpg'), $version->imageUrl());
        $version->setRawAttributes(['image_path' => 'https://example.com/flyer.jpg']);
        $this->assertSame('https://example.com/flyer.jpg', $version->imageUrl());
        $version->setRawAttributes(['image_path' => null]);
        $this->assertNull($version->imageUrl());
    }

    /**
     * The two kinds of default disk a delete distinguishes, and where a stored name lives on each.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function deleteDisks(): array
    {
        return [
            'local' => ['local', 'public/'],
            's3' => ['s3', ''],
        ];
    }

    #[DataProvider('deleteDisks')]
    public function test_deleting_a_photo_deletes_its_file(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
        Storage::put($prefix.'photo_gone.jpg', 'jpg');
        Storage::put($prefix.'photo_kept.jpg', 'jpg');

        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $photo = EventPhoto::create(['event_id' => $event->id, 'photo_url' => 'photo_gone.jpg', 'is_approved' => true]);

        $photo->delete();

        Storage::assertMissing($prefix.'photo_gone.jpg');
        Storage::assertExists($prefix.'photo_kept.jpg');
    }

    #[DataProvider('deleteDisks')]
    public function test_a_federated_listings_stored_picture_is_deleted_with_its_light_copies(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
        Storage::put($prefix.'fed_abc.jpg', 'jpg');
        Storage::put($prefix.'fed_abc_w480.webp', 'webp');
        Storage::put($prefix.'fed_other.jpg', 'jpg');

        FederatedEvent::deleteStoredImage('fed_abc.jpg');
        FederatedEvent::deleteStoredImage(null);

        Storage::assertMissing($prefix.'fed_abc.jpg');
        Storage::assertMissing($prefix.'fed_abc_w480.webp');
        Storage::assertExists($prefix.'fed_other.jpg');
    }

    #[DataProvider('deleteDisks')]
    public function test_deleting_an_event_deletes_its_own_sponsor_logos_on_either_disk(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
        Storage::put($prefix.'sponsor_gone.png', 'png');
        Storage::put($prefix.'demo_sponsor.png', 'png');

        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'sponsor_logos' => json_encode([
            ['name' => 'A', 'logo' => 'sponsor_gone.png'],
            ['name' => 'Demo', 'logo' => 'demo_sponsor.png'],
        ])]);

        $event->delete();

        Storage::assertMissing($prefix.'sponsor_gone.png');
        Storage::assertExists($prefix.'demo_sponsor.png');
    }
}
