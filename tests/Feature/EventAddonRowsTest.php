<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An add-on row that carries an id is saved when the id is one of the event's own add-ons, its
 * picture included. Any other row is skipped whole, and the rest of the save goes on.
 */
class EventAddonRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private const PICTURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $owner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'tickets_enabled' => true]);
    }

    private function addonWithPicture(Event $event, string $file, array $attrs = []): Ticket
    {
        StoredFiles::put($file, 'stored '.$file);

        return $this->createTicket($event, $attrs + ['type' => 'Parking', 'price' => 4, 'is_addon' => true, 'image_url' => $file]);
    }

    /** @return array{0: array<string, mixed>, 1: ?string} the whole row, and what is in the file it names */
    private function whole(Ticket $ticket): array
    {
        $row = $ticket->fresh()->getAttributes();

        return [$row, $row['image_url'] ? Storage::get(StoredFiles::path($row['image_url'])) : null];
    }

    private function fields(array $addon, bool $withPicture = false): array
    {
        return [
            'tickets_enabled' => '1', 'ticket_currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Entry', 'price' => '10', 'quantity' => '5']],
            // A row of its own beside it: the rest of the list is saved as it was sent.
            'addons' => [$addon + ['type' => 'Changed', 'price' => '9'], ['type' => 'Shirt', 'price' => '20']],
        ] + ($withPicture ? ['addon_image_data' => [self::PICTURE]] : []);
    }

    /** @return array<string, array{0: array<string, string>, 1: bool}> */
    public static function changes(): array
    {
        return [
            'its fields' => [[], false],
            'the picture taken off' => [['remove_image' => '1'], false],
            'another picture' => [[], true],
            'taken off and another put there' => [['remove_image' => '1'], true],
        ];
    }

    #[DataProvider('changes')]
    public function test_a_row_with_the_id_of_another_events_add_on_is_skipped(array $change, bool $withPicture): void
    {
        $other = $this->createRole($this->createOwner(), 'talent');
        $addon = $this->addonWithPicture($this->createEvent($other, ['creator_role_id' => $other->id, 'tickets_enabled' => true]), 'addon_other.png');
        $before = $this->whole($addon);

        $this->putUpdateEvent($this->owner, $this->role, $this->event, $this->fields(['id' => $addon->id] + $change, $withPicture))->assertSessionHasNoErrors();
        $this->assertSame($before, $this->whole($addon));
        $this->assertSame(['Shirt'], $this->event->addons()->pluck('type')->all());

        $this->postCreateEvent($this->owner, $this->role, $this->fields(['id' => $addon->id] + $change, $withPicture))->assertSessionHasNoErrors();
        $this->assertSame($before, $this->whole($addon));
        $this->assertSame(['Shirt'], $this->latestEvent()->addons()->pluck('type')->all());
        $this->assertSame([StoredFiles::path('addon_other.png')], Storage::allFiles());
    }

    #[DataProvider('changes')]
    public function test_a_row_with_the_id_of_the_events_own_ticket_type_is_skipped(array $change, bool $withPicture): void
    {
        // A save writes its own ticket types, at the second it is.
        $this->freezeSecond();
        $type = $this->createTicket($this->event, ['type' => 'Entry', 'price' => 10]);
        $row = ['id' => $type->id, 'type' => 'Entry', 'price' => '10', 'quantity' => '50'];
        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['tickets' => [$row], 'addons' => []] + $this->fields([]))->assertSessionHasNoErrors();
        $before = $this->whole($type);

        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['tickets' => [$row]] + $this->fields(['id' => $type->id] + $change, $withPicture))->assertSessionHasNoErrors();

        $this->assertSame($before, $this->whole($type));
        $this->assertSame(['Shirt'], $this->event->addons()->pluck('type')->all());
        $this->assertSame([], Storage::allFiles());
    }

    #[DataProvider('changes')]
    public function test_a_row_with_an_id_that_does_not_exist_is_skipped(array $change, bool $withPicture): void
    {
        $this->putUpdateEvent($this->owner, $this->role, $this->event, $this->fields(['id' => 987654321] + $change, $withPicture))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['Shirt'], $this->event->addons()->pluck('type')->all());
        $this->assertSame([], Storage::allFiles());
    }

    #[DataProvider('changes')]
    public function test_the_events_own_add_on_is_saved_with_its_picture(array $change, bool $withPicture): void
    {
        $addon = $this->addonWithPicture($this->event, 'addon_own.png');

        $this->putUpdateEvent($this->owner, $this->role, $this->event, $this->fields(['id' => $addon->id] + $change, $withPicture))->assertSessionHasNoErrors();

        [$row, $file] = $this->whole($addon);
        $this->assertSame(['Changed', 0], [$row['type'], (int) $row['is_deleted']]);
        $this->assertSame(['Changed', 'Shirt'], $this->event->addons()->reorder('id')->pluck('type')->all());

        if ($withPicture) {
            $this->assertMatchesRegularExpression('/^addon_[a-z0-9]{32}\.png$/', $row['image_url']);
            $this->assertSame(base64_decode(substr(self::PICTURE, 22)), $file);
        } else {
            $this->assertSame($change ? null : 'addon_own.png', $row['image_url']);
        }
        $this->assertCount($row['image_url'] ? 1 : 0, Storage::allFiles(), 'the picture before it is gone');
    }

    /** The API takes the ids it returned, each held to the event, and has no field for a picture. */
    #[DataProvider('changes')]
    public function test_the_api_leaves_another_events_add_on_alone(array $change, bool $withPicture): void
    {
        $other = $this->createRole($this->createOwner(), 'talent');
        $addon = $this->addonWithPicture($this->createEvent($other, ['creator_role_id' => $other->id, 'tickets_enabled' => true]), 'addon_other.png');
        $before = $this->whole($addon);
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();
        $body = fn (mixed $id) => array_merge($this->fields(['id' => $id] + $change, $withPicture), ['name' => 'From the API', 'starts_at' => now()->addMonth()->format('Y-m-d H:i:s')]);

        foreach ([$addon->id, UrlUtils::encodeId($addon->id)] as $id) {
            $this->putJson('/api/events/'.UrlUtils::encodeId($this->event->id), $body($id), ['X-API-Key' => $raw])->assertUnprocessable();
            $this->assertSame($before, $this->whole($addon));

            $this->postJson('/api/events/'.$this->role->subdomain, $body($id), ['X-API-Key' => $raw])->assertCreated();
            $this->assertSame($before, $this->whole($addon));
        }
        $this->assertSame([StoredFiles::path('addon_other.png')], Storage::allFiles());
    }

    /** @return array<string, array{0: bool, 1: array<string, string>, 2: bool}> */
    public static function submissions(): array
    {
        $all = [];
        foreach (self::changes() as $name => [$change, $withPicture]) {
            $all["{$name}, to a schedule that asks for no account"] = [false, $change, $withPicture];
            $all["{$name}, to one that does"] = [true, $change, $withPicture];
        }

        return $all;
    }

    #[DataProvider('submissions')]
    public function test_a_submitted_event_leaves_another_events_add_on_alone(bool $account, array $change, bool $withPicture): void
    {
        $other = $this->createRole($this->createOwner(), 'talent');
        $addon = $this->addonWithPicture($this->createEvent($other, ['creator_role_id' => $other->id, 'tickets_enabled' => true]), 'addon_other.png');
        $before = $this->whole($addon);
        $curator = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_account' => $account, 'require_approval' => true]);
        if ($account) {
            $this->actingAs($this->owner);
        }

        $this->postJson(route('event.guest_import.store', ['subdomain' => $curator->subdomain]), array_merge(
            $this->fields(['id' => $addon->id] + $change, $withPicture), ['name' => 'Sent in', 'starts_at' => now()->addMonth()->format('Y-m-d H:i:s')]
        ))->assertOk();

        $this->assertSame('Sent in', $this->latestEvent()->name);
        $this->assertSame($before, $this->whole($addon));
        $this->assertSame([StoredFiles::path('addon_other.png')], Storage::allFiles());
    }
}
