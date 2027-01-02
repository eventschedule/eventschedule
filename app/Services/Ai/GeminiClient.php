<?php

namespace App\Services\Ai;

use App\Services\Media\ImageUtils;
use Sentry\Severity;
use Sentry\State\Scope;

/**
 * The text model: one request to Gemini (or to OpenAI where the install sends text there, or Gemini
 * has no key), the model and thinking level each purpose gets, a structured answer, and the stand-in
 * a test puts in front of it. Every AI feature that writes or reads text goes through sendRequest().
 */
final class GeminiClient
{
    /**
     * The text model when GEMINI_TRANSLATION_MODEL / GEMINI_CONTENT_MODEL name none (config/services.php
     * reads this too). gemini-2.5-flash stops on 2026-12-01 and is redirected to 3.5 Flash-Lite, which
     * on our own prompts misspelled a venue's name in Hebrew and dated an Israeli flyer's "7.8" in
     * the past (8 July); 3.5 Flash got both right. Google has since retired 3.5 Flash and answers a
     * request for it with 3.6 Flash, so that is the one named here.
     */
    public const DEFAULT_MODEL = 'gemini-3.6-flash';

    /**
     * How hard a Gemini 3+ model thinks, by purpose. Left to its default it thinks at length on
     * every call: a three-word venue name took 2 to 8 seconds where 2.5 Flash took 1 to 2.
     */
    private const THINKING_LEVEL = [
        'translation' => 'low',
        'content' => 'low',
    ];

    /** A 'thinking_level' that sends none, so the model thinks as long as it likes (the blog). */
    public const THINKING_MODEL_DEFAULT = 'model-default';

    /** Set by fakeResponses(). Never consulted outside a test run. */
    private static ?\Closure $fakeResponder = null;

    /** Set by fakeTransport(). Never consulted outside a test run. */
    private static ?\Closure $fakeTransport = null;

    /**
     * Stand in for the AI provider in tests: the closure receives sendRequest()'s arguments
     * ($prompt, $imageData, $purpose, $options) and returns what the provider would have, a list
     * of rows or null. Pass null to remove it.
     *
     * Both providers are called over raw curl, which Http::fake() cannot see, so without this
     * nothing downstream of the model's answer could be exercised by a test at all.
     */
    public static function fakeResponses(?\Closure $responder): void
    {
        self::$fakeResponder = $responder;
    }

    /**
     * Stand in for the one exchange with Gemini in tests, below everything sendRequest() decides:
     * the closure receives the address, the request body and the timeout, and returns what post()
     * would have, [the response body or false, curl's error number, the HTTP status]. Pass null to
     * remove it.
     */
    public static function fakeTransport(?\Closure $transport): void
    {
        self::$fakeTransport = $transport;
    }

    /**
     * One POST to Gemini, over curl: [the response body or false, curl's error number, the HTTP
     * status].
     *
     * @return array{0: string|false, 1: int, 2: int}
     */
    private static function post(string $url, array $data, int $timeout): array
    {
        if (self::$fakeTransport !== null && app()->runningUnitTests()) {
            return (self::$fakeTransport)($url, $data, $timeout);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
        ]);

        $response = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return [$response, $curlErrno, $httpCode];
    }

    /**
     * The generationConfig a caller asked for, fitted to the model it goes to.
     *
     * From Gemini 3 a model ignores temperature, top_p and top_k (Google: "deprecated and ignored")
     * and is steered by a thinking level instead, which 2.x refuses with a 400. So on 3+ the sampling
     * keys are dropped and a thinking level is set, unless the caller set one ('thinking_level' in
     * $options, or thinkingConfig in generation_config) or asked for THINKING_MODEL_DEFAULT; on 2.x,
     * or any name that is not "gemini-<n>", the caller's config goes as it is, which keeps an
     * operator's own model working.
     */
    public static function generationConfigFor(string $model, array $generation, string $purpose, ?string $thinkingLevel = null): array
    {
        if (! preg_match('/^gemini-(\d+)/', $model, $m) || (int) $m[1] < 3) {
            return $generation;
        }

        unset($generation['temperature'], $generation['top_p'], $generation['topP'], $generation['top_k'], $generation['topK']);

        if ($thinkingLevel !== self::THINKING_MODEL_DEFAULT && ! isset($generation['thinkingConfig']) && ! isset($generation['thinking_config'])) {
            $generation['thinkingConfig'] = [
                'thinkingLevel' => $thinkingLevel ?? self::THINKING_LEVEL[$purpose] ?? self::THINKING_LEVEL['content'],
            ];
        }

        return $generation;
    }

    public static function sendRequest($prompt, $imageData = null, $purpose = 'content', $options = [])
    {
        if (self::$fakeResponder !== null && app()->runningUnitTests()) {
            return (self::$fakeResponder)($prompt, $imageData, $purpose, $options);
        }

        $textProvider = config('services.ai.text_provider', 'gemini');

        // Several pictures in one request (the vendor map's photos) is Gemini's alone: the OpenAI
        // fallback takes one image, so such a request is never sent there. Callers check
        // canReadSeveralImages() before offering it.
        if (! empty($options['images']) && ($textProvider === 'openai' || ! config('services.google.gemini_key'))) {
            return null;
        }

        // The OpenAI path takes one message, so a system instruction rides at its head there.
        $openAiPrompt = ! empty($options['system_instruction']) ? $options['system_instruction']."\n\n".$prompt : $prompt;

        if ($textProvider === 'openai') {
            if (config('services.openai.api_key')) {
                return OpenAIUtils::sendTextRequest($openAiPrompt, $imageData, $purpose);
            }
            if (! config('services.google.gemini_key')) {
                return null;
            }
        } else {
            if (! config('services.google.gemini_key')) {
                if (config('services.openai.api_key')) {
                    return OpenAIUtils::sendTextRequest($openAiPrompt, $imageData, $purpose);
                }

                return null;
            }
        }

        if (! empty($options['model'])) {
            $model = $options['model'];
        } else {
            $modelKey = $purpose === 'translation' ? 'gemini_translation_model' : 'gemini_content_model';
            $model = config("services.google.{$modelKey}") ?: self::DEFAULT_MODEL;
        }

        if (config('app.is_testing')) {
            \Log::info('AI request', ['provider' => 'gemini', 'model' => $model, 'type' => 'text', 'purpose' => $purpose]);
        }

        $apiKey = config('services.google.gemini_key');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".$apiKey;

        $data = self::requestBody($model, $prompt, $imageData, $purpose, $options);

        [$response, $curlErrno, $httpCode] = self::post($url, $data, $options['timeout'] ?? 55);

        if ($curlErrno === CURLE_OPERATION_TIMEDOUT) {
            $exception = new \Exception('Gemini API request timed out');

            \Sentry\withScope(function (Scope $scope) use ($exception, $prompt): void {
                $scope->setLevel(Severity::warning());
                $scope->setTag('service', 'gemini');
                $scope->setTag('error_type', 'timeout');
                $scope->setContext('gemini_api', [
                    'prompt_length' => strlen($prompt),
                ]);
                \Sentry\captureException($exception);
            });

            return null;
        }

        if ($httpCode !== 200) {
            return self::failure($response, $httpCode, $prompt, ! empty($options['private']));
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            \Log::error('Failed to parse Gemini API response: '.self::loggable($response, ! empty($options['private'])));
            throw new \Exception('Invalid JSON response from Gemini API');
        }

        // Counted before the answer is looked at: an answer that is no use was paid for all the same.
        if (isset($options['on_usage'])) {
            ($options['on_usage'])((array) ($data['usageMetadata'] ?? []));
        }

        if (! isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            \Log::error('Unexpected Gemini API response structure: '.self::loggable((string) json_encode($data), ! empty($options['private'])));
            throw new \Exception('Unexpected response structure from Gemini API');
        }

        $text = $data['candidates'][0]['content']['parts'][0]['text'];
        $parsed = json_decode($text, true);

        // Handle both array and object response formats
        if (is_array($parsed) && isset($parsed[0])) {
            $data = $parsed;
        } else {
            $data = [$parsed];
        }

        // \Log::info("Parsed data: " . json_encode($data));

        return $data;
    }

    /**
     * What sendRequest() posts: the prompt, the pictures and a system instruction, with the
     * generation config fitted to the model and always asking for JSON.
     */
    private static function requestBody(string $model, $prompt, $imageData, $purpose, array $options): array
    {
        $data = [
            'contents' => [
                [
                    'parts' => [],
                ],
            ],
            // Callers may add to this (translate() pins temperature to 0); they cannot drop the
            // JSON mime type, which every response parser in this file depends on.
            'generationConfig' => array_merge(
                self::generationConfigFor($model, $options['generation_config'] ?? [], $purpose, $options['thinking_level'] ?? null),
                ['response_mime_type' => 'application/json'],
            ),
        ];

        if (! empty($options['system_instruction'])) {
            $data['system_instruction'] = ['parts' => [['text' => $options['system_instruction']]]];
        }

        // Add image data if provided
        if ($imageData) {
            // Use ImageUtils to get the correct MIME type
            $imageUrl = 'temp_image'; // Placeholder for format detection
            $detectedFormat = ImageUtils::detectImageFormat($imageData, $imageUrl);
            $mimeType = ImageUtils::getImageMimeType($detectedFormat);

            $data['contents'][0]['parts'][] = [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => base64_encode($imageData),
                ],
            ];
        }

        // Several pictures, each with the type its caller read off it (a PDF map is sent as a
        // PDF, which Gemini reads; detectImageFormat() knows images only).
        foreach ((array) ($options['images'] ?? []) as $image) {
            if (! is_array($image) || empty($image['data'])) {
                continue;
            }
            $data['contents'][0]['parts'][] = [
                'inline_data' => [
                    'mime_type' => $image['mime'] ?? ImageUtils::getImageMimeType(ImageUtils::detectImageFormat($image['data'], 'temp_image')),
                    'data' => base64_encode($image['data']),
                ],
            ];
        }

        // Add text prompt
        if ($prompt) {
            $data['contents'][0]['parts'][] = ['text' => $prompt];
        }

        return $data;
    }

    /**
     * An answer that is not a 200: null for a spent quota or an overloaded model (reported to
     * Sentry, never shown), and an exception with Gemini's own message, or the status, otherwise.
     */
    private static function failure($response, int $httpCode, $prompt, bool $private = false)
    {
        $logged = self::loggable($response, $private);
        \Log::error('Gemini API error response: '.$logged);

        // Try to extract the specific error message from the response
        $errorData = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error']['message'])) {
            $errorMessage = $errorData['error']['message'];
            $errorStatus = $errorData['error']['status'] ?? null;
            // What is thrown is reported, so a private request's error goes by its status alone.
            $said = $private ? (string) $errorStatus : $errorMessage;

            // Check if this is a quota exceeded error
            if (str_contains($errorMessage, 'quota') || str_contains($errorMessage, 'Quota exceeded')) {
                // Log to Sentry but don't throw - return null so user doesn't see error
                $exception = new \Exception('Gemini API quota exceeded: '.$said);

                \Sentry\withScope(function (Scope $scope) use ($exception, $httpCode, $logged, $prompt): void {
                    $scope->setLevel(Severity::error());
                    $scope->setTag('service', 'gemini');
                    $scope->setTag('error_type', 'quota_exceeded');
                    $scope->setContext('gemini_api', [
                        'http_code' => $httpCode,
                        'response' => $logged,
                        'prompt_length' => strlen($prompt),
                    ]);
                    \Sentry\captureException($exception);
                });

                return null;
            }

            // Check if this is a model overloaded/unavailable error (503 or UNAVAILABLE status)
            if ($httpCode === 503 ||
                $errorStatus === 'UNAVAILABLE' ||
                str_contains(strtolower($errorMessage), 'overloaded') ||
                str_contains(strtolower($errorMessage), 'overload')) {
                // Log to Sentry but don't throw - return null so user doesn't see error
                $exception = new \Exception('Gemini API model overloaded: '.$said);

                \Sentry\withScope(function (Scope $scope) use ($exception, $httpCode, $logged, $prompt, $errorStatus): void {
                    $scope->setLevel(Severity::warning());
                    $scope->setTag('service', 'gemini');
                    $scope->setTag('error_type', 'model_overloaded');
                    $scope->setContext('gemini_api', [
                        'http_code' => $httpCode,
                        'status' => $errorStatus,
                        'response' => $logged,
                        'prompt_length' => strlen($prompt),
                    ]);
                    \Sentry\captureException($exception);
                });

                return null;
            }

            throw new \Exception($said);
        }

        throw new \Exception('Gemini API request failed with status code: '.$httpCode);
    }

    /**
     * An answer as a log may hold it: whole, or only its length where the caller said that what it
     * sent is private ('private' in $options). A log is read by people and programs that must not
     * meet a stranger's text there.
     */
    private static function loggable(mixed $response, bool $private): string
    {
        return $private ? '(private, '.strlen((string) $response).' bytes)' : (string) $response;
    }

    /**
     * Send a simple text prompt to Gemini and return the response
     */
    public static function sendPrompt($prompt, $purpose = 'content', $options = [])
    {
        return self::sendRequest($prompt, null, $purpose, $options);
    }

    /**
     * Whether a request can carry several pictures: only Gemini takes them, and only when it is
     * the provider text goes to (services.ai.text_provider).
     */
    public static function canReadSeveralImages(): bool
    {
        return config('services.ai.text_provider', 'gemini') !== 'openai' && (bool) config('services.google.gemini_key');
    }

    /**
     * One structured answer from the text model: a system instruction, a prompt, and the shape
     * the answer must take. Returns the decoded object, or null when the provider gave nothing
     * usable (no key, a timeout, a quota, an answer that is not the object asked for).
     *
     * $options:
     *   system       the system instruction
     *   schema       the answer's shape (Gemini's response_schema); with it the answer is always
     *                parseable, where "return ONLY raw JSON" in a prompt failed about one call in six
     *   temperature  float (Gemini 2.x only; 3+ ignores it)
     *   thinking_level  'minimal' | 'low' | 'medium' | 'high' | THINKING_MODEL_DEFAULT (3+ only)
     *   model        a model id, when this job wants another than the content model
     *   timeout      seconds
     *   stage        a name for this call, for a test's fake responder and nothing else
     *   images       [['data' => bytes, 'mime' => type], ...] pictures sent before the prompt
     *   private      true keeps every answer, an error's too, out of the log and out of Sentry
     *   on_usage     a closure given Gemini's own count of the tokens (usageMetadata) for each answer
     */
    public static function structured(string $prompt, array $options = []): ?array
    {
        $request = [
            'stage' => $options['stage'] ?? null,
            'timeout' => (int) ($options['timeout'] ?? 100),
        ];

        if (! empty($options['model'])) {
            $request['model'] = $options['model'];
        }
        if (! empty($options['images'])) {
            $request['images'] = $options['images'];
        }
        foreach (['private', 'on_usage'] as $key) {
            if (! empty($options[$key])) {
                $request[$key] = $options[$key];
            }
        }
        if (! empty($options['thinking_level'])) {
            $request['thinking_level'] = $options['thinking_level'];
        }
        if (trim((string) ($options['system'] ?? '')) !== '') {
            $request['system_instruction'] = trim((string) $options['system']);
        }

        $generation = [];
        if (isset($options['temperature'])) {
            $generation['temperature'] = (float) $options['temperature'];
        }
        if (! empty($options['schema'])) {
            $generation['response_schema'] = $options['schema'];
        }
        if ($generation !== []) {
            $request['generation_config'] = $generation;
        }

        try {
            $rows = self::sendRequest($prompt, null, 'content', $request);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $row = is_array($rows) ? ($rows[0] ?? null) : null;

        return is_array($row) && $row !== [] ? $row : null;
    }
}
