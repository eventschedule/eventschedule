<?php

namespace Tests\Feature\Characterization;

use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Pins GeminiClient::sendRequest() on either side of the one exchange with Gemini, which a test
 * stands in for with fakeTransport(): where a request goes, the address and body it is sent as
 * (the model each purpose gets, its generation config, a system instruction, the pictures and the
 * prompt), and what each answer becomes, a list of rows, null or an exception.
 */
class GeminiRequestCharacterizationTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private array $sent = [];

    private array $reply = [false, 0, 0];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ai.text_provider' => 'gemini',
            'services.google.gemini_key' => 'g-key',
            'services.openai.api_key' => null,
            'services.google.gemini_content_model' => 'gemini-3.5-flash',
            'services.google.gemini_translation_model' => 'gemini-2.5-flash-lite',
        ]);
        GeminiClient::fakeTransport(function (string $url, array $data, int $timeout) {
            $this->sent[] = ['url' => $url, 'data' => $data, 'timeout' => $timeout];

            return $this->reply;
        });
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeTransport(null);

        parent::tearDown();
    }

    private function answer(string $text): void
    {
        $this->reply = [json_encode(['candidates' => [['content' => ['parts' => [['text' => $text]]]]]]), 0, 200];
    }

    public function test_the_request_is_built_as_it_is_today(): void
    {
        $png = base64_decode(self::PNG);
        $this->answer('[{"a":1}]');

        $out = GeminiClient::sendRequest('Read this', $png, 'content', [
            'system_instruction' => 'Be brief',
            'images' => [['data' => '%PDF-1.4 x', 'mime' => 'application/pdf'], ['data' => ''], 'nope', ['data' => $png]],
            'generation_config' => ['temperature' => 0.2, 'maxOutputTokens' => 99],
            'timeout' => 20,
        ]);

        $this->assertSame([['a' => 1]], $out);
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent?key=g-key', $this->sent[0]['url']);
        $this->assertSame(20, $this->sent[0]['timeout']);
        $this->assertSame([
            'contents' => [['parts' => [
                ['inline_data' => ['mime_type' => 'image/png', 'data' => self::PNG]],
                ['inline_data' => ['mime_type' => 'application/pdf', 'data' => base64_encode('%PDF-1.4 x')]],
                ['inline_data' => ['mime_type' => 'image/png', 'data' => self::PNG]],
                ['text' => 'Read this'],
            ]]],
            'generationConfig' => ['maxOutputTokens' => 99, 'thinkingConfig' => ['thinkingLevel' => 'low'], 'response_mime_type' => 'application/json'],
            'system_instruction' => ['parts' => [['text' => 'Be brief']]],
        ], $this->sent[0]['data']);

        $this->answer('{"a":1}');
        $this->assertSame([['a' => 1]], GeminiClient::sendRequest('Say it', null, 'translation'));
        $this->assertSame([['a' => 1]], GeminiClient::sendRequest('', null, 'content', ['model' => 'my-model']));
        config(['services.google.gemini_content_model' => '']);
        GeminiClient::sendRequest('Plain');

        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent?key=g-key', $this->sent[1]['url']);
        $this->assertSame(55, $this->sent[1]['timeout']);
        $this->assertSame(['contents' => [['parts' => [['text' => 'Say it']]]], 'generationConfig' => ['response_mime_type' => 'application/json']], $this->sent[1]['data']);
        $this->assertStringContainsString('/models/my-model:', $this->sent[2]['url']);
        $this->assertSame([], $this->sent[2]['data']['contents'][0]['parts']);
        $this->assertStringContainsString('/models/'.GeminiClient::DEFAULT_MODEL.':', $this->sent[3]['url']);
    }

    public function test_where_a_request_goes(): void
    {
        $this->answer('[]');
        $picture = ['images' => [['data' => 'x', 'mime' => 'image/png']]];

        config(['services.ai.text_provider' => 'openai']);
        $this->assertNull(GeminiClient::sendRequest('Look', null, 'content', $picture));
        // Sent to OpenAI only when OpenAI has a key: without one it goes to Gemini.
        $this->assertSame([[]], GeminiClient::sendRequest('Text'));
        $this->assertCount(1, $this->sent);

        config(['services.ai.text_provider' => 'gemini', 'services.google.gemini_key' => null]);
        $this->assertNull(GeminiClient::sendRequest('Look', null, 'content', $picture));
        $this->assertNull(GeminiClient::sendRequest('Text'));
        $this->assertCount(1, $this->sent);
    }

    public function test_each_answer_becomes_what_it_does_today(): void
    {
        Log::spy();
        $replies = [
            [false, CURLE_OPERATION_TIMEDOUT, 0],
            ['{"error":{"message":"Quota exceeded for metric"}}', 0, 429],
            ['{"error":{"message":"You exceeded your current quota"}}', 0, 429],
            ['{"error":{"message":"The model is overloaded."}}', 0, 500],
            ['{"error":{"message":"Busy","status":"UNAVAILABLE"}}', 0, 500],
            ['{"error":{"message":"Anything"}}', 0, 503],
            ['{"error":{"message":"API key not valid"}}', 0, 400],
            ['{"error":{"code":400}}', 0, 400],
            ['<html>oops', 0, 502],
            ['not json', 0, 200],
            ['{"candidates":[]}', 0, 200],
        ];

        $out = [];
        foreach ($replies as $reply) {
            $this->reply = $reply;
            try {
                $out[] = GeminiClient::sendRequest('Hello');
            } catch (\Exception $e) {
                $out[] = $e->getMessage();
            }
        }

        $this->assertSame([
            null, null, null, null, null, null,
            'API key not valid',
            'Gemini API request failed with status code: 400',
            'Gemini API request failed with status code: 502',
            'Invalid JSON response from Gemini API',
            'Unexpected response structure from Gemini API',
        ], $out);
        Log::shouldHaveReceived('error')->with('Gemini API error response: <html>oops')->once();
        Log::shouldHaveReceived('error')->with('Failed to parse Gemini API response: not json')->once();
        Log::shouldHaveReceived('error')->with('Unexpected Gemini API response structure: {"candidates":[]}')->once();
    }
}
