<?php

namespace Tests\Browser;

use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\Browser\Traits\AccountSetupTrait;
use Tests\DuskTestCase;

class GeneralTest extends DuskTestCase
{
    use AccountSetupTrait;
    use DatabaseTruncation;

    /**
     * A basic browser test example.
     */
    public function test_general(): void
    {
        $name = 'John Doe';
        $email = 'test@gmail.com';
        $password = 'password';

        $this->browse(function (Browser $browser) use ($name, $email, $password) {
            // Set up account using the trait
            $this->setupTestAccount($browser, $name, $email, $password);

            // Log out
            $this->logoutUser($browser, $name);

            // Log back in (no schedule yet, so login lands on the type chooser)
            $this->loginUser($browser, $email, $password, '/getting-started');
            $browser->assertSee(explode(' ', $name)[0]);

            // Create/edit venue using the trait
            $this->createTestVenue($browser);
            $browser->clickLink('Edit schedule')
                ->assertPathIs('/venue/edit')
                ->waitFor('#edit-form', 15)
                ->pause(1000);
            $browser->script("document.querySelector('a[data-section=\"section-details\"]').click()");
            $browser->pause(500);
            $browser->script("document.querySelector('.details-tab[data-tab=\"contact\"]').click()");
            $browser->waitFor('#website', 5)
                ->script("document.getElementById('website').value = 'https://google.com'");
            $browser->script("window._skipUnsavedWarning = true; document.getElementById('edit-form').requestSubmit()");
            $browser->waitForLocation('/venue/schedule', 15);
            $this->assertSame('https://google.com', Role::where('subdomain', 'venue')->value('website'));

            // Create/edit talent using the trait
            $this->createTestTalent($browser);
            $browser->clickLink('Edit schedule')
                ->assertPathIs('/talent/edit')
                ->waitFor('#edit-form', 15)
                ->pause(1000);
            $browser->script("document.querySelector('a[data-section=\"section-details\"]').click()");
            $browser->pause(500);
            $browser->script("document.querySelector('.details-tab[data-tab=\"contact\"]').click()");
            $browser->waitFor('#website', 5)
                ->script("document.getElementById('website').value = 'https://google.com'");
            $browser->script("window._skipUnsavedWarning = true; document.getElementById('edit-form').requestSubmit()");
            $browser->waitForLocation('/talent/schedule', 15);
            $this->assertSame('https://google.com', Role::where('subdomain', 'talent')->value('website'));

            // Create/edit event
            $browser->visit('/talent/add-event?date='.date('Y-m-d'))
                ->waitFor('#event_name', 10)
                ->pause(500);
            $browser->script("document.getElementById('event_name').value = 'Talent Event'; document.getElementById('event_name').dispatchEvent(new Event('input'))");
            // The venue is on the Event tab, which is the one the form opens on.
            $browser->waitFor('#in_person', 5);
            $browser->script("var cb = document.getElementById('in_person'); if (!cb.checked) cb.click();");
            $browser->waitFor('#selected_venue', 5)
                ->select('#selected_venue')
                ->script("window._skipUnsavedWarning = true; document.getElementById('edit-form').requestSubmit()");
            $browser->waitForLocation('/talent/schedule', 15)
                ->assertSee('Venue');

            // Create/edit event
            $browser->visit('/venue/add-event?date='.date('Y-m-d'))
                ->waitFor('#event_name', 10)
                ->pause(500)
                ->script("document.getElementById('event_name').value = 'Venue Event'; document.getElementById('event_name').dispatchEvent(new Event('input'))");
            $browser->script("document.querySelector('a[data-section=\"section-participants\"]').click()");
            $browser->waitFor('#selected_member', 5)
                ->select('#selected_member')
                ->script("window._skipUnsavedWarning = true; document.getElementById('edit-form').requestSubmit()");
            $browser->waitForLocation('/venue/schedule', 15)
                ->waitForText('Venue Event', 15);
        });
    }
}
