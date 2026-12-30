<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Ai\AiImageIssuance;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;
use App\Services\Translation\TranslationGlossary;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        Mail::fake();
        config([
            'app.hosted' => true,
            'services.map.geocoder_url' => 'https://lookup.test/search',
            'services.google.backend' => 'test-key',
            'services.digitalocean.api_token' => 'test-token',
            'services.digitalocean.app_id' => 'app-123',
            'services.microsoft' => ['client_id' => 'id', 'client_secret' => 'secret', 'redirect' => 'https://app.test/callback', 'tenant' => 'common', 'webhook_secret' => 'hook'],
        ]);
    }

    /** Somebody else's servers, each request noted; `$answers` puts an answer of its own to a host. */
    private function outside(array $answers = []): void
    {
        $domains = [['domain' => 'eventschedule.com', 'type' => 'PRIMARY', 'zone' => '']];
        $note = fn ($request) => $this->asked[] = $request->method().' '.parse_url($request->url(), PHP_URL_HOST);

        Http::preventStrayRequests();
        Http::fake($answers + [
            'maps.googleapis.com/*' => function ($request) use ($note) {
                $note($request);

                return Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 40.1, 'lng' => -73.9]], 'formatted_address' => '9 New Street', 'place_id' => 'place-9']]]);
            },
            'graph.microsoft.com/*' => function ($request) use ($note) {
                $note($request);

                return $request->method() === 'DELETE' ? Http::response('', 204) : Http::response(['id' => 'sub-new', 'expirationDateTime' => now()->addDays(2)->toIso8601String()], 201);
            },
            'api.digitalocean.com/*' => function ($request) use ($note, &$domains) {
                $note($request);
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
                $this->asked[] = 'google deleteWebhook';

                return true;
            });
            $mock->shouldReceive('createWebhook')->andReturnUsing(function () {
                $this->asked[] = 'google createWebhook';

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

        $this->asked = [];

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

    /** Every row of every table, and every stored file with what is in it. */
    private function everything(): array
    {
        $rows = [];
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            if ($stored = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row))->sort()->values()->all()) {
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
        $this->assertSame([], array_values(array_filter($this->asked, fn ($call) => $call !== 'GET maps.googleapis.com')), 'somebody outside was told');
        Mail::assertNothingSent();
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

        $role = $this->role->fresh();
        $this->assertSame(['After', 'after-the-save', 'after@gmail.com', null], [$role->name, $role->subdomain, $role->email, $role->email_verified_at]);
        $this->assertSame(['9 New Street', 'place-9'], [$role->address1, $role->google_place_id]);
        $pivot = RoleUser::where('role_id', $role->id)->where('user_id', $this->owner->id)->firstOrFail();
        $this->assertSame(['cal-new', 'out-new'], [$pivot->google_calendar_id, $pivot->microsoft_calendar_id]);
        $this->assertSame(['new_sale' => false], json_decode($pivot->notification_settings, true));
        $this->assertSame(['from', 'hook-new', 'from', 'sub-new', null], [$role->sync_direction, $role->google_webhook_id, $role->microsoft_sync_direction, $role->microsoft_webhook_id, $role->microsoft_sync_token]);
        $this->assertSame('pending', $role->custom_domain_status);
        $this->assertSame('Swing', Event::where('name', 'Trio')->value('category_name'));
        $this->assertSame(['Drinx'], DB::table('translation_glossary_entries')->where('role_id', $role->id)->pluck('term')->all());
        $this->assertSame(['Regular'], TicketPreset::where('role_id', $role->id)->pluck('name')->all());
        $this->assertSame(['Attic', 'Big room'], $role->groups()->reorder('name')->pluck('name')->all());
        $this->assertSame(['New source'], $role->sources()->get()->map(fn ($source) => Role::find($source->source_role_id)->name)->all());
        $this->assertSame(['gallery_draft.jpg', 'gallery_kept.jpg'], GalleryImage::where('role_id', $role->id)->orderBy('sort_order')->pluck('filename')->all());
        foreach (['aurora_settings', 'guest_page_settings', 'ticket_reminder_settings', 'custom_domain_settings', 'venue_map_settings', 'new_event_settings', 'calendar_sync_settings'] as $table) {
            $this->assertSame(1, DB::table($table)->where('role_id', $role->id)->count(), $table);
        }
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'schedule.update')->count());

        // The new pictures are named by the row and on the disk; what they replaced is gone.
        $row = $role->getAttributes();
        $logo = json_decode($row['sponsor_logos'], true)[0]['logo'];
        $this->assertSame([self::AI_BACKGROUND, 'image'], [$row['background_image_url'], $row['background']]);
        foreach ([$row['profile_image_url'], $row['header_image_url'], $row['background_image_url'], $logo, 'gallery_draft.jpg', 'gallery_kept.jpg'] as $file) {
            Storage::assertExists(StoredFiles::path($file));
        }
        foreach ([self::PROFILE, self::HEADER, self::LOGO, ImageUtils::variantFilename(self::PROFILE, 480), 'gallery_removed.jpg'] as $file) {
            Storage::assertMissing(StoredFiles::path($file));
        }
        $this->assertNull(AiImageIssuance::accept('background', self::AI_BACKGROUND, $role), 'its record is used up');

        // Asked once each.
        $asked = array_count_values($this->asked);
        ksort($asked);
        $this->assertSame([
            'DELETE graph.microsoft.com' => 1, 'GET api.digitalocean.com' => 1, 'GET maps.googleapis.com' => 1, 'POST graph.microsoft.com' => 1,
            'PUT api.digitalocean.com' => 1, 'google createWebhook' => 1, 'google deleteWebhook' => 1,
        ], $asked);
    }
}
