<?php

namespace Tests\Feature;

use App\Exceptions\ContentModerationException;
use App\Services\Ai\ImageGenerator;
use App\Services\Ai\OpenAIUtils;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pictures drawn by Gemini, on an install with a Gemini key and no OpenAI one. Google shut every
 * Imagen model down on 2026-08-17, and until 2027-01 each flyer, profile image, header and
 * background was still asked of one. They are asked of a Gemini image model now, whose request and
 * answer are another shape: these hold the request, and each kind of answer.
 */
class GeminiImageRequestTest extends TestCase
{
    /** @var list<array{url: string, body: array}> */
    private array $sent = [];

    /** @var array{0: string, 1: int} */
    private array $reply = ['{}', 200];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.ai.image_provider' => 'openai',
            'services.openai.api_key' => null,
            'services.google.gemini_key' => 'g-key',
            'services.google.gemini_image_model' => ImageGenerator::DEFAULT_MODEL,
        ]);
        ImageGenerator::fakeTransport(function (string $url, array $body): array {
            $this->sent[] = compact('url', 'body');

            return $this->reply;
        });
    }

    protected function tearDown(): void
    {
        ImageGenerator::fakeTransport(null);
        parent::tearDown();
    }

    #[DataProvider('imagenModels')]
    public function test_no_picture_is_asked_of_a_model_google_has_shut_down(?string $chosen): void
    {
        config(['services.google.gemini_image_model' => $chosen]);

        [$ch] = ImageGenerator::prepareImageGenerationRequest('A poster');

        $this->assertSame(
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-nano-banana-3:generateContent',
            curl_getinfo($ch, CURLINFO_EFFECTIVE_URL)
        );
    }

    public static function imagenModels(): array
    {
        return [
            'the old default, as a cached config still holds it' => ['imagen-4.0-ultra-generate-001'],
            'an operator\'s own Imagen model' => ['imagen-4.0-fast-generate-001'],
            'none' => [null],
        ];
    }

    public function test_the_default_in_the_config_is_not_an_imagen_model(): void
    {
        $this->assertStringNotContainsString('imagen', file_get_contents(config_path('services.php')));
    }

    public function test_one_picture_is_asked_for_and_comes_back_as_its_bytes(): void
    {
        $this->reply = $this->picture('JPEGBYTES');

        $this->assertSame('JPEGBYTES', OpenAIUtils::sendImageGenerationRequest('A poster', '16:9'));
        $this->assertSame([
            'contents' => [['role' => 'user', 'parts' => [['text' => 'A poster']]]],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
                'imageConfig' => ['aspectRatio' => '16:9', 'imageSize' => '2K'],
            ],
        ], $this->sent[0]['body']);
    }

    public function test_an_operators_own_gemini_model_is_kept_and_asked_for_no_size_it_cannot_draw(): void
    {
        $this->reply = $this->picture('X');
        foreach (['gemini-3-pro-image', 'gemini-3.1-flash-lite-image', 'gemini-2.5-flash-image'] as $model) {
            config(['services.google.gemini_image_model' => $model]);
            ImageGenerator::sendImageGenerationRequest('A poster');
        }

        $this->assertStringEndsWith('/gemini-3-pro-image:generateContent', $this->sent[0]['url']);
        $this->assertSame(
            [['aspectRatio' => '3:4', 'imageSize' => '2K'], ['aspectRatio' => '3:4'], ['aspectRatio' => '3:4']],
            array_map(fn (array $sent) => $sent['body']['generationConfig']['imageConfig'], $this->sent)
        );
    }

    public function test_several_pictures_are_the_same_request_and_one_that_fails_leaves_the_others(): void
    {
        $replies = [$this->picture('PROFILE'), $this->refused('IMAGE_SAFETY'), ['oops', 500]];
        ImageGenerator::fakeTransport(function (string $url, array $body) use (&$replies): array {
            $this->sent[] = compact('url', 'body');

            return array_shift($replies);
        });

        $this->assertSame(['profile_image' => 'PROFILE', 'header_image' => null, 'background_image' => null], OpenAIUtils::executeParallelImageRequests([
            'profile_image' => OpenAIUtils::prepareImageGenerationRequest('A face', '1:1'),
            'header_image' => OpenAIUtils::prepareImageGenerationRequest('A banner', '16:9'),
            'background_image' => OpenAIUtils::prepareImageGenerationRequest('A ground', '16:9'),
        ]));
        $this->assertSame('A banner', $this->sent[1]['body']['contents'][0]['parts'][0]['text']);
        $this->assertSame('16:9', $this->sent[1]['body']['generationConfig']['imageConfig']['aspectRatio']);
    }

    #[DataProvider('refusals')]
    public function test_a_refused_picture_is_told_apart_from_a_failed_one(array $answer, string $says): void
    {
        $this->reply = [json_encode($answer), 200];

        $this->expectException(ContentModerationException::class);
        $this->expectExceptionMessage($says);
        ImageGenerator::sendImageGenerationRequest('A poster');
    }

    public static function refusals(): array
    {
        return [
            'the prompt' => [['promptFeedback' => ['blockReason' => 'PROHIBITED_CONTENT']], 'PROHIBITED_CONTENT'],
            'the picture' => [['candidates' => [['finishReason' => 'IMAGE_SAFETY']]], 'IMAGE_SAFETY'],
            'the picture, with a sentence' => [['candidates' => [['finishReason' => 'IMAGE_PROHIBITED_CONTENT', 'finishMessage' => 'Unable to show it.']]], 'Unable to show it.'],
        ];
    }

    public function test_an_answer_in_words_only_is_no_picture(): void
    {
        Log::spy();
        $this->reply = [json_encode(['candidates' => [['finishReason' => 'NO_IMAGE', 'content' => ['parts' => [['text' => 'Which city?']]]]]]), 200];

        $this->assertNull(ImageGenerator::sendImageGenerationRequest('A poster'));
        Log::shouldHaveReceived('error')->withArgs(fn ($line) => str_contains($line, 'Which city?'))->once();
    }

    public function test_a_draft_in_the_models_thoughts_is_not_the_picture(): void
    {
        $this->reply = [json_encode(['candidates' => [['content' => ['parts' => [
            ['thought' => true, 'inlineData' => ['data' => base64_encode('DRAFT')]],
            ['text' => 'Here it is.'],
            ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode('FINAL')]],
        ]]]]]), 200];

        $this->assertSame('FINAL', ImageGenerator::sendImageGenerationRequest('A poster'));
    }

    public function test_a_spent_quota_is_no_picture_and_any_other_error_says_what_gemini_said(): void
    {
        $this->reply = [json_encode(['error' => ['message' => 'You exceeded your current quota']]), 429];
        $this->assertNull(ImageGenerator::sendImageGenerationRequest('A poster'));

        $this->reply = [json_encode(['error' => ['message' => 'API key not valid']]), 400];
        $this->expectExceptionMessage('API key not valid');
        ImageGenerator::sendImageGenerationRequest('A poster');
    }

    /** @return array{0: string, 1: int} */
    private function picture(string $bytes): array
    {
        return [json_encode(['candidates' => [[
            'content' => ['role' => 'model', 'parts' => [['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode($bytes)]]]],
            'finishReason' => 'STOP',
        ]]]), 200];
    }

    /** @return array{0: string, 1: int} */
    private function refused(string $reason): array
    {
        return [json_encode(['candidates' => [['finishReason' => $reason]]]), 200];
    }
}
