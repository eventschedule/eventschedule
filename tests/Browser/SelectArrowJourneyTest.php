<?php

namespace Tests\Browser;

use App\Models\AppointmentType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A dropdown draws one arrow, at its end, with its text clear of it. Two did not, both in the
 * appointment editor and wherever else a date picker opens:
 *
 * - The date picker's month menu (flatpickr's `.flatpickr-monthDropdown-months`). flatpickr gives it
 *   `background: transparent`, which sets the background to repeat, and the app's own select arrow
 *   (resources/css/app.css) then puts its chevron back: tiled across the menu, over the month's name,
 *   beside the menu's native arrow.
 * - The editor's time menus ("9:00 AM"). The layout gives every select its padding with !important,
 *   which takes back the room at the end the arrow is drawn in, so a menu as wide as its text ran
 *   the text under the arrow.
 *
 * Held left to right and right to left (an account in Hebrew), where the arrow is at the other end.
 */
class SelectArrowJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** What one select draws: its arrows, the room its end padding leaves the chevron, whether its text fits. */
    private const MEASURE = <<<'JS'
        var el = arguments[0] ? document.querySelector(arguments[0]) : null;
        if (! el) return null;
        var cs = getComputedStyle(el), rtl = cs.direction === 'rtl';
        var native = (cs.appearance || cs.webkitAppearance) !== 'none';
        var img = cs.backgroundImage !== 'none';
        var tiled = img && ! /no-repeat/.test(cs.backgroundRepeat);
        var size = /([\d.]+)px/.exec(cs.backgroundSize); size = size ? parseFloat(size[1]) : 0;
        var off = /([\d.]+)px/.exec(cs.backgroundPositionX); off = off ? parseFloat(off[1]) : 0;
        var padEnd = parseFloat(rtl ? cs.paddingLeft : cs.paddingRight), padStart = parseFloat(rtl ? cs.paddingRight : cs.paddingLeft);
        var ctx = document.createElement('canvas').getContext('2d'); ctx.font = cs.font;
        var text = el.selectedIndex >= 0 ? el.options[el.selectedIndex].text : '';
        var textWidth = ctx.measureText(text).width;
        return {
            arrows: (native ? 1 : 0) + (img ? (tiled ? 99 : 1) : 0),
            room: Math.round(padEnd - (img ? off + size : 0)),
            fits: textWidth <= el.clientWidth - padStart - padEnd + 1,
            seen: text + ' | ' + cs.appearance + ' | ' + cs.backgroundRepeat + ' | ' + cs.backgroundPositionX + ' | ' + cs.backgroundSize + ' | pad ' + padStart + '/' + padEnd + ' | ' + el.clientWidth + ' for ' + Math.round(textWidth),
        };
    JS;

    private function owner(string $language): User
    {
        $owner = User::factory()->create(['name' => 'Lisa Simpson', 'email' => 'lisa@gmail.com', 'email_verified_at' => now(), 'language_code' => $language]);

        $role = new Role;
        $role->subdomain = 'lisasimpson';
        $role->user_id = $owner->id;
        $role->type = 'talent';
        $role->name = 'Lisa Simpson Quartet';
        $role->email = 'lisasimpson@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($owner->id, ['level' => 'owner']);

        $type = new AppointmentType;
        $type->role_id = $role->id;
        $type->name = 'Saxophone lesson';
        $type->slug = 'saxophone-lesson';
        $type->duration_minutes = 30;
        $type->weekly_windows = array_fill_keys(['1', '2', '3', '4', '5'], [['start' => '09:00', 'end' => '17:00']]);
        $type->date_overrides = ['2027-03-02' => [['start' => '10:00', 'end' => '12:00']]];
        $type->price = 0;
        $type->payment_method = 'cash';
        $type->is_active = true;
        $type->save();

        return $owner;
    }

    private function assertOneArrowClearOfItsText(Browser $browser, string $selector, string $what): void
    {
        $seen = $browser->driver->executeScript(self::MEASURE, [$selector]);
        $this->assertNotNull($seen, $what.': not on the page');
        $this->assertSame(1, $seen['arrows'], $what.' draws '.$seen['arrows'].' arrows ('.$seen['seen'].')');
        $this->assertGreaterThanOrEqual(0, $seen['room'], $what.': its arrow is drawn over its text ('.$seen['seen'].')');
        $this->assertTrue($seen['fits'], $what.': its text does not fit ('.$seen['seen'].')');
    }

    public function test_the_appointment_editors_menus_and_its_date_pickers_month_menu(): void
    {
        $this->checkTheEditor($this->owner('en'), 'left to right');
    }

    public function test_the_same_right_to_left(): void
    {
        $this->checkTheEditor($this->owner('he'), 'right to left');
    }

    private function checkTheEditor(User $owner, string $direction): void
    {
        $this->browse(function (Browser $browser) use ($owner, $direction) {
            $browser->loginAs($owner)->visit('/lisasimpson/appointments?edit='.AppointmentType::first()->hashedId())->waitFor('#appt-editor-form');
            $browser->waitUsing(10, 100, fn () => $browser->script('return document.readyState === "complete" && typeof window.flatpickr === "function";')[0], 'The page never finished loading.');
            $this->assertSame($direction === 'right to left' ? 'rtl' : 'ltr', $browser->script('return getComputedStyle(document.body).direction;')[0]);

            $this->assertOneArrowClearOfItsText($browser, '#appt-editor-form .range-start', 'A time menu, '.$direction);
            $this->assertOneArrowClearOfItsText($browser, '#appt-editor-form .range-end', 'A time menu, '.$direction);

            $browser->script('document.querySelector("#date-overrides .override-row .appt-override-date")._flatpickr.open();');
            $browser->waitFor('.flatpickr-calendar.open .flatpickr-monthDropdown-months');
            $this->assertOneArrowClearOfItsText($browser, '.flatpickr-calendar.open .flatpickr-monthDropdown-months', 'The date picker\'s month menu, '.$direction);

            $browser->logout();
        });
    }
}
