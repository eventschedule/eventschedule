<?php

namespace Tests\Feature\Characterization;

use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\User;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use App\Services\Backups\BackupValidator;
use App\Services\Events\EventTranslations;
use App\Services\GuestPages\Aurora;
use App\Services\Translation\TranslationGlossary;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A golden master of a backup's round trip, written before BackupService is filed into classes of
 * its own (lane 18c of the refactor campaign).
 *
 * One schedule is seeded with a row in every table a backup carries (the schedule and its settings,
 * sub-schedules, events of each kind, tickets and a pass, a promo code, sales in one order with
 * their lines, refunds and an installment plan, the agenda, a poll, fan content, feedback, a
 * waitlist and interest list, newsletters with their recipients, segments and A/B test, the
 * unsubscribes and account-less subscribers, a gift card, a promoter link, booking details, an
 * appointment type, a seating plan and a booked snapshot of it, and pictures of every kind), then
 * exported with its pictures, packed into an archive as the export job packs one, and restored
 * for the same owner. What is recorded: the export as the file carries it, the restore's report,
 * every row the restore wrote or changed in every table, and the files it stored. Ids are written
 * as the table and the row's place in it, so the record does not depend on the database's
 * counters; times are frozen; random strings come from a sequence.
 *
 * It runs three times: selfhosted; hosted for an owner who has not paid, where the export leaves out
 * the newsletter audience and the restore files the waitlist and interest list as not live; and
 * selfhosted again from an archive edited by hand, whose rows that cannot be restored are refused
 * one by one.
 *
 * BACKUP_GOLDEN_WRITE=1 writes golden/backup_round_trip.json afresh: do that only on purpose, and
 * read the diff.
 */
class BackupRoundTripCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const GOLDEN = __DIR__.'/golden/backup_round_trip.json';

    /** Bookkeeping tables a restore has no business in, and whose rows are not about the restore. */
    private const SKIPPED_TABLES = ['migrations', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'sessions'];

    /** Columns that are ids of another table without a foreign key saying which. */
    private const ID_COLUMNS = [
        'sales.group_id' => 'sales',
        'sales.order_id' => 'sales',
        'sales.newsletter_id' => 'newsletters',
        'sales.promo_code_id' => 'promo_codes',
        'sales.gift_card_id' => 'gift_cards',
        'sales.promoter_link_id' => 'promoter_links',
        'events.appointment_type_id' => 'appointment_types',
        'events.creator_role_id' => 'roles',
        'events.seating_plan_id' => 'seating_plans',
        'events.custom_field_values_role_id' => 'roles',
        'newsletters.ab_test_id' => 'newsletter_ab_tests',
        'tickets.pass_scope_group_id' => 'groups',
        'seating_seats.source_seat_id' => 'seating_seats',
        'seating_seats.sale_id' => 'sales',
        'seating_seats.sale_ticket_id' => 'sale_tickets',
        'seating_sections.ticket_id' => 'tickets',
        'seating_sections.table_ticket_id' => 'tickets',
        'backup_jobs.user_id' => 'users',
        'audit_logs.user_id' => 'users',
    ];

    /** JSON columns that hold a list of ids, or an object with id keys. */
    private const JSON_ID_COLUMNS = [
        'newsletters.event_ids' => 'events',
        'newsletters.segment_ids' => 'newsletter_segments',
        'promo_codes.ticket_ids' => 'tickets',
        'tickets.pass_event_ids' => 'events',
    ];

    private int $randomCount = 0;

    private int $uuidCount = 0;

    private array $ranks = [];

    private array $foreignKeys = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2031-03-14 10:00:00', 'UTC'));
        Str::createRandomStringsUsing(function (int $length) {
            $this->randomCount++;

            return str_pad(base_convert((string) $this->randomCount, 10, 36), $length, 'q', STR_PAD_LEFT);
        });
        Str::createUuidsUsing(function () {
            $this->uuidCount++;

            return Uuid::fromString(sprintf('00000000-0000-4000-8000-%012d', $this->uuidCount));
        });
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        Str::createUuidsNormally();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_selfhosted_schedule_comes_back_as_it_went(): void
    {
        config(['app.hosted' => false]);

        $this->assertGolden('selfhost', $this->roundTrip(false));
    }

    public function test_a_hosted_schedule_comes_back_for_an_owner_who_has_not_paid(): void
    {
        config(['app.hosted' => true]);

        $this->assertGolden('hosted', $this->roundTrip(true));
    }

    public function test_a_hand_edited_archive_restores_what_it_can(): void
    {
        config(['app.hosted' => false]);

        $this->assertGolden('edited', $this->roundTrip(false, function (array $json) {
            // A backup is a file its owner can edit. Each row below is refused on its own, and
            // counted where the restore counts it; the rest of the schedule comes back.
            $schedule = &$json['schedules'][0];
            $schedule['groups'][] = ['_ref_id' => 990001, 'name' => str_repeat('g', 300), 'slug' => 'too-long'];
            $schedule['events'][0]['tickets'][] = ['_ref_id' => 990002, 'type' => '', 'price' => 5];
            $schedule['events'][0]['promo_codes'][] = ['_ref_id' => 990003, 'code' => 'BOGUS', 'type' => 'bogus', 'value' => 1];
            $schedule['events'][0]['sales'][0]['sale_tickets'][] = ['_ref_id' => 990004, '_ticket_ref_id' => 990005, 'quantity' => 1];
            $schedule['events'][] = ['_ref_id' => 990006, 'name' => 'No date at all'];
            $schedule['newsletters'][] = ['_ref_id' => 990007, 'subject' => 'Bogus', 'status' => 'bogus'];
            // Longer than the restore allows, and within it but longer than the column: both refused.
            $schedule['events'][] = ['_ref_id' => 990008, 'name' => str_repeat('n', 1001), 'starts_at' => '2031-07-01 20:00:00'];
            $schedule['events'][] = ['_ref_id' => 990009, 'name' => str_repeat('m', 1000), 'starts_at' => '2031-07-02 20:00:00'];
            // A plan from before the room's selling rules were carried: the defaults it had then.
            $schedule['seating_plans'][] = ['_ref_id' => 990010, 'name' => 'Old plan'];
            // Booking details named only in spaces are skipped; a name is kept trimmed.
            $schedule['participant_bookings'][] = ['name' => '   ', 'notes' => 'Nobody'];
            $schedule['participant_bookings'][] = ['name' => '  The Trio  ', 'promo_text' => '  Trio words  '];
            // A picture the archive does not name or does not hold is skipped, and the next one
            // still comes back.
            array_unshift($schedule['events'][0]['photos'], ['_photo_image' => 'images/not-in-the-archive.png', 'guest_name' => 'Ghost'], ['guest_name' => 'No file']);
            // Wider than a picture the restore takes; and a file named without an extension.
            $schedule['events'][0]['photos'][] = ['_photo_image' => 'images/too-wide.png', 'guest_name' => 'Wide'];
            $schedule['events'][0]['photos'][] = ['_photo_image' => 'images/no-extension', 'guest_name' => 'Plain'];
            // Longer than a week: refused like an event with no date.
            $schedule['events'][] = ['_ref_id' => 990011, 'name' => 'A month long', 'slug' => 'a-month-long', 'starts_at' => '2031-07-03 20:00:00', 'duration' => 10081];
            // A list and a key of the archive's own ahead of the fields: both are passed over, and
            // the fields after them still come back. Marked internal but not draft, and private: an
            // internal event is always a draft and never private.
            $schedule['events'][] = ['tickets' => [], '_note' => 'kept out', 'name' => 'Keys in another order', 'slug' => 'keys-in-another-order', 'starts_at' => '2031-07-04 20:00:00', 'duration' => 2, 'is_internal' => true, 'is_draft' => false, 'is_private' => true];
            // A graphic setting that is not a list of settings is dropped; the English description
            // and banner are rendered as the schedule's own are.
            $schedule['role']['graphic_settings'] = 5;
            $schedule['role']['description_en'] = 'Words *in English*';
            $schedule['role']['banner_message_en'] = 'Banner *in English*';
            // Seating rows written without their measures come back with a new row's defaults; a
            // section's place and capacity come back as written; a table or a seat whose section
            // did not come back is skipped and the next one is not; a seat keeps its table; and a
            // snapshot's table section keeps its ticket.
            $plan = &$schedule['seating_plans'][0];
            $plan['decorations'][] = ['_level_ref_id' => $plan['levels'][0]['_ref_id']];
            $plan['sections'][0]['x'] = 15;
            $plan['sections'][0]['capacity'] = 120;
            $plan['seats'][] = ['_section_ref_id' => $plan['sections'][1]['_ref_id'], '_table_ref_id' => $plan['tables'][0]['_ref_id'], 'seat_label' => 'T1-1', 'position' => 9];
            array_unshift($plan['seats'], ['_section_ref_id' => 999999, 'seat_label' => 'Lost']);
            array_unshift($plan['tables'], ['_section_ref_id' => 999999, 'label' => 'Lost']);
            $plan['tables'][] = ['_section_ref_id' => $plan['sections'][1]['_ref_id'], 'label' => 'T2', 'booking_mode' => 'seat', 'width' => 80, 'height' => 80];
            unset($plan);
            $mapSection = &$schedule['events'][0]['seating_maps'][0]['sections'][0];
            $mapSection['_table_ticket_ref_id'] = $mapSection['_ticket_ref_id'];
            unset($mapSection);
            unset($schedule);

            return $json;
        }, [
            'images/too-wide.png' => $this->png(10001, 1),
            'images/no-extension' => $this->png(4, 4),
        ]));
    }

    public function test_a_schedule_whose_language_the_restore_does_not_know_is_refused_whole(): void
    {
        config(['app.hosted' => false]);
        $owner = User::factory()->create();
        $schedules = [
            ['role' => ['name' => 'Five letters', 'type' => 'venue', 'language_code' => 'pt-BR', 'translation_language_code' => 'pt-PT']],
            ['role' => ['name' => 'Six letters', 'type' => 'venue', 'language_code' => 'pt-BRX']],
            ['role' => ['name' => 'Six letters too', 'type' => 'venue', 'translation_language_code' => 'pt-PTX']],
        ];
        $job = BackupJob::create(['user_id' => $owner->id, 'type' => 'import', 'status' => 'processing']);

        $report = (new BackupImporter)->importSchedules(['meta' => ['version' => '1.0'], 'schedules' => $schedules], [0, 1, 2], $owner->id, $job);

        $this->assertSame([false, true, true], array_map(fn ($row) => isset($row['error']), $report));
        $this->assertSame(['Five letters'], Role::where('user_id', $owner->id)->pluck('name')->all());
    }

    public function test_an_uploaded_backup_is_checked_and_summarised(): void
    {
        $service = new BackupValidator;
        $record = [];

        $files = [
            'no meta' => ['schedules' => []],
            'unknown version' => ['meta' => ['version' => '2.0'], 'schedules' => [['role' => ['name' => 'A', 'type' => 'venue']]]],
            'no schedules' => ['meta' => ['version' => '1.0'], 'schedules' => []],
            'too many' => ['meta' => ['version' => '1.0'], 'schedules' => array_fill(0, 51, ['role' => ['name' => 'A', 'type' => 'venue']])],
            'fifty' => ['meta' => ['version' => '1.0'], 'schedules' => array_fill(0, 50, ['role' => ['name' => 'A', 'type' => 'venue']])],
            'bad rows' => ['meta' => ['version' => '1.0'], 'schedules' => [
                ['role' => 'x'],
                ['nothing' => true],
                ['role' => ['name' => '', 'type' => 'talent']],
                ['role' => ['name' => 'B', 'type' => 'vendor']],
                ['role' => ['name' => 'C']],
                ['role' => ['name' => 'D', 'type' => 'curator']],
            ]],
        ];
        foreach ($files as $name => $data) {
            $record['validate'][$name] = $service->validateBackupJson($data);
        }

        $record['preview'] = $service->getImportPreview(['meta' => ['version' => '1.0'], 'schedules' => [
            ['role' => ['subdomain' => 'one', 'name' => 'One', 'type' => 'venue'], 'events' => [
                ['starts_at' => '2030-05-01 10:00:00', 'tickets' => [[], []], 'sales' => [[]]],
                ['starts_at' => '2030-02-01 10:00:00', 'tickets' => [[]], 'sales' => []],
                ['starts_at' => '', 'tickets' => [], 'sales' => [[], [], []]],
            ], 'newsletters' => [[], []]],
            ['role' => ['subdomain' => 'two', 'name' => 'Two', 'type' => 'curator'], 'events' => [
                ['starts_at' => '2030-07-04 10:00:00'],
                ['starts_at' => '2030-07-20 10:00:00'],
            ]],
            ['role' => [], 'events' => []],
            [],
        ]]);

        $this->assertGolden('upload', $record);
    }

    private function assertGolden(string $name, array $record): void
    {
        // A float is written as text: JSON does not keep 3.0 apart from 3.
        array_walk_recursive($record, function (&$value) {
            if (is_float($value)) {
                $value = 'float:'.$value;
            }
        });
        $golden = file_exists(self::GOLDEN) ? json_decode(file_get_contents(self::GOLDEN), true) : [];

        if (getenv('BACKUP_GOLDEN_WRITE')) {
            $golden[$name] = $record;
            ksort($golden);
            @mkdir(dirname(self::GOLDEN), 0777, true);
            file_put_contents(self::GOLDEN, json_encode($golden, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        $this->assertArrayHasKey($name, $golden, 'golden/backup_round_trip.json has no record of '.$name);
        $expected = $golden[$name];
        $actual = json_decode(json_encode($record), true);
        foreach ($expected as $part => $value) {
            $this->assertSame($value, $actual[$part] ?? null, $name.': '.$part);
        }
        $this->assertSame(array_keys($expected), array_keys($actual));
    }

    private function roundTrip(bool $hosted, ?callable $edit = null, array $extraFiles = []): array
    {
        $owner = User::factory()->create([
            'name' => 'Olive Owner',
            'email' => 'olive.owner@gmail.com',
            'email_verified_at' => now(),
            'timezone' => 'America/New_York',
        ]);
        $role = $this->seedSchedule($owner, $hosted);

        $exportJob = BackupJob::create(['user_id' => $owner->id, 'type' => 'export', 'status' => 'processing']);
        $result = (new BackupExporter)->exportSchedules([$role->fresh()], true, $exportJob);
        $json = json_decode(json_encode($result['json']), true);
        // As an archive written before timezone aliases were canonicalized carries it: the restore
        // canonicalizes it. Never in the database, where a PHP without the alias refuses it (CI's).
        $json['schedules'][0]['role']['timezone'] = 'Asia/Calcutta';
        if ($edit) {
            $json = $edit($json);
        }

        $zipPath = 'backups/round-trip.zip';
        $full = Storage::disk('local')->path($zipPath);
        @mkdir(dirname($full), 0777, true);
        $zip = new \ZipArchive;
        $zip->open($full, \ZipArchive::CREATE);
        $zip->addFromString('backup.json', json_encode($json));
        foreach ($result['images'] as $key => $storagePath) {
            $zip->addFromString($key, Storage::get($storagePath));
        }
        foreach ($extraFiles as $key => $bytes) {
            $zip->addFromString($key, $bytes);
        }
        $zip->close();

        // A gift card's code is unique on an install, so restoring onto the install it came from
        // refuses the card (and the sale that drew on it loses the link). Restore as onto another
        // install: the original card no longer holds its code.
        DB::table('gift_cards')->where('role_id', $role->id)->update(['code' => 'ELSEWHERE001']);

        $filesBefore = Storage::allFiles();
        $before = $this->snapshot();

        $importJob = BackupJob::create(['user_id' => $owner->id, 'type' => 'import', 'status' => 'processing', 'file_path' => $zipPath]);
        $report = (new BackupImporter)->importSchedules($json, [0], $owner->id, $importJob);

        $after = $this->snapshot();
        $this->readKeys($after);

        $files = [];
        foreach (array_diff(Storage::allFiles(), $filesBefore) as $file) {
            $files[$file] = md5(Storage::get($file));
        }
        ksort($files);

        return [
            'export' => $this->plainExport($json),
            'export_progress' => $exportJob->fresh()->progress,
            'images' => array_map(fn ($path) => $path, $result['images']),
            'report' => $report,
            'rows' => $this->changedRows($before, $after),
            'files' => $files,
        ];
    }

    private function png(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return ob_get_clean();
    }

    private function storedImage(string $name): string
    {
        ob_start();
        $image = imagecreatetruecolor(8, 6);
        imagefill($image, 0, 0, imagecolorallocate($image, strlen($name) * 7 % 255, 90, 160));
        imagepng($image);
        $path = config('filesystems.default') == 'local' ? 'public/'.$name : $name;
        Storage::put($path, ob_get_clean());

        return $name;
    }

    private function seedSchedule(User $owner, bool $hosted): Role
    {
        $profile = $this->storedImage('profile_fixture.png');
        $background = $this->storedImage('background_fixture.png');
        $roleLogo = $this->storedImage('sponsor_role_fixture.png');
        $eventLogo = $this->storedImage('sponsor_event_fixture.png');
        $flyer = $this->storedImage('flyer_fixture.png');
        $photo = $this->storedImage('photo_fixture.png');
        $galleryRole = $this->storedImage('gallery_role_fixture.png');
        $galleryEvent = $this->storedImage('gallery_event_fixture.jpeg');

        $role = $this->createRole($owner, 'venue', [
            'name' => 'Harbour Hall',
            'email' => 'olive.owner@gmail.com',
            'plan_type' => $hosted ? 'free' : 'enterprise',
            'plan_expires' => $hosted ? now()->subYear()->format('Y-m-d') : now()->addYear()->format('Y-m-d'),
            'trial_ends_at' => null,
            'timezone' => 'Asia/Kolkata',
            'language_code' => 'en',
            'phone' => '+15555550100',
            'website' => 'https://harbour.example.org/hall',
            'address1' => '1 Pier Road',
            'city' => 'Haifa',
            'state' => 'North',
            'postal_code' => '3100',
            'description' => "**Bold** harbour hall\n\nSecond paragraph",
            'short_description' => 'A hall by the sea',
            'banner_enabled' => true,
            'banner_message' => 'Banner *note*',
            'accept_requests' => true,
            'require_approval' => true,
            'use_24_hour_time' => true,
            'header_style' => 'banner',
            'background' => 'image',
            'list_animation' => 'fade',
            'accent_color' => '#336699',
            'font_family' => 'Inter',
            'custom_css' => 'body { color: red; }',
            'event_custom_fields' => json_encode(['abc123' => ['name' => 'Room', 'type' => 'string', 'show_on_event_page' => true]]),
            'graphic_settings' => json_encode(['layout' => 'grid', 'link_enabled' => true, 'link_key' => 'secret-link']),
            'agenda_ai_prompt' => "Line one\r\nLine two",
            'federation_enabled' => true,
            'promotions_opt_out' => true,
            'announce_new_events' => true,
            'stay22_enabled' => true,
            'stay22_aid' => 'aid-123',
            'show_subscribe_panel' => false,
            'feedback_enabled' => true,
            'feedback_delay_hours' => 6,
            'fan_comments_enabled' => true,
            'first_day_of_week' => 1,
            'sponsor_logos' => json_encode([
                ['name' => 'Local Sponsor', 'logo' => $roleLogo, 'url' => 'https://sponsor.example.org', 'tier' => 'gold'],
                ['name' => 'Remote Sponsor', 'logo' => 'https://cdn.example.org/logo.png', 'url' => null, 'tier' => ''],
                ['name' => 'Sneaky Sponsor', 'logo' => 'https://cdn.example.org/../profile_x.png', 'url' => null, 'tier' => ''],
            ]),
            'custom_labels' => json_encode(['tickets' => 'Seats']),
            'social_links' => json_encode([['url' => 'https://instagram.com/harbour']]),
            'payment_links' => json_encode([['url' => 'https://pay.example.org/harbour']]),
            'youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']]),
            'profile_image_url' => $profile,
            'header_image_url' => 'https://cdn.example.org/header.png',
            'background_image_url' => $background,
            'gift_cards_enabled' => true,
            'gift_card_amounts' => json_encode([25, 50]),
            'gift_card_currency_code' => 'USD',
            'booking_form_config' => json_encode(['require_phone' => true]),
        ]);
        // As an old archive or another install could carry it: the restore normalises these.
        DB::table('roles')->where('id', $role->id)->update(['country_code' => 'ISR', 'subdomain' => 'harbour-hall']);
        $role = $role->fresh();

        Aurora::saveSettings($role, 'accent', '#112233,#445566', 4242, false);
        TranslationGlossary::save($role, [['term' => 'Hall', 'translation' => 'Salle'], ['term' => 'Pier', 'translation' => null]]);
        DB::table('guest_page_settings')->updateOrInsert(['role_id' => $role->id], ['show_next_event' => true, 'page_mode' => 'list', 'list_image_size' => 'large']);
        DB::table('ticket_reminder_settings')->updateOrInsert(['role_id' => $role->id], ['enabled' => true, 'hours_before' => 48]);

        $groupA = $this->createGroup($role, ['name' => 'Concerts', 'slug' => 'live-music', 'color' => '#ff0000']);
        $groupB = $this->createGroup($role, ['name' => 'Talks', 'slug' => '', 'color' => null]);

        DB::table('gallery_images')->insert([
            ['role_id' => $role->id, 'event_id' => null, 'filename' => $galleryRole, 'caption' => ' Harbour at dusk ', 'credit' => 'Sam', 'width' => 8, 'height' => 6, 'color' => '#AABBCC', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['role_id' => $role->id, 'event_id' => null, 'filename' => 'https://cdn.example.org/far.png', 'caption' => null, 'credit' => null, 'width' => null, 'height' => null, 'color' => null, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()],
            // A row whose file is gone from storage: left out of the archive.
            ['role_id' => $role->id, 'event_id' => null, 'filename' => 'gallery_gone_fixture.png', 'caption' => 'Gone', 'credit' => null, 'width' => null, 'height' => null, 'color' => null, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Seating: a plan, and a snapshot of it for one date with a sold seat.
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'Main House', 'description' => 'The big room', 'orphan_rule_enabled' => false, 'orphan_rule_min_gap' => 2, 'orphan_rule_lift_pct' => 75]);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground', 'position' => 0, 'width' => 800, 'height' => 600]);
        DB::table('seating_decorations')->insert(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'kind' => 'stage', 'label' => 'Stage', 'x' => 10, 'y' => 20, 'width' => 300, 'height' => 40, 'rotation' => 0, 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0, 'color' => '#4E81FA', 'x' => 0, 'y' => 100]);
        $templateSeats = [];
        foreach ([1, 2, 3] as $n) {
            $templateSeats[$n] = SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n, 'x' => $n * 26, 'kind' => $n === 3 ? 'wheelchair' : 'seat', 'aisle_after' => $n === 2]);
        }
        $tableSection = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Tables', 'band' => 'Tables', 'kind' => 'tables', 'position' => 1, 'color' => '#22D3EE', 'x' => 0, 'y' => 300]);
        DB::table('seating_tables')->insert(['seating_section_id' => $tableSection->id, 'label' => 'T1', 'shape' => 'round', 'seat_count' => 4, 'booking_mode' => 'whole', 'x' => 5, 'y' => 6, 'rotation' => 0, 'width' => 80, 'height' => 80, 'created_at' => now(), 'updated_at' => now()]);

        $apptType = $this->createAppointmentType($role, [
            'name' => 'Studio Tour',
            'slug' => 'studio-tour',
            'description' => 'A walk around',
            'duration_minutes' => 45,
            'buffer_before_minutes' => 5,
            'location_type' => 'online',
            'location_url' => 'https://meet.example.org/tour',
            'price' => 15,
            'currency_code' => 'USD',
            'requires_approval' => true,
            'capacity' => 3,
            'custom_fields' => ['q1' => ['name' => 'Why?', 'type' => 'string']],
            'ask_phone' => true,
        ]);

        $main = $this->event($role, [
            'name' => 'Harbour Jazz Night',
            'slug' => 'harbour-jazz-night',
            'starts_at' => '2031-04-01 18:30:00',
            'duration' => 3,
            'description' => "Live *jazz*\n\n- one\n- two",
            'ticket_notes' => 'Bring **ID**',
            'payment_instructions' => 'Pay at the _door_',
            'tickets_enabled' => true,
            'ticket_currency_code' => 'USD',
            'payment_method' => 'cash',
            'days_of_week' => '0100010',
            'recurring_frequency' => 'weekly',
            'recurring_include_dates' => ['2031-04-05'],
            'recurring_exclude_dates' => ['2031-04-08'],
            'custom_field_values' => json_encode(['abc123' => 'Main room']),
            'custom_field_values_role_id' => $role->id,
            'creator_role_id' => $role->id,
            'external_id' => 'ext-jazz-1',
            'contact_name' => 'Casey Contact',
            'contact_email' => 'casey@example.org',
            'contact_phone' => '+15555550101',
            'is_guest_submission' => false,
            'sponsor_mode' => 'custom',
            'sponsor_logos' => json_encode([
                ['name' => 'Event Remote', 'logo' => 'https://cdn.example.org/event-logo.png', 'url' => null, 'tier' => ''],
                ['name' => 'Event Local', 'logo' => $eventLogo, 'url' => null, 'tier' => ''],
            ]),
            'flyer_image_url' => $flyer,
            'seating_plan_id' => $plan->id,
            'agenda_ai_prompt' => "Agenda\r\nprompt",
        ], ['group_id' => $groupA->id]);
        DB::table('events')->where('id', $main->id)->update(['rescheduled_at' => '2031-03-01 09:00:00', 'ical_sequence' => 3, 'name_en' => 'Harbour Jazz Night EN']);
        (new EventTranslations($main->fresh()))->markTranslationManual('name', 'Harbour Jazz Night', 'fr');
        $main = $main->fresh();

        $cancelled = $this->event($role, [
            'name' => 'Cancelled Talk',
            'slug' => 'cancelled-talk',
            'starts_at' => '2031-05-02 12:00:00',
            'creator_role_id' => $role->id,
            'is_internal' => true,
            'is_draft' => true,
        ], ['group_id' => $groupB->id]);
        DB::table('events')->where('id', $cancelled->id)->update(['is_cancelled' => true, 'cancelled_at' => '2031-03-10 08:00:00']);

        $booking = $this->event($role, [
            'name' => 'Guest Name Booking',
            'slug' => 'guest-name-booking',
            'starts_at' => '2031-04-10 09:00:00',
            'creator_role_id' => $role->id,
            'is_guest_submission' => true,
        ], ['is_accepted' => null]);
        DB::table('events')->where('id', $booking->id)->update(['appointment_type_id' => $apptType->id]);

        $listed = $this->event($role, [
            'name' => 'Somebody Else Event',
            'slug' => 'somebody-else-event',
            'starts_at' => '2031-06-01 20:00:00',
            'custom_field_values' => json_encode(['zzz' => 'theirs']),
            'external_id' => 'theirs-1',
        ], ['is_accepted' => false]);

        $stalls = $this->createTicket($main, ['type' => 'Stalls', 'price' => 40, 'quantity' => 100, 'seating_band' => 'Stalls', 'description' => 'Near the *stage*', 'custom_fields' => ['t1' => ['name' => 'Diet', 'type' => 'string']], 'sales_end_at' => '2031-04-01 17:00:00']);
        $pass = $this->createTicket($main, ['type' => 'Season Pass', 'price' => 200, 'quantity' => 10, 'is_pass' => true, 'pass_usage_type' => 'limited', 'pass_max_uses' => 5, 'pass_valid_days' => 90, 'pass_scope' => 'selected_events', 'pass_scope_group_id' => $groupA->id, 'pass_event_ids' => [$main->id, $cancelled->id], 'pass_allow_booking' => true, 'pass_seats_per_occurrence' => 2, 'pass_cancel_cutoff_hours' => 12, 'pass_late_cancel_policy' => 'refund', 'pass_admits_per_event' => 1]);
        DB::table('seating_sections')->where('id', $section->id)->update(['ticket_id' => $stalls->id]);

        $promo = DB::table('promo_codes')->insertGetId(['event_id' => $main->id, 'code' => 'JAZZ10', 'type' => 'percentage', 'value' => 10, 'max_uses' => 50, 'times_used' => 2, 'expires_at' => '2031-04-01 00:00:00', 'is_active' => true, 'ticket_ids' => json_encode([$stalls->id, $pass->id]), 'created_at' => now(), 'updated_at' => now()]);
        $giftCard = DB::table('gift_cards')->insertGetId(['role_id' => $role->id, 'code' => 'GIFTCODE0001', 'secret' => str_repeat('s', 32), 'amount' => 50, 'remaining_amount' => 30, 'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash', 'transaction_reference' => 'gc-ref', 'purchaser_name' => 'Pat Purchaser', 'purchaser_email' => 'pat@example.org', 'recipient_name' => 'Rae Recipient', 'recipient_email' => 'rae@example.org', 'message' => 'Enjoy', 'valid_days' => 365, 'activated_at' => '2031-01-01 00:00:00', 'expires_at' => '2032-01-01 00:00:00', 'created_at' => '2030-12-31 12:00:00', 'updated_at' => now()]);
        $promoter = DB::table('promoter_links')->insertGetId(['role_id' => $role->id, 'name' => '  Radio Station  ', 'code' => 'radio', 'commission_percent' => 12.5, 'clicks' => 7, 'first_click_at' => '2031-02-01 00:00:00', 'archived_at' => null, 'created_at' => '2031-01-15 00:00:00', 'updated_at' => now()]);
        DB::table('promoter_links')->insert(['role_id' => $role->id, 'name' => 'Bad Code', 'code' => 'no spaces allowed!', 'commission_percent' => null, 'clicks' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $abTest = DB::table('newsletter_ab_tests')->insertGetId(['role_id' => $role->id, 'name' => 'Subject test', 'test_field' => 'subject', 'sample_percentage' => 20, 'winner_criteria' => 'open_rate', 'winner_wait_hours' => 4, 'winner_selected_at' => '2031-02-02 10:00:00', 'winner_variant' => 'B', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $newsletter = DB::table('newsletters')->insertGetId(['role_id' => $role->id, 'user_id' => $owner->id, 'subject' => 'March news', 'blocks' => json_encode([['type' => 'text', 'data' => ['content' => 'Hi']]]), 'style_settings' => json_encode(['backgroundColor' => '#ffffff']), 'template' => 'modern', 'event_ids' => json_encode([$main->id, 999999]), 'segment_ids' => null, 'status' => 'sent', 'sent_at' => '2031-03-01 12:00:00', 'ab_test_id' => $abTest, 'ab_variant' => 'A', 'sent_count' => 3, 'open_count' => 2, 'click_count' => 1, 'type' => 'schedule', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('newsletters')->insert(['role_id' => $role->id, 'user_id' => $owner->id, 'subject' => 'Held one', 'blocks' => null, 'template' => 'classic', 'status' => 'review', 'scheduled_at' => '2031-04-01 12:00:00', 'type' => 'admin', 'send_token' => 'tok', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('newsletter_recipients')->insert([
            ['newsletter_id' => $newsletter, 'user_id' => $owner->id, 'email' => 'reader1@example.org', 'name' => 'Reader One', 'token' => 'r1', 'status' => 'sent', 'sent_at' => '2031-03-01 12:00:00', 'error_message' => null, 'opened_at' => '2031-03-01 13:00:00', 'open_count' => 2, 'clicked_at' => null, 'click_count' => 0],
            ['newsletter_id' => $newsletter, 'user_id' => null, 'email' => 'reader2@example.org', 'name' => null, 'token' => 'r2', 'status' => 'failed', 'sent_at' => null, 'error_message' => 'Bounced', 'opened_at' => null, 'open_count' => 0, 'clicked_at' => null, 'click_count' => 0],
        ]);
        $segment = DB::table('newsletter_segments')->insertGetId(['role_id' => $role->id, 'name' => 'Jazz buyers', 'type' => 'ticket_buyers', 'filter_criteria' => json_encode(['event_id' => $main->id, 'group_id' => $groupA->id]), 'created_at' => now(), 'updated_at' => now()]);
        $segment2 = DB::table('newsletter_segments')->insertGetId(['role_id' => $role->id, 'name' => 'Everyone on the install', 'type' => 'all_users', 'filter_criteria' => json_encode(['event_id' => 999999, 'group_id' => 999999]), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('newsletter_segment_users')->insert(['newsletter_segment_id' => $segment, 'user_id' => $owner->id, 'email' => 'seg@example.org', 'name' => 'Seg Member', 'created_at' => now()]);
        DB::table('newsletters')->where('id', $newsletter)->update(['segment_ids' => json_encode([$segment, $segment2])]);
        DB::table('newsletter_unsubscribes')->insert(['role_id' => $role->id, 'email' => 'gone@example.org', 'unsubscribed_at' => '2031-02-20 00:00:00']);
        DB::table('role_subscribers')->insert([
            ['role_id' => $role->id, 'email' => 'Sub.One@Example.org', 'name' => 'Sub One', 'locale' => 'fr', 'source' => 'guest_page', 'confirmed_at' => '2031-01-02 00:00:00', 'token' => str_repeat('a', 64), 'origin' => null, 'created_at' => '2031-01-01 00:00:00', 'updated_at' => now()],
            ['role_id' => $role->id, 'email' => 'sub2@example.org', 'name' => null, 'locale' => null, 'source' => 'import', 'confirmed_at' => null, 'token' => str_repeat('b', 64), 'origin' => null, 'created_at' => '2031-01-03 00:00:00', 'updated_at' => now()],
        ]);

        $paid = $this->createSale($main, $role, [
            'name' => 'Buyer Paid', 'email' => 'buyer.paid@example.org', 'phone' => '+15555550102',
            'event_date' => '2031-04-01', 'status' => 'paid', 'payment_method' => 'stripe', 'payment_amount' => 76,
            'transaction_reference' => 'pi_paid', 'discount_amount' => 4, 'gift_card_amount' => 10, 'donation_amount' => 5,
            'utm_source' => 'radio', 'utm_medium' => 'audio', 'utm_campaign' => 'spring',
            'feedback_sent_at' => '2031-04-02 10:00:00', 'reminder_sent_at' => '2031-03-31 10:00:00',
            'guest_timezone' => 'Europe/Paris', 'language_code' => 'fr', 'confirmed_at' => '2031-03-05 10:00:00',
            'paid_at' => '2031-03-05 10:00:00', 'promo_code_id' => $promo, 'gift_card_id' => $giftCard,
            'promoter_link_id' => $promoter, 'newsletter_id' => $newsletter, 'custom_value1' => 'Vegan', 'custom_value10' => 'Ten',
        ], $stalls, 2);
        $paidLine = SaleTicket::where('sale_id', $paid->id)->first();
        DB::table('sale_tickets')->where('id', $paidLine->id)->update(['custom_value2' => 'Line two', 'pass_checkins' => json_encode(['2031-04-01' => 1])]);
        $leg = $this->createSale($main, $role, ['name' => 'Buyer Leg', 'email' => 'buyer.leg@example.org', 'event_date' => '2031-04-05', 'status' => 'amount_mismatch', 'payment_amount' => 200, 'order_id' => $paid->id, 'group_id' => $paid->id, 'created_at' => '2031-03-06 10:00:00'], $pass);
        $this->createSale($main, $role, ['name' => 'Buyer Deleted', 'email' => 'buyer.deleted@example.org', 'status' => 'unpaid', 'is_deleted' => true, 'payment_method' => 'cash']);
        $this->createSale($main, $role, ['name' => 'Bad Email', 'email' => 'not-an-address', 'status' => 'paid']);
        $this->createSale($main, $role, ['name' => 'Refunded Buyer', 'email' => 'refunded@example.org', 'status' => 'refunded', 'created_at' => '2031-02-01 00:00:00', 'paid_at' => null]);
        DB::table('sale_refunds')->insert([
            ['sale_id' => $paid->id, 'amount' => 6, 'currency_code' => 'USD', 'gateway' => 'stripe', 'gateway_refund_id' => 're_1', 'status' => 'pending', 'reason' => 'Partial', 'idempotency_key' => 'live-key-1', 'created_at' => '2031-03-07 00:00:00', 'updated_at' => now()],
            ['sale_id' => $paid->id, 'amount' => 2, 'currency_code' => 'USD', 'gateway' => 'stripe', 'gateway_refund_id' => 're_2', 'status' => 'failed', 'reason' => null, 'idempotency_key' => 'live-key-2', 'created_at' => '2031-03-08 00:00:00', 'updated_at' => now()],
        ]);
        $instPlan = DB::table('sale_installment_plans')->insertGetId(['sale_id' => $paid->id, 'currency' => 'USD', 'total_amount' => 76, 'amount_paid' => 19, 'installment_count' => 4, 'status' => 'active', 'card_brand' => 'visa', 'card_last4' => '4242', 'mandate_accepted_at' => '2031-03-05 10:00:00', 'secret' => str_repeat('p', 32), 'stripe_customer_id' => 'cus_secret', 'stripe_payment_method_id' => 'pm_secret', 'created_at' => '2031-03-05 10:00:00', 'updated_at' => now()]);
        foreach ([1 => 'paid', 2 => 'scheduled', 3 => 'failed', 4 => 'scheduled'] as $seq => $status) {
            DB::table('sale_installments')->insert(['sale_installment_plan_id' => $instPlan, 'sequence' => $seq, 'amount' => 19, 'due_at' => Carbon::parse('2031-03-05')->addMonths($seq - 1), 'status' => $status, 'paid_at' => $status === 'paid' ? '2031-03-05 10:00:00' : null, 'transaction_reference' => $status === 'paid' ? 'pi_inst_1' : null, 'created_at' => now(), 'updated_at' => now()]);
        }

        // The snapshot for the sold date: one seat sold to the paid line, one held, one free.
        $map = DB::table('event_seating_maps')->insertGetId(['event_id' => $main->id, 'event_date' => '2031-04-01', 'seating_plan_id' => $plan->id, 'orphan_rule_enabled' => false, 'orphan_rule_min_gap' => 1, 'orphan_rule_lift_pct' => 80, 'materialized_at' => '2031-03-01 00:00:00', 'created_at' => now(), 'updated_at' => now()]);
        $mapLevel = DB::table('seating_levels')->insertGetId(['event_seating_map_id' => $map, 'name' => 'Ground', 'position' => 0, 'width' => 800, 'height' => 600, 'created_at' => now(), 'updated_at' => now()]);
        $mapSection = DB::table('seating_sections')->insertGetId(['event_seating_map_id' => $map, 'seating_level_id' => $mapLevel, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0, 'color' => '#4E81FA', 'x' => 0, 'y' => 100, 'ticket_id' => $stalls->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([1 => ['sold', $paid->id, $paidLine->id, null], 2 => ['held', null, null, 'house'], 3 => ['available', null, null, null]] as $n => [$status, $saleId, $lineId, $hold]) {
            DB::table('seating_seats')->insert(['event_seating_map_id' => $map, 'seating_section_id' => $mapSection, 'source_seat_id' => $templateSeats[$n]->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n, 'x' => $n * 26, 'kind' => 'seat', 'aisle_after' => false, 'status' => $status, 'sale_id' => $saleId, 'sale_ticket_id' => $lineId, 'hold_kind' => $hold, 'hold_note' => $hold ? 'Producer' : null, 'checked_in_at' => $n === 1 ? '2031-04-01 18:00:00' : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        // An untouched date: a copy of the template, which the export leaves out.
        $copy = DB::table('event_seating_maps')->insertGetId(['event_id' => $main->id, 'event_date' => '2031-04-05', 'seating_plan_id' => $plan->id, 'created_at' => now(), 'updated_at' => now()]);
        $copyLevel = DB::table('seating_levels')->insertGetId(['event_seating_map_id' => $copy, 'name' => 'Ground', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('seating_decorations')->insert(['event_seating_map_id' => $copy, 'seating_level_id' => $copyLevel, 'kind' => 'stage', 'label' => 'Stage', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $copySection = DB::table('seating_sections')->insertGetId(['event_seating_map_id' => $copy, 'seating_level_id' => $copyLevel, 'name' => 'Stalls', 'kind' => 'seated', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([1, 2, 3] as $n) {
            DB::table('seating_seats')->insert(['event_seating_map_id' => $copy, 'seating_section_id' => $copySection, 'source_seat_id' => $templateSeats[$n]->id, 'seat_label' => (string) $n, 'position' => $n, 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        }

        $partA = EventPart::create(['event_id' => $main->id, 'name' => 'Opening', 'name_en' => 'Opening EN', 'description' => 'First *set*', 'description_en' => 'First set EN', 'start_time' => '18:30', 'end_time' => '19:15', 'sort_order' => 0]);
        EventPart::create(['event_id' => $main->id, 'name' => 'Encore', 'start_time' => '21:00', 'sort_order' => 1]);
        $poll = DB::table('event_polls')->insertGetId(['event_id' => $main->id, 'question' => 'Which song?', 'options' => json_encode(['Blue', 'Green']), 'is_active' => true, 'sort_order' => 0, 'allow_user_options' => true, 'require_option_approval' => true, 'pending_options' => json_encode(['Red']), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('event_poll_votes')->insert(['event_poll_id' => $poll, 'user_id' => $owner->id, 'option_index' => 1, 'event_date' => '2031-04-01', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('event_comments')->insert([
            ['event_id' => $main->id, 'event_part_id' => $partA->id, 'event_date' => '2031-04-01', 'user_id' => $owner->id, 'guest_name' => 'Gus Guest', 'guest_email' => 'gus@example.org', 'comment' => 'Great set', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()],
            ['event_id' => $main->id, 'event_part_id' => null, 'event_date' => null, 'user_id' => null, 'guest_name' => null, 'guest_email' => null, 'comment' => 'Pending', 'is_approved' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('event_videos')->insert(['event_id' => $main->id, 'event_part_id' => $partA->id, 'event_date' => '2031-04-01', 'user_id' => null, 'guest_name' => 'Vid Fan', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('event_photos')->insert(['event_id' => $main->id, 'event_part_id' => $partA->id, 'event_date' => '2031-04-01', 'user_id' => null, 'guest_name' => 'Photo Fan', 'photo_url' => $photo, 'is_approved' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('gallery_images')->insert(['role_id' => $role->id, 'event_id' => $main->id, 'filename' => $galleryEvent, 'caption' => 'On stage', 'credit' => null, 'width' => 8, 'height' => 6, 'color' => 'blue', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('event_feedbacks')->insert(['event_id' => $main->id, 'sale_id' => $paid->id, 'event_date' => '2031-04-01', 'rating' => 5, 'comment' => 'Loved it', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ticket_waitlists')->insert([
            ['event_id' => $main->id, 'event_date' => '2031-04-01', 'name' => 'Wait One', 'email' => 'wait1@example.org', 'subdomain' => $role->subdomain, 'status' => 'waiting', 'locale' => 'en', 'notified_at' => null, 'expires_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ['event_id' => $main->id, 'event_date' => '2031-04-01', 'name' => 'Wait Two', 'email' => 'wait2@example.org', 'subdomain' => $role->subdomain, 'status' => 'purchased', 'locale' => null, 'notified_at' => '2031-03-02 00:00:00', 'expires_at' => '2031-03-03 00:00:00', 'created_at' => now(), 'updated_at' => now()],
            ['event_id' => $main->id, 'event_date' => '2031-04-01', 'name' => 'Wait Bad', 'email' => 'not-an-address', 'subdomain' => $role->subdomain, 'status' => 'waiting', 'locale' => null, 'notified_at' => null, 'expires_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('event_interests')->insert([
            ['event_id' => $main->id, 'event_date' => '2031-04-01', 'email' => 'interested@example.org', 'name' => 'Ina Interested', 'locale' => 'de', 'source' => 'guest_page', 'confirmed_at' => '2031-02-01 00:00:00', 'tickets_notified_at' => '2031-02-10 00:00:00', 'reminder_sent_at' => null, 'token' => str_repeat('i', 64), 'created_at' => now(), 'updated_at' => now()],
            ['event_id' => $main->id, 'event_date' => '', 'email' => 'interested2@example.org', 'name' => null, 'locale' => null, 'source' => 'event_page', 'confirmed_at' => null, 'tickets_notified_at' => null, 'reminder_sent_at' => null, 'token' => str_repeat('j', 64), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $participantBooking = DB::table('participant_bookings')->insertGetId(['role_id' => $role->id, 'name' => 'The Quartet', 'name_normalized' => 'quartet', 'promo_text' => ' Promo words ', 'notes' => 'Private notes', 'hidden_at' => '2031-03-01 00:00:00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('participant_booking_contacts')->insert([
            ['participant_booking_id' => $participantBooking, 'label' => 'Agent', 'name' => 'Ann Agent', 'organisation' => 'Agency', 'email_address' => 'ann@example.org', 'phone' => '+15555550103', 'website' => 'https://agency.example.org', 'position' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['participant_booking_id' => $participantBooking, 'label' => null, 'name' => 'Bob', 'organisation' => null, 'email_address' => 'not-an-address', 'phone' => null, 'website' => 'ftp://nope', 'position' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('participant_booking_items')->insert([
            ['participant_booking_id' => $participantBooking, 'kind' => 'link', 'label' => 'Rider', 'url' => 'https://rider.example.org', 'viewers_can_see' => true, 'position' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['participant_booking_id' => $participantBooking, 'kind' => 'link', 'label' => 'Bad', 'url' => 'javascript:alert(1)', 'viewers_can_see' => false, 'position' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $role->fresh();
    }

    private function event(Role $role, array $attrs, array $pivot = []): Event
    {
        $event = $this->createEvent($role, $attrs);
        if ($pivot) {
            $event->roles()->updateExistingPivot($role->id, $pivot);
        }

        return $event->fresh();
    }

    // ---------------------------------------------------------------- the record

    /** @return array<string, array<string, array<string, mixed>>> table => key => row */
    private function snapshot(): array
    {
        $out = [];
        foreach (DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $table = array_values((array) $row)[0];
            if (in_array($table, self::SKIPPED_TABLES, true)) {
                continue;
            }
            $rows = [];
            foreach (DB::table($table)->get() as $r) {
                $r = (array) $r;
                $key = array_key_exists('id', $r) ? 'id:'.$r['id'] : 'row:'.md5(json_encode($r));
                if (isset($rows[$key])) {
                    $key .= '#'.count($rows);
                }
                $rows[$key] = $r;
            }
            $out[$table] = $rows;
        }

        return $out;
    }

    private function readKeys(array $after): void
    {
        $this->ranks = [];
        foreach ($after as $table => $rows) {
            $ids = [];
            foreach ($rows as $r) {
                if (array_key_exists('id', $r) && is_numeric($r['id'])) {
                    $ids[] = (int) $r['id'];
                }
            }
            sort($ids);
            $this->ranks[$table] = array_flip($ids);
        }

        $this->foreignKeys = self::ID_COLUMNS;
        $fks = DB::select('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        foreach ($fks as $fk) {
            $this->foreignKeys[$fk->t.'.'.$fk->c] = $fk->r;
        }
    }

    private function label(string $table, mixed $id): string
    {
        if (! is_numeric($id)) {
            return $table.'#'.json_encode($id);
        }

        return $table.'#'.($this->ranks[$table][(int) $id] ?? 'gone');
    }

    private function plainRow(string $table, array $row): array
    {
        $out = [];
        foreach ($row as $column => $value) {
            $out[$column] = $this->plainValue($table, $column, $value);
        }

        return $out;
    }

    private function plainValue(string $table, string $column, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if ($column === 'id') {
            return $this->label($table, $value);
        }
        if (isset($this->foreignKeys[$table.'.'.$column])) {
            return $this->label($this->foreignKeys[$table.'.'.$column], $value);
        }
        if (isset(self::JSON_ID_COLUMNS[$table.'.'.$column])) {
            $decoded = json_decode((string) $value, true);
            if (is_array($decoded)) {
                return array_map(fn ($id) => $this->label(self::JSON_ID_COLUMNS[$table.'.'.$column], $id), $decoded);
            }
        }
        if ($table === 'newsletter_segments' && $column === 'filter_criteria') {
            $decoded = json_decode((string) $value, true);
            if (is_array($decoded)) {
                foreach (['event_id' => 'events', 'group_id' => 'groups'] as $key => $target) {
                    if (isset($decoded[$key])) {
                        $decoded[$key] = $this->label($target, $decoded[$key]);
                    }
                }

                return $decoded;
            }
        }
        if ($table === 'sale_refunds' && $column === 'idempotency_key' && preg_match('/^restored_(\d+)_(.*)$/', (string) $value, $m)) {
            return 'restored_'.$this->label('sales', $m[1]).'_'.$m[2];
        }
        if (is_string($value) && str_starts_with($value, '$2y$')) {
            return '<hash>';
        }

        return $value;
    }

    private function changedRows(array $before, array $after): array
    {
        $out = [];
        foreach ($after as $table => $rows) {
            $was = $before[$table] ?? [];
            $new = [];
            $changed = [];
            foreach ($rows as $key => $row) {
                if (! isset($was[$key])) {
                    $new[] = $this->plainRow($table, $row);
                } elseif ($was[$key] != $row) {
                    $diff = [];
                    foreach ($row as $column => $value) {
                        if (($was[$key][$column] ?? null) != $value) {
                            $diff[$column] = [$this->plainValue($table, $column, $was[$key][$column] ?? null), $this->plainValue($table, $column, $value)];
                        }
                    }
                    $changed[$this->label($table, $row['id'] ?? $key)] = $diff;
                }
            }
            $gone = array_values(array_map(fn ($row) => $this->plainRow($table, $row), array_diff_key($was, $rows)));
            if (! array_key_exists('id', reset($rows) ?: ['id' => 1])) {
                usort($new, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
            }
            if ($new || $changed || $gone) {
                $out[$table] = array_filter(['new' => $new, 'changed' => $changed, 'gone' => $gone]);
            }
        }
        ksort($out);

        return $out;
    }

    /** The export as the file carries it, with each id written as its place among its kind. */
    private function plainExport(array $json): array
    {
        $seen = [];

        $walk = function (mixed $value, string $path) use (&$walk, &$seen) {
            if (! is_array($value)) {
                return $value;
            }
            $out = [];
            foreach ($value as $key => $item) {
                $here = $path.'.'.(is_int($key) ? '*' : $key);
                if (is_string($key) && preg_match('/(^|_)(ref_)?id$/', $key) && is_numeric($item)) {
                    $seen[$here] ??= [];
                    $seen[$here][$item] ??= count($seen[$here]);
                    $out[$key] = 'id#'.$seen[$here][$item];
                } elseif (is_string($key) && preg_match('/_(ref_)?ids$/', $key) && is_array($item)) {
                    $seen[$here] ??= [];
                    $out[$key] = array_map(function ($id) use (&$seen, $here) {
                        $seen[$here][$id] ??= count($seen[$here]);

                        return 'id#'.$seen[$here][$id];
                    }, $item);
                } else {
                    $out[$key] = $walk($item, $here);
                }
            }

            return $out;
        };

        return $walk($json, '');
    }
}
