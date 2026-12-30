<?php

namespace Tests\Feature;

use App\Jobs\GenerateEventImageVariants;
use App\Jobs\TranslateEventSoon;
use App\Models\Event as ScheduledEvent;
use App\Models\EventFaq;
use App\Models\EventPart;
use App\Models\EventPoll;
use App\Models\EventSeatingMap;
use App\Models\GalleryImage;
use App\Models\ParticipantBooking;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Ai\AiImageIssuance;
use App\Services\Ai\GeminiClient;
use App\Services\Calendars\CalDAVService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Seating\SeatingMapService;
use App\Services\Storage\StoredFiles;
use App\Support\AfterCommit;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\QueryGuard;
use Tests\TestCase;

/**
 * How whole an event's save is, through the doors that write one: the event form (a new event and
 * an update), the API's update, and an event sent in by a guest and by somebody with an account.
 * One request that changes something in every step is broken at one place after another, and what is
 * left behind is compared with what was there.
 *
 * Whatever fails, nothing is: this is WholeScheduleSaveTest's promise for an event (docs/REFACTOR_PLAN.md,
 * F-Safe 4), and its pictures keep it too, a row names a file that is there and no file is left without
 * a row. One thing comes before the save and stays: a person who sends an event in and has no page of
 * their own is given one, which their next try finds and uses.
 */
class WholeEventSaveTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const AGENDA_PHOTO = 'agenda_abcdefghijklmnopqrstuvwxyz012345.png';

    /**
     * The writes that can fail with the save done all the same, by door: a step beside the save, which
     * says so in the log and lets the rest go on. A calendar is told once the event is stored.
     *
     * @var array<string, list<string>>
     */
    private const BESIDE = [
        'the form, a new event' => ['insert calendar_syncs', 'update participant_bookings'],
        'the form, an update' => ['insert calendar_syncs', 'update participant_bookings'],
        'the API, an update' => ['insert calendar_syncs'],
        'sent in by a guest' => ['update event_role', 'update roles'],
        'sent in with an account' => ['update event_role', 'update roles'],
    ];

    /**
     * Who is asked or told something outside between the first row of the save and its last, by door.
     * What the save has to know it asks first (SaveEvent, EventSaveAsksAheadTest). The page a person who
     * sends an event in is given is stored, whole, before the save asks for what it needs.
     *
     * @var array<string, list<string>>
     */
    private const BETWEEN = [
        'sent in with an account' => ['google maps', 'noembed'],
    ];

    /**
     * How often each is asked or told by one request, by door: nothing is asked twice.
     *
     * @var array<string, array<string, int>>
     */
    private const ASKED = [
        'the form, a new event' => ['google calendar createEvent' => 1, 'google maps' => 1, 'noembed' => 1, 'translator' => 3, 'webhook' => 1],
        'the form, an update' => ['google calendar createEvent' => 1, 'google maps' => 1, 'noembed' => 1, 'translator' => 3, 'webhook' => 1],
        'the API, an update' => ['google calendar createEvent' => 1, 'translator' => 2, 'webhook' => 1],
        'sent in by a guest' => ['google maps' => 1, 'mail' => 1, 'noembed' => 1],
        'sent in with an account' => ['google maps' => 1, 'mail' => 1, 'noembed' => 1],
    ];

    /**
     * The requests the save cannot use and finds out about after its first row.
     *
     * @var list<string>
     */
    private const BROKEN = [];

    private User $owner;

    private Role $role;

    private Role $curator;

    private ?ScheduledEvent $event = null;

    /** @var list<array{0: string, 1: int}> what was asked or told outside, and how many rows had been written by then */
    private array $outside = [];

    /** @var list<string> the same, for what was asked or told while the save held its rows */
    private array $whileLocked = [];

    /** How many rows had been written when the last transaction wrote its last. */
    private int $stored = 0;

    private int $writes = 0;

    private int $failAt = 0;

    private ?string $failed = null;

    /** The write of the save's own transaction at which MySQL ends it, and what becomes of its rows then. */
    private int $loseAt = 0;

    private int $locked = 0;

    private ?\Closure $onDeadlock = null;

    /** @var list<string> the tables that hold rows in a database nobody has used */
    private array $filled = [];

    private ?string $full = null;

    private bool $away = false;

    private Carbon $start;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filled = $this->connectionsToTransact() === [] ? array_keys($this->everything()['rows']) : [];
        $this->start = now()->startOfSecond();
        Carbon::setTestNow($this->start);
        $this->watchTheDisk();
        $this->watchTheRows();
        $this->watchTheOutside();
        // Made from a stored picture, and a translation of the whole event: both wait for the queue.
        Queue::fake([GenerateEventImageVariants::class, TranslateEventSoon::class]);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        @unlink(storage_path('app/temp/whole_save_flyer.png'));
        if ($this->connectionsToTransact() === []) {
            $this->clearTheTables();
        }

        parent::tearDown();
    }

    /** Every row a request writes is counted, and the one $failAt names is refused by the database. */
    private function watchTheRows(): void
    {
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) {
            if ($this->loseAt > 0 && AfterCommit::waits() && preg_match('/^\s*(insert|update|delete)\b/i', $sql) && ++$this->locked === $this->loseAt) {
                ($this->onDeadlock)();
                $lost = new \PDOException('Deadlock found when trying to get lock; try restarting transaction');
                $lost->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

                throw new QueryException('mysql', $sql, $bindings, $lost);
            }

            // An audit row that cannot be written never stops what it records (AuditService), and
            // the daily counts are kept whatever becomes of the save. A webhook is sent, and its
            // delivery written, once the answer has gone.
            if ($this->failAt === 0 || preg_match('/usage_daily|audit_logs|webhook/', $sql)
                || ! preg_match('/^\s*(insert|update|delete)\b(?: ignore)?(?: into| from)? `?(\w+)/i', $sql, $match)) {
                return;
            }
            // A second later at every row, on a clock of the test's own: whether a row that is touched
            // twice is written twice must not depend on how fast the machine is.
            Carbon::setTestNow($this->start->copy()->addSeconds($this->writes + 1));
            $this->writes++;
            // A calendar's own row, once it has answered, is stored by itself.
            if (AfterCommit::waits() && $match[2] !== 'calendar_syncs') {
                $this->stored = $this->writes;
            }
            if ($this->writes === $this->failAt) {
                $this->failed = strtolower($match[1]).' '.$match[2];

                throw new \RuntimeException("the database fails at write {$this->failAt}: {$sql}");
            }
        });
    }

    private function outsideCall(string $call): void
    {
        $this->outside[] = [$call, $this->writes];
        if (AfterCommit::waits()) {
            $this->whileLocked[] = $call;
        }
    }

    /** Somebody else's servers, each request noted. */
    private function watchTheOutside(): void
    {
        config([
            'app.hosted' => true,
            // The page of a failed request, not the one that explains it, which takes longer than the save.
            'app.debug' => false,
            'services.google.gemini_key' => 'test-key',
            'services.google.backend' => 'test-key',
        ]);
        GeminiClient::fakeResponses(function (string $prompt) {
            $this->outsideCall('translator');

            return $this->away ? null : [['Room' => 'Salle', 'Size' => 'Taille', 'Colour' => 'Couleur']];
        });
        Event::listen(MessageSending::class, fn () => $this->outsideCall('mail'));
        // The cache is a table on the same connection on the hosted install: a key written in the
        // transaction would hold its row as long. So is the queue, whose jobs are pushed after it.
        Event::listen([KeyWritten::class, KeyForgotten::class, JobQueueing::class], function (object $event) {
            if (AfterCommit::waits()) {
                $this->whileLocked[] = $event instanceof JobQueueing ? 'job '.(is_object($event->job) ? $event->job::class : $event->job) : 'cache '.$event->key;
            }
        });
        Http::preventStrayRequests();
        Http::fake([
            'noembed.com/*' => function () {
                $this->outsideCall('noembed');

                return $this->away ? Http::response('', 500) : Http::response(['title' => 'Live']);
            },
            'maps.googleapis.com/*' => function () {
                $this->outsideCall('google maps');

                return $this->away ? Http::response('', 500) : Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 40.1, 'lng' => -73.9]], 'formatted_address' => '9 New Street', 'place_id' => 'place-9']]]);
            },
            '93.184.216.34/poster.jpg' => fn () => Http::response(UploadedFile::fake()->image('poster.jpg', 40, 30)->getContent(), 200, ['Content-Type' => 'image/jpeg']),
            '93.184.216.34/hook' => function () {
                $this->outsideCall('webhook');

                return Http::response('', $this->away ? 500 : 200);
            },
        ]);
        $this->mock(GoogleCalendarService::class, function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('setAccessToken');
            // Both catch what Google answers and say null (GoogleCalendarService).
            foreach (['createEvent', 'updateEvent'] as $method) {
                $mock->shouldReceive($method)->andReturnUsing(function () use ($method) {
                    $this->outsideCall("google calendar {$method}");

                    return $this->away ? null : new GoogleEvent(['id' => 'google-new']);
                });
            }
            $mock->shouldIgnoreMissing();
        });
    }

    /** The disk of the test, which does not take a file whose name holds $this->full. */
    private function watchTheDisk(): void
    {
        $fake = Storage::fake(config('filesystems.default'));

        Storage::set(config('filesystems.default'), new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig(), fn (string $path) => $this->full === null || ! str_contains($path, $this->full)) extends FilesystemAdapter
        {
            public function __construct($driver, $adapter, array $config, private readonly \Closure $takes)
            {
                parent::__construct($driver, $adapter, $config);
            }

            public function put($path, $contents, $options = [])
            {
                // A disk that fills up half way leaves a part of the file.
                return ($this->takes)((string) $path) ? parent::put($path, $contents, $options) : parent::put($path, 'part of it', $options) && false;
            }
        });
    }

    private function picture(string $name = 'new.png'): string
    {
        return UploadedFile::fake()->image($name, 60, 40)->getContent();
    }

    /** A schedule with a curator beside it, a calendar, a webhook, a performer and a venue nobody runs. */
    private function schedule(): void
    {
        $this->owner = $this->createOwner();
        $this->owner->forceFill(['google_token' => 'g', 'google_refresh_token' => 'g', 'google_token_expires_at' => now()->addHour()])->save();
        $this->role = $this->createRole($this->owner, 'talent', [
            'name' => 'The Band', 'language_code' => 'en', 'translation_language_code' => 'fr', 'country_code' => 'us', 'sync_direction' => 'both',
        ]);
        RoleUser::where('role_id', $this->role->id)->where('user_id', $this->owner->id)->update(['google_calendar_id' => 'cal']);
        $this->curator = $this->createCurator($this->owner, ['name' => 'City guide']);
        // Every new event of the schedule is offered to one more curator, and the schedule has an
        // address the map service has not been asked about: a save of its row would ask.
        $this->role->forceFill(['default_curator_ids' => [$this->createCurator($this->createOwner(), ['name' => 'Night guide', 'accept_requests' => true, 'require_approval' => true])->id], 'address1' => '5 Side Street'])->saveQuietly();
        Webhook::create(['user_id' => $this->owner->id, 'url' => 'https://93.184.216.34/hook', 'secret' => 'secret', 'event_types' => ['event.created', 'event.updated'], 'is_active' => true]);

        foreach (['Old hall' => ['venue', '1 Old Street'], 'Trio' => ['talent', null], 'Quartet' => ['talent', null]] as $name => [$type, $address]) {
            $placeholder = $this->createRole($this->createOwner(), $type, ['name' => $name, 'email' => null, 'email_verified_at' => null, 'address1' => $address, 'country_code' => 'us']);
            DB::table('role_user')->where('role_id', $placeholder->id)->update(['user_id' => $this->owner->id, 'level' => 'follower']);
            DB::table('roles')->where('id', $placeholder->id)->update(['user_id' => null, 'email_verified_at' => null]);
        }
        (new ParticipantBooking)->forceFill(['role_id' => $this->role->id, 'name' => 'Newcomer', 'name_normalized' => ParticipantBooking::normalizeName('Newcomer')])->save();
        $this->gallery('gallery_draft.png', null, str_repeat('ab', 16));
    }

    private function gallery(string $file, ?ScheduledEvent $event, ?string $draft = null): void
    {
        StoredFiles::put($file, $this->picture());
        GalleryImage::create(['role_id' => $this->role->id, 'event_id' => $event?->id, 'user_id' => $this->owner->id, 'filename' => $file, 'width' => 60, 'height' => 40, 'draft_token' => $draft]);
    }

    private function named(string $name): Role
    {
        return Role::where('name', $name)->firstOrFail();
    }

    /** An event with something stored in every place a save changes: one ticket sold, and a seat map for its date. */
    private function storedEvent(): ScheduledEvent
    {
        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'Main room']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Floor', 'band' => 'Floor', 'kind' => 'standing', 'capacity' => 50]);

        $event = $this->createEvent($this->role, [
            'name' => 'Before', 'creator_role_id' => $this->role->id, 'starts_at' => now()->addDays(20)->setTime(22, 0)->format('Y-m-d H:i:s'),
            'tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'seating_plan_id' => $plan->id,
            'sponsor_mode' => 'custom', 'sponsor_logos' => json_encode([['name' => 'Old sponsor', 'logo' => 'sponsor_old.png', 'url' => null, 'tier' => '']]),
            'flyer_image_url' => 'flyer_old.png',
        ]);
        $event->roles()->attach([$this->named('Old hall')->id => ['is_accepted' => true], $this->named('Trio')->id => ['is_accepted' => true]]);
        foreach (['flyer_old.png', 'sponsor_old.png', 'addon_replaced.png', 'addon_dropped.png'] as $file) {
            StoredFiles::put($file, $this->picture());
        }
        $kept = $this->createTicket($event, ['type' => 'Entry', 'price' => 10, 'seating_band' => 'Floor']);
        $this->createTicket($event, ['type' => 'Balcony', 'price' => 20]);
        $this->createTicket($event, ['type' => 'Parking', 'price' => 4, 'is_addon' => true, 'image_url' => 'addon_replaced.png']);
        $this->createTicket($event, ['type' => 'Poster', 'price' => 5, 'is_addon' => true, 'image_url' => 'addon_dropped.png']);
        PromoCode::create(['event_id' => $event->id, 'code' => 'OLD', 'type' => 'percentage', 'value' => 5, 'is_active' => true]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'GONE', 'type' => 'percentage', 'value' => 5, 'is_active' => true]);
        foreach (['Doors', 'Support'] as $order => $name) {
            EventPart::create(['event_id' => $event->id, 'name' => $name, 'sort_order' => $order]);
            (new EventFaq)->forceFill(['event_id' => $event->id, 'question' => "{$name}?", 'answer' => 'Yes', 'anchor' => strtolower($name), 'sort_order' => $order])->save();
        }
        EventPoll::create(['event_id' => $event->id, 'question' => 'Which?', 'options' => ['A', 'B'], 'is_active' => true, 'sort_order' => 0]);
        $this->gallery('gallery_kept.png', $event);
        $this->gallery('gallery_dropped.png', $event);
        $this->createSale($event, $this->role, ['email' => 'buyer@gmail.com'], $kept);
        app(SeatingMapService::class)->materialize($event->fresh());
        $this->assertSame(1, EventSeatingMap::where('event_id', $event->id)->count());

        return $this->event = $event->fresh();
    }

    /** What a request changes in every step, in the words of the event form. */
    private function form(): array
    {
        $image = fn (string $file) => ($row = GalleryImage::where('filename', $file)->first()) ? ['id' => UrlUtils::encodeId($row->id), 'caption' => 'Late'] : null;
        $row = fn (string $class, string $column, string $value) => $this->event ? $class::where('event_id', $this->event->id)->where($column, $value)->value('id') : null;

        return [
            'name' => 'After', 'starts_at' => now()->addDays(30)->setTime(20, 0)->format('Y-m-d H:i:s'), 'duration' => 2, 'schedule_type' => 'one_time',
            'description' => 'New words', 'short_description' => 'New line',
            'venue_submitted' => '1', 'venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'venue_city' => 'Newtown', 'venue_country_code' => 'us',
            'members_submitted' => '1', 'role_type' => 'talent', 'members' => [
                UrlUtils::encodeId($this->role->id) => ['name' => $this->role->name],
                UrlUtils::encodeId($this->named('Quartet')->id) => ['name' => 'Quartet'],
                'new_1' => ['name' => 'Newcomer', 'email' => '', 'youtube_url' => 'https://93.184.216.34/live'],
            ],
            'curators' => [UrlUtils::encodeId($this->curator->id)],
            'notify_attendees' => '1',
            'tickets_enabled' => '1', 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'seating_plan_id' => $this->event?->seating_plan_id,
            'custom_fields' => json_encode(['f1' => ['name' => 'Room', 'type' => 'string', 'index' => 1]]),
            'tickets' => [
                array_filter(['id' => $row(Ticket::class, 'type', 'Entry')]) + ['type' => 'Entry', 'price' => '12', 'quantity' => '50', 'custom_fields' => json_encode(['f1' => ['name' => 'Size', 'type' => 'string', 'index' => 1]])],
                ['type' => 'Late entry', 'price' => '8', 'quantity' => '20', 'key' => 'k1', 'custom_fields' => json_encode(['f1' => ['name' => 'Colour', 'type' => 'string', 'index' => 1]])],
            ],
            'addons' => [
                array_filter(['id' => $row(Ticket::class, 'type', 'Parking')]) + ['type' => 'Parking', 'price' => '6'],
                ['type' => 'Shirt', 'price' => '20'],
            ],
            'addon_image_data' => ['data:image/png;base64,'.base64_encode($this->picture()), 'data:image/png;base64,'.base64_encode($this->picture())],
            'promo_codes' => [
                array_filter(['id' => $row(PromoCode::class, 'code', 'OLD')]) + ['code' => 'OLD', 'type' => 'percentage', 'value' => '10', 'is_active' => '1'],
                ['code' => 'NEW', 'type' => 'fixed', 'value' => '2', 'is_active' => '1', 'ticket_ids' => json_encode(['k1'])],
            ],
            'save_ticket_preset' => '1', 'ticket_preset_name' => 'Usual', 'ticket_preset_default' => '1',
            'sponsor_mode' => 'custom', 'existing_event_sponsors' => '[]', 'event_sponsor_names' => ['New sponsor'], 'event_sponsor_urls' => [''], 'event_sponsor_tiers' => [''],
            'event_parts' => [
                array_filter(['id' => $row(EventPart::class, 'name', 'Doors')]) + ['name' => 'Doors open', 'start_time' => '19:00'],
                ['name' => 'Encore'],
            ],
            'faqs_submitted' => '1', 'faqs' => [
                array_filter(['id' => $row(EventFaq::class, 'anchor', 'doors')]) + ['question' => 'Doors?', 'answer' => 'At seven'],
                ['question' => 'Parking?', 'answer' => 'Behind the hall'],
            ],
            'polls' => [
                array_filter(['hash' => ($poll = $row(EventPoll::class, 'question', 'Which?')) ? UrlUtils::encodeId($poll) : null]) + ['question' => 'Which one?', 'options' => json_encode(['A', 'C'])],
                ['question' => 'Another?', 'options' => json_encode(['Yes', 'No'])],
            ],
            'gallery_images' => json_encode(array_values(array_filter([$image('gallery_draft.png'), $image('gallery_kept.png')]))),
            'gallery_draft_token' => str_repeat('ab', 16),
            'agenda_show_times' => '1', 'agenda_show_description' => '0', 'agenda_ai_prompt' => 'Read the times', 'save_ai_prompt_default' => '1',
        ];
    }

    private function files(): array
    {
        return ['flyer_image' => UploadedFile::fake()->image('new.png', 60, 40), 'event_sponsor_logos' => [UploadedFile::fake()->image('logo.png', 50, 50)]];
    }

    /**
     * The doors, each with something stored and the one request that is sent.
     *
     * @return \Closure(): TestResponse
     */
    private function door(string $door): \Closure
    {
        $this->schedule();

        if ($door === 'the form, a new event') {
            $form = $this->form();

            return function () use ($form) {
                // The photo an agenda scan kept, which is this schedule's to use once.
                AiImageIssuance::record(self::AGENDA_PHOTO, $this->role->id, $this->owner->id);
                $form['agenda_image_url'] = self::AGENDA_PHOTO;

                return $this->actingAs($this->owner->fresh())->call('POST', route('event.store', ['subdomain' => $this->role->subdomain]), $form, [], $this->files());
            };
        }
        if ($door === 'the form, an update') {
            $this->storedEvent();
            $form = $this->form();

            return fn () => $this->actingAs($this->owner->fresh())->call('PUT', route('event.update', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]), $form, [], $this->files());
        }
        if ($door === 'the API, an update') {
            $this->storedEvent();
            $this->owner->forceFill(['api_key' => substr(hash('sha256', 'whole-save-key'), 0, 8), 'api_key_hash' => Hash::make('whole-save-key')])->save();
            $body = array_intersect_key($this->form(), array_flip(['name', 'starts_at', 'description', 'tickets', 'addons', 'event_parts', 'faqs']))
                + ['venue_id' => UrlUtils::encodeId($this->createRole($this->createOwner(), 'venue', ['name' => 'Hall of their own'])->id), 'flyer_image_url' => 'https://93.184.216.34/poster.jpg'];
            foreach (['tickets' => 'tickets', 'addons' => 'addons', 'event_parts' => 'parts', 'faqs' => 'faqs'] as $list => $relation) {
                $body[$list] = array_map(fn (array $row) => isset($row['id']) ? ['id' => UrlUtils::encodeId($row['id'])] + $row : $row, $body[$list]);
            }

            return fn () => $this->putJson('/api/events/'.UrlUtils::encodeId($this->event->id), $body, ['X-API-Key' => 'whole-save-key']);
        }

        // An event sent in: to a schedule that asks for no account, or by somebody who has one and no page of their own.
        $host = $this->createCurator($this->createOwner(), ['name' => 'Town events', 'accept_requests' => true, 'require_approval' => true, 'require_account' => $door === 'sent in with an account',
            'language_code' => 'en', 'country_code' => 'us', 'event_custom_fields' => ['f1' => ['name' => 'Room', 'type' => 'string', 'on_request_form' => true, 'index' => 1]]]);
        $sender = $door === 'sent in with an account' ? $this->createOwner() : null;
        $body = ['name' => 'After', 'starts_at' => now()->addDays(30)->setTime(20, 0)->format('Y-m-d H:i:s'), 'duration' => 2, 'description' => 'New words',
            'venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'venue_city' => 'Newtown', 'venue_country_code' => 'us',
            'members' => ['new_1' => ['name' => 'Newcomer', 'email' => '', 'youtube_url' => 'https://93.184.216.34/live']], 'custom_field_values' => ['f1' => 'Upstairs'], 'schedule_name' => 'Sender page',
            'social_image' => 'whole_save_flyer.png'];
        @mkdir(storage_path('app/temp'), 0755, true);

        return function () use ($host, $sender, $body) {
            file_put_contents(storage_path('app/temp/whole_save_flyer.png'), $this->picture());
            $sender ? $this->actingAs($sender->fresh()) : auth()->logout();

            return $this->postJson(route('event.guest_import.store', ['subdomain' => $host->subdomain]), $body);
        };
    }

    /** @return array<string, array{0: string}> */
    public static function doors(): array
    {
        $doors = ['the form, a new event', 'the form, an update', 'the API, an update', 'sent in by a guest', 'sent in with an account'];

        return array_combine($doors, array_map(fn (string $door) => [$door], $doors));
    }

    /** Every row of every table but the daily counts, and every stored file with what is in it. */
    private function everything(): array
    {
        $rows = [];
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            if ($table !== 'usage_daily' && $stored = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row))->sort()->values()->all()) {
                $rows[$table] = $stored;
            }
        }

        return ['rows' => $rows, 'files' => collect(Storage::allFiles())->sort()->mapWithKeys(fn ($file) => [$file => Storage::get($file)])->all()];
    }

    /**
     * The pictures an event's rows and the disk disagree about: "left" is on the disk and named by no
     * row, "lost" is named by one and not there. A retired add-on names a picture it no longer has.
     *
     * @return list<string>
     */
    private function strayFiles(array $everything): array
    {
        $rows = $everything['rows'];
        $rows['tickets'] = array_filter($rows['tickets'] ?? [], fn (string $row) => ! json_decode($row, true)['is_deleted']);
        preg_match_all('/\b(?:flyer|sponsor|addon|gallery)_\w+\.\w+/', json_encode($rows), $named);
        $stored = array_map('basename', array_keys($everything['files']));
        $kind = fn (string $what) => fn (string $file) => $what.' '.strstr($file, '_', true);

        return array_values(array_unique(array_merge(
            array_map($kind('left'), array_diff($stored, $named[0])),
            array_map($kind('lost'), array_diff(array_unique($named[0]), $stored)),
        )));
    }

    /** The same request from the same start, whatever the one before it left. */
    private function backTo(array $before): void
    {
        DB::statement('ROLLBACK TO SAVEPOINT the_start');
        Storage::delete(Storage::allFiles());
        foreach ($before['files'] as $file => $contents) {
            Storage::put($file, $contents);
        }
        Cache::flush();
        Carbon::setTestNow($this->start);
        auth()->forgetGuards();
        $this->flushSession();
        // What a request put off until its answer had gone would run again after every later one.
        (fn () => $this->terminatingCallbacks = [])->call($this->app);
        [$this->failAt, $this->writes, $this->failed, $this->outside, $this->stored] = [0, 0, null, [], 0];
    }

    /**
     * The database fails at the first row the save writes, then at the second, and so on to the last.
     */
    #[DataProvider('doors')]
    public function test_what_a_save_that_fails_at_any_row_leaves(string $door): void
    {
        $send = $this->door($door);
        $before = $this->everything();
        $this->assertSame([], $this->strayFiles($before));
        DB::statement('SAVEPOINT the_start');
        $left = $files = $beside = [];

        for ($write = 1; ; $write++) {
            $this->backTo($before);
            $this->failAt = $write;
            $response = $send();
            [$failed, $this->failAt] = [$this->failed, 0];

            if ($failed === null) {
                break;
            }

            $after = $this->everything();
            // A step beside the save that says so and goes on (a booking's link).
            if ($response->isSuccessful() || ($response->isRedirect() && ! session('errors'))) {
                $beside[$failed] = true;

                continue;
            }
            if ($before['rows'] !== $this->withoutTheirPage($after['rows'])) {
                $left[$failed] = true;
            }
            foreach ($this->strayFiles($after) as $stray) {
                $files[$stray] = true;
            }
        }

        $this->assertWentThrough($door, $response);
        $asked = array_count_values(array_column($this->outside, 0));
        ksort($asked);
        $this->assertSame(self::ASKED[$door], $asked);
        $this->assertSame([], $this->whileLocked, 'done while the event\'s rows were locked, which a buyer waits for');
        // What a calendar or a mail leaves behind (its own row, the request marked as told) comes after the save.
        $between = array_column(array_filter($this->outside, fn (array $call) => $call[1] > 0 && $call[1] < $this->stored), 0);
        $this->assertSame(
            ['left' => [], 'files' => [], 'between' => self::BETWEEN[$door] ?? [], 'beside' => self::BESIDE[$door]],
            ['left' => $this->sorted(array_keys($left)), 'files' => $this->sorted(array_keys($files)), 'between' => $this->sorted($between), 'beside' => $this->sorted(array_keys($beside))],
            'a list shrinks with the change that makes the save more whole, and nothing is ever added to one'
        );
    }

    /**
     * The rows but for the page somebody who sent an event in was given for it, which is there with
     * its owner on it or not at all.
     */
    private function withoutTheirPage(array $rows): array
    {
        $page = DB::table('roles')->where('name', 'Sender page')->value('id');
        if (! $page) {
            return $rows;
        }

        $this->assertSame(1, DB::table('role_user')->where('role_id', $page)->where('level', 'owner')->count());
        foreach ($rows as $table => $stored) {
            $rows[$table] = array_values(array_filter($stored, function (string $row) use ($table, $page) {
                $row = json_decode($row, true);

                return ! match ($table) {
                    'roles' => $row['id'] === $page,
                    'role_user' => $row['role_id'] === $page,
                    'audit_logs' => $row['model_id'] === $page && $row['action'] === 'schedule.create',
                    default => false,
                };
            }));
        }

        return array_filter($rows);
    }

    /**
     * @param  list<string>  $list
     * @return list<string>
     */
    private function sorted(array $list): array
    {
        $list = array_values(array_unique($list));
        sort($list);

        return $list;
    }

    /** The request let through: every step stored what it was sent, and the pictures are the rows'. */
    private function assertWentThrough(string $door, TestResponse $response): void
    {
        $this->assertContains($response->getStatusCode(), [200, 302], (string) $response->getContent());
        $response->isRedirect() && $response->assertSessionHasNoErrors()->assertSessionMissing('error');
        $everything = $this->everything();
        $this->assertSame([], $this->strayFiles($everything));

        $event = ScheduledEvent::where('name', 'After')->sole();
        $this->assertNotNull($event->getAttributes()['flyer_image_url']);
        $this->assertNotContains('flyer_old.png', array_map('basename', array_keys($everything['files'])));

        if (str_starts_with($door, 'sent in')) {
            $this->assertEqualsCanonicalizing(['New hall', 'Newcomer', 'Town events'], $event->roles->pluck('name')->diff(['Sender page'])->values()->all());
            $this->assertSame(['f1' => 'Upstairs'], $event->custom_field_values);

            return;
        }

        $this->assertSame(['Entry', 'Late entry'], $event->tickets()->reorder('id')->pluck('type')->all());
        $this->assertSame(['Taille', 'Couleur'], $event->tickets()->reorder('id')->get()->map(fn (Ticket $ticket) => $ticket->custom_fields['f1']['name_en'])->all());
        $this->assertSame(['Parking', 'Shirt'], $event->addons()->reorder('id')->pluck('type')->all());
        $this->assertSame(['Doors open', 'Encore'], $event->parts()->pluck('name')->all());
        $this->assertSame(['At seven', 'Behind the hall'], $event->faqs()->pluck('answer')->all());
        $this->assertSame('google-new', DB::table('calendar_syncs')->where('event_id', $event->id)->value('google_event_id'));
        if ($this->event) {
            $date = $event->saleEventDateFromStartsAt();
            $this->assertSame([$date, $date], [DB::table('sales')->where('event_id', $event->id)->value('event_date'), DB::table('event_seating_maps')->where('event_id', $event->id)->value('event_date')]);
        }
        if ($door === 'the API, an update') {
            $this->assertSame(['GONE', 'OLD'], PromoCode::where('event_id', $event->id)->orderBy('code')->pluck('code')->all());

            return;
        }

        $this->assertEqualsCanonicalizing(array_merge(['The Band', 'Quartet', 'Newcomer', 'New hall', 'City guide'], $this->event ? [] : ['Night guide']), $event->roles->pluck('name')->all());
        $this->assertSame(['Read the times', true, false], [$this->role->refresh()->agenda_ai_prompt, (bool) $this->role->agenda_show_times, (bool) $this->role->agenda_show_description]);
        if (! $this->event) {
            $this->assertSame(self::AGENDA_PHOTO, $event->getAttributes()['agenda_image_url']);
            $this->assertNull(AiImageIssuance::accept('agenda', self::AGENDA_PHOTO, $this->role), 'used up');
        }
        $this->assertSame('Salle', $event->custom_fields['f1']['name_en']);
        $this->assertSame(['NEW', 'OLD'], PromoCode::where('event_id', $event->id)->orderBy('code')->pluck('code')->all());
        $this->assertSame(['Which one?', 'Another?'], EventPoll::where('event_id', $event->id)->orderBy('sort_order')->pluck('question')->all());
        $this->assertContains('gallery_draft.png', GalleryImage::where('event_id', $event->id)->pluck('filename')->all());
        $this->assertSame(['New sponsor'], array_column(json_decode($event->sponsor_logos, true), 'name'));
        $this->assertSame(1, DB::table('ticket_presets')->where('role_id', $this->role->id)->where('name', 'Usual')->where('is_default', true)->count());
        $this->assertNotNull(DB::table('participant_bookings')->where('name', 'Newcomer')->value('participant_id'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function fullDisks(): array
    {
        $disks = [];
        foreach (self::doors() as [$door]) {
            foreach (str_starts_with($door, 'the form') ? ['flyer', 'sponsor', 'addon'] : ['flyer'] as $kind) {
                $disks["{$door}: {$kind}"] = [$door, $kind];
            }
        }

        return $disks;
    }

    /**
     * A disk that takes no more of one kind of picture refuses the save with nothing changed, and an
     * event sent in goes on without its picture.
     */
    #[DataProvider('fullDisks')]
    public function test_what_a_full_disk_leaves(string $door, string $kind): void
    {
        $send = $this->door($door);
        $before = $this->everything();
        $this->full = $kind.'_';
        $response = $send();
        $after = $this->everything();

        if (! str_starts_with($door, 'sent in')) {
            $response->isRedirect() ? $response->assertSessionHasErrors() : $response->assertUnprocessable();
            $this->assertSame($before, $after);

            return;
        }

        $response->assertOk();
        $this->assertNull(ScheduledEvent::where('name', 'After')->sole()->getRawOriginal('flyer_image_url'));
        $this->assertSame([], $this->strayFiles($after));
    }

    /** The translator, the map service, the calendar, the webhook's address and the mail server are all away. */
    #[DataProvider('doors')]
    public function test_what_fails_outside_takes_nothing_of_the_save_with_it(string $door): void
    {
        $send = $this->door($door);
        $this->away = true;
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $response = $send();

        $this->assertContains($response->getStatusCode(), [200, 302], (string) $response->getContent());
        $response->isRedirect() && $response->assertSessionHasNoErrors()->assertSessionMissing('error');
        $event = ScheduledEvent::where('name', 'After')->sole();
        $this->assertSame([], $this->strayFiles($this->everything()));
        if (! str_starts_with($door, 'sent in')) {
            $this->assertSame([2, 2, 2, 2], [$event->tickets()->count(), $event->addons()->count(), $event->parts()->count(), $event->faqs()->count()]);
        }
    }

    /** Not away but broken: what a calendar throws is the log's, and the next one and the webhook are told all the same. */
    public function test_a_calendar_that_throws_keeps_nobody_else_from_hearing_of_the_save(): void
    {
        $send = $this->door('the form, an update');
        $this->role->forceFill(['caldav_settings' => ['server_url' => 'https://93.184.216.34/dav', 'username' => 'lisa', 'password' => 'secret', 'calendar_url' => 'https://93.184.216.34/dav/a/'], 'caldav_sync_direction' => 'to'])->saveQuietly();
        $this->mock(GoogleCalendarService::class, function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andThrow(new \RuntimeException('Google is broken'));
        });
        $this->mock(CalDAVService::class, function ($mock) {
            $mock->shouldReceive('createEvent')->once()->andReturnUsing(function () {
                $this->outsideCall('caldav');

                return 'dav-1';
            });
            $mock->shouldIgnoreMissing();
        });
        Exceptions::fake();

        $send()->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'Google is broken');
        $this->assertSame('After', $this->event->fresh()->name);
        $this->assertSame(['caldav', 'webhook'], array_values(array_intersect($this->sorted(array_column($this->outside, 0)), ['caldav', 'webhook'])));
    }

    /** A deadlock is tried again only by the outermost transaction, which in every other test is the test's own. */
    protected function connectionsToTransact(): array
    {
        return in_array($this->name(), ['test_a_save_that_loses_a_deadlock_is_made_again_and_stored_once', 'test_a_vote_that_comes_during_the_save_keeps_the_choices_it_was_for'], true) ? [] : [null];
    }

    /** The rows a test that commits for real has stored go again: whatever table it filled was empty. */
    private function clearTheTables(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_diff([...array_keys($this->everything()['rows']), 'usage_daily'], $this->filled) as $table) {
            DB::table($table)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * MySQL ends the transaction of the save it picks, and with it every row of it, at one place after
     * another. The save is made again from the start, on models that remember a save that never was:
     * every row is there and there once, and everybody outside is told once.
     */
    #[DataProvider('doors')]
    public function test_a_save_that_loses_a_deadlock_is_made_again_and_stored_once(string $door): void
    {
        $stored = null;

        for ($at = 0; ; $at += 5) {
            $this->clearTheTables();
            Storage::delete(Storage::allFiles());
            Cache::flush();
            auth()->forgetGuards();
            $this->flushSession();
            $this->event = null;
            $send = $this->door($door);
            $before = $this->event?->name;
            [$this->outside, $this->whileLocked, $this->locked, $this->loseAt, $lost] = [[], [], 0, $at, false];
            $this->onDeadlock = function () use (&$lost, $before) {
                $lost = true;
                DB::connection()->getPdo()->exec('ROLLBACK');
                $this->assertSame($before, DB::table('events')->value('name'), 'fixture: MySQL has taken everything back');
                // Each try is held to the number of its own queries.
                QueryGuard::push('measure', 'the second try');
            };

            $response = $send();
            $this->loseAt = 0;

            if ($at > 0 && ! $lost) {
                break;
            }

            $this->assertWentThrough($door, $response);
            $asked = array_count_values(array_column($this->outside, 0));
            ksort($asked);
            $this->assertSame(self::ASKED[$door], $asked, "a deadlock at write {$at}");
            $this->assertSame([], $this->whileLocked);
            $rows = array_map('count', $this->everything()['rows']);
            $stored ??= $rows;
            $this->assertSame($stored, $rows, "a deadlock at write {$at}");
        }

        $this->assertGreaterThan(10, $at, 'fixture: the save was broken more than twice');
    }

    /** The transaction reads the tables as they were when it first read them, and the vote is not in them. */
    public function test_a_vote_that_comes_during_the_save_keeps_the_choices_it_was_for(): void
    {
        $send = $this->door('the form, an update');
        $poll = EventPoll::sole();
        $guest = $this->createOwner();
        config(['database.connections.voter' => config('database.connections.'.DB::getDefaultConnection())]);
        $voted = false;
        DB::listen(function ($query) use (&$voted, $poll, $guest) {
            if (! $voted && AfterCommit::waits() && str_starts_with($query->sql, 'update `events`')) {
                $voted = DB::connection('voter')->table('event_poll_votes')->insert(['event_poll_id' => $poll->id, 'user_id' => $guest->id, 'option_index' => 1, 'event_date' => '']);
            }
        });

        $send()->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($voted);
        $this->assertSame(['Which one?', ['A', 'B']], [$poll->refresh()->question, $poll->options]);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: int}> */
    public static function broken(): array
    {
        return [
            'a start that is no date' => ['a start that is no date', ['starts_at' => 'not a date'], 500],
            'a length that is no number' => ['a length that is no number', ['duration' => 'long'], 500],
            'a performer that does not exist' => ['a performer that does not exist', ['members' => ['no-such-id' => ['name' => 'Nobody']]], 404],
            'a venue that does not exist' => ['a venue that does not exist', ['venue_id' => 'no-such-id'], 404],
        ];
    }

    /** A request no form sends, which the save finds out by itself: BROKEN names those it finds out about after its first row. */
    #[DataProvider('broken')]
    public function test_what_a_request_the_save_cannot_use_leaves(string $name, array $fields, int $status): void
    {
        $this->schedule();
        $form = array_merge($this->form(), json_decode(str_replace('no-such-id', UrlUtils::encodeId(99999999), json_encode($fields)), true));
        $before = $this->everything()['rows'];

        $this->actingAs($this->owner->fresh())->call('POST', route('event.store', ['subdomain' => $this->role->subdomain]), $form, [], $this->files())->assertStatus($status);

        $this->assertSame(in_array($name, self::BROKEN, true), $before !== $this->everything()['rows']);
    }
}
