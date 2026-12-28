<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's one click handler (resources/js/pages/role-edit/actions.js), for the buttons the browser
 * tests cannot reach on a selfhost install that is always Pro: the upgrade links below Pro open their
 * dialog by its name (`data-action="open-modal"`), heard on window, where components/modal listens.
 */
class ScheduleFormDispatchJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_an_open_modal_button_names_its_dialog_on_window(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $role = new Role;
        $role->forceFill([
            'subdomain' => 'dispatchquartet', 'user_id' => $owner->id, 'type' => 'talent', 'name' => 'Dispatch Quartet',
            'email' => 'dispatchquartet@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
        ])->save();
        $role->users()->attach($owner->id, ['level' => 'owner']);

        $this->browse(function (Browser $browser) use ($owner) {
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->loginAs($owner)
                ->visit('/dispatchquartet/edit?visit='.uniqid())
                ->waitFor('#edit-form', 15)
                ->waitUntil('window.FormKit !== undefined && window.FormKit.isArmed()', 15)
                ->pause(100);

            // The same button the page draws below Pro, inside the form, where the handler hears it.
            $browser->script('
                window.__opened = [];
                window.addEventListener("open-modal", function (e) { window.__opened.push([e.detail, e.target === window]); });
                var b = document.createElement("button");
                b.type = "button"; b.id = "probe-upgrade"; b.dataset.action = "open-modal"; b.dataset.modal = "upgrade-custom-css";
                b.innerHTML = "<span>Upgrade</span>";
                b.style.cssText = "position: fixed; top: 140px; left: 50%; z-index: 99999; padding: 12px;";
                document.getElementById("edit-form").appendChild(b);
            ');
            $browser->pause(150)->click('#probe-upgrade span')->pause(150);
            $this->assertSame([['upgrade-custom-css', true]], $browser->script('return window.__opened;')[0]);
        });
    }
}
