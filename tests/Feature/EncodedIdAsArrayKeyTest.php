<?php

namespace Tests\Feature;

use App\Utils\UrlUtils;
use ReflectionProperty;
use Tests\TestCase;

/**
 * PHP turns an array key that is all digits into a number, and a few ids are encoded as six digits:
 * the ticket type whose id was "256380" arrived as 256380 in tickets[256380]=1, was compared with
 * its own encoded id as a string, and could not be bought by anyone.
 */
class EncodedIdAsArrayKeyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->forgetAlphabet();
    }

    protected function tearDown(): void
    {
        $this->forgetAlphabet();
        parent::tearDown();
    }

    /** The encoder is made once per process from the app key. */
    private function forgetAlphabet(): void
    {
        (new ReflectionProperty(UrlUtils::class, 'sqids'))->setValue(null, null);
    }

    public function test_an_id_that_is_all_digits_is_read_back_from_an_array_key(): void
    {
        config(['app.key' => 'key-142']);
        $encoded = UrlUtils::encodeId(444);
        $this->assertSame('256380', $encoded, 'the id this test is about is no longer all digits');

        $tickets = [$encoded => 1];
        $this->assertIsInt(array_key_first($tickets));

        $this->assertSame(444, UrlUtils::decodeId(array_key_first($tickets)));
        $this->assertSame(444, UrlUtils::decodeId($encoded));
    }
}
