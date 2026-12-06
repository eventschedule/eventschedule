<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\FaqWriter;
use App\Services\Schedules\ScheduleLimits;
use App\Utils\UrlUtils;
use App\View\Events\FaqEditor;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the event form's FAQ row asks for while it is open: the schedule's other events that have
 * questions ("Copy questions from ..."), one event's questions, and suggestions from the AI. All
 * three only read; nothing reaches an event until its form is saved.
 */
class EventFaqController extends Controller
{
    /** The schedule's own events with questions, newest first, for the picker. */
    public function sources(Request $request, string $subdomain): JsonResponse
    {
        if (! $request->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $except = $request->filled('except') ? Event::find(UrlUtils::decodeId((string) $request->input('except'))) : null;
        $tz = $role->timezone ?: config('app.timezone');

        $events = FaqEditor::sourceQuery($role, $except)->limit(100)->get(['events.id', 'events.name', 'events.starts_at']);

        return response()->json(['events' => $events->map(fn (Event $event) => [
            'hash' => UrlUtils::encodeId($event->id),
            'name' => $event->name,
            'date' => $event->starts_at ? Carbon::parse($event->starts_at, 'UTC')->setTimezone($tz)->translatedFormat('M j, Y') : '',
        ])->values()]);
    }

    /** One event's questions, to tick and copy into another. */
    public function faqs(Request $request, string $subdomain, string $hash): JsonResponse
    {
        if (! $request->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $event = Event::find(UrlUtils::decodeId($hash));

        if (! $event || $event->isAppointment() || ! $request->user()->canEditEvent($event)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        return response()->json(['faqs' => $event->faqs()->get(['question', 'answer'])->map(fn ($faq) => [
            'question' => $faq->question,
            'answer' => (string) $faq->answer,
        ])->values()]);
    }

    /** Questions the AI drafts from what the form holds now (Enterprise). */
    public function suggestions(Request $request, string $subdomain): JsonResponse
    {
        if (! $request->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise() || is_demo_mode() || (! config('services.google.gemini_key') && ! config('services.openai.api_key'))) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! (new ScheduleLimits($role))->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiContentDailyLimit()])], 422);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'short_description' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:10000',
            'venue' => 'nullable|string|max:500',
            'online' => 'nullable|boolean',
            'tickets' => 'nullable|boolean',
            'existing' => 'nullable|array|max:30',
            'existing.*' => 'nullable|string|max:255',
        ]);

        $language = config('app.supported_languages')[$role->language_code ?: 'en'] ?? 'english';

        try {
            $rows = FaqWriter::suggest([
                'name' => $data['name'],
                'short_description' => $data['short_description'] ?? null,
                'description' => $data['description'] ?? null,
                'venue' => $data['venue'] ?? null,
                'online' => (bool) ($data['online'] ?? false),
                'tickets' => (bool) ($data['tickets'] ?? false),
                'existing' => array_values(array_filter($data['existing'] ?? [], 'is_string')),
            ], $language);

            UsageTrackingService::track(UsageTrackingService::GEMINI_SUGGEST_EVENT_FAQS, $role->id);

            if (! $rows) {
                return response()->json(['error' => __('messages.faq_failed')], 500);
            }

            return response()->json(['faqs' => $rows]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.faq_failed')], 500);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['error' => __('messages.faq_failed')], 500);
        }
    }
}
