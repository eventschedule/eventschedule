<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketWaitlist;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
