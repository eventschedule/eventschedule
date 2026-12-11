<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The RSVP form says how many places are left. It was one sentence for every count, so one place
 * read "1 spots remaining". It is a plural now, written `{1} ...|[0,*] ...` so that a count of zero
 * (a full event) takes the plural in every language rather than falling to the singular.
 */
class SpotsRemainingPluralTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_rsvp_form_says_one_spot_and_two_spots(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');

        foreach ([1 => '1 spot remaining', 2 => '2 spots remaining'] as $left => $said) {
            $event = $this->createEvent($role, ['rsvp_enabled' => true, 'rsvp_limit' => 3]);
            $date = Carbon::parse($event->starts_at)->format('Y-m-d');
            $event->forceFill(['rsvp_sold' => [$date => 3 - $left]])->save();

            $this->get($this->guestEventUrl($role, $event))->assertOk()->assertSee($said)->assertDontSee('1 spots remaining');
        }
    }

    /** In every language: one has its own words, and zero reads as many do. */
    public function test_every_language_has_a_singular_and_a_plural_that_zero_takes(): void
    {
        foreach (array_keys(config('app.supported_languages')) as $lang) {
            $say = fn (int $count) => str_replace((string) $count, 'N', trans_choice('messages.spots_remaining', $count, ['count' => $count], $lang));

            $this->assertSame($say(5), $say(0), $lang.': zero reads as many');
            $this->assertNotSame($say(5), $say(1), $lang.': one has its own words');
            $this->assertStringNotContainsString('|', $say(1), $lang);
        }
    }
}
