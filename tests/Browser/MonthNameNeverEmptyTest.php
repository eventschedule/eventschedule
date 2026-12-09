<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Issue #146: in a selfhost install's admin month every name read "…". The script that shortens a
 * name that does not fit (monthFit() in resources/js/pages/schedule-calendar.js) found that not even
 * one letter fitted, so it kept none. Only some browsers measure that way, and Chrome is not one of
 * them, so this makes the measure fail on purpose (a name box with no height) and asks that the
 * name is still there: a cell clips a whole name; it is never left with an ellipsis alone.
 */
class MonthNameNeverEmptyTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_name_the_cell_cannot_fit_is_clipped_never_emptied(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $role = new Role;
        $role->subdomain = 'monthnames';
        $role->user_id = $user->id;
        $role->type = 'venue';
        $role->name = 'Month Names';
        $role->email = 'monthnames@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($user->id, ['level' => 'owner']);

        $day = Carbon::now('America/New_York')->startOfDay()->addDays(3);
        $event = new Event;
        $event->user_id = $user->id;
        $event->creator_role_id = $role->id;
        $event->name = 'Quiz Night';
        $event->slug = 'quiz-night-'.strtolower(Str::random(4));
        $event->starts_at = Carbon::parse($day->format('Y-m-d').' 20:00', 'America/New_York')->utc()->format('Y-m-d H:i:s');
        $event->duration = 2;
        $event->save();
        $event->roles()->attach($role->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) use ($user, $day) {
            $name = "document.querySelector('[data-month] .gk-cal-day[data-date=\"{$day->format('Y-m-d')}\"] .gk-cal-ev .gk-cal-nm')";

            $browser->loginAs($user)->resize(1440, 1000)
                ->visit('/monthnames/schedule?month='.$day->month.'&year='.$day->year)
                ->waitUntil($name, 15)
                ->pause(500);

            $this->assertSame('Quiz Night', $browser->script("return {$name}.textContent;")[0], 'room for it: the whole name');

            // A box that measures as holding nothing, as the reporter's browser measured it.
            $browser->script("const s = document.createElement('style'); s.textContent = '.gk-cal .gk-cal-ev .gk-cal-name { max-height: 1px !important; }'; document.head.appendChild(s); window.calendarVueApp.monthFit();");

            $this->assertSame('Quiz Night', $browser->script("return {$name}.textContent;")[0], 'never "…" alone');
        });
    }
}
