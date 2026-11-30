<?php

namespace App\Http\Controllers;

use App\Exceptions\ContentModerationException;
use App\Models\Role;
use App\Services\UsageTrackingService;
use App\Utils\AiImageIssuance;
use App\Utils\GeminiUtils;
use App\Utils\ImageUtils;
use App\Utils\OpenAIUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The AI style and details of a schedule, and of a new one before it is saved: the prompts, the
 * generators and the image polls. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md,
 * S2.6).
 */
class RoleAiController extends Controller
{
    public function generateStyle(Request $request, $subdomain)
    {
        set_time_limit(300);

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $imageElements = array_intersect($request->input('elements', []), ['profile_image', 'header_image', 'background_image']);
        $textElements = array_diff($request->input('elements', []), $imageElements);

        if (! empty($textElements) && ! $role->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => $role->aiContentDailyLimit()])], 422);
        }

        if (! empty($imageElements) && ! $role->canGenerateAiImage()) {
            return response()->json(['error' => __('messages.ai_daily_limit_reached', ['limit' => $role->aiImageDailyLimit()])], 422);
        }

        if (! empty($imageElements) && ! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $request->validate([
            'style_instructions' => 'nullable|string|max:500',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:profile_image,header_image,accent_color,font,background_image',
            'custom_prompt' => 'nullable|string|max:5000',
            'save_instructions' => 'nullable|boolean',
        ]);

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        try {
            $results = GeminiUtils::generateScheduleStyle(
                $role,
                $request->input('elements'),
                $request->input('style_instructions'),
                $currentValues,
                $request->input('custom_prompt')
            );

            if (empty($results) || (isset($results['text_error']) && isset($results['image_error']) && count($results) === 2)) {
                return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_STYLE, $role->id);

            // Track image generations separately for daily limit enforcement
            if (! empty($imageElements) && (isset($results['profile_image']) || isset($results['header_image']) || isset($results['background_image']))) {
                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE, $role->id);
            }

            if ($request->input('save_instructions')) {
                $role->update(['ai_style_instructions' => $request->input('style_instructions', '')]);
            }

            // Build full URLs for generated images
            $response = ['success' => true];

            foreach (['profile_image', 'header_image', 'background_image'] as $imageField) {
                if (isset($results[$imageField])) {
                    $filename = $results[$imageField];

                    // So update() stores this name for this schedule, and no other name.
                    AiImageIssuance::record($filename, $role->id, auth()->id());

                    if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                        $response[$imageField.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                    } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                        $response[$imageField.'_url'] = url('/storage/'.$filename);
                    } else {
                        $response[$imageField.'_url'] = $filename;
                    }
                    $response[$imageField.'_filename'] = $filename;
                }
            }

            if (isset($results['accent_color'])) {
                $response['accent_color'] = $results['accent_color'];
            }
            if (isset($results['font_family'])) {
                $response['font_family'] = $results['font_family'];
            }
            if (isset($results['image_error'])) {
                $response['image_error'] = true;
            }
            if (isset($results['text_error'])) {
                $response['text_error'] = true;
            }

            return response()->json($response);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI style generation failed: '.$e->getMessage(), ['role_id' => $role->id]);

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        }
    }

    public function getStylePrompt(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'present|array',
            'elements.*' => 'in:accent_color,font,profile_image,header_image,background_image',
        ]);

        $allElements = $request->input('elements');
        $textElements = array_values(array_filter($allElements, fn ($el) => ! in_array($el, ['profile_image', 'header_image', 'background_image'])));
        $imageElements = array_values(array_filter($allElements, fn ($el) => in_array($el, ['profile_image', 'header_image', 'background_image'])));

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        $prompt = GeminiUtils::buildScheduleStylePrompt(
            $role,
            $textElements,
            $request->input('style_instructions'),
            $currentValues
        );

        $imagePrompts = [];
        $accentColor = $request->input('accent_color', '#4E81FA');
        $styleInstructions = $request->input('style_instructions');

        foreach ($imageElements as $imageEl) {
            if ($imageEl === 'profile_image') {
                $imagePrompts['profile_image'] = GeminiUtils::buildProfileImagePrompt($role, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'header_image') {
                $imagePrompts['header_image'] = GeminiUtils::buildHeaderImagePrompt($role, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'background_image') {
                $imagePrompts['background_image'] = GeminiUtils::buildBackgroundImagePrompt($role, $accentColor, $styleInstructions);
            }
        }

        return response()->json(['success' => true, 'prompt' => $prompt, 'image_prompts' => $imagePrompts]);
    }

    public function getStylePromptNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'elements' => 'present|array',
            'elements.*' => 'in:accent_color,font,profile_image,header_image,background_image',
        ]);

        $tempRole = new Role;
        $tempRole->name = $request->input('name');
        $tempRole->type = $request->input('type');
        $tempRole->short_description = $request->input('short_description');

        $allElements = $request->input('elements');
        $textElements = array_values(array_filter($allElements, fn ($el) => ! in_array($el, ['profile_image', 'header_image', 'background_image'])));
        $imageElements = array_values(array_filter($allElements, fn ($el) => in_array($el, ['profile_image', 'header_image', 'background_image'])));

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        $prompt = GeminiUtils::buildScheduleStylePrompt(
            $tempRole,
            $textElements,
            $request->input('style_instructions'),
            $currentValues
        );

        $imagePrompts = [];
        $accentColor = $request->input('accent_color', '#4E81FA');
        $styleInstructions = $request->input('style_instructions');

        foreach ($imageElements as $imageEl) {
            if ($imageEl === 'profile_image') {
                $imagePrompts['profile_image'] = GeminiUtils::buildProfileImagePrompt($tempRole, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'header_image') {
                $imagePrompts['header_image'] = GeminiUtils::buildHeaderImagePrompt($tempRole, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'background_image') {
                $imagePrompts['background_image'] = GeminiUtils::buildBackgroundImagePrompt($tempRole, $accentColor, $styleInstructions);
            }
        }

        return response()->json(['success' => true, 'prompt' => $prompt, 'image_prompts' => $imagePrompts]);
    }

    public function getScheduleDetailsPrompt(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
            'name' => 'required|string',
        ]);

        $prompt = GeminiUtils::buildScheduleDetailsPrompt(
            $request->input('name'),
            $request->input('type') ?: $role->type,
            $request->input('short_description'),
            $request->input('elements'),
            $request->input('description')
        );

        return response()->json(['success' => true, 'prompt' => $prompt]);
    }

    public function getScheduleDetailsPromptNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
        ]);

        $prompt = GeminiUtils::buildScheduleDetailsPrompt(
            $request->input('name'),
            $request->input('type', 'talent'),
            $request->input('short_description'),
            $request->input('elements'),
            $request->input('description')
        );

        return response()->json(['success' => true, 'prompt' => $prompt]);
    }

    public function generateStyleImage(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->canGenerateAiImage()) {
            return response()->json(['error' => __('messages.ai_daily_limit_reached', ['limit' => $role->aiImageDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'image_type' => 'required|in:profile_image,header_image,background_image',
            'accent_color' => 'required|string|max:7',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        $imageType = $request->input('image_type');
        $accentColor = $request->input('accent_color');
        $styleInstructions = $request->input('style_instructions');
        $customPrompt = $request->input('custom_prompt');

        if (! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $requestId = Str::uuid()->toString();
        Cache::put("ai_style_image_{$requestId}", ['status' => 'processing'], 300);

        $roleId = $role->id;
        $userId = auth()->id();

        dispatch(function () use ($requestId, $role, $imageType, $accentColor, $styleInstructions, $customPrompt, $roleId, $userId) {
            set_time_limit(120);

            try {
                if ($customPrompt) {
                    $aspectRatio = $imageType === 'profile_image' ? '1:1' : '16:9';
                    $imageData = OpenAIUtils::sendImageGenerationRequest($customPrompt, $aspectRatio);
                } elseif ($imageType === 'profile_image') {
                    $imageData = GeminiUtils::generateScheduleProfileImage($role, $accentColor, $styleInstructions);
                } elseif ($imageType === 'header_image') {
                    $imageData = GeminiUtils::generateScheduleHeaderImage($role, $accentColor, $styleInstructions);
                } else {
                    $imageData = GeminiUtils::generateScheduleBackgroundImage($role, $accentColor, $styleInstructions);
                }

                if (! $imageData) {
                    Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);

                    return;
                }

                $prefix = str_replace('_image', '_', $imageType);
                $filename = ImageUtils::saveImageData($imageData, 'generated_style.png', $prefix);

                // So update() stores this name for this schedule, and no other name.
                AiImageIssuance::record($filename, $roleId, $userId);

                $result = ['status' => 'completed', 'success' => true];
                if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $result[$imageType.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $result[$imageType.'_url'] = url('/storage/'.$filename);
                } else {
                    $result[$imageType.'_url'] = $filename;
                }
                $result[$imageType.'_filename'] = $filename;

                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE, $roleId);

                Cache::put("ai_style_image_{$requestId}", $result, 300);
            } catch (ContentModerationException $e) {
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed', 'error' => __('messages.ai_content_moderation_blocked')], 300);
            } catch (\Exception $e) {
                \Log::error('AI style image generation failed: '.$e->getMessage(), ['role_id' => $roleId]);
                report($e);
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollStyleImage($subdomain, $requestId)
    {
        if (! auth()->check() || ! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_style_image_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function generateStyleImageNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'image_type' => 'required|in:profile_image,header_image,background_image',
            'accent_color' => 'required|string|max:7',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        $tempRole = new Role;
        $tempRole->name = $request->input('name');
        $tempRole->type = $request->input('type');
        $tempRole->short_description = $request->input('short_description');

        $imageType = $request->input('image_type');
        $accentColor = $request->input('accent_color');
        $styleInstructions = $request->input('style_instructions');
        $customPrompt = $request->input('custom_prompt');

        if (! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $requestId = Str::uuid()->toString();
        Cache::put("ai_style_image_{$requestId}", ['status' => 'processing'], 300);

        dispatch(function () use ($requestId, $tempRole, $imageType, $accentColor, $styleInstructions, $customPrompt) {
            set_time_limit(120);

            try {
                if ($customPrompt) {
                    $aspectRatio = $imageType === 'profile_image' ? '1:1' : '16:9';
                    $imageData = OpenAIUtils::sendImageGenerationRequest($customPrompt, $aspectRatio);
                } elseif ($imageType === 'profile_image') {
                    $imageData = GeminiUtils::generateScheduleProfileImage($tempRole, $accentColor, $styleInstructions);
                } elseif ($imageType === 'header_image') {
                    $imageData = GeminiUtils::generateScheduleHeaderImage($tempRole, $accentColor, $styleInstructions);
                } else {
                    $imageData = GeminiUtils::generateScheduleBackgroundImage($tempRole, $accentColor, $styleInstructions);
                }

                if (! $imageData) {
                    Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);

                    return;
                }

                $prefix = str_replace('_image', '_', $imageType);
                $filename = ImageUtils::saveImageData($imageData, 'generated_style.png', $prefix);

                $result = ['status' => 'completed', 'success' => true];
                if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $result[$imageType.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $result[$imageType.'_url'] = url('/storage/'.$filename);
                } else {
                    $result[$imageType.'_url'] = $filename;
                }
                $result[$imageType.'_filename'] = $filename;

                Cache::put("ai_style_image_{$requestId}", $result, 300);
            } catch (ContentModerationException $e) {
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed', 'error' => __('messages.ai_content_moderation_blocked')], 300);
            } catch (\Exception $e) {
                \Log::error('AI style image generation failed: '.$e->getMessage());
                report($e);
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollStyleImageNew($requestId)
    {
        if (! auth()->check()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_style_image_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function generateScheduleDetails(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => $role->aiContentDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
            'name' => 'required|string',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
            'save_instructions' => 'nullable|boolean',
        ]);

        try {
            $results = GeminiUtils::generateScheduleDetails(
                $request->input('name'),
                $request->input('type') ?: $role->type,
                $request->input('short_description'),
                $request->input('elements'),
                $request->input('description'),
                $request->input('custom_prompt'),
                $request->input('style_instructions')
            );

            if (empty($results)) {
                return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_SCHEDULE_DETAILS, $role->id);

            if ($request->input('save_instructions')) {
                $role->update(['ai_content_instructions' => $request->input('style_instructions', '')]);
            }

            return response()->json(array_merge(['success' => true], $results));
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI schedule details generation failed: '.$e->getMessage(), ['role_id' => $role->id]);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        }
    }

    public function generateStyleNew(Request $request)
    {
        set_time_limit(300);

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $imageElements = array_intersect($request->input('elements', []), ['profile_image', 'header_image', 'background_image']);
        if (! empty($imageElements) && ! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'style_instructions' => 'nullable|string|max:500',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:profile_image,header_image,accent_color,font,background_image',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        $tempRole = new Role;
        $tempRole->name = $request->input('name');
        $tempRole->type = $request->input('type');
        $tempRole->short_description = $request->input('short_description');
        $tempRole->accent_color = $request->input('accent_color', '#007bff');

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        try {
            $results = GeminiUtils::generateScheduleStyle(
                $tempRole,
                $request->input('elements'),
                $request->input('style_instructions'),
                $currentValues,
                $request->input('custom_prompt')
            );

            if (empty($results) || (isset($results['text_error']) && isset($results['image_error']) && count($results) === 2)) {
                return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
            }

            $response = ['success' => true];

            foreach (['profile_image', 'header_image', 'background_image'] as $imageField) {
                if (isset($results[$imageField])) {
                    $filename = $results[$imageField];
                    if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                        $response[$imageField.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                    } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                        $response[$imageField.'_url'] = url('/storage/'.$filename);
                    } else {
                        $response[$imageField.'_url'] = $filename;
                    }
                    $response[$imageField.'_filename'] = $filename;
                }
            }

            if (isset($results['accent_color'])) {
                $response['accent_color'] = $results['accent_color'];
            }
            if (isset($results['font_family'])) {
                $response['font_family'] = $results['font_family'];
            }
            if (isset($results['image_error'])) {
                $response['image_error'] = true;
            }
            if (isset($results['text_error'])) {
                $response['text_error'] = true;
            }

            return response()->json($response);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI style generation failed: '.$e->getMessage());

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        }
    }

    public function generateScheduleDetailsNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        try {
            $results = GeminiUtils::generateScheduleDetails(
                $request->input('name'),
                $request->input('type', 'talent'),
                $request->input('short_description'),
                $request->input('elements'),
                $request->input('description'),
                $request->input('custom_prompt'),
                $request->input('style_instructions')
            );

            if (empty($results)) {
                return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
            }

            return response()->json(array_merge(['success' => true], $results));
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI schedule details generation failed: '.$e->getMessage());

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        }
    }
}
