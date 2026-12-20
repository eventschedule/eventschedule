<?php

namespace Tests\Feature;

use App\Services\ErrorReporting\SentryFloodGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use PDOException;
use Sentry\Event as SentryEvent;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Tests\TestCase;

/**
 * What a selfhost install sends to the selfhost Sentry project, which every install that turned on
 * REPORT_ERRORS shares, on a plan of 5,000 errors a month.
 *
 * One v1.0.119 install whose host disabled pcntl_signal() sent the same error once a minute,
 * some 1,440 a day, and used the month up in three days. So an install sends one error from one
 * place once an hour at most, and never a database that is not up yet (a container's MySQL
 * starting after the app). Hosted reports to its own project and is not filtered.
 */
class SentryFloodGuardTest extends TestCase
{
    private const SELFHOST_DSN = 'https://c6f339257da6ad750784f9e918e824b6@o4509513336291328.ingest.us.sentry.io/4509513337012224';

    protected function setUp(): void
    {
        parent::setUp();

        config(['sentry.dsn' => self::SELFHOST_DSN]);
        Cache::flush();
    }

    public function test_the_same_error_is_sent_once_an_hour(): void
    {
        $sent = 0;
        for ($i = 0; $i < 5; $i++) {
            $sent += $this->send(new \Error('Call to undefined function Illuminate\Queue\pcntl_signal()')) ? 1 : 0;
        }
        $this->assertSame(1, $sent, 'One error a minute must cost one report an hour, not sixty.');

        $this->travel(61)->minutes();
        $this->assertTrue($this->send(new \Error('Call to undefined function Illuminate\Queue\pcntl_signal()')), 'An hour later it is sent again.');
    }

    public function test_an_error_from_another_place_is_still_sent(): void
    {
        $this->assertTrue($this->send(new \RuntimeException('first')));
        $this->assertTrue($this->send(new \RuntimeException('second')));
        $this->assertTrue($this->send(new \LogicException('first')));
    }

    /** Every query error is thrown from the same line of Connection.php: the caller tells them apart. */
    public function test_errors_thrown_from_one_line_for_different_callers_are_each_sent(): void
    {
        $this->assertTrue($this->send($this->queryErrorFromCallerOne()));
        $this->assertTrue($this->send($this->queryErrorFromCallerTwo()));
        $this->assertFalse($this->send($this->queryErrorFromCallerOne()));
    }

    public function test_a_message_without_an_exception_is_sent_once_an_hour(): void
    {
        $first = SentryEvent::createEvent();
        $first->setMessage('Something odd');
        $second = SentryEvent::createEvent();
        $second->setMessage('Something odd');
        $other = SentryEvent::createEvent();
        $other->setMessage('Something else');

        $this->assertNotNull($this->beforeSend($first, null));
        $this->assertNull($this->beforeSend($second, null));
        $this->assertNotNull($this->beforeSend($other, null));
    }

    public function test_a_database_that_is_not_up_yet_is_not_reported(): void
    {
        foreach (['Connection refused', 'No such file or directory'] as $why) {
            $error = new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] '.$why));
            $this->assertFalse($this->send($error), $why);
            $this->assertFalse($this->send(new PDOException('SQLSTATE[HY000] [2002] '.$why)), 'bare PDOException: '.$why);
            $this->assertFalse($this->send(new \RuntimeException('Rendering failed', 0, $error)), 'wrapped: '.$why);
        }
    }

    public function test_a_database_that_is_not_up_yet_is_not_reported_without_a_hint(): void
    {
        $event = SentryEvent::createEvent();
        $event->setExceptions([new ExceptionDataBag(new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused')))]);

        $this->assertNull($this->beforeSend($event, null));
    }

    public function test_any_other_database_error_is_reported(): void
    {
        $error = new QueryException('mysql', 'select 1', [], new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'x'@'localhost'"));

        $this->assertTrue($this->send($error));
    }

    public function test_hosted_and_any_other_project_are_not_filtered(): void
    {
        foreach (['https://abc@o1.ingest.sentry.io/1', null] as $dsn) {
            config(['sentry.dsn' => $dsn]);
            Cache::flush();

            $this->assertTrue($this->send(new \RuntimeException('again')));
            $this->assertTrue($this->send(new \RuntimeException('again')));
            $this->assertTrue($this->send(new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused'))));
        }
    }

    /** A transaction goes through the same callback (before_send_transaction) and is never counted. */
    public function test_a_transaction_is_never_dropped(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $transaction = SentryEvent::createTransaction();
            $transaction->setTransaction('/dashboard');
            $this->assertNotNull(call_user_func(config('sentry.before_send_transaction'), $transaction, null));
        }
    }

    /** The guard must never cost a report: a cache that fails lets the event through. */
    public function test_a_cache_that_fails_still_sends_the_error(): void
    {
        Cache::shouldReceive('add')->andThrow(new \RuntimeException('cache table missing'));

        $this->assertTrue($this->send(new \RuntimeException('same')));
        $this->assertTrue($this->send(new \RuntimeException('same')));
    }

    public function test_the_shipped_keys_are_the_current_ones(): void
    {
        $sentry = file_get_contents(config_path('sentry.php'));
        $app = file_get_contents(config_path('app.php'));

        $this->assertStringContainsString("'".self::SELFHOST_DSN."'", $sentry);
        $this->assertStringContainsString("'https://4e1b2792b5e03ba740d7231f4573057c@o4509513336291328.ingest.us.sentry.io/4509513340289024'", $app);
        $this->assertSame(self::SELFHOST_DSN, SentryFloodGuard::SELFHOST_DSN);

        foreach (['f0f405237c1903155177379f6b1d0bc2', 'e40010dda2802390fc7a031a3db09b63'] as $retired) {
            $this->assertStringNotContainsString($retired, $sentry.$app);
        }
    }

    private function send(\Throwable $error): bool
    {
        $event = SentryEvent::createEvent();
        $event->setExceptions([new ExceptionDataBag($error)]);

        return $this->beforeSend($event, EventHint::fromArray(['exception' => $error])) !== null;
    }

    /** Through the callable config/sentry.php names, so the wiring is what is tested. */
    private function beforeSend(SentryEvent $event, ?EventHint $hint): ?SentryEvent
    {
        return call_user_func(config('sentry.before_send'), $event, $hint);
    }

    private function queryErrorFromCallerOne(): QueryException
    {
        return $this->queryError();
    }

    private function queryErrorFromCallerTwo(): QueryException
    {
        return $this->queryError();
    }

    private function queryError(): QueryException
    {
        return new QueryException('mysql', 'select * from missing', [], new PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x.missing' doesn't exist"));
    }
}
