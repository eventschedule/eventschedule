<?php

namespace Tests\Feature\Setups;

use App\Models\Role;
use App\Models\SetupRequest;
use App\Services\Ai\GeminiClient;
use Tests\Support\SetupWishes;
use Tests\Support\SetupWishesHeld;

/** app:try-setup, which the coordinator runs against the real model: with a faked one, that it tells right from wrong and makes nothing. */
class TrySetupTest extends SetupTestCase
{
    public function test_it_reads_a_request_and_a_change_and_says_what_is_off(): void
    {
        $right = $this->yoga(['type' => 'talent']);
        $right['events'][0] = ['name' => 'Yoga in the park'] + $right['events'][0];
        $this->says['setup.read'] = $right;
        $this->says['setup.change'] = ['accent' => '#00aa00', 'events' => [['n' => 1, 'price' => 14], ['name' => 'Saturday yoga', 'repeats' => 'weekly', 'days' => [6], 'time' => '09:00']]];

        $this->artisan('app:try-setup', ['--only' => 'yoga'])->expectsOutputToContain('2 requests, 0 wrong. 6 calls,')->assertSuccessful();
        $this->artisan('app:try-setup', ['--only' => 'yoga', '--read' => true])->expectsOutputToContain('2 requests, 0 wrong. 2 calls,')->assertSuccessful();

        $this->says['setup.change'] = ['events' => [['n' => 1, 'price' => 15]]];
        $this->artisan('app:try-setup', ['--only' => 'yoga'])
            ->expectsOutputToContain('yoga (change): 1 events, not 2')
            ->expectsOutputToContain('2 requests, 1 wrong.')->assertFailed();

        $this->says['setup.read'] = null;
        $this->artisan('app:try-setup', ['--only' => 'yoga'])->expectsOutputToContain('yoga: no answer')->assertFailed();

        $this->assertSame([0, 0], [Role::count(), SetupRequest::count()]);
    }

    public function test_every_wish_can_be_told_from_an_empty_setup(): void
    {
        $this->assertSame([], array_intersect_key(SetupWishes::all(), SetupWishesHeld::all()));
        $empty = ['type' => null, 'name' => null, 'events' => [], 'parts' => [], 'missing' => [], 'only_you' => []];
        foreach (SetupWishes::all() + SetupWishesHeld::all() as $name => $wish) {
            $this->assertNotSame([], SetupWishes::missing($empty, $wish['wants']), $name);
        }
    }

    public function test_it_says_what_one_takes_by_kind_what_was_thought_included(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(null);
        $tokens = ['promptTokenCount' => 100, 'candidatesTokenCount' => 20, 'thoughtsTokenCount' => 5];
        GeminiClient::fakeTransport(fn ($url, $body) => [json_encode(['candidates' => [['content' => ['parts' => [['text' => json_encode(
            str_contains((string) json_encode($body), 'You sort') ? ['verdict' => 'clean'] : ['name' => 'Studio Nord'],
        )]]]]], 'usageMetadata' => $tokens]), 0, 200]);

        try {
            // No event in the picture it was sent, so the reading is asked for twice.
            $this->artisan('app:try-setup', ['--only' => 'a_timetable'])
                ->expectsOutputToContain('with a picture | 1        | 4 (most 4) | 400 (most 400) | 100 (most 100)')->assertFailed();
        } finally {
            GeminiClient::fakeTransport(null);
        }
    }
}
