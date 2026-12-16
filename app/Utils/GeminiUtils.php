<?php

namespace App\Utils;

use App\Exceptions\ContentModerationException;
use App\Models\Event;
use App\Models\Role;
use App\Services\UsageTrackingService;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Sentry\Severity;
use Sentry\State\Scope;

class GeminiUtils
{
    /** Ticket links opened for one parse, for their destination and picture. */
    private const MAX_PREVIEWS = 10;

    /** Seconds one parse may spend opening them. */
    private const PREVIEW_SECONDS = 20;

    /**
     * Longest value each parseEvent() field can hold, taken from the column it ends up in.
     *
     * A field absent from this map targets a TEXT column and needs no ceiling: event_details ->
     * events.description, plus short_description and registration_url. category_name is the odd
     * one out at 100, not 255.
     */
    private const PARSED_MAX_LENGTH = [
        'event_name' => 255,              // events.name
        'event_name_en' => 255,           // events.name_en
        'event_short_name' => 255,        // feeds events.slug
        'event_short_name_en' => 255,
        'event_address' => 255,           // roles.address1
        'event_address_en' => 255,
        'event_city' => 255,              // roles.city
        'event_city_en' => 255,
        'event_state' => 255,             // roles.state
        'event_state_en' => 255,
        'event_postal_code' => 255,       // roles.postal_code
        'venue_name' => 255,              // roles.name
        'venue_name_en' => 255,           // roles.name_en
        'venue_email' => 255,             // roles.email
        'venue_website' => 255,           // roles.website
        'performer_name' => 255,
        'performer_name_en' => 255,
        'performer_email' => 255,
        'performer_website' => 255,
        'category_name' => 100,           // events.category_name
    ];

    /**
     * The text model when GEMINI_TRANSLATION_MODEL / GEMINI_CONTENT_MODEL name none (config/services.php
     * reads this too). gemini-2.5-flash stops on 2026-12-01 and is redirected to 3.5 Flash-Lite, which
     * on our own prompts misspelled a venue's name in Hebrew and dated an Israeli flyer's "7.8" in
     * the past (8 July); 3.5 Flash got both right.
     */
    public const DEFAULT_MODEL = 'gemini-3.5-flash';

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

    public static function normalizeForMatch(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $v = (string) $value;

        // Smart quotes / dashes / NBSP / zero-width / directional control marks → ASCII equivalents (or removed).
        $v = strtr($v, [
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201A}" => "'",
            "\u{201B}" => "'",
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{201E}" => '"',
            "\u{201F}" => '"',
            "\u{2013}" => '-',
            "\u{2014}" => '-',
            "\u{2015}" => '-',
            "\u{00A0}" => ' ',
            "\u{200B}" => '',
            "\u{200C}" => '',
            "\u{200D}" => '',
            "\u{200E}" => '',
            "\u{200F}" => '',
            "\u{202A}" => '',
            "\u{202B}" => '',
            "\u{202C}" => '',
            "\u{202D}" => '',
            "\u{202E}" => '',
            "\u{2066}" => '',
            "\u{2067}" => '',
            "\u{2068}" => '',
            "\u{2069}" => '',
            "\u{FEFF}" => '',
            // Hebrew geresh / gershayim — fold to ASCII apostrophe/quote so the
            // later quote-strip pass treats them the same as the ASCII forms.
            "\u{05F3}" => "'",
            "\u{05F4}" => '"',
        ]);

        // Strip Unicode combining marks (Hebrew nikud, Arabic harakat, Devanagari
        // signs, etc.) so vocalized text matches its un-vocalized form.
        $v = preg_replace('/\p{Mn}+/u', '', $v);

        // Transliterate diacritics to ASCII (Café → Cafe, Église → Eglise). For
        // non-Latin scripts (Hebrew, CJK, Thai…) Str::ascii strips the content
        // entirely — detect that and fall back to the original so those venues
        // still match each other.
        $origLetters = preg_match_all('/\p{L}/u', $v);
        $ascii = Str::ascii($v);
        $asciiLetters = preg_match_all('/[a-z]/i', $ascii);
        $base = ($asciiLetters === 0 && $origLetters > 0) ? $v : $ascii;
        $v = mb_strtolower(trim($base));

        // Strip apostrophes/quotes entirely so "Mary's" matches "Marys"
        // (rather than splitting into "mary s").
        $v = str_replace(["'", '"', '`'], '', $v);

        // Replace any run of non-letter/non-digit chars with a single space.
        // Unicode-aware so Hebrew/CJK letters survive in the fallback path.
        $v = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $v);
        $v = trim($v);

        // Strip a single leading article (whole word) so "the foo" matches "foo".
        $v = preg_replace('/^(the|la|le|el|il|der|die|das|het|los|las|a|an) /', '', $v);

        return $v;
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

    private static function sendRequest($prompt, $imageData = null, $purpose = 'content', $options = [])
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

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $options['timeout'] ?? 55,
        ]);

        $response = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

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
            \Log::error('Gemini API error response: '.$response);

            // Try to extract the specific error message from the response
            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error']['message'])) {
                $errorMessage = $errorData['error']['message'];
                $errorStatus = $errorData['error']['status'] ?? null;

                // Check if this is a quota exceeded error
                if (str_contains($errorMessage, 'quota') || str_contains($errorMessage, 'Quota exceeded')) {
                    // Log to Sentry but don't throw - return null so user doesn't see error
                    $exception = new \Exception('Gemini API quota exceeded: '.$errorMessage);

                    \Sentry\withScope(function (Scope $scope) use ($exception, $httpCode, $response, $prompt): void {
                        $scope->setLevel(Severity::error());
                        $scope->setTag('service', 'gemini');
                        $scope->setTag('error_type', 'quota_exceeded');
                        $scope->setContext('gemini_api', [
                            'http_code' => $httpCode,
                            'response' => $response,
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
                    $exception = new \Exception('Gemini API model overloaded: '.$errorMessage);

                    \Sentry\withScope(function (Scope $scope) use ($exception, $httpCode, $response, $prompt, $errorStatus): void {
                        $scope->setLevel(Severity::warning());
                        $scope->setTag('service', 'gemini');
                        $scope->setTag('error_type', 'model_overloaded');
                        $scope->setContext('gemini_api', [
                            'http_code' => $httpCode,
                            'status' => $errorStatus,
                            'response' => $response,
                            'prompt_length' => strlen($prompt),
                        ]);
                        \Sentry\captureException($exception);
                    });

                    return null;
                }

                throw new \Exception($errorMessage);
            }

            throw new \Exception('Gemini API request failed with status code: '.$httpCode);
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            \Log::error('Failed to parse Gemini API response: '.$response);
            throw new \Exception('Invalid JSON response from Gemini API');
        }

        if (! isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            \Log::error('Unexpected Gemini API response structure: '.json_encode($data));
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
     * Send a simple text prompt to Gemini and return the response
     */
    public static function sendPrompt($prompt, $purpose = 'content', $options = [])
    {
        return self::sendRequest($prompt, null, $purpose, $options);
    }

    /**
     * Options: 'prompt_footer' (a key of ai_prompts.event_parse, default 'footer'), 'timezone'
     * (the zone the parsed times are in, for the already-on-the-schedule hints),
     * 'default_registration_url' (used when the answer is a single event that names no link) and
     * 'drop_empty_rows' (discard rows with no event name instead of returning a blank event).
     */
    public static function parseEvent($role, $details, $file = null, array $options = [])
    {
        $imageData = null;
        $filename = null;

        if ($file) {
            // Check if this is a file created from image data (not a real uploaded file)
            $isFromImageData = $file->getClientOriginalName() === 'event_image.jpg' ||
                              $file->getClientOriginalName() === 'event_image.png' ||
                              $file->getClientOriginalName() === 'event_image.gif' ||
                              $file->getClientOriginalName() === 'event_image.webp';

            if ($isFromImageData) {
                // File was created from image data, so we can trust it
                $imageData = file_get_contents($file->getRealPath());
                $imageUrl = $file->getClientOriginalName();
                $detectedFormat = ImageUtils::detectImageFormat($imageData, $imageUrl);

                // Check if detected format is supported
                $allowedFormats = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
                if (! in_array($detectedFormat, $allowedFormats)) {
                    $imageData = null;
                } else {
                    // Use the file directly since it's already a temporary file
                    $filename = $file->getRealPath();

                    // Validate that it's actually an image
                    $imageInfo = getimagesize($filename);
                    if ($imageInfo === false) {
                        $imageData = null;
                        $filename = null;
                    }
                }
            } else {
                // This is a real uploaded file, validate it
                ImageUtils::validateUploadedFile($file);

                // Read file content securely
                $imageData = file_get_contents($file->getRealPath());

                // Use ImageUtils to detect format and validate
                $imageUrl = $file->getClientOriginalName();
                $detectedFormat = ImageUtils::detectImageFormat($imageData, $imageUrl);

                // Check if detected format is supported
                $allowedFormats = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
                if (! in_array($detectedFormat, $allowedFormats)) {
                    $imageData = null;
                } else {
                    // Generate secure filename with correct extension
                    $extension = ImageUtils::getImageExtension($detectedFormat);

                    // Use Laravel's storage directory instead of /tmp for security
                    $tempDir = storage_path('app/temp');
                    if (! is_dir($tempDir)) {
                        mkdir($tempDir, 0700, true);
                    }
                    $filename = $tempDir.'/event_'.strtolower(\Str::random(32)).'.'.$extension;

                    // Use move_uploaded_file for security
                    if (! move_uploaded_file($file->getRealPath(), $filename)) {
                        $imageData = null;
                        $filename = null;
                    }

                    // Validate that it's actually an image
                    $imageInfo = getimagesize($filename);
                    if ($imageInfo === false) {
                        unlink($filename); // Remove invalid file
                        $imageData = null;
                        $filename = null;
                    }
                }
            }
        }

        $schema = self::parseSchema($role);
        $fields = $schema['fields'];

        // Build prompt from fields
        $config = config('ai_prompts.event_parse');
        $prompt = str_replace(':source', $imageData ? 'image and ' : '', $config['base']);
        foreach ($fields as $field => $note) {
            $prompt .= $field.($note ? " ({$note})" : '').",\n";
        }
        // Add language preservation instruction
        if ($role->language_code && $role->language_code !== 'en') {
            $langName = self::languageName($role->language_code);
            $prompt .= "\nIMPORTANT: The input is in ".$langName.'. Keep event_name, short_description, event_details, event_address, event_city, event_state, venue_name, and performer_name in the original '.$langName.". Only the _en fields should contain English translations.\n";
        }

        $prompt .= $details;

        $now = Carbon::now(auth()->user() ? auth()->user()->timezone : 'UTC');
        $thisMonth = $now->format('M Y');
        $nextMonth = $now->copy()->addMonth()->format('M Y');

        $prompt .= str_replace(
            [':today', ':this_month', ':next_month'],
            [$now->format('M d, Y'), $thisMonth, $nextMonth],
            $config[$options['prompt_footer'] ?? 'footer'] ?? $config['footer']
        );

        // Model is resolved from config (services.google.gemini_content_model)
        $data = self::sendRequest($prompt, $imageData);

        // Handle quota exceeded or other errors gracefully
        if ($data === null || empty($data)) {
            return [];
        }

        UsageTrackingService::track(UsageTrackingService::GEMINI_PARSE_EVENT, $role->id ?? 0);

        // A page read is told to answer [] when it lists no events, which reaches here as one
        // empty row. The request was made and is counted above; there is just nothing to show.
        if (! empty($options['drop_empty_rows'])) {
            $data = array_values(array_filter(
                $data,
                fn ($row) => is_array($row) && trim((string) ($row['event_name'] ?? '')) !== ''
            ));

            if (empty($data)) {
                return [];
            }
        }

        // A page that describes one event is that event's own link.
        if (! empty($options['default_registration_url']) && count($data) === 1
            && is_array($data[0]) && empty($data[0]['registration_url'])) {
            $data[0]['registration_url'] = $options['default_registration_url'];
        }

        return self::enrichParsedEvents($role, $data, [
            'schema' => $schema,
            'uploaded_image' => $imageData ? ['path' => $filename] : null,
            'timezone' => $options['timezone'] ?? null,
        ]);
    }

    /**
     * The fields the model is asked for, and the lists its answers are matched against.
     */
    private static function parseSchema($role): array
    {
        // Get available categories from the target schedule's effective list (custom + defaults).
        $roleCategories = $role->getEventCategories();
        $categories = collect($roleCategories)->pluck('name', 'id')->all();
        if (empty($categories)) {
            $categories = config('app.event_categories', []);
        }
        $categoryNames = array_values($categories);
        $categoryIds = array_keys($categories);

        // Define fields and their descriptions
        $fields = [
            'event_name' => 'The event title, as short as possible while still clear. Do not add the date, time, venue, city, price or a promotional tagline unless they are part of the actual name, since those have their own fields',
            'event_name_en' => 'only if the event_name is not English',
            'event_short_name' => 'The shortest clear version of the event name, used to build the URL: usually 1 to 3 words, with no date, venue or filler words',
            'event_short_name_en' => 'English translation, only if the event_short_name is not English',
            'short_description' => 'A brief one-line summary of the event (max 200 characters)',
            'short_description_en' => 'English translation, only if the short_description is not English',
            'event_date_time' => 'YYYY-MM-DD HH:MM',
            'event_duration' => 'in hours',
            'event_details' => 'The event\'s full description as the page or text writes it: every paragraph about this event, in its own words and order, as markdown. Never summarise, shorten or rewrite. Leave out navigation, cookie and newsletter text, and other events',
            'event_address' => 'Only the street line: the building number and street name, and a unit or floor if given. Never include the city, state or region, postal code or country, which have their own fields',
            'event_address_en' => 'English translation, only if the event address is not English',
            'event_city' => '',
            'event_city_en' => 'English translation, only if the event city is not English',
            'event_state' => '',
            'event_state_en' => 'English translation, only if the event state is not English',
            'event_postal_code' => '',
            'event_country_code' => '2-letter ISO 3166-1 alpha-2 country code, lowercase (e.g. "il", "us")',
            'registration_url' => '',
            'ticket_price' => 'Price of admission (numeric value only, no currency symbol)',
            'ticket_currency' => 'Currency code (e.g., USD, EUR, ILS) if price is mentioned',
            'venue_name' => '',
            'venue_name_en' => 'English translation, only if the venue name is not English',
            'venue_email' => '',
            'venue_website' => '',
            'performer_name' => '',
            'performer_name_en' => 'English translation, only if the performer name is not English',
            'performer_email' => '',
            'performer_website' => '',
            'category_name' => 'Choose the most appropriate category from: '.implode(', ', $categoryNames),
        ];

        // Add custom fields defined at the schedule level
        $eventCustomFields = $role->getEventCustomFields();
        $customFieldKeys = [];
        foreach ($eventCustomFields as $fieldKey => $fieldConfig) {
            $customFieldKey = 'custom_field_'.$fieldKey;
            $customFieldKeys[$customFieldKey] = $fieldKey;
            $fieldType = $fieldConfig['type'] ?? 'string';
            // Use English name for AI prompts if available
            $fieldName = $fieldConfig['name_en'] ?? $fieldConfig['name'] ?? $fieldKey;
            $typeHint = '';

            if ($fieldType === 'switch') {
                $typeHint = 'yes or no';
            } elseif ($fieldType === 'date') {
                $typeHint = 'YYYY-MM-DD format';
            } elseif ($fieldType === 'dropdown' && ! empty($fieldConfig['options'])) {
                $typeHint = 'Choose from: '.($fieldConfig['options_en'] ?? $fieldConfig['options']);
            } elseif ($fieldType === 'multiselect' && ! empty($fieldConfig['options'])) {
                $typeHint = 'Choose one or more from: '.($fieldConfig['options_en'] ?? $fieldConfig['options']);
            }

            $hint = $fieldName;
            if ($typeHint) {
                $hint .= " ({$typeHint})";
            }
            if (! empty($fieldConfig['ai_prompt'])) {
                $hint .= ' - '.$fieldConfig['ai_prompt'];
            }
            $fields[$customFieldKey] = $hint;
        }

        return [
            'fields' => $fields,
            'categories' => $categories,
            'custom_field_keys' => $customFieldKeys,
            'event_custom_fields' => $eventCustomFields,
        ];
    }

    /**
     * The street field without the city, state, postal code and country that came in their own
     * fields (StreetLine), from every source: the model, a page's event data, a feed.
     */
    private static function streetLineOnly(array $row): array
    {
        $city = (string) ($row['event_city'] ?? '');
        $state = (string) ($row['event_state'] ?? '');
        $postal = (string) ($row['event_postal_code'] ?? '');
        $country = (string) ($row['event_country_code'] ?? '');

        // A postal code the source left in the street line, with its own field empty, moves there.
        if (trim($postal) === '' && is_string($row['event_address'] ?? null)
            && ($found = StreetLine::postalIn($row['event_address'], $city, $country)) !== null) {
            $row['event_postal_code'] = $postal = $found;
        }

        if (is_string($row['event_address'] ?? null)) {
            $row['event_address'] = StreetLine::strip($row['event_address'], $city, $state, $postal, $country);
        }

        // The English line may name the place in English or as written.
        if (is_string($row['event_address_en'] ?? null) && $row['event_address_en'] !== '') {
            $english = StreetLine::strip($row['event_address_en'], (string) ($row['event_city_en'] ?? '') ?: $city,
                (string) ($row['event_state_en'] ?? '') ?: $state, $postal, $country);
            $row['event_address_en'] = StreetLine::strip($english, $city, $state, $postal, $country);
        }

        return $row;
    }

    /**
     * Turn rows in the model's flat shape into what the import preview shows: defaults,
     * category and custom-field matching, the same-time merge, clamps, the registration link,
     * venue and talent matching, the date window and the already-on-the-schedule hints.
     *
     * Options:
     *  - 'source': 'ai' (the default) for rows the model wrote. Anything else ('ics', 'page',
     *    'google') marks rows read from a feed, a page's event data or a calendar. Those are
     *    already exact, so they skip the model's clean-up: no "**" stripping or ALL CAPS
     *    recasing, no same-time merge, no page fetch per link, and no date window (the reader
     *    has windowed them in the schedule's own zone).
     *  - 'timezone': the zone the rows' times are in. Defaults to the owner's, as it always has.
     *  - 'schema': parseSchema()'s result, to save recomputing it.
     *  - 'uploaded_image': ['path' => ...] when a flyer came with the request.
     */
    public static function enrichParsedEvents($role, array $data, array $options = []): array
    {
        $schema = $options['schema'] ?? self::parseSchema($role);
        $fields = $schema['fields'];
        $categories = $schema['categories'];
        $customFieldKeys = $schema['custom_field_keys'];
        $eventCustomFields = $schema['event_custom_fields'];
        $uploadedImage = $options['uploaded_image'] ?? null;
        $fromModel = ($options['source'] ?? 'ai') === 'ai';

        foreach ($data as $key => $item) {

            foreach ($fields as $field => $note) {
                // Ensure all fields exist
                if (! isset($item[$field])) {
                    $data[$key][$field] = '';
                } elseif ($fromModel && is_string($item[$field])) {
                    $data[$key][$field] = trim($item[$field], '*');
                }

                // The model shouts; a feed that says "CA" or "DJ" means it.
                if ($fromModel && is_string($data[$key][$field]) && $data[$key][$field] == strtoupper($data[$key][$field])) {
                    $data[$key][$field] = $item[$field] = ucwords(strtolower($data[$key][$field]));
                }
            }

            $data[$key] = self::streetLineOnly($data[$key]);

            // Convert category name to category ID
            if (! empty($item['category_name'])) {
                $categoryName = trim($item['category_name']);
                $categoryId = null;

                // Try exact match first
                foreach ($categories as $id => $name) {
                    if (strcasecmp($name, $categoryName) === 0) {
                        $categoryId = $id;
                        break;
                    }
                }

                // If no exact match, try partial match
                if (! $categoryId) {
                    foreach ($categories as $id => $name) {
                        if (stripos($name, $categoryName) !== false || stripos($categoryName, $name) !== false) {
                            $categoryId = $id;
                            break;
                        }
                    }
                }

                // If still no match, try fuzzy matching
                if (! $categoryId) {
                    $bestMatch = null;
                    $bestScore = 0;

                    foreach ($categories as $id => $name) {
                        $score = similar_text(strtolower($name), strtolower($categoryName), $percent);
                        if ($percent > $bestScore) {
                            $bestScore = $percent;
                            $bestMatch = $id;
                        }
                    }

                    // Only use fuzzy match if similarity is above 70%
                    if ($bestScore > 70) {
                        $categoryId = $bestMatch;
                    }
                }

                $data[$key]['category_id'] = $categoryId;
                unset($data[$key]['category_name']);
            }

            // Process ticket price - extract numeric value and clean up
            if (! empty($item['ticket_price'])) {
                $priceValue = $item['ticket_price'];
                // Extract numeric value (handles strings like "$20", "20.00", "20 USD", etc.)
                if (preg_match('/[\d,.]+/', $priceValue, $matches)) {
                    $numericPrice = str_replace(',', '', $matches[0]);
                    $data[$key]['ticket_price'] = (float) $numericPrice;
                } else {
                    unset($data[$key]['ticket_price']);
                }
            }

            // Process ticket currency - normalize to uppercase code
            if (! empty($item['ticket_currency'])) {
                $currency = strtoupper(trim($item['ticket_currency']));
                // Keep only valid 3-letter currency codes
                if (preg_match('/^[A-Z]{3}$/', $currency)) {
                    $data[$key]['ticket_currency_code'] = $currency;
                }
                unset($data[$key]['ticket_currency']);
            }

            // Convert performer data to array format
            if (! empty($item['performer_name'])) {
                $data[$key]['performers'] = [[
                    'name' => $item['performer_name'],
                    'name_en' => $item['performer_name_en'] ?? '',
                    'email' => $item['performer_email'] ?? '',
                    'website' => $item['performer_website'] ?? '',
                ]];

                // Remove old single performer fields
                unset($data[$key]['performer_name']);
                unset($data[$key]['performer_name_en']);
                unset($data[$key]['performer_email']);
                unset($data[$key]['performer_website']);
            }

            // Process custom fields and convert to custom_field_values format
            if (! empty($customFieldKeys)) {
                $customFieldValues = [];
                foreach ($customFieldKeys as $customFieldKey => $originalKey) {
                    if (isset($item[$customFieldKey]) && $item[$customFieldKey] !== '') {
                        $value = $item[$customFieldKey];
                        $fieldConfig = $eventCustomFields[$originalKey] ?? [];

                        // Normalize switch values to 1/0
                        if (($fieldConfig['type'] ?? '') === 'switch') {
                            $value = in_array(strtolower($value), ['yes', 'true', '1', 'on']) ? '1' : '0';
                        }

                        // Fuzzy match dropdown values against allowed options
                        if (($fieldConfig['type'] ?? '') === 'dropdown' && ! empty($fieldConfig['options'])) {
                            $options = array_map('trim', explode(',', $fieldConfig['options']));
                            $matchOptions = $options;
                            if (! empty($fieldConfig['options_en'])) {
                                $matchOptions = array_map('trim', explode(',', $fieldConfig['options_en']));
                            }
                            $matchedIndex = null;

                            // Try exact match first (case-insensitive)
                            foreach ($matchOptions as $i => $option) {
                                if (strcasecmp($option, $value) === 0) {
                                    $matchedIndex = $i;
                                    break;
                                }
                            }

                            // If no exact match, try partial match
                            if ($matchedIndex === null) {
                                foreach ($matchOptions as $i => $option) {
                                    if (stripos($option, $value) !== false || stripos($value, $option) !== false) {
                                        $matchedIndex = $i;
                                        break;
                                    }
                                }
                            }

                            // If still no match, try fuzzy matching
                            if ($matchedIndex === null) {
                                $bestIndex = null;
                                $bestScore = 0;

                                foreach ($matchOptions as $i => $option) {
                                    similar_text(strtolower($option), strtolower($value), $percent);
                                    if ($percent > $bestScore) {
                                        $bestScore = $percent;
                                        $bestIndex = $i;
                                    }
                                }

                                // Only use fuzzy match if similarity is above 70%
                                if ($bestScore > 70) {
                                    $matchedIndex = $bestIndex;
                                }
                            }

                            // Map back to original language option
                            $value = $matchedIndex !== null && isset($options[$matchedIndex])
                                ? $options[$matchedIndex]
                                : null;
                        }

                        // Fuzzy match multiselect values against allowed options
                        if (($fieldConfig['type'] ?? '') === 'multiselect' && ! empty($fieldConfig['options'])) {
                            $options = array_map('trim', explode(',', $fieldConfig['options']));
                            $matchOptions = $options;
                            if (! empty($fieldConfig['options_en'])) {
                                $matchOptions = array_map('trim', explode(',', $fieldConfig['options_en']));
                            }

                            $inputValues = array_map('trim', explode(',', $value));
                            $matchedValues = [];

                            foreach ($inputValues as $inputVal) {
                                if (empty($inputVal)) {
                                    continue;
                                }

                                $matchedIndex = null;

                                // Try exact match first (case-insensitive)
                                foreach ($matchOptions as $i => $option) {
                                    if (strcasecmp($option, $inputVal) === 0) {
                                        $matchedIndex = $i;
                                        break;
                                    }
                                }

                                // If no exact match, try partial match
                                if ($matchedIndex === null) {
                                    foreach ($matchOptions as $i => $option) {
                                        if (stripos($option, $inputVal) !== false || stripos($inputVal, $option) !== false) {
                                            $matchedIndex = $i;
                                            break;
                                        }
                                    }
                                }

                                // If still no match, try fuzzy matching
                                if ($matchedIndex === null) {
                                    $bestIndex = null;
                                    $bestScore = 0;

                                    foreach ($matchOptions as $i => $option) {
                                        similar_text(strtolower($option), strtolower($inputVal), $percent);
                                        if ($percent > $bestScore) {
                                            $bestScore = $percent;
                                            $bestIndex = $i;
                                        }
                                    }

                                    if ($bestScore > 70) {
                                        $matchedIndex = $bestIndex;
                                    }
                                }

                                if ($matchedIndex !== null && isset($options[$matchedIndex])) {
                                    $matchedValues[] = $options[$matchedIndex];
                                }
                            }

                            $matchedValues = array_unique($matchedValues);
                            $value = ! empty($matchedValues) ? implode(', ', $matchedValues) : null;
                        }

                        if ($value !== null) {
                            $customFieldValues[$originalKey] = $value;
                        }
                    }
                    // Remove the raw custom_field_* key from the data
                    unset($data[$key][$customFieldKey]);
                }

                if (! empty($customFieldValues)) {
                    $data[$key]['custom_field_values'] = $customFieldValues;
                }
            }
        }

        // Combine events with same time and address
        $combinedData = [];
        foreach ($data as $index => $event) {
            // The model is told to split a bill into one row per performer, so its rows at one
            // time and place are one event. Two entries in a feed at the same time are two events.
            $key = $fromModel ? $event['event_date_time'].'|'.$event['event_address'] : 'row-'.$index;

            if (isset($combinedData[$key])) {
                // Add performer to existing event if not already present
                if (! empty($event['performers'])) {
                    foreach ($event['performers'] as $performer) {
                        $exists = false;
                        foreach ($combinedData[$key]['performers'] as $existingPerformer) {
                            if ($existingPerformer['name'] === $performer['name']) {
                                $exists = true;
                                break;
                            }
                        }
                        if (! $exists) {
                            $combinedData[$key]['performers'][] = $performer;
                        }
                    }
                }
            } else {
                // Initialize performers array if not set
                if (! isset($event['performers'])) {
                    $event['performers'] = [];
                }
                $combinedData[$key] = $event;
            }
        }

        $data = array_values($combinedData);

        // Nothing constrains how long a parsed value comes back, and most of these land in
        // varchar columns under a strict connection, where an over-long value is a QueryException
        // rather than a truncation - a 500 on the WhatsApp webhook, a dropped event in the curator
        // import cron. Clamp before the venue matching below, so what gets matched on is what gets
        // stored. No plausibility check here, unlike the translation guard: these fields are
        // extracted rather than translated, so there is no source string to weigh a length against.
        foreach ($data as $key => $item) {
            foreach (self::PARSED_MAX_LENGTH as $field => $maxLength) {
                if (isset($item[$field]) && is_string($item[$field])) {
                    $data[$key][$field] = TextUtils::clamp($item[$field], $maxLength);
                }
            }

            // Performers are their own roles rows, so their names hit roles.name / name_en.
            if (is_array($item['performers'] ?? null)) {
                foreach ($item['performers'] as $index => $performer) {
                    foreach (['name', 'name_en'] as $field) {
                        if (isset($performer[$field]) && is_string($performer[$field])) {
                            $data[$key]['performers'][$index][$field] = TextUtils::clamp($performer[$field], 255);
                        }
                    }
                }
            }
        }

        // Each ticket link is opened for where it leads and for its picture. One link is opened
        // once however many rows share it, and only so many links for so long: every one is a
        // page fetched while the person waits, one after another.
        $previews = [];
        $previewsUntil = microtime(true) + self::PREVIEW_SECONDS;

        foreach ($data as $key => $item) {
            // Check if the registration url is a redirect
            if (! empty($item['registration_url'])) {
                // Extract the destination from a Google/Facebook link shim. unwrapRedirect(), not
                // normalizeWebsiteUrl(): this is a ticket-sales link, where utm_* is the seller's
                // campaign attribution and stripping it would lose them the source of the sale.
                $item['registration_url'] = UrlUtils::unwrapRedirect($item['registration_url']);

                if ($fromModel) {
                    $link = $item['registration_url'];
                    if (! array_key_exists($link, $previews)) {
                        $previews[$link] = count($previews) < self::MAX_PREVIEWS && microtime(true) < $previewsUntil
                            ? UrlUtils::getUrlMetadata($link)
                            : ['redirect_url' => $link, 'image_path' => null];
                    }
                    $links = $previews[$link];
                    $data[$key]['registration_url'] = $links['redirect_url'];
                    $data[$key]['social_image'] = $links['image_path'];
                } else {
                    // One page fetch per row suits a flyer, not a hundred-event feed.
                    $data[$key]['registration_url'] = $item['registration_url'];
                }
            }
        }

        foreach ($data as $key => $item) {
            if ($uploadedImage && empty($data[$key]['social_image'])) {
                $data[$key]['social_image'] = $uploadedImage['path'];
            }

            if ($role->isVenue()) {
                $data[$key]['venue_id'] = UrlUtils::encodeId($role->id);
                $data[$key]['event_address'] = $role->address1;
            } elseif (! empty($item['venue_name']) || ! empty($item['venue_name_en']) || ! empty($item['event_address'])) {
                $venue = null;

                $normName = self::normalizeForMatch($item['venue_name'] ?? null);
                $normNameEn = self::normalizeForMatch($item['venue_name_en'] ?? null);
                $normCity = self::normalizeForMatch($item['event_city'] ?? null);
                $normAddress = self::normalizeForMatch($item['event_address'] ?? null);
                $normAddressEn = self::normalizeForMatch($item['event_address_en'] ?? null);
                // Normalize to lowercase ISO alpha-2 ("ISR" -> "il") so venue matching compares
                // against the alpha-2 values stored on existing venues and doesn't create duplicates.
                $countryCode = ! empty($item['event_country_code'])
                    ? CountryUtils::normalizeCountryCode($item['event_country_code'])
                    : ($role->country_code ? CountryUtils::normalizeCountryCode($role->country_code) : null);

                // First: if the importing user owns a venue with this name, that's the match.
                // No city/country needed - owner identity is the strongest signal.
                $authUser = auth()->user();
                if ($authUser && ($normName !== '' || $normNameEn !== '')) {
                    $venue = $authUser->owner()
                        ->where('roles.type', 'venue')
                        ->where('roles.is_deleted', false)
                        ->where(function ($q) use ($normName, $normNameEn) {
                            $q->when($normName !== '', function ($q2) use ($normName) {
                                $q2->where('roles.name_normalized', $normName);
                            })->when($normNameEn !== '', function ($q2) use ($normNameEn) {
                                $q2->orWhere('roles.name_en_normalized', $normNameEn);
                            });
                        })
                        ->withCount('events')
                        ->orderBy('events_count', 'desc')
                        ->orderBy('roles.id', 'asc')
                        ->first();
                }

                // Next: Try stricter matching (requires city + name/address; country if available)
                if (! $venue && $normCity !== '') {
                    $venue = Role::where('is_deleted', false)
                        ->where('type', 'venue')
                        ->when($countryCode, function ($q) use ($countryCode) {
                            $q->where('country_code', $countryCode);
                        })
                        ->where('city_normalized', $normCity)
                        ->where(function ($query) use ($normName, $normNameEn, $normAddress, $normAddressEn) {
                            $query->where(function ($q) use ($normName, $normNameEn) {
                                $q->when($normName !== '', function ($q2) use ($normName) {
                                    $q2->where('name_normalized', $normName);
                                })
                                    ->when($normNameEn !== '', function ($q2) use ($normNameEn) {
                                        $q2->orWhere('name_en_normalized', $normNameEn);
                                    });
                            })
                                ->orWhere(function ($q) use ($normAddress, $normAddressEn) {
                                    $q->when($normAddress !== '', function ($q2) use ($normAddress) {
                                        $q2->where('address1_normalized', $normAddress);
                                    })
                                        ->when($normAddressEn !== '', function ($q2) use ($normAddressEn) {
                                            $q2->orWhere('address1_en_normalized', $normAddressEn);
                                        });
                                });
                        })
                        ->withCount('events')
                        ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                        ->orderBy('events_count', 'desc')
                        ->orderBy('id', 'asc')
                        ->first();
                }

                // Fallback: Try connected venues (normalized name or address match)
                if (! $venue && ($normName !== '' || $normNameEn !== '' || $normAddress !== '' || $normAddressEn !== '')) {
                    $connectedVenueIds = $role->connectedRoleIds('venue');

                    if ($connectedVenueIds->isNotEmpty()) {
                        $venue = Role::whereIn('id', $connectedVenueIds)
                            ->where(function ($query) use ($normName, $normNameEn, $normAddress, $normAddressEn) {
                                $query->when($normName !== '', function ($q) use ($normName) {
                                    $q->where('name_normalized', $normName);
                                })
                                    ->when($normNameEn !== '', function ($q) use ($normNameEn) {
                                        $q->orWhere('name_en_normalized', $normNameEn);
                                    })
                                    ->when($normAddress !== '', function ($q) use ($normAddress) {
                                        $q->orWhere('address1_normalized', $normAddress);
                                    })
                                    ->when($normAddressEn !== '', function ($q) use ($normAddressEn) {
                                        $q->orWhere('address1_en_normalized', $normAddressEn);
                                    });
                            })
                            ->withCount('events')
                            ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                            ->orderBy('events_count', 'desc')
                            ->orderBy('id', 'asc')
                            ->first();
                    }
                }

                if ($venue) {
                    $data[$key]['venue_id'] = UrlUtils::encodeId($venue->id);
                    $data[$key]['venue_subdomain'] = $venue->subdomain;
                    $data[$key]['venue_url'] = $venue->getGuestUrl();
                    $data[$key]['matched_venue_name'] = $venue->name;
                    $user = auth()->user();
                    $data[$key]['venue_is_editable'] = ! $venue->isClaimed() ||
                        ($user && $venue->members()->where('user_id', $user->id)->exists());
                    // Same rule as the is_claimable flag on the venue dropdown entries, so an
                    // AI-matched venue nobody owns can be claimed straight from the match.
                    $data[$key]['venue_is_claimable'] = $venue->user_id === null;
                }
            }

            if ($role->isCurator()) {
                if (empty($item['event_country_code'])) {
                    $data[$key]['event_country_code'] = $role->country_code;
                }
            }

            // Default address fields from role if not parsed
            if (empty($data[$key]['event_address']) && ! empty($role->address1)) {
                $data[$key]['event_address'] = $role->address1;
            }
            if (empty($data[$key]['event_country_code']) && ! empty($role->country_code)) {
                $data[$key]['event_country_code'] = $role->country_code;
            }

            // Emit a normalized alpha-2 code so the import preview and any downstream picker
            // never receive an alpha-3 value (e.g. "ISR") that intl-tel-input would reject.
            if (! empty($data[$key]['event_country_code'])) {
                $data[$key]['event_country_code'] = CountryUtils::normalizeCountryCode($data[$key]['event_country_code']);
            }

            if ($role->isTalent()) {
                $data[$key]['talent_id'] = UrlUtils::encodeId($role->id);
            } elseif (! empty($item['performers'])) {
                // Get connected talent IDs once for all performers (needed for fallback)
                $connectedTalentIds = $role->connectedRoleIds('talent');

                foreach ($item['performers'] as $index => $performer) {
                    $talent = null;

                    // First: Try stricter matching (name + country, prefer with email)
                    $talent = Role::where('is_deleted', false)
                        ->where(function ($query) use ($performer) {
                            $query->where('name', $performer['name'])
                                ->when(! empty($performer['name_en']), function ($q) use ($performer) {
                                    $q->orWhere('name_en', $performer['name_en']);
                                });
                        })
                        ->where('type', 'talent')
                        ->where('country_code', $role->country_code)
                        ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                        ->orderBy('id', 'desc')
                        ->first();

                    // Fallback: Try connected talents (name match only)
                    if (! $talent && $connectedTalentIds->isNotEmpty()) {
                        $talent = Role::whereIn('id', $connectedTalentIds)
                            ->where(function ($query) use ($performer) {
                                $query->where('name', $performer['name'])
                                    ->when(! empty($performer['name_en']), function ($q) use ($performer) {
                                        $q->orWhere('name_en', $performer['name_en']);
                                    });
                            })
                            ->orderBy('id', 'desc')
                            ->first();
                    }

                    if ($talent) {
                        $data[$key]['performers'][$index]['talent_id'] = UrlUtils::encodeId($talent->id);
                    }
                }
            }

            if (! empty($item['event_date_time'])) {
                try {
                    $eventDate = Carbon::parse($item['event_date_time']);
                } catch (\Exception $e) {
                    $data[$key]['event_date_time'] = null;

                    continue;
                }
                if ($fromModel && ($eventDate->lt(now()->subDays(3)) || $eventDate->diffInMonths(now()) > 2)) {
                    $data[$key]['event_date_time'] = null;
                }
            }

            // Check if the event is already imported
            $eventUrl = null;
            $event = null;
            if ($fromModel) {
                $event = Event::where('registration_url', $item['registration_url'])
                    ->upcomingOrOngoing()
                    ->where('creator_role_id', $role->id)
                    ->first();
            } elseif (! empty($item['registration_url']) && ! empty($item['event_date_time'])) {
                // Every date of a series in a feed carries the same link, so the link alone
                // would point each of them at the first.
                $event = Event::where('registration_url', $item['registration_url'])
                    ->where('starts_at', Carbon::parse($item['event_date_time'], $options['timezone'] ?? $role->user->timezone)->setTimezone('UTC'))
                    ->where('creator_role_id', $role->id)
                    ->first();
            }
            if ($event) {
                $data[$key]['event_url'] = $event->getGuestUrl();
                $data[$key]['event_id'] = UrlUtils::encodeId($event->id);
                $data[$key]['is_curated'] = $role->isCurator() && $event->roles->contains($role->id);
            }

            // Check for similar events at the same time
            if (! $event && ! empty($item['event_date_time'])) {
                $timezone = $options['timezone'] ?? $role->user->timezone;
                $eventDate = Carbon::parse($item['event_date_time'], $timezone)->setTimezone('UTC');
                $query = Event::where('starts_at', $eventDate)
                    ->upcomingOrOngoing()
                    ->where('creator_role_id', $role->id);

                // Check for same venue address
                if (! empty($item['event_address'])) {
                    $similarByAddress = (clone $query)
                        ->whereHas('roles', function ($q) use ($item) {
                            $q->where('type', 'venue')
                                ->where('address1', $item['event_address']);
                        })
                        ->first();

                    if ($similarByAddress) {
                        $data[$key]['event_url'] = $similarByAddress->getGuestUrl();
                        $data[$key]['event_id'] = UrlUtils::encodeId($similarByAddress->id);
                    }
                }

                // Check for same performer name
                if ((! empty($item['performers'][0]['name']) ?? null) && empty($data[$key]['event_url'])) {
                    $similarByPerformer = (clone $query)
                        ->whereHas('roles', function ($q) use ($item) {
                            $q->where('type', 'talent')
                                ->where('name', 'like', '%'.$item['performers'][0]['name'].'%')
                                ->when(! empty($item['performers'][0]['name_en']), function ($q) use ($item) {
                                    $q->orWhere('name', 'like', '%'.$item['performers'][0]['name_en'].'%');
                                });
                        })
                        ->first();

                    if ($similarByPerformer) {
                        $data[$key]['event_url'] = $similarByPerformer->getGuestUrl();
                        $data[$key]['event_id'] = UrlUtils::encodeId($similarByPerformer->id);
                    }
                }
            }
        }

        return $data;
    }

    public static function parseEventParts($imageData = null, $textDescription = null, $aiPrompt = null, int $roleId = 0)
    {
        $config = config('ai_prompts.event_parts');
        $source = ($imageData && $textDescription) ? 'image and text' : ($imageData ? 'image' : 'text');
        $prompt = str_replace(':source', $source, $config['base']);

        if ($aiPrompt) {
            $prompt .= str_replace(':instructions', $aiPrompt, $config['additional_instructions']);
        }

        if ($textDescription) {
            $prompt .= str_replace(':text', $textDescription, $config['text_section']);
        }

        $data = self::sendRequest($prompt, $imageData);

        if ($data === null || empty($data)) {
            return [];
        }

        UsageTrackingService::track(UsageTrackingService::GEMINI_PARSE_PARTS, $roleId);

        // Normalize: sendRequest wraps single objects in an array
        $parts = [];
        if (isset($data[0]) && is_array($data[0])) {
            if (isset($data[0]['name'])) {
                $parts = $data;
            } elseif (isset($data[0][0])) {
                $parts = $data[0];
            }
        }

        $normalized = [];
        foreach ($parts as $part) {
            if (! is_array($part) || empty($part['name'])) {
                continue;
            }
            $normalized[] = [
                'name' => trim($part['name']),
                'description' => ! empty($part['description']) ? trim($part['description']) : null,
                'start_time' => ! empty($part['start_time']) ? $part['start_time'] : null,
                'end_time' => ! empty($part['end_time']) ? $part['end_time'] : null,
            ];
        }

        return $normalized;
    }

    /**
     * Translate one string.
     *
     * Returns '' for empty input (the translate command relies on empty-string semantics to park
     * same-language rows) and null for anything unusable: quota, timeout, 503, or a response this
     * cannot confidently read. Every caller already treats null as "leave the column alone".
     *
     * $options: 'kind' ('name' or 'body') and 'max_length' shape the PROMPT only. Deciding what to
     * do with an over-long result belongs to the caller, which is the only thing that knows the
     * destination column - see Translate::acceptTranslation().
     */
    public static function translate($text, $from = 'auto', $to = 'en', $glossary = [], array $options = [])
    {
        if (empty($text)) {
            return '';
        }

        $prompt = self::buildTranslatePrompt((string) $text, (string) $from, (string) $to, $glossary, $options);

        $response = self::sendRequest($prompt, null, 'translation', [
            // Translation is a determinism task. At the model default a 2.x flash model drifts from
            // "translate this" into "answer about this", which is how a venue name came back as a
            // paragraph describing the venue. Gemini 3+ ignores temperature (generationConfigFor()
            // drops it); there the prompt's rules hold it (three runs of each venue name agreed).
            'generation_config' => ['temperature' => 0],
        ]);

        // Handle quota exceeded or other errors gracefully
        if ($response === null || empty($response)) {
            return null;
        }

        $response = $response[0];

        $value = self::extractTranslation($response, (string) $to, array_keys(config('app.supported_languages', [])));

        if ($value === null) {
            \Log::info('Error: translation response: '.json_encode($response));

            return null;
        }

        // Not a rejection - the caller owns that decision - but the shape of the raw response is
        // the one thing that makes a recurrence diagnosable. The incident this guards against was
        // undecidable after the fact: nothing recorded whether the model or the parser produced
        // the overrun.
        if (mb_strlen($value) > mb_strlen((string) $text) * 3) {
            \Log::warning('Translation is much longer than its source', [
                'from' => $from,
                'to' => $to,
                'source_length' => mb_strlen((string) $text),
                'result_length' => mb_strlen($value),
                'source' => mb_substr((string) $text, 0, 120),
                'result' => mb_substr($value, 0, 200),
                'raw_shape' => is_array($response) ? array_keys($response) : gettype($response),
            ]);
        }

        return $value;
    }

    /**
     * Assemble the translation prompt.
     *
     * Split out from translate() so it can be tested without a network call.
     */
    public static function buildTranslatePrompt(string $text, string $from, string $to, array $glossary = [], array $options = []): string
    {
        $config = config('ai_prompts.translate');

        $glossaryInstruction = self::glossaryInstruction($glossary);

        // A second asking, after the first answer lost a term the glossary keeps
        // (Translate::translateText()): the terms it lost, named once more.
        if (! empty($options['keep_reminder'])) {
            $glossaryInstruction .= str_replace(':terms', implode(', ', array_map(fn ($term) => '"'.self::quoted($term).'"', (array) $options['keep_reminder'])), $config['glossary_reminder'])."\n";
        }

        $kind = $options['kind'] ?? null;
        // The variant's own rules lead (European Portuguese, say), then what kind of text it is.
        $kindInstruction = self::languageVariantInstruction($to).($kind ? ($config['kind_'.$kind] ?? '') : '');

        $lengthInstruction = '';
        $hint = self::translationLengthHint($text, $options['max_length'] ?? null);
        if ($hint !== null) {
            // Substituted into the fragment BEFORE the fragment is spliced in below. ':length' and
            // ':max_length' cannot collide (matching ':length' inside ':max_length' would need a
            // colon immediately before 'length', and there is an underscore there), but the order
            // is subtle enough to be worth doing explicitly.
            $lengthInstruction = str_replace(':max_length', (string) $hint, $config['length']);
        }

        // ':glossary' stays LAST: str_replace applies the pairs in order, so anything substituted
        // earlier gets rescanned by the later passes. The glossary carries user-authored schedule
        // names, and one containing ':to' would otherwise be rewritten.
        $prompt = str_replace(
            [':from', ':to', ':kind', ':length', ':glossary'],
            [self::translationSourceName($from), self::languageName($to), $kindInstruction, $lengthInstruction, $glossaryInstruction],
            $config['base']
        );

        return $prompt."\n".$text;
    }

    /**
     * The glossary as an instruction: term => translation, where a null translation means the term
     * is kept exactly as written (App\Services\TranslationGlossary). Fixed translations first, in
     * the wording the prompt has always had, then the terms to keep under a header of their own,
     * because "translate X as X" is read by a model as a suggestion and "keep X" as a rule.
     */
    public static function glossaryInstruction(array $glossary): string
    {
        $config = config('ai_prompts.translate');
        $fixed = [];
        $kept = [];

        foreach ($glossary as $original => $translation) {
            if ($translation === null || $translation === '') {
                $kept[] = str_replace(':original', self::quoted($original), $config['glossary_keep_line']);
            } else {
                $fixed[] = str_replace([':original', ':translation'], [self::quoted($original), self::quoted($translation)], $config['glossary_line']);
            }
        }

        $instruction = '';
        if ($fixed) {
            $instruction .= $config['glossary_header'].implode("\n", $fixed)."\n";
        }
        if ($kept) {
            // Its leading space joins the prompt's first sentence; after the fixed list it would
            // start a line with a space.
            $header = $fixed ? ltrim($config['glossary_keep_header']) : $config['glossary_keep_header'];
            $instruction .= $header.implode("\n", $kept)."\n";
        }

        return $instruction;
    }

    /**
     * A term as it goes between the prompt's double quotes: a quote or a backslash in it is escaped,
     * so a term cannot end its own line and start an instruction of its own.
     */
    private static function quoted(mixed $value): string
    {
        return addcslashes((string) $value, '\\"');
    }

    /** The glossary ahead of a batch prompt (names, labels, options), where it is a block of its own. */
    private static function withGlossary(string $prompt, array $glossary): string
    {
        $instruction = trim(self::glossaryInstruction($glossary));

        return $instruction === '' ? $prompt : $instruction."\n\n".$prompt;
    }

    /**
     * How long the result is allowed to be, as an instruction to the model.
     *
     * Derived from the SOURCE, not from the column: telling a model that a 19-character venue name
     * may run to 255 characters invites it to use them. The floor keeps a two-word title from being
     * given an impossible budget, and the column width is still the hard ceiling.
     */
    private static function translationLengthHint(string $text, ?int $maxLength): ?int
    {
        if ($maxLength === null) {
            return null;
        }

        return min($maxLength, max(60, (int) ceil(mb_strlen($text) * 2.5)));
    }

    /** 'auto' is a real value here, and "translate from auto" reads as nonsense to a model. */
    private static function translationSourceName(string $from): string
    {
        return ($from === 'auto' || $from === '') ? 'its original language' : self::languageName($from);
    }

    /**
     * Pull the translation out of whatever shape the provider returned.
     *
     * Pure, so it can be tested without a network call - pass $languageCodes in rather than reading
     * config here.
     *
     * The contract asks for a bare JSON string, and Gemini can honour it. OpenAI cannot: its
     * response_format is json_object, which forbids a bare string, so on that path the model is
     * forced to invent a wrapper key. Hence the key search rather than a single lookup.
     *
     * Two behaviours here are deliberate corrections. 'translation' now beats the target-language
     * key instead of losing to it, and the old last-resort branch - implode every string value in
     * the object, space separated - is gone: gluing an explanation onto a translation produces a
     * plausible-looking value that nothing downstream can tell apart from a real one. Returning
     * null instead is already handled everywhere, and means "leave the column alone".
     */
    public static function extractTranslation(mixed $response, string $to = 'en', array $languageCodes = [], int $depth = 0): ?string
    {
        if (is_string($response)) {
            // Compared against '' rather than `?: null`, which would also discard "0".
            $trimmed = trim($response);

            return $trimmed === '' ? null : $trimmed;
        }

        if (! is_array($response) || $depth > 1) {
            return null;
        }

        $keys = array_merge(
            ['translation', $to],
            ['text', 'translated_text', 'translated', 'result', 'output', 'value']
        );

        foreach ($keys as $key) {
            if (! isset($response[$key])) {
                continue;
            }

            $value = self::extractTranslation($response[$key], $to, $languageCodes, $depth + 1);

            if ($value !== null) {
                return $value;
            }
        }

        // Last resort: a wrapper whose key we do not recognise. Exactly one usable string is an
        // unambiguous rewrap; two or more is a model that answered with commentary alongside the
        // translation, and picking one of those at random is worse than admitting failure.
        $candidates = [];
        foreach ($response as $key => $value) {
            // A response keyed by a language that is NOT the target is the wrong language, not a
            // wrapper - writing it into the column would silently store, say, Dutch as French.
            if (is_string($key) && $key !== $to && in_array($key, $languageCodes, true)) {
                continue;
            }

            if (is_string($value) && trim($value) !== '') {
                $candidates[] = trim($value);
            }
        }

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /**
     * Map a language code to its human name for the batch-translation prompts (e.g. 'en' ->
     * 'English', 'fr' -> 'French'). Keeps the prompt readable and, for the default 'en' target,
     * preserves the original "... to English" wording. Unknown codes fall back to the code.
     */
    private static function languageName(string $code): string
    {
        // A variant names itself: "Portuguese_portugal" is a translation key, not a language, and
        // a model told "Portuguese" writes Brazilian Portuguese.
        if (is_string($name = config('ai_prompts.language_variants.'.$code.'.name'))) {
            return $name;
        }

        $languages = config('app.supported_languages', []);

        return isset($languages[$code]) ? ucfirst($languages[$code]) : $code;
    }

    /**
     * What a target that is one variant of a language needs said beyond its name (European
     * Portuguese: a handful of the words and the grammar that tell it from Brazilian), with a
     * leading space, or '' for every other language, whose prompts stay exactly as they were.
     */
    public static function languageVariantInstruction(string $to): string
    {
        $instruction = config('ai_prompts.language_variants.'.$to.'.instruction');

        return is_string($instruction) ? $instruction : '';
    }

    /** The variant's rules ahead of a batch prompt (names, labels, options), as a block of their own. */
    private static function withLanguageVariant(string $prompt, string $to): string
    {
        $instruction = trim(self::languageVariantInstruction($to));

        return $instruction === '' ? $prompt : $instruction."\n\n".$prompt;
    }

    /**
     * Batch translate group names into the target language using Gemini API
     */
    public static function translateGroupNames($groupNames, $fromLanguage = 'auto', $to = 'en', array $glossary = [])
    {
        if (empty($groupNames)) {
            return [];
        }

        // Create a single prompt for batch translation
        $prompt = str_replace([':from', ':to', ':names'], [$fromLanguage, self::languageName($to), json_encode($groupNames)], config('ai_prompts.translate_group_names.base'));
        $prompt = self::withLanguageVariant($prompt, (string) $to);
        $prompt = self::withGlossary($prompt, $glossary);

        try {
            $response = self::sendRequest($prompt, null, 'translation');

            // Handle quota exceeded or other errors gracefully
            if ($response === null || empty($response)) {
                return [];
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE_GROUPS);

            // sendRequest returns an array, get the first item
            if (! empty($response) && is_array($response)) {
                $translations = $response[0];

                if (is_array($translations)) {
                    // Every caller writes these into groups.name_en, which is varchar(255) under a
                    // strict connection, and every one of them saves OUTSIDE the try that wraps
                    // this call - so an over-long value is a 500 on the public API rather than a
                    // handled failure. Clamping here covers all six writers at once
                    // (ApiGroupController, RoleController x3, RegenerateRoleTranslations) and also
                    // bounds the value they feed to Group::cleanSlug(). array_map over a single
                    // array keeps the source-text keys the callers index by.
                    return array_map(
                        fn ($value) => is_string($value) ? TextUtils::clamp($value, 255) : $value,
                        $translations
                    );
                }
            }
        } catch (\Exception $e) {
            \Log::error('Group name translation failed: '.$e->getMessage());
        }

        // Fallback: return empty translations if API fails
        return [];
    }

    /**
     * Batch translate custom field names into the target language using Gemini API
     */
    public static function translateCustomFieldNames($fieldNames, $fromLanguage = 'auto', $to = 'en', array $glossary = [])
    {
        if (empty($fieldNames)) {
            return [];
        }

        // Create a single prompt for batch translation
        $prompt = str_replace([':from', ':to', ':names'], [$fromLanguage, self::languageName($to), json_encode($fieldNames)], config('ai_prompts.translate_custom_field_names.base'));
        $prompt = self::withLanguageVariant($prompt, (string) $to);
        $prompt = self::withGlossary($prompt, $glossary);

        try {
            $response = self::sendRequest($prompt, null, 'translation');

            // Handle quota exceeded or other errors gracefully
            if ($response === null || empty($response)) {
                return [];
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE_FIELDS);

            // sendRequest returns an array, get the first item
            if (! empty($response) && is_array($response)) {
                $translations = $response[0];

                if (is_array($translations)) {
                    return $translations;
                }
            }
        } catch (\Exception $e) {
            \Log::error('Custom field name translation failed: '.$e->getMessage());
        }

        // Fallback: return empty translations if API fails
        return [];
    }

    /**
     * Batch translate custom field dropdown option values into the target language using Gemini API
     */
    public static function translateCustomFieldOptions($optionValues, $fromLanguage = 'auto', $to = 'en', array $glossary = [])
    {
        if (empty($optionValues)) {
            return [];
        }

        $prompt = str_replace([':from', ':to', ':values'], [$fromLanguage, self::languageName($to), json_encode($optionValues)], config('ai_prompts.translate_custom_field_options.base'));
        $prompt = self::withLanguageVariant($prompt, (string) $to);
        $prompt = self::withGlossary($prompt, $glossary);

        try {
            $response = self::sendRequest($prompt, null, 'translation');

            if ($response === null || empty($response)) {
                return [];
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE_FIELD_OPTIONS);

            if (! empty($response) && is_array($response)) {
                $translations = $response[0];

                if (is_array($translations)) {
                    return $translations;
                }
            }
        } catch (\Exception $e) {
            \Log::error('Custom field option translation failed: '.$e->getMessage());
        }

        return [];
    }

    public static function searchYouTube($query, $maxResults = 6)
    {
        // Always limit to maximum 6 videos for consistency
        $maxResults = min($maxResults, 6);

        // Validate query input
        if (empty($query) || strlen($query) > 100) {
            return [];
        }

        // Validate API key
        $apiKey = config('services.google.backend');
        if (! $apiKey) {
            return [];
        }

        // Over-fetch candidates: search.list costs 100 quota units per call whatever maxResults
        // is, so asking for more is free, and the status pass below discards some of them.
        $fetchCount = min(max($maxResults * 2, 12), 50);

        // First, search for videos.
        //
        // videoEmbeddable and videoSyndicated are what keep YouTube's "Playback on other websites
        // has been disabled by the video owner" error off the guest pages. Without them the
        // most-viewed match for a bare artist name is very often the official label upload, which
        // is exactly the kind that refuses to embed - and nothing downstream notices, because a
        // non-embeddable video still has a perfectly good thumbnail. Both filters require
        // type=video, which is set below.
        //
        // Keep videoSyndicated even though the status pass below re-checks embeddability:
        // syndication has NO counterpart in videos.list?part=status, so this request is the only
        // place it can be expressed. Dropping it silently reopens that whole class of failure.
        $searchUrl = 'https://www.googleapis.com/youtube/v3/search'
            .'?key='.$apiKey
            .'&q='.urlencode($query)
            .'&type=video'
            .'&order=relevance'
            .'&maxResults='.$fetchCount
            .'&part=snippet'
            .'&videoEmbeddable=true'
            .'&videoSyndicated=true'
            .'&regionCode=IL';        // Israel region

        // Use secure cURL instead of file_get_contents
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $searchUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'EventSchedule/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, // Only HTTPS for Google API
            CURLOPT_MAXFILESIZE => 1048576, // 1MB limit
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            \Log::error('Failed to search YouTube: '.json_encode($response));

            return [];
        }

        UsageTrackingService::track(UsageTrackingService::YOUTUBE_SEARCH);

        $data = json_decode($response, true);

        if (! isset($data['items']) || ! is_array($data['items'])) {
            return [];
        }

        $videos = [];
        $videoIds = [];

        // Extract video IDs and basic info
        foreach ($data['items'] as $item) {
            if (isset($item['id']['videoId']) && isset($item['snippet'])) {
                $videoId = $item['id']['videoId'];
                $snippet = $item['snippet'];

                // Validate video ID format
                if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
                    $watchUrl = 'https://www.youtube.com/watch?v='.$videoId;

                    $videoIds[] = $videoId;
                    $videos[$videoId] = [
                        'id' => $videoId,
                        'title' => html_entity_decode($snippet['title'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'description' => html_entity_decode($snippet['description'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'channelTitle' => html_entity_decode($snippet['channelTitle'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'thumbnail' => $snippet['thumbnails']['medium']['url'] ?? null,
                        'url' => $watchUrl,
                        // So the matcher can preview the candidate in the same player the guest
                        // pages use, rather than judging it by its thumbnail alone.
                        'embed_url' => UrlUtils::getYouTubeEmbed($watchUrl),
                        'publishedAt' => $snippet['publishedAt'] ?? null,
                        'viewCount' => 0,
                        'likeCount' => 0,
                    ];
                }
            }
        }

        // If we have video IDs, try to get statistics and playability status. part is free - the
        // call costs one quota unit however many parts and ids it carries - so status rides along
        // with statistics rather than costing a second request. videoEmbeddable above is the
        // primary filter; this is the second line of defence, and the only one that catches a
        // video deleted or made private since the search index was built.
        if (! empty($videoIds)) {
            $videoIdsString = implode(',', $videoIds);
            $statsUrl = 'https://www.googleapis.com/youtube/v3/videos'
                .'?key='.$apiKey
                .'&id='.$videoIdsString
                .'&part=statistics,status';

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $statsUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT => 'EventSchedule/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_MAXFILESIZE => 1048576,
            ]);

            $statsResponse = curl_exec($ch);
            $statsHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $statusItems = [];

            if ($statsResponse !== false && $statsHttpCode === 200) {
                $statsData = json_decode($statsResponse, true);

                if (isset($statsData['items']) && is_array($statsData['items'])) {
                    $statusItems = $statsData['items'];

                    foreach ($statsData['items'] as $item) {
                        if (isset($item['id']) && isset($item['statistics'])) {
                            $videoId = $item['id'];
                            $statistics = $item['statistics'];

                            if (isset($videos[$videoId])) {
                                $videos[$videoId]['viewCount'] = (int) ($statistics['viewCount'] ?? 0);
                                $videos[$videoId]['likeCount'] = (int) ($statistics['likeCount'] ?? 0);
                            }
                        }
                    }
                }
            }

            // Only prune when the status pass actually came back with something. A failed or empty
            // videos.list response must not empty the result set - that would turn a transient API
            // blip into "no videos found", and the search filter has already done the main work.
            if ($statusItems) {
                $videos = self::rejectUnplayableVideos($videos, $statusItems);
            }
        }

        // Sort videos by view count in descending order
        $sortedVideos = array_values($videos);
        usort($sortedVideos, function ($a, $b) {
            return $b['viewCount'] - $a['viewCount'];
        });

        // Trim the over-fetch back to what the caller asked for
        return array_slice($sortedVideos, 0, $maxResults);
    }

    /**
     * Drop search hits that will not actually play in an embedded player.
     *
     * Split out from searchYouTube() so it can be tested without an HTTP call. YouTube's search
     * index happily returns videos that are gone, private, or embedding-disabled; each of those
     * renders as "Video unavailable" inside the iframe on the guest pages, with nothing anywhere
     * in the admin portal to hint at it.
     *
     * @param  array  $videos  candidates keyed by video id
     * @param  array  $statusItems  the items array of a videos.list?part=status response
     * @return array the surviving candidates, still keyed by video id
     */
    public static function rejectUnplayableVideos(array $videos, array $statusItems): array
    {
        $statusById = [];

        foreach ($statusItems as $item) {
            if (isset($item['id'])) {
                $statusById[$item['id']] = $item['status'] ?? [];
            }
        }

        foreach (array_keys($videos) as $videoId) {
            // Absent from the response entirely: deleted, private, or otherwise no longer there.
            if (! isset($statusById[$videoId])) {
                unset($videos[$videoId]);

                continue;
            }

            if (! self::isPlayableStatus($statusById[$videoId])) {
                unset($videos[$videoId]);
            }
        }

        return $videos;
    }

    /**
     * Whether a videos.list `status` object describes a video that will play when embedded.
     *
     * Strict comparisons throughout: a missing key means the API did not vouch for the video, and
     * the whole point here is to stop guessing.
     */
    public static function isPlayableStatus(array $status): bool
    {
        return ($status['embeddable'] ?? null) === true
            && ($status['privacyStatus'] ?? null) === 'public'
            && ($status['uploadStatus'] ?? null) === 'processed';
    }

    public static function sendImageGenerationRequest($prompt, $aspectRatio = '3:4')
    {
        $model = config('services.google.gemini_image_model', 'imagen-4.0-generate-001');

        if (config('app.is_testing')) {
            \Log::info('AI request', ['provider' => 'gemini', 'model' => $model, 'type' => 'image']);
        }

        $apiKey = config('services.google.gemini_key');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict";

        $data = [
            'instances' => [
                ['prompt' => $prompt],
            ],
            'parameters' => [
                'sampleCount' => 1,
                'aspectRatio' => $aspectRatio,
                'personGeneration' => 'allow_adult',
                'includeRaiReason' => true,
                'sampleImageSize' => '2K',
                'outputOptions' => [
                    'mimeType' => 'image/jpeg',
                    'compressionQuality' => 90,
                ],
            ],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: '.$apiKey],
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_TIMEOUT => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            \Log::error('Gemini image generation API error response: '.$response);

            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error']['message'])) {
                $errorMessage = $errorData['error']['message'];
                $errorStatus = $errorData['error']['status'] ?? null;

                if (str_contains($errorMessage, 'quota') || str_contains($errorMessage, 'Quota exceeded')) {
                    $exception = new \Exception('Gemini image generation API quota exceeded: '.$errorMessage);

                    \Sentry\withScope(function (Scope $scope) use ($exception, $httpCode, $response, $prompt): void {
                        $scope->setLevel(Severity::error());
                        $scope->setTag('service', 'gemini');
                        $scope->setTag('error_type', 'quota_exceeded');
                        $scope->setContext('gemini_api', [
                            'http_code' => $httpCode,
                            'response' => $response,
                            'prompt_length' => strlen($prompt),
                        ]);
                        \Sentry\captureException($exception);
                    });

                    return null;
                }

                if ($httpCode === 503 ||
                    $errorStatus === 'UNAVAILABLE' ||
                    str_contains(strtolower($errorMessage), 'overloaded') ||
                    str_contains(strtolower($errorMessage), 'overload')) {
                    $exception = new \Exception('Gemini image generation API model overloaded: '.$errorMessage);

                    \Sentry\withScope(function (Scope $scope) use ($exception, $httpCode, $response, $prompt, $errorStatus): void {
                        $scope->setLevel(Severity::warning());
                        $scope->setTag('service', 'gemini');
                        $scope->setTag('error_type', 'model_overloaded');
                        $scope->setContext('gemini_api', [
                            'http_code' => $httpCode,
                            'status' => $errorStatus,
                            'response' => $response,
                            'prompt_length' => strlen($prompt),
                        ]);
                        \Sentry\captureException($exception);
                    });

                    return null;
                }

                throw new \Exception($errorMessage);
            }

            throw new \Exception('Gemini image generation API request failed with status code: '.$httpCode);
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            \Log::error('Failed to parse Gemini image generation API response: '.$response);
            throw new \Exception('Invalid JSON response from Gemini image generation API');
        }

        $prediction = $data['predictions'][0] ?? null;
        if ($prediction && isset($prediction['raiFilteredReason'])) {
            \Log::warning('Imagen image filtered by safety: '.$prediction['raiFilteredReason']);

            throw new ContentModerationException($prediction['raiFilteredReason']);
        }

        $imageData = $prediction['bytesBase64Encoded'] ?? null;
        if ($imageData) {
            return base64_decode($imageData);
        }

        \Log::error('No image data in Imagen response: '.json_encode($data));

        return null;
    }

    public static function generateEventFlyer(Event $event, ?string $styleInstructions = null, ?Role $role = null, ?string $customPrompt = null): ?string
    {
        if ($customPrompt) {
            return OpenAIUtils::sendImageGenerationRequest($customPrompt);
        }

        $referenceRole = $role ?: $event->roles->first();
        $styleDescription = $referenceRole ? self::buildStyleContext($referenceRole) : null;

        $prompt = self::buildFlyerPrompt($event, $styleInstructions, $styleDescription, $referenceRole);

        return OpenAIUtils::sendImageGenerationRequest($prompt);
    }

    public static function buildFlyerPrompt(Event $event, ?string $styleInstructions, ?string $profileStyleDescription = null, ?Role $referenceRole = null): string
    {
        $config = config('ai_prompts.event_flyer');

        $prompt = str_replace(':event_name', $event->name, $config['intro']);

        if ($event->starts_at) {
            $startDt = $event->getStartDateTime(null, true);
            if ($event->is_multi_day) {
                $endDt = $startDt->copy()->addMinutes($event->durationInMinutes());
                if ($startDt->year !== $endDt->year) {
                    $prompt .= 'Date: '.$startDt->format('F j, Y').' - '.$endDt->format('F j, Y')."\n";
                } elseif ($startDt->month !== $endDt->month) {
                    $prompt .= 'Date: '.$startDt->format('F j').' - '.$endDt->format('F j, Y')."\n";
                } else {
                    $prompt .= 'Date: '.$startDt->format('F j').' - '.$endDt->format('j, Y')."\n";
                }
            } else {
                $prompt .= 'Date: '.$startDt->format('l, F j, Y')."\n";
            }
            $prompt .= 'Time: '.$startDt->format('g:i A')."\n";
        }

        if ($event->duration) {
            $prompt .= "Duration: {$event->duration} hours\n";
        }

        $hasVenue = (bool) $event->venue;
        if ($hasVenue) {
            if ($event->venue->hasOwnName()) {
                $prompt .= "Venue name: {$event->venue->name}\n";
            }
            $venueAddress = $event->venue->shortAddress();
            if ($venueAddress) {
                $prompt .= "Venue address: {$venueAddress}\n";
            }
        }

        if ($event->short_description) {
            $prompt .= "Description: {$event->short_description}\n";
        }

        $categoryName = $event->resolveCategoryName();
        if ($categoryName) {
            $prompt .= "Category: {$categoryName}\n";
        }

        $performers = $event->roles->filter(fn ($r) => $r->type === 'talent');
        if ($referenceRole && $referenceRole->type === 'talent' && ! $performers->contains('id', $referenceRole->id)) {
            $performers = $performers->push($referenceRole);
        }
        if ($performers->isNotEmpty()) {
            $performerNames = $performers->pluck('name')->implode(', ');
            $prompt .= "Performers: {$performerNames}\n";
        }

        $ticket = $event->tickets->first();
        if ($ticket && $ticket->price > 0) {
            $prompt .= 'Ticket price: '.MoneyUtils::format($ticket->price, $event->ticket_currency_code)."\n";
        } else {
            $prompt .= "Do not show a price on the flyer.\n";
        }

        $prompt .= $hasVenue ? $config['layout_with_venue'] : $config['layout_without_venue'];
        $prompt .= str_replace(':category_hint', $categoryName ? " ({$categoryName})" : '', $config['design']);
        if ($hasVenue) {
            $prompt .= $config['venue_directive'];
        }

        if ($profileStyleDescription) {
            $prompt .= str_replace(':style_description', $profileStyleDescription, $config['style_reference']);
        }

        if ($styleInstructions) {
            $prompt .= str_replace(':instructions', $styleInstructions, $config['style_instructions']);
        }

        return $prompt;
    }

    public static function buildStyleContext(Role $role): ?string
    {
        $parts = [];
        if ($role->accent_color) {
            $parts[] = "Accent color: {$role->accent_color}";
        }
        if ($role->font_family) {
            $parts[] = "Font family: {$role->font_family}";
        }

        return ! empty($parts) ? implode('. ', $parts).'.' : null;
    }

    public static function generateScheduleStyle(Role $role, array $elements, ?string $styleInstructions, array $currentValues, ?string $customPrompt = null): array
    {
        $results = [];
        $textElements = array_intersect($elements, ['accent_color', 'font']);
        $imageElements = array_intersect($elements, ['profile_image', 'header_image', 'background_image']);

        // ?? '': the image prompt builders take a string, and the accessor reads a cleared or
        // malformed accent as null.
        $accentColor = $currentValues['accent_color'] ?? $role->accent_color ?? '';

        // Step 1: Generate text-based style (accent color, font) via single prompt
        if (! empty($textElements)) {
            try {
                $textResults = self::generateStyleText($role, $textElements, $styleInstructions, $currentValues, $customPrompt);
                if ($textResults) {
                    $results = array_merge($results, $textResults);
                    if (isset($textResults['accent_color'])) {
                        $accentColor = $textResults['accent_color'];
                    }
                }
            } catch (\Exception $e) {
                \Log::error('AI style text generation failed: '.$e->getMessage(), ['role_id' => $role->id]);
                $results['text_error'] = true;
            }
        }

        // Step 2: Generate images in parallel, passing accent color for cohesive results
        if (! empty($imageElements)) {
            $profileStyleDescription = null;
            if (! in_array('profile_image', $imageElements)) {
                $profileStyleDescription = self::buildStyleContext($role);
            }

            try {
                $imageRequests = [];
                foreach ($imageElements as $element) {
                    if ($element === 'profile_image') {
                        $prompt = self::buildProfileImagePrompt($role, $accentColor, $styleInstructions);
                        $imageRequests[$element] = OpenAIUtils::prepareImageGenerationRequest($prompt, '1:1');
                    } elseif ($element === 'header_image') {
                        $prompt = self::buildHeaderImagePrompt($role, $accentColor, $styleInstructions, $profileStyleDescription);
                        $imageRequests[$element] = OpenAIUtils::prepareImageGenerationRequest($prompt, '16:9');
                    } elseif ($element === 'background_image') {
                        $prompt = self::buildBackgroundImagePrompt($role, $accentColor, $styleInstructions, $profileStyleDescription);
                        $imageRequests[$element] = OpenAIUtils::prepareImageGenerationRequest($prompt, '16:9');
                    }
                }

                $imageResponses = OpenAIUtils::executeParallelImageRequests($imageRequests);

                foreach ($imageResponses as $element => $imageData) {
                    if ($imageData) {
                        $prefix = str_replace('_image', '_', $element);
                        $filename = ImageUtils::saveImageData($imageData, 'generated_style.png', $prefix);
                        $results[$element] = $filename;
                    } else {
                        $results['image_error'] = true;
                    }
                }
            } catch (\Exception $e) {
                \Log::error('AI style image generation failed: '.$e->getMessage(), ['role_id' => $role->id]);
                $results['image_error'] = true;
            }
        }

        return $results;
    }

    public static function buildScheduleDetailsPrompt(string $name, string $type, ?string $shortDescription, array $elements, ?string $description = null): string
    {
        $config = config('ai_prompts.schedule_details');
        $scheduleType = $type === 'talent' ? 'talent' : ($type === 'venue' ? 'venue' : 'curator');

        $prompt = str_replace(
            [':name', ':schedule_type', ':short_description'],
            [$name, $scheduleType, $shortDescription ?: 'none'],
            $config['base']
        );
        $prompt .= "\n";

        if (in_array('description', $elements) && ! empty($description)) {
            $prompt .= str_replace(':description', $description, $config['existing_description_line'])."\n";
        }

        $prompt .= $config['return_instruction'];

        if (in_array('short_description', $elements)) {
            $prompt .= $config['elements']['short_description'];
        }

        if (in_array('description', $elements)) {
            if (! empty($description)) {
                $prompt .= $config['elements']['description_existing'];
            } else {
                $prompt .= $config['elements']['description_new'];
            }
        }

        if (in_array('short_description', $elements) && in_array('description', $elements) && empty($shortDescription)) {
            $prompt .= $config['short_description_first'];
        }

        return $prompt;
    }

    public static function generateScheduleDetails(string $name, string $type, ?string $shortDescription, array $elements, ?string $description = null, ?string $customPrompt = null, ?string $additionalInstructions = null): ?array
    {
        if ($customPrompt) {
            $prompt = $customPrompt;
        } else {
            $prompt = self::buildScheduleDetailsPrompt($name, $type, $shortDescription, $elements, $description);
        }

        if ($additionalInstructions) {
            $prompt .= "\n\nAdditional instructions: {$additionalInstructions}";
        }

        $data = self::sendRequest($prompt);

        if ($data === null || empty($data)) {
            return null;
        }

        $result = is_array($data) && isset($data[0]) ? $data[0] : $data;
        $output = [];

        if (in_array('short_description', $elements) && isset($result['short_description'])) {
            $output['short_description'] = substr($result['short_description'], 0, 200);
        }

        if (in_array('description', $elements) && isset($result['description'])) {
            $output['description'] = $result['description'];
        }

        return ! empty($output) ? $output : null;
    }

    public static function buildEventDetailsPrompt(string $name, ?string $shortDescription, string $scheduleName, string $scheduleType, array $elements, ?string $description = null): string
    {
        $config = config('ai_prompts.event_details');
        $type = $scheduleType === 'talent' ? 'talent' : ($scheduleType === 'venue' ? 'venue' : 'curator');

        $prompt = str_replace(
            [':event_name', ':schedule_name', ':schedule_type', ':short_description'],
            [$name, $scheduleName, $type, $shortDescription ?: 'none'],
            $config['base']
        );
        $prompt .= "\n";

        if (in_array('description', $elements) && ! empty($description)) {
            $prompt .= str_replace(':description', $description, $config['existing_description_line'])."\n";
        }

        $prompt .= $config['return_instruction'];

        if (in_array('category_id', $elements)) {
            $prompt .= $config['elements']['category_id'];
        }

        if (in_array('short_description', $elements)) {
            $prompt .= $config['elements']['short_description'];
        }

        if (in_array('description', $elements)) {
            if (! empty($description)) {
                $prompt .= $config['elements']['description_existing'];
            } else {
                $prompt .= $config['elements']['description_new'];
            }
        }

        if (in_array('short_description', $elements) && in_array('description', $elements) && empty($shortDescription)) {
            $prompt .= $config['short_description_first'];
        }

        return $prompt;
    }

    public static function generateEventDetails(string $name, ?string $shortDescription, string $scheduleName, string $scheduleType, array $elements, ?string $description = null, ?string $customPrompt = null, ?string $additionalInstructions = null): ?array
    {
        if ($customPrompt) {
            $prompt = $customPrompt;
        } else {
            $prompt = self::buildEventDetailsPrompt($name, $shortDescription, $scheduleName, $scheduleType, $elements, $description);
        }

        if ($additionalInstructions) {
            $prompt .= "\n\nAdditional instructions: {$additionalInstructions}";
        }

        $data = self::sendRequest($prompt);

        if ($data === null || empty($data)) {
            return null;
        }

        $result = is_array($data) && isset($data[0]) ? $data[0] : $data;
        $output = [];

        if (in_array('category_id', $elements) && isset($result['category_id'])) {
            $categoryId = (int) $result['category_id'];
            if ($categoryId >= 1 && $categoryId <= 12) {
                $output['category_id'] = $categoryId;
            }
        }

        if (in_array('short_description', $elements) && isset($result['short_description'])) {
            $output['short_description'] = substr($result['short_description'], 0, 200);
        }

        if (in_array('description', $elements) && isset($result['description'])) {
            $output['description'] = $result['description'];
        }

        return ! empty($output) ? $output : null;
    }

    public static function buildScheduleStylePrompt(Role $role, array $elements, ?string $styleInstructions, array $currentValues): string
    {
        $config = config('ai_prompts.schedule_style');
        $scheduleType = $role->type === 'talent' ? 'talent' : ($role->type === 'venue' ? 'venue' : 'curator');

        $prompt = str_replace([':name', ':schedule_type'], [$role->name, $scheduleType], $config['base']);

        if ($role->short_description) {
            $prompt .= str_replace(':description', substr($role->short_description, 0, 300), $config['description_line']);
        }

        $categories = $role->events()->wherePivot('is_accepted', true)->pluck('category_id')->filter()->unique()->values();
        if ($categories->isNotEmpty()) {
            $categoryNames = $categories->map(fn ($id) => $role->getCategoryName((int) $id))->filter()->implode(', ');
            if ($categoryNames) {
                $prompt .= str_replace(':categories', $categoryNames, $config['categories_line']);
            }
        }

        if (! in_array('accent_color', $elements) && ! empty($currentValues['accent_color'])) {
            $prompt .= str_replace(':accent_color', $currentValues['accent_color'], $config['existing_accent_color']);
        }
        if (! in_array('font', $elements) && ! empty($currentValues['font_family'])) {
            $prompt .= str_replace(':font_family', $currentValues['font_family'], $config['existing_font']);
        }

        $prompt .= $config['return_instruction'];

        if (in_array('accent_color', $elements)) {
            $prompt .= $config['elements']['accent_color'];
        }

        if (in_array('font', $elements)) {
            $fonts = json_decode(file_get_contents(base_path('storage/fonts.json')));
            $fontNames = array_map(fn ($f) => $f->value, $fonts);
            $prompt .= str_replace(':font_list', implode(', ', $fontNames), $config['elements']['font_family']);
        }

        if ($styleInstructions) {
            $prompt .= str_replace(':instructions', $styleInstructions, $config['style_preferences']);
        }

        return $prompt;
    }

    private static function generateStyleText(Role $role, array $elements, ?string $styleInstructions, array $currentValues, ?string $customPrompt = null): ?array
    {
        $prompt = $customPrompt ?: self::buildScheduleStylePrompt($role, $elements, $styleInstructions, $currentValues);

        // Read fonts for validation
        $fonts = in_array('font', $elements) ? json_decode(file_get_contents(base_path('storage/fonts.json'))) : null;

        $data = self::sendRequest($prompt);

        if ($data === null || empty($data)) {
            return null;
        }

        $result = is_array($data) && isset($data[0]) ? $data[0] : $data;
        $output = [];

        if (in_array('accent_color', $elements) && isset($result['accent_color'])) {
            $color = $result['accent_color'];
            if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                $output['accent_color'] = $color;
            }
        }

        if ($fonts && isset($result['font_family'])) {
            $validFonts = array_map(fn ($f) => $f->value, $fonts);
            if (in_array($result['font_family'], $validFonts)) {
                $output['font_family'] = $result['font_family'];
            }
        }

        return ! empty($output) ? $output : null;
    }

    private static function getVisualDirection(Role $role): array
    {
        $typeMoods = [
            'talent' => [
                'mood' => 'energetic and dynamic',
                'motifs' => 'sound waves, stage lighting rays, rhythmic pulse lines',
            ],
            'venue' => [
                'mood' => 'welcoming and atmospheric',
                'motifs' => 'architectural arches, ambient light glows, structural lines',
            ],
            'curator' => [
                'mood' => 'connected and curated',
                'motifs' => 'interconnected nodes, constellation patterns, mosaic tiles',
            ],
        ];

        $categoryAccents = [
            1 => 'brush strokes, gallery frames',             // Art & Culture
            2 => 'handshake silhouettes, network graphs',     // Business Networking
            3 => 'interlocking circles, gathering shapes',    // Community
            4 => 'equalizer bars, spotlight beams',           // Concerts
            5 => 'open book outlines, lightbulb shapes',      // Education
            6 => 'steam wisps, glass outlines',               // Food & Drink
            7 => 'heartbeat lines, radial energy rings',      // Health & Fitness
            8 => 'confetti bursts, strobe streaks',           // Parties & Festivals
            9 => 'rising arrows, spiral growth paths',        // Personal Growth
            10 => 'chevron stripes, motion trails',           // Sports
            11 => 'mandala rings, soft radiance halos',       // Spirituality
            12 => 'circuit traces, pixel grids',              // Tech
        ];

        $scheduleType = $role->type === 'talent' ? 'talent' : ($role->type === 'venue' ? 'venue' : 'curator');
        $typeInfo = $typeMoods[$scheduleType];

        $categories = $role->events()->wherePivot('is_accepted', true)->pluck('category_id')->filter()->unique()->values();
        $categoryNames = [];
        $accents = [];
        foreach ($categories as $id) {
            $name = $role->getCategoryName((int) $id);
            if ($name) {
                $categoryNames[] = $name;
            }
            if (isset($categoryAccents[$id])) {
                $accents[] = $categoryAccents[$id];
            }
        }

        return [
            'type' => $scheduleType,
            'mood' => $typeInfo['mood'],
            'motifs' => $typeInfo['motifs'],
            'categoryNames' => $categoryNames,
            'accents' => $accents,
            'description' => $role->short_description ? substr($role->short_description, 0, 200) : null,
        ];
    }

    public static function buildProfileImagePrompt(Role $role, string $accentColor, ?string $styleInstructions): string
    {
        $config = config('ai_prompts.profile_image');
        $v = self::getVisualDirection($role);

        $prompt = str_replace([':type', ':name'], [$v['type'], $role->name], $config['intro']);

        if ($v['description']) {
            $prompt .= str_replace(':description', $v['description'], $config['description']);
        }

        $prompt .= str_replace([':mood', ':motifs'], [$v['mood'], $v['motifs']], $config['body']);

        if (! empty($v['accents'])) {
            $prompt .= str_replace(':accents', implode(', ', $v['accents']), $config['accents']);
        }

        $prompt .= str_replace(':accent_color', $accentColor, $config['color']);
        $prompt .= $config['constraints'];

        if ($styleInstructions) {
            $prompt .= str_replace(':instructions', $styleInstructions, $config['style_preferences']);
        }

        return $prompt;
    }

    public static function buildHeaderImagePrompt(Role $role, string $accentColor, ?string $styleInstructions, ?string $profileStyleDescription = null): string
    {
        $config = config('ai_prompts.header_image');
        $v = self::getVisualDirection($role);

        $prompt = str_replace([':type', ':name'], [$v['type'], $role->name], $config['intro']);

        if ($v['description']) {
            $prompt .= str_replace(':description', $v['description'], $config['description']);
        }

        $prompt .= str_replace([':mood', ':motifs'], [$v['mood'], $v['motifs']], $config['body']);

        if (! empty($v['accents'])) {
            $prompt .= str_replace(':accents', implode(', ', $v['accents']), $config['accents']);
        }

        $prompt .= str_replace(':accent_color', $accentColor, $config['color']);

        if ($profileStyleDescription) {
            $prompt .= str_replace(':style_description', $profileStyleDescription, $config['style_reference']);
        }

        $prompt .= $config['constraints'];

        if ($styleInstructions) {
            $prompt .= str_replace(':instructions', $styleInstructions, $config['style_preferences']);
        }

        return $prompt;
    }

    public static function buildBackgroundImagePrompt(Role $role, string $accentColor, ?string $styleInstructions, ?string $profileStyleDescription = null): string
    {
        $config = config('ai_prompts.background_image');
        $v = self::getVisualDirection($role);

        $prompt = str_replace([':type', ':name'], [$v['type'], $role->name], $config['intro']);
        $prompt .= str_replace(':accent_color', $accentColor, $config['body']);

        if (! empty($v['motifs'])) {
            $prompt .= str_replace(':motifs', $v['motifs'], $config['motifs']);
        }

        if ($profileStyleDescription) {
            $prompt .= str_replace(':style_description', $profileStyleDescription, $config['style_reference']);
        }

        $prompt .= $config['constraints'];

        if ($styleInstructions) {
            $prompt .= str_replace(':instructions', $styleInstructions, $config['style_preferences']);
        }

        return $prompt;
    }

    public static function prepareImageGenerationRequest(string $prompt, string $aspectRatio = '3:4'): array
    {
        $model = config('services.google.gemini_image_model', 'imagen-4.0-generate-001');

        if (config('app.is_testing')) {
            \Log::info('AI request', ['provider' => 'gemini', 'model' => $model, 'type' => 'image']);
        }

        $apiKey = config('services.google.gemini_key');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict";

        $data = [
            'instances' => [
                ['prompt' => $prompt],
            ],
            'parameters' => [
                'sampleCount' => 1,
                'aspectRatio' => $aspectRatio,
                'personGeneration' => 'allow_adult',
                'includeRaiReason' => true,
                'sampleImageSize' => '2K',
                'outputOptions' => [
                    'mimeType' => 'image/jpeg',
                    'compressionQuality' => 90,
                ],
            ],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: '.$apiKey],
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_TIMEOUT => 60,
        ]);

        return [$ch, $prompt];
    }

    public static function processImageGenerationResponse(string $response, int $httpCode, string $prompt): ?string
    {
        if ($httpCode !== 200) {
            \Log::error('Gemini image generation API error response: '.$response);

            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error']['message'])) {
                $errorMessage = $errorData['error']['message'];
                $errorStatus = $errorData['error']['status'] ?? null;

                if (str_contains($errorMessage, 'quota') || str_contains($errorMessage, 'Quota exceeded')) {
                    \Log::error('Gemini image generation API quota exceeded: '.$errorMessage);

                    return null;
                }

                if ($httpCode === 503 ||
                    $errorStatus === 'UNAVAILABLE' ||
                    str_contains(strtolower($errorMessage), 'overloaded') ||
                    str_contains(strtolower($errorMessage), 'overload')) {
                    \Log::error('Gemini image generation API model overloaded: '.$errorMessage);

                    return null;
                }
            }

            return null;
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            \Log::error('Failed to parse Gemini image generation API response: '.$response);

            return null;
        }

        $prediction = $data['predictions'][0] ?? null;
        if ($prediction && isset($prediction['raiFilteredReason'])) {
            \Log::warning('Imagen image filtered by safety: '.$prediction['raiFilteredReason']);

            throw new ContentModerationException($prediction['raiFilteredReason']);
        }

        $imageData = $prediction['bytesBase64Encoded'] ?? null;
        if ($imageData) {
            return base64_decode($imageData);
        }

        \Log::error('No image data in Imagen response: '.json_encode($data));

        return null;
    }

    public static function executeParallelImageRequests(array $requests): array
    {
        $mh = curl_multi_init();
        $handles = [];

        foreach ($requests as $key => [$ch, $prompt]) {
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = ['ch' => $ch, 'prompt' => $prompt];
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh);
            }
        } while ($running > 0);

        $results = [];
        foreach ($handles as $key => ['ch' => $ch, 'prompt' => $prompt]) {
            $response = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            try {
                $results[$key] = self::processImageGenerationResponse($response, $httpCode, $prompt);
            } catch (\Exception $e) {
                \Log::error('Gemini parallel image generation failed for '.$key.': '.$e->getMessage());
                $results[$key] = null;
            }
        }

        curl_multi_close($mh);

        return $results;
    }

    public static function generateScheduleProfileImage(Role $role, string $accentColor, ?string $styleInstructions): ?string
    {
        $prompt = self::buildProfileImagePrompt($role, $accentColor, $styleInstructions);

        return OpenAIUtils::sendImageGenerationRequest($prompt, '1:1');
    }

    public static function generateScheduleHeaderImage(Role $role, string $accentColor, ?string $styleInstructions): ?string
    {
        $profileStyleDescription = self::buildStyleContext($role);
        $prompt = self::buildHeaderImagePrompt($role, $accentColor, $styleInstructions, $profileStyleDescription);

        return OpenAIUtils::sendImageGenerationRequest($prompt, '16:9');
    }

    public static function generateScheduleBackgroundImage(Role $role, string $accentColor, ?string $styleInstructions): ?string
    {
        $profileStyleDescription = self::buildStyleContext($role);
        $prompt = self::buildBackgroundImagePrompt($role, $accentColor, $styleInstructions, $profileStyleDescription);

        return OpenAIUtils::sendImageGenerationRequest($prompt, '16:9');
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
