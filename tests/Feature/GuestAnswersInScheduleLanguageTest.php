<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedEmail;
use App\Models\Event;
use App\Models\EventInterest;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\Sale;
use App\Models\TicketWaitlist;
use App\Services\Appointments\AppointmentService;
use App\Services\Mail\EmailService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A guest on a schedule written in another language is answered in it: the waitlist's sentence on
 * a full event's page, and the booking pages, which were drawn in the install's language (English,
 * left to right) unless the address carried ?lang=, while their language switch showed the
 * schedule's language chosen.
 */
class GuestAnswersInScheduleLanguageTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** A full RSVP event on a schedule written in Hebrew. */
    private function fullHebrewEvent(): array
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'להקת הכליזמר', 'language_code' => 'he']);
        $event = $this->createEvent($role, ['rsvp_enabled' => true, 'rsvp_limit' => 1]);
        $date = Carbon::parse($event->starts_at)->format('Y-m-d');
        $event->forceFill(['rsvp_sold' => [$date => 1]])->save();

        return [$role, $event, $date];
    }

    /** The form posts the language its page is read in; one posted from an older page posts none. */
    public function test_joining_a_waitlist_is_answered_in_the_schedules_language(): void
    {
        [$role, $event, $date] = $this->fullHebrewEvent();

        foreach ([['he', 'as the form sends it'], [null, 'with no language posted']] as [$lang, $how]) {
            $email = 'guest'.($lang ?? 'none').'@gmail.com';
            $response = $this->postJson(route('waitlist.join', ['subdomain' => $role->subdomain]), array_filter([
                'event_id' => UrlUtils::encodeId($event->id),
                'event_date' => $date,
                'name' => 'Guest',
                'email' => $email,
                'lang' => $lang,
            ]))->assertOk();

            $this->assertSame(__('messages.waitlist_rsvp_joined', [], 'he'), $response->json('message'), $how);
            $this->assertSame('he', TicketWaitlist::where('email', $email)->value('locale'), $how);
        }
    }

    /** The form prints this sentence; it said "Error", and the sentence itself was in English. */
    public function test_a_waitlist_answer_names_the_field_it_refuses(): void
    {
        [$role, $event, $date] = $this->fullHebrewEvent();

        $this->postJson(route('waitlist.join', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $date, 'name' => 'מאיה', 'email' => 'not an address', 'lang' => 'he',
        ])->assertStatus(422)->assertJsonPath('errors.email.0', 'השדה "אימייל" צריך להיות כתובת אימייל תקינה.');
    }

    public function test_the_booking_pages_are_drawn_in_the_schedules_language(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'להקת הכליזמר', 'language_code' => 'he']);
        $type = $this->createAppointmentType($role, ['name' => 'שיעור קלרינט']);
        $this->createAppointmentType($role, ['name' => 'שיעור שירה']);

        foreach ([
            route('appointments.book', ['subdomain' => $role->subdomain]),
            route('appointments.book_type', ['subdomain' => $role->subdomain, 'typeSlug' => $type->slug]),
        ] as $url) {
            $this->get($url)->assertOk()->assertSee('<html lang="he" dir="rtl"', false);
        }
    }

    /** A schedule that offers a translation is drawn in it when the address asks for it. */
    public function test_the_booking_page_follows_the_translation_it_is_asked_for(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'he', 'translation_language_code' => 'en']);
        $type = $this->createAppointmentType($role);

        $this->get(route('appointments.book_type', ['subdomain' => $role->subdomain, 'typeSlug' => $type->slug, 'lang' => 'en']))
            ->assertOk()->assertSee('<html lang="en" dir="ltr"', false);
    }

    /**
     * Checkout, a sign-up and the two codes: refused in English on a page that is all in Hebrew.
     * The app's own sentences; the framework's ("The name field must...") are ValidationLanguageTest's.
     */
    public function test_a_refused_order_and_a_refused_code_are_answered_in_the_pages_language(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'he', 'translation_language_code' => 'fr']);
        $event = $this->createEvent($role, ['tickets_enabled' => true]);
        $ticket = $this->createTicket($event, ['price' => 10, 'quantity' => 1]);
        $signUp = $this->createEvent($role, ['rsvp_enabled' => true, 'rsvp_limit' => 1]);
        $date = Carbon::parse($signUp->starts_at)->format('Y-m-d');
        $signUp->forceFill(['rsvp_sold' => [$date => 1]])->save();

        $send = fn (string $method, string $route, Event $for, array $body) => $this->{$method}(
            route($route, ['subdomain' => $role->subdomain]),
            $body + ['event_id' => UrlUtils::encodeId($for->id), 'event_date' => $date, 'name' => 'Maya', 'email' => 'maya@guests.dev'],
        );

        // No usable `lang` is the schedule's own; its translation is taken; a third language is not.
        foreach ([['he', 'he'], [null, 'he'], ['fr', 'fr'], ['de', 'he']] as [$lang, $language]) {
            $says = fn (string $key) => __('messages.'.$key, [], $language);
            $code = ['lang' => $lang, 'code' => 'NOPE', 'tickets' => [UrlUtils::encodeId($ticket->id) => 1]];

            $this->assertSame($says('promo_code_invalid'), $send('postJson', 'promo_code.validate', $event, $code)->assertOk()->json('message'));
            $this->assertSame($says('gift_card_invalid'), $send('postJson', 'gift_card.validate', $event, $code)->assertOk()->json('message'));

            $send('post', 'event.checkout', $event, ['lang' => $lang, 'tickets' => [UrlUtils::encodeId($ticket->id) => 3]])
                ->assertSessionHas('error', $says('tickets_not_available'));
            $send('post', 'event.rsvp', $signUp, ['lang' => $lang])->assertSessionHas('error', $says('rsvp_full'));
        }
    }

    /** Opened from a mail: no earlier visit, so nothing but the address says whose page it is. */
    public function test_pages_opened_from_a_mail_are_drawn_in_the_guests_language(): void
    {
        config(['app.hosted' => false]);
        $role = $this->createRole($this->createOwner(), 'talent', [
            'language_code' => 'he', 'translation_language_code' => 'fr', 'carpool_enabled' => true, 'feedback_enabled' => true,
            'gift_cards_enabled' => true, 'gift_card_amounts' => [50], 'gift_card_currency_code' => 'ILS', 'gift_card_valid_days' => 365, 'gift_card_payment_method' => 'cash',
        ]);
        [$booking, $sale] = $this->booking($role);
        $card = $this->giftCard($role);
        $feedback = $this->pastPurchase($role);
        $secret = fn (Sale $of) => ['event_id' => UrlUtils::encodeId($of->event_id), 'secret' => $of->secret];

        $pages = [
            route('appointments.manage', $secret($sale)),
            route('appointments.reschedule', $secret($sale)),
            route('gift_card.view', ['gift_card_id' => UrlUtils::encodeId($card->id), 'secret' => $card->secret]),
            route('gift_card.purchase', ['subdomain' => $role->subdomain]),
            route('feedback.show', $secret($feedback)),
            route('carpool.index', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($this->createEvent($role)->id)]),
        ];

        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertSee('<html lang="he" dir="rtl"', false);
            // The language of a schedule read before this one does not stick to it.
            $this->withSession(['guest_language' => 'de'])->get($page)->assertSee('<html lang="he" dir="rtl"', false);
            $this->flushSession();
            $this->get($page.'?lang=fr')->assertSee('<html lang="fr" dir="ltr"', false);
            $this->flushSession();
        }

        // Booked in the translation: the link opens as the guest booked.
        $sale->forceFill(['language_code' => 'fr'])->save();
        $this->get($pages[0])->assertSee('<html lang="fr" dir="ltr"', false);

        // Somebody signed in keeps the language of their account.
        $reader = $this->createOwner();
        $reader->forceFill(['language_code' => 'en'])->save();
        $this->actingAs($reader)->get($pages[0])->assertSee('<html lang="en" dir="ltr"', false);
    }

    /** What a guest adds, asks and signs up for is answered, and remembered, in the page's language. */
    public function test_forms_on_a_guest_page_are_answered_in_its_language(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'he', 'show_event_interest' => true]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'fan_comments_enabled' => true]);
        $at = ['subdomain' => $role->subdomain];

        $this->post(route('role.audience.join', $at), ['name' => 'Maya', 'email' => 'maya@guests.dev'])->assertRedirect();
        $this->assertSame('he', RoleSubscriber::where('email', 'maya@guests.dev')->value('locale'));

        $this->post(route('event.interest.join', $at), ['event_id' => UrlUtils::encodeId($event->id), 'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'), 'email' => 'maya@guests.dev']);
        $this->assertSame('he', EventInterest::where('email', 'maya@guests.dev')->value('locale'));

        $this->post(route('event.submit_comment', $at + ['event_hash' => UrlUtils::encodeId($event->id)]), ['comment' => 'נהדר', 'guest_name' => 'מאיה', 'guest_email' => 'maya@guests.dev'])
            ->assertSessionHas('message', __('messages.comment_submitted', [], 'he'));

        foreach (['hosted-guest', 'selfhosted-guest'] as $file) {
            foreach (file(base_path("routes/web/$file.php")) as $line) {
                if (preg_match("/->name\\('(event\\.(?:guest_import\\.store|check_email|guest_send_code|booking_request\\.store|guest_parse|guest_upload_image|submit_\\w+|vote_poll|suggest_poll_option|check_password)|appointments\\.book\\.store|gift_card\\.purchase\\.store)'\\)/", $line)) {
                    $this->assertStringContainsString("'page_language'", $line, "$file answers in the install's language");
                }
            }
        }
    }

    /** A card is made active by its organizer or a webhook, neither of which reads the mail. */
    public function test_a_gift_card_is_mailed_in_the_schedules_language(): void
    {
        config(['mail.default' => 'smtp', 'app.hosted' => false]);
        Queue::fake();
        $role = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'he']);

        (new EmailService)->sendGiftCardEmails($this->giftCard($role));

        Queue::assertPushed(SendQueuedEmail::class, fn (SendQueuedEmail $job) => $this->privateOf($job, 'locale') === 'he');
    }

    private function privateOf(object $of, string $name): mixed
    {
        return (new \ReflectionProperty($of, $name))->getValue($of);
    }

    private function booking(Role $role): array
    {
        $type = $this->createAppointmentType($role, ['weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']])]);
        $service = app(AppointmentService::class);
        $days = $service->availableSlots($type, Carbon::now()->addDays(2)->format('Y-m-d'), 1)['days'];
        $sale = $service->book($type, $role, ['name' => 'Maya', 'email' => 'maya@guests.dev', 'slot' => reset($days)[0]['utc'], 'guest_timezone' => 'Asia/Jerusalem'])->fresh();

        return [$sale->event, $sale];
    }

    private function giftCard(Role $role): GiftCard
    {
        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $role->id, 'code' => 'ABCDEFGHJKLM', 'secret' => str_repeat('s', 32), 'currency_code' => 'ILS',
            'amount' => 50, 'remaining_amount' => 50, 'status' => 'active', 'payment_method' => 'cash', 'purchaser_name' => 'Maya', 'purchaser_email' => 'maya@guests.dev',
            'recipient_name' => 'Leo', 'recipient_email' => 'leo@guests.dev', 'expires_at' => now()->addYear(),
        ])->save();

        return $card;
    }

    private function pastPurchase(Role $role): Sale
    {
        $event = $this->createEvent($role, ['starts_at' => now()->subDays(2)->format('Y-m-d H:i:s'), 'duration' => 2]);

        return $this->createSale($event, $role, ['status' => 'paid', 'event_date' => now()->subDays(2)->format('Y-m-d')]);
    }
}
