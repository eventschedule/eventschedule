<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\EventFlyer;
use App\Services\Storage\PendingFiles;
use App\Utils\UrlUtils;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's pictures as files: a new one is stored before the row that names it and goes when that
 * row is not written, the one it replaces goes after the row. WholeEventSaveTest breaks a save at
 * every row; this holds what it does not reach.
 */
class EventPicturesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private const PICTURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.default' => 's3']);
        Storage::fake('s3');
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
    }

    private function fillTheDisk(): void
    {
        $fake = Storage::disk('s3');
        Storage::set('s3', new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig()) extends FilesystemAdapter
        {
            public function put($path, $contents, $options = [])
            {
                return parent::put($path, 'part of it', $options) && false;
            }
        });
    }

    private function eventWithFlyer(): Event
    {
        Storage::put('flyer_old.png', 'old');

        return $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'flyer_image_url' => 'flyer_old.png']);
    }

    private function flyerOf(Event $event): ?string
    {
        return $event->fresh()->getRawOriginal('flyer_image_url');
    }

    public function test_the_api_refuses_a_flyer_the_disk_does_not_take_and_keeps_the_one_there_is(): void
    {
        $event = $this->eventWithFlyer();
        $this->owner->forceFill(['api_key' => substr(hash('sha256', 'key'), 0, 8), 'api_key_hash' => Hash::make('key')])->save();
        $this->fillTheDisk();

        $this->withHeaders(['X-API-Key' => 'key'])
            ->post('/api/events/flyer/'.UrlUtils::encodeId($event->id), ['flyer_image' => UploadedFile::fake()->image('new.png', 40, 40)])
            ->assertUnprocessable()->assertJsonPath('errors.flyer_image.0', __('messages.an_error_occurred'));

        $this->assertSame('flyer_old.png', $this->flyerOf($event));
        $this->assertSame(['flyer_old.png'], Storage::allFiles());
    }

    public function test_a_copy_whose_flyer_does_not_fit_on_the_disk_is_refused(): void
    {
        Storage::put('flyer_source.png', 'source');
        $this->fillTheDisk();

        $this->postCreateEvent($this->owner, $this->role, ['clone_flyer_image' => 'flyer_source.png'])->assertSessionHasErrors('flyer_image');

        $this->assertSame(0, Event::count());
        $this->assertSame(['flyer_source.png' => 'source'], $this->disk());
    }

    public function test_a_copy_whose_flyer_is_gone_is_saved_without_one(): void
    {
        $this->postCreateEvent($this->owner, $this->role, ['clone_flyer_image' => 'flyer_gone.png'])->assertSessionHasNoErrors();

        $this->assertNull($this->flyerOf($this->latestEvent()));
    }

    /** @return array<string, string> */
    private function disk(): array
    {
        $files = Storage::allFiles();

        return array_combine($files, array_map(Storage::get(...), $files));
    }

    public function test_a_picture_sent_for_an_add_on_that_is_not_saved_is_not_kept(): void
    {
        $sent = ['ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => '10']], 'addon_image_data' => [self::PICTURE, self::PICTURE, 'data:text/html;base64,PGI+', 'data:image/png;base64,bm90IG9uZQ==']];

        $this->postCreateEvent($this->owner, $this->role, $sent + ['tickets_enabled' => '1', 'addons' => [['type' => 'Shirt', 'price' => '2'], ['type' => ''], ['type' => 'Hat'], ['type' => 'Pin']]])->assertSessionHasNoErrors();
        $addons = $this->latestEvent()->addons()->reorder('id')->get();
        $this->assertSame(['Shirt', 'Hat', 'Pin'], $addons->pluck('type')->all());
        $this->assertSame([true, false, false], $addons->map(fn ($addon) => (bool) $addon->getRawOriginal('image_url'))->all());
        $this->assertSame([$addons[0]->getRawOriginal('image_url')], Storage::allFiles());

        $this->postCreateEvent($this->owner, $this->role, $sent + ['tickets_enabled' => '0', 'addons' => [['type' => 'Shirt', 'price' => '2']]])->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::allFiles());
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function waiting(): array
    {
        return [
            'a picture' => ['s6_waiting.png', true],
            'a picture, named in capitals' => ['s6_waiting.JPG', true],
            'a download being packed' => ['s6_photos.zip', false],
            'no name' => ['', false],
        ];
    }

    #[DataProvider('waiting')]
    public function test_only_a_picture_that_waits_is_made_a_flyer(string $name, bool $kept): void
    {
        is_dir(storage_path('app/temp')) || mkdir(storage_path('app/temp'), 0755, true);
        $path = $name !== '' ? storage_path('app/temp/'.$name) : null;
        $path && file_put_contents($path, 'waiting');
        $event = $this->createEvent($this->role);

        try {
            app(EventFlyer::class)->keepWaiting($event, '../temp/'.$name);
            $this->assertSame($kept ? [$this->flyerOf($event)] : [], Storage::allFiles());
            $this->assertSame($kept, $this->flyerOf($event) !== null);

            // One the disk does not take is left out.
            $this->fillTheDisk();
            $other = $this->createEvent($this->role);
            app(EventFlyer::class)->keepWaiting($other, $name);
            $this->assertNull($this->flyerOf($other));
            $this->assertCount($kept ? 1 : 0, Storage::allFiles());
        } finally {
            $path && @unlink($path);
        }
    }

    public function test_a_name_that_is_not_a_files_name_is_nothing(): void
    {
        $event = $this->eventWithFlyer();

        foreach ([null, ['a.png'], 7, '.', '..', 'no-such.png'] as $name) {
            app(EventFlyer::class)->keepWaiting($event, $name);
        }

        $this->assertSame('flyer_old.png', $this->flyerOf($event));
    }

    public function test_a_flyer_whose_row_is_not_written_goes_and_the_one_there_is_stays(): void
    {
        $event = $this->eventWithFlyer();
        Event::saving(fn () => throw new \RuntimeException('no'));

        foreach ([fn () => app(EventFlyer::class)->store($event, UploadedFile::fake()->image('new.png', 40, 40)), fn () => app(EventFlyer::class)->remove($event)] as $change) {
            try {
                $change();
                $this->fail('the row was written');
            } catch (\RuntimeException) {
            }
            $event = $event->fresh();
            $this->assertSame(['flyer_old.png' => 'old'], $this->disk());
        }
    }

    /** What the save relies on once it runs inside a transaction. */
    public function test_inside_a_transaction_files_follow_the_commit_and_not_the_row(): void
    {
        $files = new PendingFiles;
        Storage::put('old.png', 'old');
        $files->put('new', 'new.png');

        DB::beginTransaction();
        $files->named(['new.png'], ['old.png']);
        $this->assertSame(['new.png', 'old.png'], Storage::allFiles());
        DB::rollBack();
        $files->discard();
        $this->assertSame(['old.png'], Storage::allFiles());

        $files = new PendingFiles;
        $files->put('new', 'new.png');
        DB::transaction(fn () => $files->named(['new.png'], ['old.png', null, 'https://example.com/a.png']));
        $files->discard();
        $this->assertSame(['new.png'], Storage::allFiles());
    }
}
