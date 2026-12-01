<?php

namespace App\Services\Ai;

use App\Exceptions\ContentModerationException;
use App\Models\Event;
use App\Models\Role;
use App\Services\Schedules\ScheduleAddress;
use App\Services\Schedules\ScheduleCategories;
use App\Utils\MoneyUtils;
use App\Utils\OpenAIUtils;
use App\View\Events\EventCategory;
use Sentry\Severity;
use Sentry\State\Scope;

/**
 * Pictures drawn by the image model: an event's flyer and a schedule's profile image, header and
 * background, their prompts, and the image requests (one at a time or several in parallel).
 */
final class ImageGenerator
{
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
            $venueAddress = (new ScheduleAddress($event->venue))->shortAddress();
            if ($venueAddress) {
                $prompt .= "Venue address: {$venueAddress}\n";
            }
        }

        if ($event->short_description) {
            $prompt .= "Description: {$event->short_description}\n";
        }

        $categoryName = (new EventCategory($event))->resolveCategoryName();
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
            $name = (new ScheduleCategories($role))->getCategoryName((int) $id);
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
}
