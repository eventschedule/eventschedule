<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What a save leaves for the page it sends the browser back to (its message, the errors, what was
 * typed) is still there when that page is drawn, whatever else the browser asked for meanwhile
 * (App\Http\Middleware\StartSession).
 *
 * Every request here has a session store of its own over the same row, as two processes have, so
 * one can begin before another and end after it.
 */
class SessionBetweenPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PICTURE = ['Sec-Fetch-Dest' => 'image', 'Sec-Fetch-Mode' => 'no-cors', 'Accept' => 'image/avif,image/webp,*/*;q=0.8'];

    private const POLL = ['Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors', 'Accept' => '*/*'];

    private const PAGE = ['Sec-Fetch-Dest' => 'document', 'Sec-Fetch-Mode' => 'navigate', 'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8'];

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        $this->id = str_repeat('a', 40);
        $this->send(self::PAGE, fn ($session) => $session->put('who', 'owner'));
    }

    /** One request with a session store of its own; $during is what happens while it is answered. */
    private function send(array $headers, ?callable $during = null, string $method = 'GET'): void
    {
        $request = Request::create('/form', $method);
        $request->headers->remove('Accept');
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        $manager = new SessionManager($this->app);
        $request->cookies->set($manager->driver()->getName(), $this->id);

        $class = get_class($this->app->make(StartSession::class));
        (new $class($manager))->handle($request, function (Request $request) use ($during) {
            $during && $during($request->session());

            return new Response('');
        });
    }

    private function refusedSave(): void
    {
        $this->send(self::PAGE, function ($session) {
            $session->flashInput(['name' => 'What was typed']);
            $session->flash('error', 'Refused');
        }, 'POST');
    }

    /** What the next page finds. */
    private function nextPage(): array
    {
        $found = [];
        $this->send(self::PAGE, function ($session) use (&$found) {
            $found = [$session->get('error'), $session->getOldInput('name')];
        });

        return $found;
    }

    public static function betweenRequests(): array
    {
        return ['a picture' => [self::PICTURE], 'a poll' => [self::POLL], 'a poll of a browser that names no destination' => [['Accept' => '*/*']]];
    }

    #[DataProvider('betweenRequests')]
    public function test_a_request_between_a_refused_save_and_its_page_leaves_the_message(array $headers): void
    {
        $this->refusedSave();
        $this->send($headers);
        $this->send($headers);

        $this->assertSame(['Refused', 'What was typed'], $this->nextPage());
        $this->assertSame([null, null], $this->nextPage(), 'and the page after it says nothing again');
    }

    #[DataProvider('betweenRequests')]
    public function test_a_request_under_way_during_a_save_does_not_put_the_old_session_back(array $headers): void
    {
        $this->send($headers, fn () => $this->refusedSave());

        $this->assertSame(['Refused', 'What was typed'], $this->nextPage());
    }

    public function test_what_a_background_request_changes_is_stored_and_the_message_with_it(): void
    {
        $this->refusedSave();
        $this->send(self::POLL, fn ($session) => $session->put('chosen', 'this'), 'POST');

        $this->assertSame(['Refused', 'What was typed'], $this->nextPage());
        $this->send(self::PAGE, fn ($session) => $this->assertSame(['this', 'owner'], [$session->get('chosen'), $session->get('who')]));
    }

    /** A page that posts by script and reads the answer itself: its message is not kept for a later page. */
    public function test_what_a_background_request_flashed_goes_with_the_next_background_request(): void
    {
        $this->send(self::POLL, fn ($session) => $session->flash('error', 'Said to the script'), 'POST');
        $this->send(self::POLL, fn ($session) => $this->assertSame('Said to the script', $session->get('error')));

        $this->assertSame([null, null], $this->nextPage());
    }

    public function test_a_background_request_keeps_the_session_alive_and_is_not_the_page_before(): void
    {
        DB::table('sessions')->update(['last_activity' => now()->subHour()->getTimestamp()]);
        $this->send(self::PAGE);
        $page = DB::table('sessions')->first();
        DB::table('sessions')->update(['last_activity' => now()->subHour()->getTimestamp()]);

        $this->send(self::POLL);

        $after = DB::table('sessions')->first();
        $this->assertGreaterThan(now()->subMinute()->getTimestamp(), $after->last_activity);
        $this->assertSame($page->payload, $after->payload);
    }

    public function test_a_background_request_does_not_bring_back_a_session_that_was_ended(): void
    {
        $this->send(self::POLL, fn () => DB::table('sessions')->delete());

        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_a_first_visit_by_a_background_request_gets_a_session(): void
    {
        DB::table('sessions')->delete();
        $this->send(self::POLL);

        $this->assertSame(1, DB::table('sessions')->count());
    }
}
