<?php

namespace Tests\Feature\Setups;

use App\Models\SetupRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetupRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_table_has_the_columns_both_lanes_were_told(): void
    {
        $this->assertEqualsCanonicalizing([
            'id', 'secret', 'email', 'words', 'refused_words', 'refused_changes', 'language_code', 'timezone', 'door', 'address', 'status', 'screen',
            'pictures', 'setup', 'setup_hash', 'result', 'model_use', 'role_id', 'user_id', 'attempts', 'confirmed_at',
            'started_at', 'finished_at', 'live_at', 'told_at', 'created_at', 'updated_at',
        ], Schema::getColumnListing('setup_requests'));
    }

    public function test_the_words_are_not_readable_in_the_database_and_hold_a_long_text_in_any_language(): void
    {
        $words = str_repeat('שיעורי יוגה בפארק 瑜伽课 ', 500);
        $request = $this->request(['words' => $words]);

        $stored = DB::table('setup_requests')->where('id', $request->id)->value('words');
        $this->assertStringNotContainsString('יוגה', $stored);
        $this->assertSame($words, $request->fresh()->words);
    }

    public function test_a_request_gets_a_secret_of_its_own_and_hides_who_sent_it(): void
    {
        $one = $this->request();
        $two = $this->request();

        $this->assertSame(SetupRequest::SECRET_LENGTH, strlen($one->secret));
        $this->assertNotSame($one->secret, $two->secret);
        $this->assertSame(SetupRequest::SENT, $one->fresh()->status);
        $this->assertSame([], array_intersect(['secret', 'email', 'words', 'address'], array_keys($one->fresh()->toArray())));
    }

    public function test_the_request_outlives_the_account_it_made(): void
    {
        $user = User::factory()->create();
        $request = $this->request(['user_id' => $user->id]);

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertNull($request->fresh()->user_id);
    }

    private function request(array $with = []): SetupRequest
    {
        return SetupRequest::create($with + [
            'email' => 'maya@example.com', 'words' => 'Yoga in the park', 'language_code' => 'en', 'door' => 'words',
        ]);
    }
}
