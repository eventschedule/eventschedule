<?php

namespace App\Services\Ai;

use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;
use App\Utils\ImageUtils;
use App\Utils\OpenAIUtils;

/**
 * A schedule's look suggested by AI: the accent colour and font from the text model, and the
 * profile image, header and background from the image model, drawn to match.
 */
final class ScheduleStyle
{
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
                $profileStyleDescription = ImageGenerator::buildStyleContext($role);
            }

            try {
                $imageRequests = [];
                foreach ($imageElements as $element) {
                    if ($element === 'profile_image') {
                        $prompt = ImageGenerator::buildProfileImagePrompt($role, $accentColor, $styleInstructions);
                        $imageRequests[$element] = OpenAIUtils::prepareImageGenerationRequest($prompt, '1:1');
                    } elseif ($element === 'header_image') {
                        $prompt = ImageGenerator::buildHeaderImagePrompt($role, $accentColor, $styleInstructions, $profileStyleDescription);
                        $imageRequests[$element] = OpenAIUtils::prepareImageGenerationRequest($prompt, '16:9');
                    } elseif ($element === 'background_image') {
                        $prompt = ImageGenerator::buildBackgroundImagePrompt($role, $accentColor, $styleInstructions, $profileStyleDescription);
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
            $categoryNames = $categories->map(fn ($id) => (new ScheduleCategories($role))->getCategoryName((int) $id))->filter()->implode(', ');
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

        $data = GeminiClient::sendRequest($prompt);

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
}
