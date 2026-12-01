<?php

namespace App\Services\Ai;

/**
 * A schedule's and an event's words written by the text model: the description, the short
 * description and the other details the owner asks it to fill in.
 */
final class DetailsWriter
{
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

        $data = GeminiClient::sendRequest($prompt);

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

        $data = GeminiClient::sendRequest($prompt);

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
}
