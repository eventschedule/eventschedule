<?php

namespace Tests\Feature;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\User;
use App\Services\Appointments\AppointmentService;
use App\Services\Seating\SeatingMapService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The number a buyer typed is on their sale, whichever door they came in by: read with the country
 * of the schedule that owns the event, and kept as typed where that cannot be done with certainty
 * (PhoneReader, SaleIdentity::phone()). Until 2027-01 "054-123-4567" was stored as nothing at all,
 * on forms that said the number was required.
 */
class BuyersPhoneTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** What a local buyer types, and what the sale then holds. */
    private const LOCAL = [
        'il' => ['054-123-4567', '+972541234567'],
        'gb' => ['07700 900123', '+447700900123'],
        'us' => ['207 555 0199', '+12075550199'],
        'it' => ['06 1234 5678', '+390612345678'],
        'none' => ['054-123-4567', '054-123-4567'],
    ];

    private const STORED = [
        'il' => '+972541234567', 'gb' => '+447700900123', 'us' => '+12075550199', 'it' => '+390612345678', 'none' => '054-123-4567',
    ];

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
        Queue::fake();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
    }

    private function in(string $country): void
    {
        DB::table('roles')->where('id', $this->role->id)->update(['country_code' => $country === 'none' ? null : $country]);
    }

    /** The local number of each country through one door: $send makes the sale, for an address of its own. */
    private function assertEachIsKept(callable $send): void
    {
        $stored = [];
        foreach (self::LOCAL as $country => [$typed]) {
            $this->in($country);
            $send($typed, $country.'@gmail.com');
            $stored[$country] = Sale::where('email', $country.'@gmail.com')->sole()->phone;
        }

        $this->assertSame(self::STORED, $stored);
    }

    private function event(array $attrs = []): Event
    {
        return $this->createEvent($this->role, $attrs + ['creator_role_id' => $this->role->id, 'ask_phone' => true, 'require_phone' => true,
            'payment_method' => 'cash', 'ticket_currency_code' => 'USD']);
    }

    private function date(Event $event): string
    {
        return Carbon::parse($event->starts_at)->format('Y-m-d');
    }

    private function checkOut(Event $event, array $extra)
    {
        $ticket = $event->tickets->first() ?? $this->createTicket($event);

        return $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $extra + [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->date($event),
            'name' => 'Ann', 'tickets' => [UrlUtils::encodeId($ticket->id) => count($extra['guests'] ?? [1])],
        ]);
    }

    private function rsvp(Event $event, array $extra, ?Role $through = null)
    {
        return $this->post(route('event.rsvp', ['subdomain' => ($through ?? $this->role)->subdomain]), $extra + [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->date($event), 'name' => 'Ann',
        ]);
    }

    private function type(): AppointmentType
    {
        return $this->createAppointmentType($this->role, ['ask_phone' => true, 'require_phone' => true,
            'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']])]);
    }

    private function slot(AppointmentType $type): string
    {
        $date = Carbon::now('America/New_York')->addDays(2)->format('Y-m-d');

        return app(AppointmentService::class)->availableSlots($type->fresh(), $date, 1)['days'][$date][0]['utc'];
    }

    private function book(AppointmentType $type, array $extra)
    {
        return $this->postJson(route('appointments.book.store', ['subdomain' => $this->role->subdomain, 'typeSlug' => $type->slug]),
            $extra + ['name' => 'Ann', 'slot' => $this->slot($type)]);
    }

    private function bookByApi(AppointmentType $type, array $extra)
    {
        $key = 'testapikey_'.Str::random(24);
        DB::table('users')->where('id', $this->owner->id)->update(['api_key' => substr(hash('sha256', $key), 0, 8), 'api_key_hash' => Hash::make($key)]);

        return $this->withHeaders(['X-API-Key' => $key])
            ->postJson('/api/appointment-types/'.UrlUtils::encodeId($type->id).'/bookings', $extra + ['name' => 'Ann', 'slot' => $this->slot($type)]);
    }

    public function test_the_booking_page(): void
    {
        $type = $this->type();
        $this->assertEachIsKept(fn ($phone, $email) => $this->book($type, compact('phone', 'email'))->assertOk());
    }

    public function test_a_booking_through_the_api(): void
    {
        $type = $this->type();
        $this->assertEachIsKept(fn ($phone, $email) => $this->bookByApi($type, compact('phone', 'email'))->assertCreated()
            ->assertJsonPath('data.phone', self::STORED[Str::before($email, '@')]));
    }

    public function test_checkout(): void
    {
        $event = $this->event(['tickets_enabled' => true]);
        $this->assertEachIsKept(fn ($phone, $email) => $this->checkOut($event, compact('phone', 'email'))->assertSessionHasNoErrors());
    }

    public function test_each_guest_of_a_checkout(): void
    {
        $event = $this->event(['tickets_enabled' => true, 'individual_tickets' => true]);
        $this->assertEachIsKept(fn ($phone, $email) => $this->checkOut($event, ['email' => 'first-'.$email, 'phone' => '+12075550123', 'guests' => [
            ['name' => 'First', 'email' => 'first-'.$email, 'phone' => '+12075550123'],
            ['name' => 'Second', 'email' => $email, 'phone' => $phone],
        ]])->assertSessionHasNoErrors());
    }

    /** Two events of two schedules in one cart: each sale is read with its own event's country. */
    public function test_a_cart(): void
    {
        $event = $this->event(['tickets_enabled' => true]);
        $abroad = $this->createRole($this->owner, 'venue', ['country_code' => 'fr']);
        $other = $this->createEvent($abroad, ['creator_role_id' => $abroad->id, 'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD']);
        $other->roles()->attach($this->role->id, ['is_accepted' => true]);
        $tickets = [[$event, $this->createTicket($event)], [$other, $this->createTicket($other)]];

        $stored = [];
        foreach (self::LOCAL as $country => [$typed]) {
            $this->in($country);
            $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), [
                'name' => 'Ann', 'email' => $country.'@gmail.com', 'phone' => $typed,
                'legs' => array_map(fn ($leg) => ['event_id' => UrlUtils::encodeId($leg[0]->id), 'event_date' => $this->date($leg[0]),
                    'tickets' => [UrlUtils::encodeId($leg[1]->id) => 1]], $tickets),
            ])->assertSessionHasNoErrors();
            $stored[$country] = Sale::where('email', $country.'@gmail.com')->orderBy('event_id')->pluck('phone', 'event_id')->all();
        }

        // "054-123-4567" has ten digits, which a French number has too, and its 05 is the south-west.
        $this->assertSame([
            'il' => [$event->id => '+972541234567', $other->id => '+33541234567'],
            'gb' => [$event->id => '+447700900123', $other->id => '07700 900123'],
            'us' => [$event->id => '+12075550199', $other->id => '207 555 0199'],
            'it' => [$event->id => '+390612345678', $other->id => '+33612345678'],
            'none' => [$event->id => '054-123-4567', $other->id => '+33541234567'],
        ], $stored);
    }

    public function test_a_registration(): void
    {
        $event = $this->event(['rsvp_enabled' => true]);
        $this->assertEachIsKept(fn ($phone, $email) => $this->rsvp($event, compact('phone', 'email'))->assertSessionHasNoErrors());
    }

    public function test_each_guest_of_a_registration(): void
    {
        $event = $this->event(['rsvp_enabled' => true, 'individual_tickets' => true]);
        $this->assertEachIsKept(fn ($phone, $email) => $this->rsvp($event, ['email' => 'first-'.$email, 'phone' => '+12075550123', 'guests' => [
            ['name' => 'First', 'email' => 'first-'.$email, 'phone' => '+12075550123'],
            ['name' => 'Second', 'email' => $email, 'phone' => $phone],
        ]])->assertSessionHasNoErrors());
    }

    public function test_the_box_office(): void
    {
        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated']);
        foreach (range(1, count(self::LOCAL)) as $n) {
            SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n]);
        }
        $request = Request::create('/', 'POST', [
            'name' => 'Seated Show', 'starts_at' => now()->addMonths(6)->setTime(19, 30)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id,
            'seating_plan_id' => $plan->id, 'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 9, 'seating_band' => 'Stalls']],
        ]);
        $request->setUserResolver(fn () => $this->owner);
        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($this->role, $request))->event->fresh();
        $seats = SeatingSeat::where('event_seating_map_id', app(SeatingMapService::class)->materialize($event)->id)->orderBy('position')->pluck('id');
        $args = ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($event->id)];

        $this->actingAs($this->owner);
        $map = null;
        $this->assertEachIsKept(function ($phone, $email) use ($seats, $args, &$map) {
            $map = $this->postJson(route('box_office.book', $args), ['seat_ids' => [$seats->shift()], 'name' => 'Ann', 'status' => 'paid'] + compact('phone', 'email'))->assertOk()->json();
        });

        // The console prints the number as it is kept, and links what a phone can dial.
        $bookers = collect(data_get($map, 'levels.*.sections.*.seats.*.booker'))->filter()->pluck('phone_link', 'phone')->all();
        $this->assertSame('+972541234567', $bookers['+972541234567']);
        $this->assertSame('0541234567', $bookers['054-123-4567']);
    }

    public function test_the_attendee_import(): void
    {
        $event = $this->event(['tickets_enabled' => true]);
        $ticket = UrlUtils::encodeId($this->createTicket($event)->id);
        $this->actingAs($this->owner);
        $this->assertEachIsKept(fn ($phone, $email) => $this->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt(), 'ticket_id' => $ticket, 'default_status' => 'paid',
            'entries' => [['name' => 'Ann', 'quantity' => 1] + compact('phone', 'email')],
        ])->assertSessionHasNoErrors());
    }

    /** A door added later, or one that writes the number its own way, is the same bug again. */
    public function test_every_door_reads_the_number_the_same_way(): void
    {
        $doors = [];
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all('/\$(?:sale|guestSale)->phone = ([^;]+);/', $file->getContents(), $writes);
            foreach ($writes[1] as $write) {
                $this->assertMatchesRegularExpression('/^(SaleIdentity::phone|PhoneReader::(read|tidy))\(/', $write, $file->getRelativePathname());
                $doors[] = $file->getFilenameWithoutExtension();
            }
        }

        sort($doors);
        $this->assertSame(['AppointmentService', 'BoxOfficeSeatingService', 'CheckOut', 'ImportAttendees', 'PriceLeg', 'Rsvp', 'Rsvp', 'SaleRestore'], $doors);
    }

    /** The schedule that owns the event decides, not the one whose page the buyer was on. */
    public function test_the_country_is_the_events_own(): void
    {
        $this->in('il');
        $event = $this->event(['rsvp_enabled' => true]);
        $curator = $this->createCurator($this->createOwner(), ['country_code' => 'gb']);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $this->rsvp($event, ['email' => 'ann@gmail.com', 'phone' => '054-123-4567'], $curator)->assertSessionHasNoErrors();
        $this->assertSame('+972541234567', Sale::sole()->phone);

        // An event from before creator_role_id belongs to the schedule it was first put on.
        DB::table('events')->where('id', $event->id)->update(['creator_role_id' => null]);
        $this->rsvp($event, ['email' => 'bo@gmail.com', 'phone' => '054-123-4567'], $curator)->assertSessionHasNoErrors();
        $this->assertSame('+972541234567', Sale::where('email', 'bo@gmail.com')->sole()->phone);
    }

    /** @return array<string, array{string}> */
    public static function forms(): array
    {
        return ['checkout' => ['checkout'], 'cart' => ['cart'], 'checkout guests' => ['checkout guests'], 'registration' => ['registration'],
            'registration guests' => ['registration guests'], 'booking' => ['booking'], 'booking api' => ['booking api']];
    }

    #[DataProvider('forms')]
    public function test_a_required_number_with_no_digit_in_it_is_refused_with_a_message(string $door): void
    {
        $said = __('messages.phone_number_required');
        $guests = [['name' => 'First', 'email' => 'ann@gmail.com', 'phone' => '054-123-4567'], ['name' => 'Second', 'email' => 'bo@gmail.com', 'phone' => '---']];
        $buyer = ['email' => 'ann@gmail.com', 'phone' => 'n/a'];

        match ($door) {
            'checkout' => $this->checkOut($this->event(['tickets_enabled' => true]), $buyer)->assertSessionHasErrors(['phone' => $said]),
            'cart' => $this->cart($buyer)->assertSessionHasErrors(['phone' => $said]),
            'checkout guests' => $this->checkOut($this->event(['tickets_enabled' => true, 'individual_tickets' => true]),
                ['phone' => '054-123-4567', 'guests' => $guests] + $buyer)->assertSessionHasErrors(['guests.1.phone' => $said]),
            'registration' => $this->rsvp($this->event(['rsvp_enabled' => true]), $buyer)->assertSessionHasErrors(['phone' => $said]),
            'registration guests' => $this->rsvp($this->event(['rsvp_enabled' => true, 'individual_tickets' => true]),
                ['phone' => '054-123-4567', 'guests' => $guests] + $buyer)->assertSessionHasErrors(['guests.1.phone' => $said]),
            'booking' => $this->book($this->type(), $buyer)->assertUnprocessable()->assertJsonPath('errors.phone.0', $said),
            'booking api' => $this->bookByApi($this->type(), $buyer)->assertUnprocessable()->assertJsonPath('errors.phone.0', $said),
        };

        $this->assertSame(0, Sale::count());
    }

    private function cart(array $buyer)
    {
        $event = $this->event(['tickets_enabled' => true]);

        return $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $buyer + ['name' => 'Ann', 'legs' => [[
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->date($event), 'tickets' => [UrlUtils::encodeId($this->createTicket($event)->id) => 1],
        ]]]);
    }

    /** A form that does not ask for a number does not check one that is posted anyway. */
    public function test_what_a_form_did_not_ask_for_cannot_break_the_sale(): void
    {
        $event = $this->event(['tickets_enabled' => true, 'ask_phone' => false, 'require_phone' => false]);
        $this->checkOut($event, ['email' => 'ann@gmail.com', 'phone' => str_repeat('call me ', 500)]);
        $this->checkOut($event, ['email' => 'bo@gmail.com', 'phone' => ['054-123-4567']]);

        $this->assertSame(255, strlen((string) Sale::where('email', 'ann@gmail.com')->sole()->phone));
        $this->assertNull(Sale::where('email', 'bo@gmail.com')->sole()->phone);
    }

    public function test_a_later_save_leaves_the_number_alone(): void
    {
        $event = $this->event();
        $this->in('gb');
        foreach (['+972541234567', '054-123-4567', '+2075550199', 'ask for Ann'] as $i => $phone) {
            $sale = $this->createSale($event, $this->role, ['email' => $i.'@gmail.com', 'status' => 'unpaid']);
            DB::table('sales')->where('id', $sale->id)->update(['phone' => $phone]);

            $sale = Sale::findOrFail($sale->id);
            $sale->status = 'paid';
            $sale->save();

            $this->assertSame($phone, $sale->fresh()->phone);
        }
    }

    public function test_the_pages_the_export_and_the_api_print_a_number_kept_as_typed(): void
    {
        $event = $this->event(['tickets_enabled' => true]);
        $ticket = $this->createTicket($event);
        foreach (['054-123 4567', '+972541234567', '054-1234567 / 052-7654321', '=1+1 {{ 7 * 7 }}'] as $i => $phone) {
            $this->createSale($event, $this->role, ['email' => $i.'@gmail.com', 'phone' => $phone], $ticket);
        }

        $html = $this->actingAs($this->owner)->get(route('sales'))->assertOk()->getContent();
        $this->assertStringContainsString('href="tel:0541234567"', $html);
        $this->assertStringContainsString('href="tel:+972541234567"', $html);
        // Two numbers in one box are shown and not linked: no phone can dial them.
        $this->assertSame(2, substr_count($html, 'href="tel:'));
        $this->assertMatchesRegularExpression('~<span[^>]*v-pre[^>]*>054-1234567 / 052-7654321</span>~', $html);
        $this->assertMatchesRegularExpression('~<span[^>]*v-pre[^>]*>=1\+1 \{\{ 7 \* 7 \}\}</span>~', $html);

        $csv = $this->get(route('sales.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('054-123 4567', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
    }
}
