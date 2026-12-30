<?php

namespace Tests\Feature;

use App\Jobs\GenerateRoleImageVariants;
use App\Models\Event as ScheduledEvent;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Ai\AiImageIssuance;
use App\Services\Ai\GeminiClient;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\GuestPages\Aurora;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;
use App\Services\Translation\TranslationGlossary;
use App\Utils\UrlUtils;
use Illuminate\Cache\Events\ForgettingKey;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A save of a schedule happens whole or not at all. One form that changes something in every step of
 * the save is sent, and refused or broken at one place after another: the whole database and every
 * stored file are then what they were, and nobody outside has been told anything.
 */
class WholeScheduleSaveTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const PROFILE = 'profile_storedstoredstoredstoredstored01.png';

    private const HEADER = 'header_storedstoredstoredstoredstored002.png';

    private const LOGO = 'sponsor_storedstoredstoredstoredstored03.png';

    private const AI_BACKGROUND = 'background_abcdefghijklmnopqrstuvwxyz012345.png';

    private const DRAFT_TOKEN = '0123456789abcdef0123456789abcdef';

    private User $owner;

    private Role $role;

    /** @var list<string> what was asked of a calendar or a host outside, in order */
    private array $asked = [];

    /** @var list<string> what was done outside the database while rows were locked */
    private array $whileLocked = [];

    /** @var list<string> what the translator was asked */
    private array $prompts = [];

    /** @var list<string> the files somebody tried to delete */
    private array $deletes = [];

    /** @var array<string, mixed> what was stored of the calendars when the first of them was told */
    private array $storedWhenTold = [];

    /** The transaction the test itself runs in. */
    private int $level = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->watchTheDisk();
        $this->level = DB::transactionLevel();
        $this->filled = $this->level === 0 ? array_keys($this->everything()['rows']) : [];
        Event::listen(MessageSending::class, fn () => $this->outsideCall('mail'));
        // The cache is a table on the same connection on the hosted install: a key written in the
        // transaction would hold its row as long.
        Event::listen([KeyWritten::class, KeyForgotten::class], function (object $event) {
            if (DB::transactionLevel() > $this->level) {
                $this->whileLocked[] = 'cache '.$event->key;
            }
        });
        GeminiClient::fakeResponses(function (string $prompt) {
            $this->outsideCall('translator');
            $this->prompts[] = $prompt;

            return [['Attic' => 'Grenier', 'Big room' => 'Grande salle', 'Room' => 'Salle']];
        });
        config([
            'services.google.gemini_key' => 'test-key',
            'app.hosted' => true,
            'services.map.geocoder_url' => 'https://lookup.test/search',
            'services.google.backend' => 'test-key',
            'services.digitalocean.api_token' => 'test-token',
            'services.digitalocean.app_id' => 'app-123',
            'services.microsoft' => ['client_id' => 'id', 'client_secret' => 'secret', 'redirect' => 'https://app.test/callback', 'tenant' => 'common', 'webhook_secret' => 'hook'],
        ]);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        // The one test that commits for real clears up after itself: whatever table it filled was empty.
        if ($this->connectionsToTransact() === []) {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            foreach (array_diff(array_keys($this->everything()['rows']), $this->filled) as $table) {
                DB::table($table)->delete();
            }
            DB::table('usage_daily')->delete();
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        parent::tearDown();
    }

    /** @var list<string> the tables that hold rows in a database nobody has used */
    private array $filled = [];

    /** A deadlock is tried again only by the outermost transaction, which in every other test is the test's own. */
    protected function connectionsToTransact(): array
    {
        return $this->name() === 'test_a_save_that_loses_a_deadlock_is_tried_again_and_stored_once' ? [] : [null];
    }

    private function outsideCall(string $call): void
    {
        $this->asked[] = $call;

        if (DB::transactionLevel() > $this->level) {
            $this->whileLocked[] = $call;
        }
    }

    /**
     * The disk of the test, which notes a file written or removed while rows are locked and can fill
     * up ($this->full names what it does not take) or refuse to delete ($this->stuck).
     */
    private function watchTheDisk(): void
    {
        $fake = Storage::fake(config('filesystems.default'));

        Storage::set(config('filesystems.default'), new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig(), $this->onDisk(...)) extends FilesystemAdapter
        {
            public function __construct($driver, $adapter, array $config, private readonly \Closure $watch)
            {
                parent::__construct($driver, $adapter, $config);
            }

            public function put($path, $contents, $options = [])
            {
                // A disk that fills up half way leaves a part of the file.
                return ($this->watch)('store', (string) $path) ? parent::put($path, $contents, $options) : parent::put($path, 'part of it', $options) && false;
            }

            public function delete($paths)
            {
                return ($this->watch)('delete', implode(' ', (array) $paths)) && parent::delete($paths);
            }
        });
    }

    private ?string $full = null;

    private bool $stuck = false;

    private function onDisk(string $what, string $path): bool
    {
        if (DB::transactionLevel() > $this->level) {
            $this->whileLocked[] = "{$what} {$path}";
        }
        if ($what === 'delete') {
            $this->deletes[] = $path;
        }
        if ($what === 'delete' && $this->stuck) {
            throw new \RuntimeException('the disk does not answer');
        }

        return ! ($what === 'store' && $this->full !== null && str_contains($path, $this->full));
    }

    /** Whether somebody else's servers answer 500. */
    private bool $away = false;

    /** Somebody else's servers, each request noted. */
    private function outside(): void
    {
        $domains = [['domain' => 'eventschedule.com', 'type' => 'PRIMARY', 'zone' => '']];
        $note = fn ($request) => $this->outsideCall($request->method().' '.parse_url($request->url(), PHP_URL_HOST));

        Http::preventStrayRequests();
        Http::fake([
            'maps.googleapis.com/*' => function ($request) use ($note) {
                $note($request);

                return Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 40.1, 'lng' => -73.9]], 'formatted_address' => '9 New Street', 'place_id' => 'place-9']]]);
            },
            'graph.microsoft.com/*' => function ($request) use ($note) {
                $note($request);
                if ($this->away) {
                    return Http::response('', 500);
                }

                return $request->method() === 'DELETE' ? Http::response('', 204) : Http::response(['id' => 'sub-new', 'expirationDateTime' => now()->addDays(2)->toIso8601String()], 201);
            },
            'api.digitalocean.com/*' => function ($request) use ($note, &$domains) {
                $note($request);
                if ($this->away) {
                    return Http::response('', 500);
                }
                if ($request->method() === 'PUT') {
                    $domains = $request->data()['spec']['domains'] ?? [];
                }

                return Http::response(['app' => ['spec' => ['name' => 'eventschedule', 'domains' => $domains], 'domains' => []]]);
            },
        ]);

        $this->mock(GoogleCalendarService::class, function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('setAccessToken');
            $mock->shouldReceive('deleteWebhook')->andReturnUsing(function () {
                $this->outsideCall('google deleteWebhook');
                $this->storedWhenTold = (array) DB::table('roles')->where('id', $this->role->id)->first(['microsoft_sync_direction', 'microsoft_sync_token']);

                return true;
            });
            $mock->shouldReceive('createWebhook')->andReturnUsing(function () {
                $this->outsideCall('google createWebhook');
                if ($this->away) {
                    throw new \RuntimeException('Google answers 500');
                }

                return ['id' => 'hook-new', 'resourceId' => 'res-new', 'expiration' => now()->addDays(7)->getTimestampMs()];
            });
            $mock->shouldIgnoreMissing();
        });
    }

    /** A schedule with something stored in every place the form below changes. */
    private function schedule(): Role
    {
        $this->outside();
        $this->owner = $this->createOwner();
        $this->owner->forceFill([
            'google_token' => 'g', 'google_refresh_token' => 'g', 'google_token_expires_at' => now()->addHour(),
            'microsoft_token' => 'm', 'microsoft_refresh_token' => 'm', 'microsoft_token_expires_at' => now()->addHour(),
        ])->save();

        $role = $this->createCurator($this->owner, [
            'name' => 'Before', 'language_code' => 'en', 'translation_language_code' => 'fr',
            'event_categories' => [['id' => 101, 'name' => 'Jazz']],
            'sponsor_logos' => json_encode([['name' => 'Old sponsor', 'logo' => self::LOGO, 'url' => null, 'tier' => '']]),
        ]);
        DB::table('roles')->where('id', $role->id)->update([
            'profile_image_url' => self::PROFILE, 'header_image_url' => self::HEADER,
            'sync_direction' => 'both', 'google_webhook_id' => 'hook-old', 'google_webhook_resource_id' => 'res-old', 'google_webhook_expires_at' => now()->addDay(),
            'microsoft_sync_direction' => 'both', 'microsoft_webhook_id' => 'sub-old', 'microsoft_webhook_expires_at' => now()->addDay(), 'microsoft_sync_token' => 'delta-old',
        ]);
        RoleUser::where('role_id', $role->id)->where('user_id', $this->owner->id)->update(['google_calendar_id' => 'cal-old', 'microsoft_calendar_id' => 'out-old']);

        foreach ([self::PROFILE, self::HEADER, self::LOGO, ImageUtils::variantFilename(self::PROFILE, 480), self::AI_BACKGROUND] as $file) {
            StoredFiles::put($file, 'stored '.$file);
        }
        AiImageIssuance::record(self::AI_BACKGROUND, $role->id, $this->owner->id);

        $this->createGroup($role, ['name' => 'Main room', 'slug' => 'main-room']);
        $this->createGroup($role, ['name' => 'Garden', 'slug' => 'garden']);
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'Old source']);
        $role->sources()->create(['source_role_id' => $venue->id]);
        $this->createEvent($role, ['name' => 'Trio', 'creator_role_id' => $role->id, 'category_id' => 101, 'category_name' => 'Jazz']);
        TranslationGlossary::save($role, [['term' => 'Trio', 'translation' => 'Trio']]);
        foreach (['gallery_kept.jpg' => null, 'gallery_removed.jpg' => null, 'gallery_draft.jpg' => self::DRAFT_TOKEN] as $file => $token) {
            StoredFiles::put($file, 'stored '.$file);
            GalleryImage::create(['role_id' => $role->id, 'user_id' => $this->owner->id, 'filename' => $file, 'width' => 10, 'height' => 10, 'draft_token' => $token]);
        }

        $this->asked = $this->whileLocked = [];

        return $this->role = $role->fresh();
    }

    /** One form that changes something in every step of the save. */
    private function form(array $over = []): array
    {
        $role = $this->role;
        [$room, $garden] = $role->groups()->orderBy('id')->get()->all();
        $newSource = Role::where('name', 'New source')->first() ?? $this->createRole($this->createOwner(), 'venue', ['name' => 'New source']);
        $image = fn (string $file) => UrlUtils::encodeId(GalleryImage::where('filename', $file)->firstOrFail()->id);

        return array_merge([
            'name' => 'After', 'email' => 'after@gmail.com', 'timezone' => $role->timezone, 'new_subdomain' => 'after-the-save',
            'description' => 'New words', 'address1' => '9 New Street', 'city' => 'Newtown', 'country_code' => 'us',
            'language_code' => 'en', 'translation_language_code' => 'fr',
            'google_integration_submitted' => '1', 'sync_direction' => 'from', 'google_calendar_id' => 'cal-new', 'google_publish_on_arrival' => '1',
            'microsoft_integration_submitted' => '1', 'microsoft_sync_direction' => 'from', 'microsoft_calendar_id' => 'out-new', 'microsoft_publish_on_arrival' => '1',
            'import_lists_submitted' => '1', 'import_urls' => ['https://1.1.1.1/feed'], 'import_cities' => ['Newtown'],
            'custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct',
            'custom_domain_main_address_submitted' => '1', 'custom_domain_main_address' => 'subdomain',
            'event_categories_submitted' => '1', 'event_categories' => [['id' => '101', 'name' => 'Swing'], ['id' => '102', 'name' => 'Rock']],
            'event_custom_fields_submitted' => '1', 'event_custom_fields' => ['field_a' => ['name' => 'Room', 'type' => 'string']],
            'glossary_submitted' => '1', 'glossary_seen_submitted' => '1', 'glossary_seen' => ['Trio'], 'glossary' => [['term' => 'Drinx', 'translation' => 'Verres']],
            'ticket_presets_submitted' => '1', 'ticket_presets' => [['id' => '', 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => 1, 'currency_code' => 'EUR', 'payment_method' => 'cash', 'payment_instructions' => 'At the door', 'tickets' => [['type' => 'Entry', 'price' => '5', 'quantity' => '']]]],
            'add_performers' => '0',
            'notification_email' => 'box-office@gmail.com', 'notification_email_new_sale' => '1', 'notification_new_sale' => '0',
            'groups_submitted' => '1', 'groups' => [$room->id => ['name' => 'Big room', 'slug' => 'main-room'], 'new_0' => ['name' => 'Attic', 'slug' => '']],
            'source_schedules_submitted' => '1', 'source_schedules' => [$newSource->subdomain], 'source_groups' => [UrlUtils::encodeId($room->id)],
            'background' => 'gradient', 'ai_background_image' => self::AI_BACKGROUND,
            'existing_sponsors' => '[]', 'new_sponsor_names' => ['New sponsor'], 'new_sponsor_urls' => [''], 'new_sponsor_tiers' => [''],
            'gallery_images' => json_encode([['id' => $image('gallery_draft.jpg')], ['id' => $image('gallery_kept.jpg'), 'caption' => 'Late show']]),
            'gallery_draft_token' => self::DRAFT_TOKEN, 'gallery_known_ids' => json_encode([$image('gallery_kept.jpg'), $image('gallery_removed.jpg')]),
            'aurora_submitted' => '1', 'aurora_palette' => 'dusk', 'aurora_seed' => '4321', 'aurora_motion' => '0',
            'show_next_event' => '0', 'ticket_reminders_enabled' => '1', 'ticket_reminders_shown' => '0', 'ticket_reminders_hours' => '3',
            'page_mode' => 'carbon', 'list_image_size' => 'large', 'show_venues_map' => '1', 'venues_map_open' => '1',
        ], $over);
    }

    private function files(array $over = []): array
    {
        return array_merge([
            'profile_image' => UploadedFile::fake()->image('new.png', 300, 300),
            'header_image_url' => UploadedFile::fake()->image('new.png', 1200, 400),
            'new_sponsor_logos' => [UploadedFile::fake()->image('logo.png', 200, 100)],
        ], $over);
    }

    private function send(array $fields, array $files): TestResponse
    {
        return $this->actingAs($this->owner->fresh())
            ->from(route('role.edit', ['subdomain' => $this->role->subdomain]))
            ->call('PUT', route('role.update', ['subdomain' => $this->role->subdomain]), $fields, [], $files);
    }

    /** Every row of every table but the count of what was asked of the translator, and every stored file with what is in it. */
    private function everything(): array
    {
        $rows = [];
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            if ($table !== 'usage_daily' && $stored = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row))->sort()->values()->all()) {
                $rows[$table] = $stored;
            }
        }

        return ['rows' => $rows, 'files' => collect(Storage::allFiles())->sort()->mapWithKeys(fn ($file) => [$file => md5(Storage::get($file))])->all()];
    }

    private function assertNothingHappened(array $before): void
    {
        $after = $this->everything();
        foreach ($before['rows'] + $after['rows'] as $table => $rows) {
            $this->assertSame($before['rows'][$table] ?? [], $after['rows'][$table] ?? [], "{$table} is not what it was");
        }
        $this->assertSame($before['files'], $after['files'], 'the stored files are not what they were');
        $this->assertSame([], array_values(array_diff($this->asked, ['GET maps.googleapis.com', 'translator'])), 'somebody outside was told');
        $this->assertSame([], $this->whileLocked, 'done while rows were locked');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> what to break, how, and the field that says so */
    public static function refusals(): array
    {
        return [
            'an address that is taken' => [['new_subdomain' => 'taken-already'], '', 'new_subdomain'],
            'an address nobody may fetch' => [['import_urls' => ['http://127.0.0.1/feed']], '', 'import_urls'],
            'a profile picture of a type it does not store' => [[], 'profile_image', 'profile_image'],
            'a header of a type it does not store' => [[], 'header_image_url', 'header_image_url'],
            'a background of a type it does not store' => [['background' => 'image', 'ai_background_image' => ''], 'background_image_url', 'background_image_url'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_refused_save_leaves_nothing_behind_and_the_form_as_it_was_typed(array $fields, string $picture, string $error): void
    {
        $this->schedule();
        $this->createRole($this->createOwner(), 'talent')->forceFill(['subdomain' => 'taken-already'])->save();
        $form = $this->form($fields);
        $before = $this->everything();

        $this->send($form, $this->files($picture ? [$picture => UploadedFile::fake()->image('new.bmp', 300, 300)] : []))
            ->assertRedirect(route('role.edit', ['subdomain' => $this->role->subdomain]))
            ->assertSessionHasErrors($error)
            ->assertSessionHasInput('name', 'After')
            ->assertSessionMissing(['message', 'error', 'warning']);

        $this->assertNothingHappened($before);
    }

    /** The same form, let through: every step stored what it was sent, each once. */
    public function test_a_save_that_goes_through_does_every_step(): void
    {
        $this->schedule();

        $this->send($this->form(), $this->files())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('role.view_admin', ['subdomain' => 'after-the-save', 'tab' => 'schedule']));

        $this->assertEveryRowIsStored();
        $role = $this->role->fresh();
        $this->assertSame(['hook-new', 'sub-new', 'pending'], [$role->google_webhook_id, $role->microsoft_webhook_id, $role->custom_domain_status]);
        $this->assertSame('place-9', $role->google_place_id);

        // The new pictures are named by the row and on the disk; what they replaced is gone.
        foreach ([self::PROFILE, self::HEADER, self::LOGO, ImageUtils::variantFilename(self::PROFILE, 480), 'gallery_removed.jpg'] as $file) {
            Storage::assertMissing(StoredFiles::path($file));
        }
        $this->assertNull(AiImageIssuance::accept('background', self::AI_BACKGROUND, $role), 'its record is used up');

        // Asked once each, and never while a row was locked.
        $asked = array_count_values($this->asked);
        ksort($asked);
        $this->assertSame([
            'DELETE graph.microsoft.com' => 1, 'GET api.digitalocean.com' => 1, 'GET maps.googleapis.com' => 1, 'POST graph.microsoft.com' => 1,
            'PUT api.digitalocean.com' => 1, 'google createWebhook' => 1, 'google deleteWebhook' => 1, 'mail' => 2, 'translator' => 2,
        ], $asked);
        $this->assertSame([], $this->whileLocked, 'done while rows were locked');
        // With the row, not by the call that follows: a read of the new calendar with the old one's token finds nothing.
        $this->assertSame(['microsoft_sync_direction' => 'from', 'microsoft_sync_token' => null], $this->storedWhenTold);
    }

    private function assertEveryRowIsStored(): void
    {
        $role = $this->role->fresh();
        $this->assertSame(['After', 'after-the-save', 'after@gmail.com', null], [$role->name, $role->subdomain, $role->email, $role->email_verified_at]);
        $this->assertSame('9 New Street', $role->address1);
        $pivot = RoleUser::where('role_id', $role->id)->where('user_id', $this->owner->id)->firstOrFail();
        $this->assertSame(['cal-new', 'out-new'], [$pivot->google_calendar_id, $pivot->microsoft_calendar_id]);
        $this->assertSame(['new_sale' => false], json_decode($pivot->notification_settings, true));
        $this->assertSame(['from', 'from', null], [$role->sync_direction, $role->microsoft_sync_direction, $role->microsoft_sync_token]);
        $this->assertSame('Swing', ScheduledEvent::where('name', 'Trio')->value('category_name'));
        $this->assertSame(['Drinx'], DB::table('translation_glossary_entries')->where('role_id', $role->id)->pluck('term')->all());
        $this->assertSame(['Regular'], TicketPreset::where('role_id', $role->id)->pluck('name')->all());
        $this->assertSame(['Attic' => 'Grenier', 'Big room' => 'Grande salle'], $role->groups()->reorder('name')->pluck('name_en', 'name')->all());
        $this->assertSame(['New source'], $role->sources()->get()->map(fn ($source) => Role::find($source->source_role_id)->name)->all());
        $this->assertSame(['gallery_draft.jpg', 'gallery_kept.jpg'], GalleryImage::where('role_id', $role->id)->orderBy('sort_order')->pluck('filename')->all());
        foreach (['aurora_settings', 'guest_page_settings', 'ticket_reminder_settings', 'custom_domain_settings', 'venue_map_settings', 'new_event_settings', 'calendar_sync_settings'] as $table) {
            $this->assertSame(1, DB::table($table)->where('role_id', $role->id)->count(), $table);
        }
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'schedule.update')->count());

        // The new pictures are named by the row and on the disk.
        $row = $role->getAttributes();
        $logo = json_decode($row['sponsor_logos'], true)[0]['logo'];
        $this->assertSame([self::AI_BACKGROUND, 'image'], [$row['background_image_url'], $row['background']]);
        foreach ([$row['profile_image_url'], $row['header_image_url'], $row['background_image_url'], $logo, 'gallery_draft.jpg', 'gallery_kept.jpg'] as $file) {
            Storage::assertExists(StoredFiles::path($file));
        }
        $this->assertNotContains(self::PROFILE, $row);
        $this->assertNotContains(self::HEADER, $row);
    }

    /**
     * The database fails at the first row the save writes, then at the second, and so on to the last:
     * after each the schedule is what it was, and the same form still goes through when it is sent again.
     */
    public function test_a_save_that_fails_at_any_row_leaves_nothing_behind(): void
    {
        $this->schedule();
        $form = $this->form();
        $before = $this->everything();
        $failAt = $seen = 0;
        $tables = $early = [];

        DB::connection()->beforeExecuting(function (string $sql) use (&$failAt, &$seen, &$tables, &$early) {
            // An audit row that cannot be written never stops what it records (AuditService).
            // The count of what was asked of the translator is kept whatever becomes of the save.
            if ($failAt === 0 || str_contains($sql, 'usage_daily') || ! preg_match('/^\s*(?:insert (?:ignore )?into|update|delete from) `?(\w+)/i', $sql, $m) || $m[1] === 'audit_logs') {
                return;
            }
            if (DB::transactionLevel() <= $this->level) {
                $early[] = $sql;

                return;
            }
            $tables[$m[1]] = true;
            if (++$seen === $failAt) {
                throw new \RuntimeException("the database fails at write {$failAt}: {$sql}");
            }
        });

        for ($write = 1; ; $write++) {
            [$failAt, $seen, $early] = [$write, 0, []];
            $response = $this->send($form, $this->files());
            $failAt = 0;

            if ($seen < $write) {
                break;
            }

            // The glossary's own failure is said where the glossary is; any other is a page that failed.
            $this->assertContains($response->getStatusCode(), [302, 500]);
            $response->isRedirect() && $response->assertSessionHasErrors('glossary')->assertSessionHasInput('name', 'After');
            $this->assertSame([], $early, 'written before the rows were one save');
            $this->assertNothingHappened($before);
            session()->flush();
        }

        $response->assertSessionHasNoErrors()->assertRedirect(route('role.view_admin', ['subdomain' => 'after-the-save', 'tab' => 'schedule']));
        $this->assertEveryRowIsStored();
        ksort($tables);
        $this->assertSame([
            'aurora_settings', 'calendar_sync_settings', 'custom_domain_settings', 'events', 'gallery_images', 'groups', 'guest_page_settings',
            'new_event_settings', 'role_sources', 'role_user', 'roles', 'ticket_preset_settings', 'ticket_presets', 'ticket_reminder_settings', 'translation_glossary_entries', 'venue_map_settings',
        ], array_keys($tables), 'the form no longer reaches every step, or a step writes a table this test does not know');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function fullDisks(): array
    {
        return ['the first picture' => ['profile_', 'profile_image'], 'the second' => ['header_', 'header_image_url'], 'a logo' => ['sponsor_', 'new_sponsor_logos']];
    }

    /** Until 2026-12-30 the old picture was deleted, the row named one that was not there, and the page said "saved". */
    #[DataProvider('fullDisks')]
    public function test_a_full_disk_refuses_the_save_and_leaves_the_pictures_there_were(string $full, string $error): void
    {
        $this->schedule();
        $form = $this->form();
        $before = $this->everything();
        $this->full = $full;

        $this->send($form, $this->files())
            ->assertRedirect(route('role.edit', ['subdomain' => $this->role->subdomain]))
            ->assertSessionHasErrors([$error => __('messages.an_error_occurred')])
            ->assertSessionHasInput('name', 'After');

        $this->assertNothingHappened($before);
    }

    /** The calendars, the domain's host, the mail server and the disk are all away: the save is stored whole, and the page says so. */
    public function test_what_fails_outside_after_the_save_takes_nothing_of_it_back(): void
    {
        $this->schedule();
        $form = $this->form();
        $this->away = $this->stuck = true;
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->send($form, $this->files())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('role.view_admin', ['subdomain' => 'after-the-save', 'tab' => 'schedule']));

        $this->assertEveryRowIsStored();
        $role = $this->role->fresh();
        $this->assertSame(['failed', null], [$role->custom_domain_status, $role->google_webhook_id]);
        $this->assertSame([], $this->whileLocked, 'done while rows were locked');
        foreach ([self::PROFILE, self::HEADER, self::LOGO] as $file) {
            $this->assertNotEmpty(array_filter($this->deletes, fn (string $path) => str_contains($path, $file)), "{$file}: one that will not go keeps the next");
        }
    }

    /** The first thing done after the save fails in a way nobody foresaw: it is reported, and everybody else is still told. */
    public function test_a_step_after_the_save_that_fails_does_not_stop_the_next(): void
    {
        $this->schedule();
        $form = $this->form();
        Exceptions::fake();
        Event::listen(ForgettingKey::class, function (ForgettingKey $event) {
            if (str_starts_with($event->key, 'ai_image_issued')) {
                throw new \RuntimeException('the cache is away');
            }
        });

        $this->send($form, $this->files())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('role.view_admin', ['subdomain' => 'after-the-save', 'tab' => 'schedule']));

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'the cache is away');
        $this->assertEveryRowIsStored();
        $role = $this->role->fresh();
        $this->assertSame(['hook-new', 'sub-new', 'pending'], [$role->google_webhook_id, $role->microsoft_webhook_id, $role->custom_domain_status]);
        $this->assertSame(2, array_count_values($this->asked)['mail']);
    }

    /** The events of a new source are listed after the commit, and two saves at once can deadlock there: tried again. */
    public function test_a_deadlock_while_the_sources_events_are_listed_is_tried_again(): void
    {
        $this->schedule();
        $form = $this->form();
        $theirs = $this->createEvent(Role::where('name', 'New source')->firstOrFail(), ['name' => 'Their night']);
        Exceptions::fake();
        $lost = 0;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$lost) {
            if ($lost === 0 && str_starts_with($sql, 'insert ignore into `event_role`')) {
                $lost++;

                throw $this->deadlock($sql, $bindings);
            }
        });

        $this->send($form, $this->files())->assertSessionHasNoErrors();

        $this->assertSame(1, $lost);
        Exceptions::assertNothingReported();
        $this->assertDatabaseHas('event_role', ['event_id' => $theirs->id, 'role_id' => $this->role->id, 'is_accepted' => true, 'is_auto_sourced' => true]);
    }

    /** The names are translated before anything is stored, by the glossary the same save stores. */
    public function test_a_new_sub_schedule_is_translated_by_the_glossary_of_the_same_save(): void
    {
        $this->schedule();

        $this->send($this->form(['groups' => ['new_0' => ['name' => 'Drinx corner', 'slug' => '']]]), [])->assertSessionHasNoErrors();

        $prompt = implode('', array_filter($this->prompts, fn (string $prompt) => str_contains($prompt, 'Drinx corner')));
        $this->assertStringContainsString('Verres', $prompt);
    }

    /** Match header is worked out before the row is stored, while the sizes on it are still the old picture's. */
    public function test_match_header_follows_the_header_of_the_same_save(): void
    {
        $picture = function (int $red, int $blue): string {
            $image = imagecreatetruecolor(1200, 400);
            imagefill($image, 0, 0, imagecolorallocate($image, $red, 30, $blue));
            ob_start();
            imagepng($image);

            return ob_get_clean();
        };
        $this->schedule();
        StoredFiles::put(self::HEADER, $picture(220, 30));
        (new GenerateRoleImageVariants($this->role->id, self::HEADER, 'header'))->handle();
        $this->assertNotNull($this->role->fresh()->imageVariantFilename(960, 'header'), 'fixture: the old header has its sizes');

        // The new header's own job samples it again once it has run; this is what the page shows until then.
        Queue::fake([GenerateRoleImageVariants::class]);

        $this->send(
            $this->form(['aurora_palette' => 'header', 'header_style' => 'banner', 'header_image' => '']),
            $this->files(['header_image_url' => UploadedFile::fake()->createWithContent('new.png', $picture(30, 220))]),
        )->assertSessionHasNoErrors();

        $first = Aurora::colorList(DB::table('aurora_settings')->where('role_id', $this->role->id)->value('colors'))[0];
        [$red, , $blue] = sscanf($first, '#%02x%02x%02x');
        $this->assertGreaterThan($red, $blue, "{$first} is the old header's");
    }

    /** What MySQL answers the transaction it picked. */
    private function deadlock(string $sql, array $bindings): QueryException
    {
        $cause = new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
        $cause->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'];

        return new QueryException('mysql', $sql, $bindings, $cause);
    }

    /** @return array<string, array{0: string}> */
    public static function deadlocks(): array
    {
        return ['at one of its last rows' => ['guest_page_settings'], 'in the glossary, whose own failure is a refusal' => ['translation_glossary_entries']];
    }

    /**
     * MySQL ends the transaction of the save it picks. The save is written again from the start, from
     * the schedule as it was filled: everything is there, and once.
     */
    #[DataProvider('deadlocks')]
    public function test_a_save_that_loses_a_deadlock_is_tried_again_and_stored_once(string $table): void
    {
        $this->schedule();
        // Without Outlook's switch: two tries of every step read its settings more often than QueryGuard lets one save.
        $form = Arr::except($this->form(), 'microsoft_publish_on_arrival');
        $lost = 0;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$lost, $table) {
            if ($lost === 0 && DB::transactionLevel() > 0 && str_starts_with($sql, "insert into `{$table}`")) {
                $lost++;
                DB::connection()->getPdo()->exec('ROLLBACK');
                $this->assertSame('Before', DB::table('roles')->where('id', $this->role->id)->value('name'), 'fixture: MySQL has taken everything back');

                throw $this->deadlock($sql, $bindings);
            }
        });

        $this->send($form, $this->files())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('role.view_admin', ['subdomain' => 'after-the-save', 'tab' => 'schedule']));

        $this->assertSame(1, $lost);
        $this->assertEveryRowIsStored();
        $this->assertSame(2, array_count_values($this->asked)['mail'], 'one to the new address and one to the shared one');
        $this->assertSame(1, array_count_values($this->asked)['google createWebhook']);
        $this->assertSame([], $this->whileLocked, 'done while rows were locked');
        Storage::assertMissing(StoredFiles::path(self::PROFILE));
    }

    /** The order every other writer takes them in; the other way round a rename and a sale wait for each other. */
    public function test_two_saves_lock_the_events_then_the_schedule_and_then_what_hangs_from_it(): void
    {
        $this->schedule();
        $form = $this->form();
        $locks = [];
        DB::connection()->beforeExecuting(function (string $sql) use (&$locks) {
            if (DB::transactionLevel() > $this->level && preg_match('/^\s*(?:insert (?:ignore )?into|update|delete from|select .* from) `?(\w+)/i', $sql, $m)
                && (! str_starts_with($sql, 'select') || str_ends_with($sql, 'for update'))) {
                $locks[] = str_starts_with($sql, 'select') ? $m[1].' for update' : $m[1];
            }
        });

        $this->send($form, $this->files())->assertSessionHasNoErrors();

        $locks = array_values(array_diff($locks, ['audit_logs']));
        $this->assertSame(['events', 'roles for update'], array_slice($locks, 0, 2));
        $this->assertNotContains('events', array_slice($locks, 2), 'an event is locked after the schedule');
    }
}
