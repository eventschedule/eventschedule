<?php

namespace Tests\Feature;

use App\Actions\Events\SubmitEventRequest;
use App\Models\Event;
use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the two public submit pages keep of an event: every field they ask for (SubmitEventRequest::FIELDS),
 * as the browser sends it, on the schedule whose page it is.
 */
class GuestSubmitFieldsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** What the pages post for the door itself: the account, the page's own choices, the picture, the honeypot. */
    private const FOR_THE_DOOR = [
        'account_mode', 'account_name', 'account_email', 'account_password', 'create_account', 'verification_code', 'terms',
        'timezone', 'website', 'social_image', 'schedule_name', 'selected_talent_id', 'curator_group_id',
        // Signed-in import page only, never printed for a visitor.
        'import_token', 'curators',
    ];

    /** @return array<string, array{0: bool}> */
    public static function bothPages(): array
    {
        return ['the import page' => [false], 'the submit page' => [true]];
    }

    private function curator(bool $requireAccount, array $attrs = []): Role
    {
        return $this->createCurator($this->createOwner(), $attrs + [
            'accept_requests' => true, 'require_account' => $requireAccount, 'require_approval' => false,
            'country_code' => 'us', 'timezone' => 'America/New_York',
        ]);
    }

    private function account(): array
    {
        return [
            'account_mode' => 'register', 'account_name' => 'New Person', 'account_email' => 'newperson'.random_int(10000, 99999).'@gmail.com',
            'account_password' => 'password123', 'terms' => true,
        ];
    }

    private function send(Role $role, array $fields)
    {
        return $this->postJson(route('event.guest_import.store', ['subdomain' => $role->subdomain]), $fields + ($role->require_account ? $this->account() : []) + [
            'name' => 'Jazz Night', 'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00', 'custom_field_values' => [], 'website' => '',
        ]);
    }

    /** Everything of an event that is not asked on either page. */
    private function notAsked(Role $other): array
    {
        return [
            'is_draft' => 1, 'is_private' => 1, 'is_internal' => 1, 'event_password' => 'word', 'slug' => 'my-own-slug',
            'tickets_enabled' => 1, 'rsvp_enabled' => 1, 'rsvp_limit' => 5, 'payment_method' => 'stripe', 'payment_instructions' => 'At the door',
            'terms_url' => 'https://example.org/terms', 'ticket_notes' => 'A note', 'custom_fields' => json_encode(['f' => ['name' => 'Asked', 'type' => 'string']]),
            'tickets' => [['type' => 'A', 'price' => 1, 'quantity' => 5]], 'addons' => [['type' => 'Mug', 'price' => 1]],
            'promo_codes' => [['code' => 'ALL', 'type' => 'percentage', 'value' => 100]], 'event_parts' => [['name' => 'Part']],
            'schedule_type' => 'recurring', 'recurring_frequency' => 'daily',
            'curators' => [UrlUtils::encodeId($other->id)], 'venue_email' => 'venue@example.org', 'venue_website' => 'https://example.org/venue',
        ];
    }

    #[DataProvider('bothPages')]
    public function test_the_event_holds_what_the_page_asks_and_nothing_else(bool $requireAccount): void
    {
        $curator = $this->curator($requireAccount);
        $other = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_approval' => false]);

        $this->send($curator, $this->notAsked($other) + ['venue_name' => 'The Blue Room', 'venue_city' => 'Springfield', 'venue_country_code' => 'us'])->assertOk();

        $event = Event::sole();
        $this->assertSame([false, false, false, false, false], array_map('boolval', array_values($event->only(['is_draft', 'is_private', 'is_internal', 'tickets_enabled', 'rsvp_enabled']))));
        foreach (['event_password', 'rsvp_limit', 'payment_instructions', 'terms_url', 'ticket_notes', 'days_of_week', 'recurring_frequency'] as $column) {
            $this->assertEmpty($event->{$column}, $column);
        }
        $this->assertNotSame('stripe', $event->payment_method);
        $this->assertNotSame('my-own-slug', $event->slug);
        $this->assertEmpty($event->custom_fields);
        $this->assertSame([0, 0, 0, 0], [$event->tickets()->count(), $event->addons()->count(), $event->promoCodes()->count(), $event->parts()->count()]);
        $this->assertSame([null, null], [$event->venue->email, $event->venue->website]);
        $this->assertFalse($event->roles->contains('id', $other->id));
        $this->assertTrue((bool) $event->roles->firstWhere('id', $curator->id)->pivot->is_accepted);
    }

    #[DataProvider('bothPages')]
    public function test_the_venue_and_the_performers_are_a_venue_and_performers(bool $requireAccount): void
    {
        $curator = $this->curator($requireAccount);
        $open = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_approval' => false]);
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'The Hall']);
        $act = $this->createRole($this->createOwner(), 'talent', ['name' => 'The Trio']);

        // The other way round first: neither is a place or an act, so the event goes on neither.
        $this->send($curator, ['venue_id' => UrlUtils::encodeId($open->id), 'members' => [
            UrlUtils::encodeId($venue->id) => ['name' => 'The Hall'], UrlUtils::encodeId($open->id) => ['name' => $open->name],
        ]])->assertOk();
        $this->assertSame([], array_intersect([$open->id, $venue->id], Event::sole()->roles->modelKeys()));

        auth()->logout();
        $this->send($curator, ['name' => 'Second', 'venue_id' => UrlUtils::encodeId($venue->id), 'members' => [
            UrlUtils::encodeId($act->id) => ['name' => 'The Trio'],
            'new_talent_0' => ['name' => 'Somebody New', 'email' => '', 'website' => '', 'language_code' => 'en', 'phone' => '+12025550123'],
        ]])->assertOk();
        $second = Event::where('name', 'Second')->sole();
        $this->assertSame($venue->id, $second->venue->id);
        $this->assertNull($second->roles->firstWhere('name', 'Somebody New')->phone);
        $this->assertEqualsCanonicalizing(['The Trio', 'Somebody New'], $second->roles->where('type', 'talent')->pluck('name')->intersect(['The Trio', 'Somebody New'])->values()->all());
    }

    public function test_the_import_page_keeps_every_field_it_sends(): void
    {
        $curator = $this->curator(false);
        $group = $curator->groups()->create(['name' => 'Jazz', 'slug' => 'jazz']);
        $kept = [
            'name' => 'Noche', 'name_en' => 'Night', 'short_description' => 'Corta', 'short_description_en' => 'Short',
            'duration' => 2.5, 'description' => 'All of it', 'registration_url' => 'https://example.org/jazz', 'ticket_price' => 10, 'ticket_price_max' => 20,
            'coupon_code' => 'JAZZ', 'coupon_discount' => 10, 'coupon_discount_type' => 'percentage', 'ticket_currency_code' => 'EUR', 'category_id' => 2,
        ];

        $this->send($curator, $kept + [
            // The short name is not a column: the event's address is made of it.
            'short_name' => 'Corto', 'short_name_en' => 'Shortened', 'ticket_price_from' => 0, 'external_sale_state' => 'sold_out', 'current_role_group_id' => UrlUtils::encodeId($group->id),
            'venue_id' => null, 'claim_venue_ownership' => false,
            'venue_name' => 'Sala', 'venue_name_en' => 'Room', 'venue_address1' => '1 Main St', 'venue_address1_en' => null, 'venue_city' => 'Springfield', 'venue_city_en' => null,
            'venue_state' => 'IL', 'venue_state_en' => null, 'venue_postal_code' => '62701', 'venue_country_code' => 'us', 'venue_language_code' => 'es',
            'members' => ['new_talent_0' => ['name' => 'El Trio', 'name_en' => '', 'email' => '', 'website' => '', 'language_code' => 'es']],
        ])->assertOk();

        $event = Event::sole();
        $this->assertEquals($kept, $event->only(array_keys($kept)));
        $this->assertSame(['sold_out', 'shortened'], [$event->external_sale_state, $event->slug]);
        $this->assertSame($group->id, (int) $event->roles->firstWhere('id', $curator->id)->pivot->group_id);
        $this->assertSame(['Sala', 'Room', '1 Main St', 'Springfield', 'IL', '62701', 'us', 'es'], array_values($event->venue->only(['name', 'name_en', 'address1', 'city', 'state', 'postal_code', 'country_code', 'language_code'])));
        $this->assertTrue($event->roles->contains('name', 'El Trio'));
    }

    public function test_the_submit_page_keeps_every_field_it_sends(): void
    {
        $curator = $this->curator(true, [
            'plan_type' => 'pro', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'event_custom_fields' => ['room' => ['name' => 'Room', 'type' => 'string', 'ask_on_request' => true]],
        ]);
        $group = $curator->groups()->create(['name' => 'Jazz', 'slug' => 'jazz']);
        $kept = [
            'name' => 'Night', 'name_en' => null, 'short_description' => 'Short', 'short_description_en' => null, 'duration' => 2, 'description' => 'All of it',
            'registration_url' => 'https://example.org/jazz', 'ticket_price' => 10, 'ticket_price_max' => 20, 'ticket_currency_code' => 'EUR',
            'coupon_code' => 'JAZZ', 'coupon_discount' => 10, 'coupon_discount_type' => 'percentage', 'category_id' => 2, 'event_url' => 'https://example.org/live',
        ];

        $this->send($curator, $kept + [
            'curator_group_id' => UrlUtils::encodeId($group->id), 'custom_field_values' => ['room' => 'Blue'], 'selected_talent_id' => null, 'schedule_name' => 'My Band',
        ])->assertOk();

        $event = Event::sole();
        $this->assertEquals($kept, $event->only(array_keys($kept)));
        $this->assertSame(['room' => 'Blue'], $event->custom_field_values);
        $this->assertSame($group->id, (int) $event->roles->firstWhere('id', $curator->id)->pivot->group_id);
        $this->assertSame('My Band', $event->creatorRole->name);
    }

    public function test_the_owner_on_their_own_page_sends_what_the_page_asks(): void
    {
        $curator = $this->curator(false);
        $other = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_approval' => false]);

        $this->actingAs($curator->user)->send($curator, $this->notAsked($other) + ['ticket_price' => 10])->assertOk();

        $event = Event::sole();
        $this->assertSame([10.0, 0, false], [(float) $event->ticket_price, $event->tickets()->count(), $event->roles->contains('id', $other->id)]);
    }

    /** A form post with the fields in the address and a file beside them, as no page sends it. */
    public function test_the_address_and_an_upload_are_read_like_the_body(): void
    {
        $curator = $this->curator(false);

        $this->post(route('event.guest_import.store', ['subdomain' => $curator->subdomain, 'payment_instructions' => 'At the door', 'tickets_enabled' => 1]), [
            'name' => 'Jazz Night', 'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00', 'website' => '',
            'flyer_image' => UploadedFile::fake()->image('flyer.jpg'),
        ])->assertOk();

        $event = Event::sole();
        $this->assertSame([null, false, null], [$event->payment_instructions, (bool) $event->tickets_enabled, $event->getRawOriginal('flyer_image_url')]);
    }

    /** The booking form's event is built field by field (SubmitBookingRequest), from its own names. */
    public function test_the_booking_form_reads_only_its_own_fields(): void
    {
        $schedule = $this->createRole($this->createOwner(), 'talent', ['accept_requests' => true, 'require_approval' => false, 'event_request_form' => 'booking']);
        $other = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_approval' => false]);

        $this->postJson(route('event.booking_request.store', ['subdomain' => $schedule->subdomain]), $this->notAsked($other) + [
            'event_name' => 'Wedding', 'date' => now()->addDays(20)->format('Y-m-d'), 'start_time' => '19:15', 'website' => '',
            'contact_name' => 'Sam Rivera', 'contact_email' => 'sam.rivera@gmail.com',
        ])->assertOk();

        $event = Event::sole();
        $this->assertSame([null, null, null, false, false], [$event->payment_instructions, $event->terms_url, $event->event_password, (bool) $event->tickets_enabled, (bool) $event->rsvp_enabled]);
        $this->assertSame([0, 0, 0], [$event->tickets()->count(), $event->promoCodes()->count(), $event->parts()->count()]);
        $this->assertSame([$schedule->id], $event->roles->modelKeys());
    }

    /** A field added to either page and not to the list would be asked for and lost. */
    public function test_every_field_the_two_pages_send_is_on_the_list(): void
    {
        $import = file_get_contents(resource_path('js/pages/event-import.js'));
        $body = substr($import, strpos($import, 'body: JSON.stringify({', strpos($import, 'fetch(EventImportConfig.importUrl')));
        preg_match_all('/^ {28,32}([a-z_0-9]+): /m', substr($body, 0, strpos($body, "\n                        })")), $imported);

        $submit = file_get_contents(resource_path('views/event/partials/guest-submit-script.blade.php'));
        $body = substr($submit, strpos($submit, 'const body = {'));
        $body = substr($body, 0, strpos($body, 'await this.post('));
        preg_match_all('/^ {20}([a-z_0-9]+): |body\.([a-z_0-9]+) = /m', $body, $submitted);

        $sent = array_filter(array_unique([...$imported[1], ...$submitted[1], ...$submitted[2]]));
        $this->assertGreaterThan(40, count($sent), 'the pages are read');
        $this->assertSame([], array_values(array_diff($sent, SubmitEventRequest::FIELDS, self::FOR_THE_DOOR)));
    }
}
