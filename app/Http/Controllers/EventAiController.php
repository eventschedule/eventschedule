<?php

namespace App\Http\Controllers;

use App\Exceptions\ContentModerationException;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\AiImageIssuance;
use App\Services\Ai\DetailsWriter;
use App\Services\Ai\ImageGenerator;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * What AI writes and draws for an event form: the flyer, its prompt, and the event's details.
 */
class EventAiController extends Controller
{
    public function generateFlyer(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! (new ScheduleLimits($role))->canGenerateAiImage()) {
            return response()->json(['error' => __('messages.ai_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiImageDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $request->validate([
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
            'name' => 'nullable|string',
            'starts_at' => 'nullable|string',
            'duration' => 'nullable|numeric',
            'short_description' => 'nullable|string',
            'category_id' => 'nullable|integer',
            'venue_name' => 'nullable|string',
            'venue_address1' => 'nullable|string',
            'venue_city' => 'nullable|string',
        ]);

        $eventId = UrlUtils::decodeId($request->input('event_id'));

        if ($eventId) {
            $event = Event::with(['roles', 'tickets'])->findOrFail($eventId);

            if ($request->user()->cannot('update', $event)) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
                return response()->json(['error' => __('messages.not_authorized')], 404);
            }
        } else {
            $event = $this->eventAsTyped($request);
        }

        $this->placeAsTyped($event, $request);

        $requestId = Str::uuid()->toString();
        Cache::put("ai_flyer_{$requestId}", ['status' => 'processing'], 300);

        $styleInstructions = $request->input('style_instructions');
        $customPrompt = $request->input('custom_prompt');
        $roleId = $role->id;
        $userId = auth()->id();

        dispatch(function () use ($requestId, $event, $styleInstructions, $role, $customPrompt, $eventId, $roleId, $userId, $subdomain) {
            set_time_limit(120); // @phpstan-ignore function.resultUnused (set_time_limit() lifts this request's time limit)

            try {
                $imageData = ImageGenerator::generateEventFlyer($event, $styleInstructions, $role, $customPrompt);

                if (! $imageData) {
                    \Log::warning('AI flyer generation returned no image data', [
                        'role_id' => $roleId,
                        'event_id' => $eventId,
                    ]);
                    Cache::put("ai_flyer_{$requestId}", ['status' => 'failed'], 300);

                    return;
                }

                $filename = ImageUtils::saveImageData($imageData, 'generated_flyer.png', 'flyer_');

                // Keyed to the schedule in the URL, which is the one SaveEvent checks
                // the posted ai_flyer_image against; the event may not exist yet.
                AiImageIssuance::record($filename, $roleId, $userId);

                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_FLYER, $roleId);

                $flyerUrl = StoredFiles::url($filename);

                $result = [
                    'status' => 'completed',
                    'success' => true,
                    'flyer_image_url' => $flyerUrl,
                    'delete_url' => route('event.delete_image', ['subdomain' => $subdomain]),
                ];

                $result['flyer_image_filename'] = $filename;

                Cache::put("ai_flyer_{$requestId}", $result, 300);
            } catch (ContentModerationException $e) {
                Cache::put("ai_flyer_{$requestId}", ['status' => 'failed', 'error' => __('messages.ai_content_moderation_blocked')], 300);
            } catch (\Exception $e) {
                \Log::error('AI flyer generation failed: '.$e->getMessage(), [
                    'role_id' => $roleId,
                    'event_id' => $eventId,
                    'exception' => get_class($e),
                ]);
                report($e);
                Cache::put("ai_flyer_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollFlyer($subdomain, $requestId)
    {
        if (! auth()->check() || ! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_flyer_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function getEventDetailsPrompt(Request $request, $subdomain)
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
            'elements.*' => 'in:category_id,short_description,description,flyer_image',
            'name' => 'required|string',
            'venue_name' => 'nullable|string',
            'venue_address1' => 'nullable|string',
            'venue_city' => 'nullable|string',
        ]);

        $elements = $request->input('elements');
        $textElements = array_values(array_filter($elements, fn ($el) => $el !== 'flyer_image'));

        $prompt = ! empty($textElements)
            ? DetailsWriter::buildEventDetailsPrompt(
                $request->input('name'),
                $request->input('short_description'),
                $request->input('schedule_name', $role->name),
                $request->input('schedule_type', $role->type),
                $textElements,
                $request->input('description')
            )
            : '';

        $response = ['success' => true, 'prompt' => $prompt];

        if (in_array('flyer_image', $elements)) {
            $event = $this->eventAsTyped($request);

            $this->placeAsTyped($event, $request);

            $styleDescription = ImageGenerator::buildStyleContext($role);
            $flyerPrompt = ImageGenerator::buildFlyerPrompt($event, $request->input('style_instructions'), $styleDescription, $role);
            $response['image_prompts'] = ['flyer_image' => $flyerPrompt];
        }

        return response()->json($response);
    }

    public function generateEventDetails(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! (new ScheduleLimits($role))->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiContentDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:category_id,short_description,description',
            'name' => 'required|string',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
            'save_instructions' => 'nullable|boolean',
        ]);

        $elements = $request->input('elements');

        try {
            $results = DetailsWriter::generateEventDetails(
                $request->input('name'),
                $request->input('short_description'),
                $request->input('schedule_name', $role->name),
                $request->input('schedule_type', $role->type),
                $elements,
                $request->input('description'),
                $request->input('custom_prompt'),
                $request->input('style_instructions')
            );

            if (empty($results)) {
                return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS, $role->id);

            if ($request->input('save_instructions')) {
                $role->update(['ai_content_instructions' => $request->input('style_instructions', '')]);
            }

            $results['success'] = true;

            return response()->json($results);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI event details generation failed: '.$e->getMessage(), ['role_id' => $role->id]);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        }
    }

    /** The event as the form has it, unsaved: what a flyer is drawn from before the first save. */
    private function eventAsTyped(Request $request): Event
    {
        $event = new Event;
        $event->name = $request->input('name');
        $event->starts_at = $request->input('starts_at');
        $event->duration = $request->input('duration');
        $event->short_description = $request->input('short_description');
        $event->category_id = $request->input('category_id');
        $event->setRelation('roles', collect([]));
        $event->setRelation('tickets', collect([]));

        return $event;
    }

    /** The place as the form has it, in place of the one the event is at. */
    private function placeAsTyped(Event $event, Request $request): void
    {
        if ($request->input('venue_name') || $request->input('venue_address1')) {
            $venueRole = new Role;
            $venueRole->type = 'venue';
            $venueRole->name = $request->input('venue_name', '');
            $venueRole->address1 = $request->input('venue_address1', '');
            $venueRole->city = $request->input('venue_city', '');
            $roles = $event->relationLoaded('roles') ? $event->roles->filter(fn ($r) => ! $r->isVenue()) : collect([]);
            $event->setRelation('roles', $roles->push($venueRole));
        }
    }
}
