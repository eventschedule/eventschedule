<?php

namespace Tests\Feature;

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
}
