<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\EventUrls;
use App\Services\Ticketing\EventSelling;
use App\View\Events\EventSchema;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * An event's date and time are properties of its venue, not of whoever is looking.
 *
 * These surfaces render into emails and structured data. EmailService sends synchronously from the
 * admin portal, so a mailable can render inside an authenticated request - meaning a viewer-dependent
 * value gets mailed to the buyer. Guarding this needs no database: the models are built in memory.
 */
class EventVenueTimeRenderingTest extends TestCase
{
    /** A 9:00 PM America/New_York show. Its UTC date is the following day. */
    private function eveningShow(): Event
    {
        $event = new Event;
        $event->name = 'Evening Show';
        $event->starts_at = '2026-07-11 01:00:00';
        $event->duration = 2;
        $event->setRelation('creatorRole', new Role(['timezone' => 'America/New_York']));
        // The calendar URLs read getTitle(), whose venue accessor lazy-loads roles.
        $event->setRelation('roles', collect());

        return $event;
    }

    /** @return array<string, ?string> label => viewer timezone (null = unauthenticated) */
    private function viewers(): array
    {
        return [
            'guest / queue worker' => null,
            'admin in the venue timezone' => 'America/New_York',
            'admin with a UTC profile' => 'UTC',
            'admin east of UTC' => 'Asia/Tokyo',
        ];
    }

    private function actAs(?string $timezone): void
    {
        if ($timezone === null) {
            Auth::logout();

            return;
        }

        Auth::setUser(new User(['timezone' => $timezone]));
    }

    public function test_start_end_time_is_the_venues_clock_for_every_viewer(): void
    {
        $event = $this->eveningShow();

        foreach ($this->viewers() as $label => $timezone) {
            $this->actAs($timezone);

            $this->assertSame(
                '9:00 PM - 11:00 PM',
                $event->getStartEndTime('2026-07-10'),
                "getStartEndTime() must render the venue's clock for: {$label}"
            );
        }
    }

    public function test_schema_start_date_is_the_same_instant_for_every_viewer(): void
    {
        $event = $this->eveningShow();
        $expected = Carbon::parse('2026-07-11 01:00:00', 'UTC');

        foreach ($this->viewers() as $label => $timezone) {
            $this->actAs($timezone);

            $this->assertTrue(
                Carbon::parse((new EventSchema($event))->getSchemaStartDate('2026-07-10'))->eq($expected),
                "getSchemaStartDate() must emit one absolute instant for: {$label}"
            );
        }
    }

    public function test_occurrence_date_line_is_the_venues_calendar_date_for_every_viewer(): void
    {
        $event = $this->eveningShow();

        foreach ($this->viewers() as $label => $timezone) {
            $this->actAs($timezone);

            $this->assertSame(
                'Jul 10, 2026',
                $event->getStartDateTime('2026-07-10', true)->format('M j, Y'),
                "the rendered date must equal the stored venue date for: {$label}"
            );
        }
    }

    public function test_sale_event_date_is_the_venue_date_not_the_utc_date(): void
    {
        $event = $this->eveningShow();

        $this->assertSame('2026-07-10', $event->saleEventDateFromStartsAt());
        $this->assertSame('2026-07-11', Carbon::parse($event->starts_at)->format('Y-m-d'));
    }

    /**
     * RSVP must stay open until midnight AT THE VENUE. Parsing the occurrence date in the app
     * timezone closed it at UTC midnight - an hour before doors for a 9pm New York show.
     */
    public function test_rsvp_closes_at_the_venues_midnight_not_utc_midnight(): void
    {
        $event = $this->eveningShow();
        $event->days_of_week = '1111111';
        $event->recurring_frequency = 'daily';
        $event->rsvp_enabled = true;
        $event->is_cancelled = false;

        // 6:00 PM New York, three hours before doors. UTC has not rolled over yet.
        Carbon::setTestNow(Carbon::parse('2026-07-10 22:00:00', 'UTC'));
        $this->assertTrue((new EventSelling($event))->canAcceptRsvp('2026-07-10'), 'RSVP must be open before doors');

        // 11:30 PM New York, still the venue's day. UTC is already 2026-07-11.
        Carbon::setTestNow(Carbon::parse('2026-07-11 03:30:00', 'UTC'));
        $this->assertTrue((new EventSelling($event))->canAcceptRsvp('2026-07-10'), 'RSVP must stay open until the venue midnight');

        // 1:00 AM New York, the next venue day.
        Carbon::setTestNow(Carbon::parse('2026-07-11 05:00:00', 'UTC'));
        $this->assertFalse((new EventSelling($event))->canAcceptRsvp('2026-07-10'), 'RSVP must close after the venue midnight');

        Carbon::setTestNow();
    }

    /**
     * Feeds and "Add to Calendar" links stamp UTC, so a dated occurrence must be rebuilt from
     * the venue's time-of-day. Using the UTC time-of-day put recurring events a day early.
     */
    public function test_dated_occurrence_instants_agree_across_every_calendar_surface(): void
    {
        $event = $this->eveningShow();
        $event->days_of_week = '0000010'; // Fridays

        $expected = Carbon::parse('2026-07-18 01:00:00', 'UTC'); // 9pm Fri Jul 17 New York

        $this->assertTrue($event->occurrenceStartUtc('2026-07-17')->eq($expected));

        preg_match('/dates=([^&\/]+)/', (new EventUrls($event))->getGoogleCalendarUrl('2026-07-17'), $google);
        $this->assertSame($expected->format('Ymd\THis\Z'), $google[1]);

        preg_match('/startdt=([^&]+)/', (new EventUrls($event))->getMicrosoftCalendarUrl('2026-07-17'), $outlook);
        $this->assertSame($expected->format('Y-m-d\TH:i:s\Z'), urldecode($outlook[1]));
    }

    /**
     * Occurrence dates arrive from guest URLs, so they are attacker-controlled.
     *
     * Guest views pass this input in raw - role/show-guest.blade.php hands
     * request()->date straight to localStartsAt() -> getStartDateTime() - so these must
     * degrade to "no date given" rather than throw. Two traps: '2026-13-45' satisfies the
     * bare Y-m-d shape regex and then throws in Carbon::parse(), and ?date[]=x makes the
     * value an array, which is a TypeError inside preg_match() itself.
     */
    public function test_malformed_occurrence_dates_degrade_to_the_anchor_instead_of_throwing(): void
    {
        $event = $this->eveningShow();
        $event->days_of_week = '0000010';

        $anchor = Carbon::parse('2026-07-11 01:00:00', 'UTC');

        foreach (['6348', 'abc', '2026-13-45', '2026-02-30', '0', '', '../../etc/passwd'] as $bad) {
            $this->assertTrue(
                $event->occurrenceStartUtc($bad)->eq($anchor),
                "occurrenceStartUtc should fall back to starts_at for: {$bad}"
            );
            $this->assertTrue(
                $event->getStartDateTime($bad)->eq($anchor),
                "getStartDateTime should ignore: {$bad}"
            );
        }

        // Untyped on purpose - getStartDateTime() takes whatever the view hands it.
        $this->assertTrue($event->getStartDateTime(['x'])->eq($anchor), 'An array date must not be fatal');
        $this->assertTrue($event->getStartDateTime(null)->eq($anchor));

        // A real date is still applied, so the guard did not simply disable the feature.
        $this->assertTrue(
            $event->getStartDateTime('2026-07-18')->eq(Carbon::parse('2026-07-18 01:00:00', 'UTC'))
        );
        // Feb 29 is a real date, so it must be honoured. Asserted as the venue's wall clock
        // rather than a UTC instant: New York is on EST in February and EDT in July, so the
        // two occurrences of this 9pm show do not share a UTC time-of-day.
        $this->assertSame(
            '2024-02-29 21:00:00',
            $event->occurrenceStartUtc('2024-02-29')->setTimezone('America/New_York')->format('Y-m-d H:i:s')
        );
    }

    /** canAcceptRsvp() parses the occurrence date with Carbon::parse(), which throws on 'abc'. */
    public function test_rsvp_gate_survives_a_malformed_occurrence_date(): void
    {
        $event = $this->eveningShow();
        $event->days_of_week = '0000010';
        $event->recurring_frequency = 'weekly';
        $event->rsvp_enabled = true;

        foreach (['6348', 'abc', '2026-13-45', '2026-02-30'] as $bad) {
            $this->assertTrue((new EventSelling($event))->canAcceptRsvp($bad), "canAcceptRsvp should not throw on: {$bad}");
        }

        // The date is still honoured when it is real: a past occurrence closes RSVP.
        $this->assertFalse((new EventSelling($event))->canAcceptRsvp('2020-01-03'));
        $this->assertTrue((new EventSelling($event))->canAcceptRsvp(now()->addYear()->format('Y-m-d')));
    }

    /**
     * The calendar payload asks for the occurrence with NO date - CalendarDataTrait builds
     * local_starts_at / local_date / occurrenceDate that way, and buildEventsMap() buckets day
     * cells through matchesDate(), which resolves the same way. That is the path that put a 7:30pm
     * London show on the next day at 00:00 for a viewer east of the schedule.
     *
     * The dated test above cannot catch it: passing $date sends getStartDateTime() through
     * setDate(), which overwrites the shifted day and hides the bug for every viewer.
     */
    public function test_undated_occurrence_render_is_the_venues_clock_for_every_viewer(): void
    {
        $event = $this->eveningShow();

        foreach ($this->viewers() as $label => $timezone) {
            $this->actAs($timezone);

            $this->assertSame(
                'Jul 10, 2026 9:00 PM',
                $event->getStartDateTime(null, true)->format('M j, Y g:i A'),
                "the undated render must be the venue's wall clock for: {$label}"
            );

            // Handed to the calendar Vue app verbatim as local_starts_at, where new Date() reads
            // both the day cell and the printed time off it.
            $this->assertSame(
                '2026-07-10 21:00:00',
                $event->localStartsAt(),
                "local_starts_at must be the venue's wall clock for: {$label}"
            );

            $this->assertTrue(
                $event->matchesDate(Carbon::parse('2026-07-10')),
                "the day cell must be the venue's calendar date for: {$label}"
            );
            $this->assertFalse(
                $event->matchesDate(Carbon::parse('2026-07-11')),
                "the event must not also occupy the UTC date for: {$label}"
            );
        }
    }

    protected function tearDown(): void
    {
        Auth::logout();

        parent::tearDown();
    }
}
