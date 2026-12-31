<?php

namespace Tests\Unit;

use Facebook\WebDriver\Chrome\ChromeOptions;
use PHPUnit\Framework\TestCase;
use Tests\DuskTestCase;

/**
 * The browser the Dusk journeys drive must not check their passwords for breaches: the dialog Chrome
 * answers a breached one with takes every click and key from the page, for the rest of that test
 * (DuskTestCase::CHROME_PREFERENCES). Nothing in a failed journey names it, so it is held here.
 */
class DuskBrowserPreferencesTest extends TestCase
{
    public function test_the_test_browser_does_not_check_passwords_for_breaches(): void
    {
        $case = new class('driver') extends DuskTestCase
        {
            public function sentToChrome(): ChromeOptions
            {
                return $this->chromeOptions();
            }
        };

        $sent = json_decode(json_encode($case->sentToChrome()), true);

        $this->assertFalse($sent['prefs']['profile.password_manager_leak_detection'] ?? null);
        $this->assertContains('--allow-pre-commit-input', $sent['args'], 'the switches still go with the preferences');
    }
}
