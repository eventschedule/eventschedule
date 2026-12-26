<?php

namespace Tests\Feature\Characterization;

use App\Rules\NoFakeEmail;
use App\Services\Accounts\SpamWatch;
use Tests\TestCase;

/**
 * App\Rules\NoFakeEmail: throwaway mail services refused, real ones let through, and one list for
 * the whole app (SpamWatch's). Until 2026-12 the rule had a list of its own, matched as a
 * substring; three of the addresses below that must pass were on it.
 */
class NoFakeEmailCharacterizationTest extends TestCase
{
    public function test_known_disposable_domains_are_rejected(): void
    {
        $rule = new NoFakeEmail;

        foreach ([
            'user@zzz.com',
            'user@anonmart.com',
            'User@ZZZ.com',
            'user@sharklasers.com',
            'user@0815.ru',
        ] as $email) {
            $this->assertFalse($rule->passes('email', $email), "$email should be blocked");
        }
    }

    public function test_example_com_is_rejected_before_the_list(): void
    {
        $rule = new NoFakeEmail;

        $this->assertFalse($rule->passes('email', 'user@example.com'));
    }

    public function test_real_domains_pass(): void
    {
        $rule = new NoFakeEmail;

        foreach ([
            'user@gmail.com',
            'user@outlook.com',
            'user@company.co.il',
            // A mainstream provider for Russian speakers, unblocked 2026-09-25.
            'user@yandex.com',
            // Mailbox providers and a relay to a real inbox, on the rule's own list until 2026-12.
            'user@xmail.com',
            'user@vfemail.net',
            'user@anonaddy.me',
            // example.org/net are handled by Sale::excludeTestEmails, NOT here.
            'user@example.org',
        ] as $email) {
            $this->assertTrue($rule->passes('email', $email), "$email should pass");
        }
    }

    public function test_the_whole_domain_is_matched(): void
    {
        $rule = new NoFakeEmail;

        $this->assertTrue($rule->passes('email', 'user@zzz.com.eventschedule-test.org'));
        $this->assertTrue($rule->passes('email', 'user@notzzz.com'));
    }

    public function test_the_app_has_one_list_of_throwaway_services(): void
    {
        $this->assertFileDoesNotExist(resource_path('data/fake-email-domains.txt'));

        $domains = file(resource_path(SpamWatch::THROWAWAY_DOMAINS_FILE), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        // An unreadable list refuses nobody, and says nothing about it.
        $this->assertGreaterThan(10000, count($domains));
    }

    public function test_something_that_is_not_text_is_refused(): void
    {
        $this->assertFalse((new NoFakeEmail)->passes('email', ['user@gmail.com']));
    }

    public function test_validation_message_is_pinned(): void
    {
        $this->assertSame(__('messages.email_not_permanent'), (new NoFakeEmail)->message());
        $this->assertNotSame('messages.email_not_permanent', (new NoFakeEmail)->message());
    }
}
