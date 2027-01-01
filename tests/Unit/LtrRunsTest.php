<?php

namespace Tests\Unit;

use Tests\TestCase;

/** ltr_runs(): an address or a file name inside a right-to-left sentence keeps its own direction. */
class LtrRunsTest extends TestCase
{
    public function test_what_a_right_to_left_sentence_draws_inside_out_is_set_apart(): void
    {
        app()->setLocale('he');
        $bdi = fn (string $run) => '<bdi dir="ltr">'.$run.'</bdi>';

        foreach (['127.0.0.1:8161/login', '127.0.0.1:8161', 'example.com/events/login', '/public', '.env', 'storage/logs/laravel.log', 'https://example.com/login', 'GEMINI_API_KEY=', '/api/v1'] as $run) {
            $this->assertSame('נכנסים דרך ב-'.$bdi($run).'.', (string) ltr_runs("נכנסים דרך ב-{$run}."), $run);
        }

        // Words, a date's time and somebody's markup: nothing but the runs, and all of it escaped.
        $this->assertSame('שלום Google Calendar v1.0', (string) ltr_runs('שלום Google Calendar v1.0'));
        $this->assertSame('&quot;&lt;b&gt;&quot; ב-'.$bdi('127.0.0.1:80'), (string) ltr_runs('"<b>" ב-127.0.0.1:80'));
    }

    public function test_a_left_to_right_page_is_left_as_it_is(): void
    {
        app()->setLocale('en');

        $this->assertSame('Sign in at 127.0.0.1:8161/login &amp; go.', (string) ltr_runs('Sign in at 127.0.0.1:8161/login & go.'));
    }
}
