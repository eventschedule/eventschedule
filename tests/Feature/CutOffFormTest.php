<?php

namespace Tests\Feature;

use App\Models\EventPart;
use App\Support\CutOffForm;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * PHP keeps `max_input_vars` fields of a posted form and drops the rest with a warning nobody sees.
 * The forms read a row that is not there as a row that was removed, so an event with 160 agenda parts
 * came out of a rename with 101 of them. A form that was cut off is refused before anything is saved.
 *
 * A request this suite makes never goes through PHP's own form parser, so the first tests ask a real
 * PHP web server, and the rest plant the warning it gives.
 */
class CutOffFormTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    private const LIMIT = 20;

    private const FIELDS = 'PHP Request Startup: Input variables exceeded 1000. To increase the limit change max_input_vars in php.ini.';

    private const PARTS = 'PHP Request Startup: Multipart body parts limit exceeded 1020. To increase the limit change max_multipart_body_parts in php.ini.';

    private const FILES = 'Maximum number of allowable file uploads has been exceeded';

    /** @var resource|null */
    private static $server = null;

    private static int $port = 0;

    protected function tearDown(): void
    {
        CutOffForm::read(null);

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }

        parent::tearDownAfterClass();
    }

    public function test_a_real_php_that_dropped_fields_is_answered_with_a_refusal(): void
    {
        foreach (['multipart/form-data', 'application/x-www-form-urlencoded'] as $type) {
            [$status, $body] = $this->ask($type, self::LIMIT + 10);

            $this->assertSame(413, $status, $type.': '.$body);
            $this->assertSame(__('messages.form_cut_off'), json_decode($body, true)['error'] ?? null, $type);
        }
    }

    public function test_a_form_of_exactly_the_limit_and_a_json_body_of_any_size_go_on(): void
    {
        foreach (['multipart/form-data' => 0, 'application/x-www-form-urlencoded' => 0, 'application/json' => 200] as $type => $over) {
            [$status, $body] = $this->ask($type, self::LIMIT + $over);

            // No key was sent, which is what comes next.
            $this->assertSame(401, $status, $type.': '.$body);
        }
    }

    public function test_a_file_too_many_is_a_form_cut_off_too(): void
    {
        [$status, $body] = $this->ask('multipart/form-data', 2, files: 4);

        $this->assertSame(413, $status, $body);
    }

    public function test_an_event_whose_form_was_cut_off_is_not_saved(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $event = $this->createEvent($role, ['name' => 'Conference']);
        foreach (['Doors', 'Keynote'] as $i => $name) {
            EventPart::create(['event_id' => $event->id, 'name' => $name, 'sort_order' => $i]);
        }
        $url = route('event.update', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);
        $cut = ['name' => 'Renamed', 'schedule_type' => 'single', 'starts_at' => '2030-01-01 20:00:00', 'event_parts' => [['name' => 'Doors']]];

        foreach ([self::FIELDS, self::PARTS, self::FILES] as $warning) {
            CutOffForm::read(['message' => $warning]);
            $page = $this->actingAs($user)->put($url, $cut)->assertStatus(413);
            $page->assertSee(__('messages.form_cut_off'))->assertSessionMissing('_old_input');
            $this->putJson($url, $cut)->assertStatus(413)->assertJson(['message' => __('messages.form_cut_off')]);
            $this->assertSame('Conference', $event->fresh()->name);
            $this->assertSame(2, $event->parts()->count());
        }
    }

    public function test_the_refusal_is_in_the_persons_language(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['language_code' => 'he'])->save();
        CutOffForm::read(['message' => self::FIELDS]);

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Another'])->assertStatus(413)
            ->assertSee(__('messages.form_cut_off', [], 'he'))->assertSee('dir="rtl"', false);
    }

    public function test_another_warning_and_a_page_that_is_only_read_are_let_through(): void
    {
        $user = $this->createOwner();

        CutOffForm::read(['message' => self::FIELDS]);
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();

        CutOffForm::read(['message' => 'file_get_contents(x): Failed to open stream']);
        $this->patch(route('profile.update'), ['name' => 'Another'])->assertRedirect();
    }

    /** .user.ini is read by FPM and CGI, .htaccess by mod_php. An event of 40 ticket types and 160 agenda parts is 1,300 fields. */
    public function test_the_app_asks_its_server_to_read_bigger_forms(): void
    {
        $this->assertSame('5000', parse_ini_file(public_path('.user.ini'))['max_input_vars'] ?? null);
        $this->assertMatchesRegularExpression('/<IfModule mod_php\.c>[^<]*^\s*php_value max_input_vars 5000$/m', file_get_contents(public_path('.htaccess')));
    }

    /** Two fields an address were past the limit at 499 of them, and the page said the 499 were all. */
    public function test_a_list_of_addresses_is_imported_from_one_field(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);
        $url = route('newsletter.import.store', ['role_id' => UrlUtils::encodeId($role->id)]);
        $rows = array_map(fn ($i) => ['email' => "reader{$i}@example.com", 'name' => $i === 1 ? '' : ' Reader '.$i], range(1, 600));
        $list = ['segment_target' => 'new', 'segment_name' => 'Readers'];

        $this->actingAs($user)->post($url, $list + ['entries' => json_encode($rows)])
            ->assertSessionHasNoErrors()->assertSessionHas('status', __('messages.emails_imported', ['count' => 600]));
        $this->assertDatabaseHas('newsletter_segment_users', ['email' => 'reader600@example.com', 'name' => 'Reader 600']);

        foreach (['not json', '[]', '"reader@example.com"', json_encode([['name' => 'No address']])] as $wrong) {
            $this->post($url, $list + ['entries' => $wrong])->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('newsletter_segments', 1);

        // A page opened before this change still posts a field for each value.
        $this->post($url, $list + ['entries' => [['email' => 'late@example.com', 'name' => 'Late']]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('newsletter_segment_users', ['email' => 'late@example.com']);
    }

    /** Seven fields a guest and more: at 143 the import was refused over a row that was typed in full. */
    public function test_a_list_of_guests_is_imported_from_one_field(): void
    {
        $user = $this->createOwner();
        $event = $this->createEvent($this->createRole($user), ['tickets_enabled' => true, 'custom_fields' => [['name' => 'Diet']]]);
        $ticket = $this->createTicket($event, ['type' => 'Adult', 'price' => 5, 'quantity' => 500]);
        $rows = array_map(fn ($i) => ['name' => 'Guest '.$i, 'email' => "guest{$i}@example.com", 'phone' => '', 'ticket_id' => UrlUtils::encodeId($ticket->id),
            'quantity' => '1', 'amount' => $i === 1 ? '' : '2.50', 'status' => 'paid', 'custom_values' => ['1' => 'Vegan']], range(1, 3));

        $this->actingAs($user)->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => $event->saleEventDateFromStartsAt(),
            'ticket_id' => UrlUtils::encodeId($ticket->id),
            'default_status' => 'paid',
            'send_emails' => '0',
            'entries' => json_encode($rows),
        ])->assertSessionHasNoErrors()->assertSessionHas('status', __('messages.imported_n_attendees', ['count' => 3]));

        $sales = $event->sales()->orderBy('id')->get();
        $this->assertSame([3, 5.0, 2.5, null, 'Vegan'], [$sales->count(), (float) $sales[0]->payment_amount, (float) $sales[1]->payment_amount, $sales[0]->phone, $sales[2]->custom_value1]);
    }

    /** resources/js/big-form.js counts a form's fields before it is sent; tests/Browser/BigFormJourneyTest presses Save. */
    public function test_every_page_of_the_portal_says_how_many_fields_the_server_reads(): void
    {
        $this->actingAs($this->createOwner())->get(route('profile.edit'))->assertOk()
            ->assertSee('<meta name="form-field-limit" content="'.(int) ini_get('max_input_vars').'" data-message="'.e(__('messages.form_too_many_fields')).'">', false);
    }

    /** A sender that is not a page of ours cannot take rows out and try again: it would send it for ever. */
    public function test_an_address_other_servers_post_to_is_never_refused(): void
    {
        CutOffForm::read(['message' => self::FIELDS]);
        $asked = 0;

        foreach (app(ValidateCsrfToken::class)->getExcludedPaths() as $path) {
            if (! str_contains($path, 'webhook')) {
                continue;
            }
            $asked++;
            $this->assertNotSame(413, $this->post('/'.str_replace('*', '1', $path), ['a' => '1'])->getStatusCode(), $path);
        }

        $this->assertGreaterThan(6, $asked);
    }

    /** A warning read for one request says nothing about the next one of the same process. */
    public function test_every_start_of_the_app_reads_it_again(): void
    {
        CutOffForm::read(['message' => self::FIELDS]);
        $this->assertTrue(CutOffForm::happened());

        error_clear_last();
        $this->createApplication();

        $this->assertFalse(CutOffForm::happened());
    }

    /**
     * One POST of $fields fields to the API with no key, through a real PHP web server that takes LIMIT.
     *
     * @return array{int, string}
     */
    private function ask(string $type, int $fields, int $files = 0): array
    {
        $this->startServer();

        $names = array_map(fn ($i) => 'rows['.$i.'][name]', range(1, $fields));
        $body = match ($type) {
            'application/json' => json_encode(['rows' => $names]),
            'application/x-www-form-urlencoded' => implode('&', array_map(fn ($name) => urlencode($name).'=x', $names)),
            default => implode('', array_map(fn ($name) => "--cut\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\nx\r\n", $names))
                .str_repeat("--cut\r\nContent-Disposition: form-data; name=\"f[]\"; filename=\"a.txt\"\r\nContent-Type: text/plain\r\n\r\nx\r\n", $files)
                ."--cut--\r\n",
        };

        $answer = (string) file_get_contents('http://127.0.0.1:'.self::$port.'/api/schedules', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => ['Content-Type: '.$type.($type === 'multipart/form-data' ? '; boundary=cut' : ''), 'Accept: application/json', 'Host: '.parse_url(config('app.url'), PHP_URL_HOST)],
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 60,
        ]]));

        // That server is another process, so the refusal it logged is stored for good, whatever this
        // test takes back: a later test that compares every row would find it. Taken out as it was put in.
        DB::build(config('database.connections.mysql'))->table('audit_logs')->delete();

        preg_match('/ (\d{3})/', $http_response_header[0] ?? '', $status);

        return [(int) ($status[1] ?? 0), $answer];
    }

    /** The app on PHP's own web server, with this run's settings and database (never those of .env). */
    private function startServer(): void
    {
        if (self::$server) {
            return;
        }

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $env = array_filter($_ENV + getenv(), 'is_scalar');
        $env['DB_DATABASE'] = config('database.connections.mysql.database');
        $quiet = ['file', '/dev/null', 'a'];
        self::$server = proc_open([
            PHP_BINARY, '-d', 'max_input_vars='.self::LIMIT, '-d', 'max_file_uploads=2', '-d', 'display_errors=0',
            '-S', '127.0.0.1:'.self::$port, base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'),
        ], [['file', '/dev/null', 'r'], $quiet, $quiet], $pipes, public_path(), $env);

        for ($i = 0; $i < 100; $i++) {
            if ($up = @fsockopen('127.0.0.1', self::$port, $code, $message, 1)) {
                fclose($up);

                return;
            }
            usleep(50000);
        }

        $this->fail('The web server did not start.');
    }
}
