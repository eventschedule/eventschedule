<?php

namespace Tests\Feature;

use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TEST_STRICT_HTTP=1 makes every outgoing request a test has not faked fail it
 * (tests/TestCase.php::refreshApplication(), docs/REFACTOR_PLAN.md S0.8). The suite loads the
 * developer's .env, so a test that forgets Http::fake() otherwise reaches the real service.
 */
class StrictHttpTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['TEST_STRICT_HTTP']);

        parent::tearDown();
    }

    public function test_the_switch_refuses_a_request_nobody_faked_and_lets_a_faked_one_through(): void
    {
        $_SERVER['TEST_STRICT_HTTP'] = '1';
        $this->refreshApplication();

        $this->assertTrue(Http::preventingStrayRequests());

        Http::fake(['https://faked.invalid/*' => Http::response('ok')]);
        $this->assertSame('ok', Http::get('https://faked.invalid/x')->body());

        $this->expectException(StrayRequestException::class);
        Http::get('https://nobody-faked-this.invalid/');
    }

    public function test_it_is_off_unless_asked_for(): void
    {
        unset($_SERVER['TEST_STRICT_HTTP']);
        if (TestCase::strictHttp()) {
            $this->markTestSkipped('this run has TEST_STRICT_HTTP set in its environment');
        }
        $this->refreshApplication();

        $this->assertFalse(Http::preventingStrayRequests());
    }
}
