<?php

namespace Tests\Feature;

use App\Services\Support\LogExcerpt;
use App\Services\Support\LogScrubber;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * What a selfhost admin is offered to attach to a support message (LogExcerpt), and what the
 * scrubber takes out of it before they even see it (LogScrubber).
 */
class SupportLogExcerptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/support_logs_'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function line(string $when, string $level, string $body): string
    {
        return '['.$when.'] production.'.$level.': '.$body."\n";
    }

    public function test_it_keeps_recent_errors_once_each_newest_first(): void
    {
        $now = now();
        $log = $this->line($now->copy()->subDays(9)->format('Y-m-d H:i:s'), 'ERROR', 'An old failure')
            .$this->line($now->copy()->subHours(3)->format('Y-m-d H:i:s'), 'ERROR', 'Mail failed for order 123')
            .$this->line($now->copy()->subHours(2)->format('Y-m-d H:i:s'), 'INFO', 'Just saying hello')
            .$this->line($now->copy()->subHours(1)->format('Y-m-d H:i:s'), 'ERROR', 'Mail failed for order 456')
            .$this->line($now->copy()->subMinutes(5)->format('Y-m-d H:i:s'), 'CRITICAL', "Something broke\n[stacktrace]\n".implode("\n", array_map(fn ($i) => '#'.$i.' /x/y.php(1): Foo->bar(\'a\')', range(0, 20))));
        File::put($this->dir.'/laravel.log', $log);

        $entries = (new LogExcerpt(null, $this->dir))->entries();

        $this->assertCount(2, $entries);
        $this->assertStringContainsString('Something broke', $entries[0]);
        $this->assertStringContainsString('(9 more frames)', $entries[0]);
        $this->assertStringContainsString('seen 2 times', $entries[1]);
        $this->assertStringContainsString('order 456', $entries[1]);
        $this->assertStringNotContainsString('old failure', implode('', $entries));
        $this->assertStringNotContainsString('hello', implode('', $entries));
    }

    public function test_the_whole_excerpt_starts_with_the_install_and_stays_under_the_cap(): void
    {
        File::put($this->dir.'/laravel.log', $this->line(now()->format('Y-m-d H:i:s'), 'ERROR', str_repeat('x', 50000)));

        $excerpt = (new LogExcerpt(null, $this->dir))->build();

        $this->assertStringStartsWith('System details', $excerpt['text']);
        $this->assertStringContainsString('Event Schedule '.config('self-update.version_installed'), $excerpt['text']);
        $this->assertSame(1, $excerpt['errors']);
        $this->assertLessThanOrEqual(LogExcerpt::MAX_TOTAL + 10, mb_strlen($excerpt['text']));
    }

    public function test_no_log_file_is_no_errors_not_a_failure(): void
    {
        $excerpt = (new LogExcerpt(null, $this->dir))->build();

        $this->assertSame(0, $excerpt['errors']);
        $this->assertStringStartsWith('System details', $excerpt['text']);
    }

    /**
     * Ordinary log text stays as written, and a line no pattern can finish never empties the
     * excerpt silently.
     */
    public function test_the_scrubber_leaves_ordinary_log_text_alone(): void
    {
        $scrubber = new LogScrubber;
        $text = "Allowed memory size of 134217728 bytes exhausted at 1764600000\nCSRF token mismatch.\nBasic authentication failed\nat 10:30:45 in Foo::bar()";

        $this->assertSame($text, $scrubber->scrub($text));
        $this->assertSame('a:b:c:'.str_repeat('e', 20).'g', $scrubber->scrub('a:b:c:'.str_repeat('e', 20).'g'));
        $this->assertSame('[ip] and [ip]', $scrubber->scrub('fe80::1 and 2001:db8::1'));
    }

    public function test_a_query_over_several_lines_and_a_logged_response_lose_their_contents(): void
    {
        $out = (new LogScrubber)->scrub(implode("\n", [
            "SQLSTATE[HY000]: General error (Connection: mysql, SQL: select *\n  from `sales`\n  where `email` = buyer@x.org\n  and `name` = Jane Doe) {\"exception\":\"x\"}",
            'Failed to parse Gemini API response: {"events":[{"name":"Private party at 12 Elm St"}]}',
            'HTTP request returned status code 422:',
            '{"message":"The venue Jane Doe House is invalid"}',
            '#0 /x.php(1): Foo->bar()',
        ]));

        $this->assertStringNotContainsString('Jane Doe', $out);
        $this->assertStringNotContainsString('Elm St', $out);
        $this->assertStringContainsString('from `sales`', $out);
        $this->assertStringContainsString('where [values removed])', $out);
        $this->assertStringContainsString('response: [response body removed]', $out);
        $this->assertStringContainsString('#0 /x.php(1): Foo->bar()', $out);

        $this->assertSame(
            "HTTP request returned status code 422: [response body removed]\n#0 /x.php(1): Foo->bar()",
            (new LogScrubber)->scrub("HTTP request returned status code 422:\n{\"message\":\"The venue Jane Doe House is invalid\"}\n#0 /x.php(1): Foo->bar()")
        );
    }

    public function test_the_scrubber_takes_out_what_it_can_recognise(): void
    {
        config([
            'services.google.backend' => 'AIzaFAKEbackendKEY0123456789abcdefghij',
            'mail.mailers.smtp.password' => 'Sm7pPassw0rd!',
        ]);

        $base = base_path();
        $text = implode("\n", [
            'Login failed for jane.doe@example.org from 203.0.113.7 and 2001:db8:85a3::8a2e:370:7334',
            'Stripe said sk_live_abcdefgh12345678 and whsec_abcdefgh1234 and rk_test_ZZZZZZZZ1111',
            'Google key AIzaFAKEbackendKEY0123456789abcdefghij token ya29.a0AfH6SMBxyz',
            'jwt eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl and AKIAABCDEFGHIJKLMNOP',
            'Authorization: Basic dXNlcjpwYXNzd29yZA== and smtp://mailer:Sm7pPassw0rd!@mail.example.org:587',
            'GET https://example.org/reset-password/a1b2c3d4e5f6g7h8i9j0k1l2?email=x%40y.z&page=2',
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'jane@x.org' for key 'users_email_unique' (Connection: mysql, Host: db.internal, Port: 3306, Database: events_prod, SQL: insert into `users` (`name`, `email`) values (Jane Doe, jane@x.org))",
            '#0 '.$base.'/app/Http/Controllers/X.php(12): App\\Foo->bar(\'secret-ish\', Object(App\\Models\\User))',
            '{"name":"Jane Doe","phone":"+1 555 010 9999","userId":5}',
            'Call +44 20 7946 0958 now, dated 2026-12-01 10:30:45, version 8.3.4',
            'image data:image/png;base64,'.str_repeat('QUJD', 100),
            '/home/deploy/site/storage and /Users/hillel/x',
            'Client error: `POST https://api.example.com` resulted in a `401 Unauthorized` response:',
            '{"error":"invalid key for account 4242"}',
        ]);

        $out = (new LogScrubber)->scrub($text);

        foreach ([
            'jane.doe', '203.0.113.7', '2001:db8', 'sk_live_abcdefgh12345678', 'whsec_abcdefgh1234', 'rk_test_ZZZZZZZZ1111',
            'AIzaFAKEbackendKEY', 'ya29.a0AfH6', 'eyJhbGciOiJIUzI1NiJ9', 'AKIAABCDEFGHIJKLMNOP', 'dXNlcjpwYXNzd29yZA',
            'Sm7pPassw0rd', 'a1b2c3d4e5f6g7h8i9j0k1l2', 'x%40y.z', "'jane@x.org'", 'db.internal', 'events_prod',
            'Jane Doe', 'secret-ish', '555 010 9999', '7946 0958', 'invalid key for account', 'QUJDQUJD', 'deploy', 'hillel', $base,
        ] as $gone) {
            $this->assertStringNotContainsString($gone, $out, "still there: {$gone}");
        }

        foreach ([
            '@example.org', 'Duplicate entry', 'users_email_unique', 'insert into `users` (`name`, `email`) values [values removed]',
            '[app]/app/Http/Controllers/X.php(12): App\\Foo->bar()', '"userId":5', '2026-12-01 10:30:45', 'version 8.3.4',
            '401 Unauthorized', 'mail.example.org:587', 'page=2',
        ] as $kept) {
            $this->assertStringContainsString($kept, $out, "lost: {$kept}");
        }
    }
}
