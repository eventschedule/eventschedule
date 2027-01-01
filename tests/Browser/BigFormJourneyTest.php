<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A form with more fields than the server reads (PHP's max_input_vars) is not sent: the page says why
 * and everything typed is still on it (resources/js/big-form.js). The limit is lowered in the page,
 * where that script reads it. What the server does with a form that was cut off is CutOffFormTest.
 */
class BigFormJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_form_that_is_too_big_stays_on_the_page_with_what_was_typed(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $role = new Role;
        $role->forceFill([
            'subdomain' => 'bigquartet', 'user_id' => $owner->id, 'type' => 'talent', 'name' => 'Big Quartet',
            'email' => 'bigquartet@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
        ])->save();
        $role->users()->attach($owner->id, ['level' => 'owner']);

        $this->browse(function (Browser $browser) use ($owner, $role) {
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->loginAs($owner)
                ->visit('/bigquartet/edit?visit='.uniqid())
                ->waitFor('#edit-form', 15)
                ->waitUntil('window.FormKit !== undefined && window.FormKit.isArmed()', 15)
                ->type('#edit-form [name="name"]', 'Bigger Quartet');

            $fields = $browser->script('
                var form = document.getElementById("edit-form");
                return Array.from(new FormData(form)).filter(function (field) { return typeof field[1] === "string"; }).length;
            ')[0];
            $limit = fn (int $to) => $browser->script('document.querySelector("meta[name=form-field-limit]").content = "'.$to.'";');

            $limit($fields - 1);
            $browser->press(__('messages.save'))->waitForDialog(5)
                ->assertDialogOpened(__('messages.form_too_many_fields', ['count' => $fields, 'limit' => $fields - 1]))
                ->acceptDialog()
                ->assertPathIs('/bigquartet/edit')
                ->assertInputValue('#edit-form [name="name"]', 'Bigger Quartet');
            $this->assertSame('Big Quartet', $role->fresh()->name);

            // Exactly as many as the server reads is a form like any other.
            $limit($fields);
            $browser->press(__('messages.save'))->waitUntil('location.pathname !== "/bigquartet/edit"', 30);
            $this->assertSame('Bigger Quartet', $role->fresh()->name);
        });
    }
}
