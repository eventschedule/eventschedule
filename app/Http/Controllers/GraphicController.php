<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\ChangeGraphicHeader;
use App\Actions\Schedules\SaveGraphicSettings;
use App\Actions\Schedules\SaveGraphicSettingsRefused;
use App\Http\Requests\GraphicLineup;
use App\Models\Role;
use App\Queries\Events\GraphicEvents;
use App\Queries\Events\UpcomingEvents;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\CaptionWriter;
use App\Services\Graphics\EventGraphicGenerator;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Graphics\GraphicEmailService;
use App\Services\Graphics\GraphicLink;
use App\Services\Graphics\GraphicSettings;
use App\Services\Graphics\HeaderDesign;
use App\Services\Graphics\SavedGraphic;
use App\Services\GuestPages\ListWording;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Schedules\ScheduleMailServer;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use App\View\Schedules\GraphicChoices;
use App\View\Schedules\GraphicPage;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GraphicController extends Controller
{
    public function generateGraphic(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isActiveMember($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $layout = GraphicSettings::resolveLayout($request->get('layout', 'grid'));

        return view('graphic.show', GraphicPage::build($role, $layout, auth()->user()->isEditor($subdomain)));
    }

    /**
     * The graphic at its public address (GraphicLink): the stored picture and nothing else, so
     * nothing is drawn or queried per schedule inside a request anybody can make.
     */
    public function publicImage(string $key)
    {
        $image = GraphicLink::image($key);

        // Not to be kept by anything in between: the picture may arrive with the next hour.
        if ($image === null) {
            return response('', 404, ['Cache-Control' => 'no-store']);
        }

        return response($image, 200, [
            'Content-Type' => 'image/png',
            // Short, so a screen that asks again gets the next hour's picture. Expires is said
            // outright because Apache's mod_expires (public/.htaccess gives image/png a month)
            // adds its own to any image response, this one included, unless one is already there.
            'Cache-Control' => 'public, max-age=300',
            'Expires' => gmdate('D, d M Y H:i:s', time() + 300).' GMT',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function getSettings($subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        return response()->json([
            'settings' => $role->graphic_settings,
            'is_pro' => $role->isPro(),
            'is_enterprise' => $role->isEnterprise(),
        ]);
    }

    public function saveSettings(Request $request, $subdomain, SaveGraphicSettings $saveSettings)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $validated = $request->validate($this->settingsRules());

        $refused = $saveSettings->handle($role, $validated);

        if ($refused) {
            [$field, $message] = $refused->code === SaveGraphicSettingsRefused::SEND_DAYS_REQUIRED
                ? ['send_days', __('messages.send_days_required')]
                : ['recipient_emails', __('messages.email_required')];

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => [$field => [$message]],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => __('messages.settings_saved'),
            'settings' => $role->graphic_settings,
            'link_url' => GraphicLink::url($role),
            'link_ready' => GraphicLink::ready($role),
        ]);
    }

    /** What the page may send: a setting it leaves out keeps its stored value. */
    private function settingsRules(): array
    {
        return [
            'enabled' => 'boolean',
            'frequency' => 'in:daily,weekly,monthly',
            'ai_prompt' => 'nullable|string|max:2000',
            'ai_model' => 'nullable|string|max:50',
            'text_template' => 'nullable|string|max:2000',
            'layout' => 'in:grid,list,row',
            'send_day' => 'integer|min:0|max:31',
            'send_days' => 'array',
            'send_days.*' => 'integer|min:0|max:6',
            'send_hour' => 'integer|min:0|max:23',

            'recipient_emails' => 'nullable|string|max:1000',
            'exclude_recurring' => 'boolean',
            'date_position' => 'nullable|in:overlay,above',
            'date_style' => 'nullable|in:poster',
            'date_color' => 'nullable|hex_color|size:7',
            'qr_codes' => 'boolean',
            'border' => ['nullable', 'string', 'regex:/^('.implode('|', GraphicSettings::BORDERS).'|#[0-9a-fA-F]{6})$/D'],
            'event_count' => 'nullable|integer|min:1|max:20',
            'max_per_row' => 'nullable|integer|min:1|max:20',
            'max_per_schedule' => 'nullable|integer|min:1|max:20',
            'image_size' => 'nullable|in:auto,square,portrait,story,landscape',
            'overlay_text' => 'nullable|string|max:200',
            'profile_image' => 'boolean',
            'header_text' => 'nullable|string|max:200',
            'footer_text' => 'nullable|string|max:300',
            'url_include_https' => 'boolean',
            'url_include_id' => 'boolean',
            'text_show_all' => 'boolean',
            'number_events' => 'boolean',
            'force_english' => 'boolean',
            'link_enabled' => 'boolean',
            'events_off' => 'array|max:'.(GraphicSettings::MOST_LEFT_OUT + 1),
            'events_off.*' => 'string|max:64',
            // Read key by key in HeaderDesign::clean().
            'header_design' => 'nullable|array',
            'header_hidden' => 'boolean',
        ];
    }

    public function sendTestEmail(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        // Require Enterprise plan for sending test emails
        if (! $role->isEnterprise()) {
            return response()->json([
                'success' => false,
                'message' => __('messages.enterprise_feature_email_scheduling'),
            ], 403);
        }

        // Get recipient emails from graphic settings
        $settings = $role->graphic_settings ?? [];
        $recipientEmails = trim($settings['recipient_emails'] ?? '');

        if (empty($recipientEmails)) {
            return response()->json([
                'success' => false,
                'message' => __('messages.email_required'),
            ], 400);
        }

        // Validate that at least one email is valid
        $emailList = array_map('trim', explode(',', $recipientEmails));
        $validEmails = array_filter($emailList, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        if (empty($validEmails)) {
            return response()->json([
                'success' => false,
                'message' => __('messages.email_required'),
            ], 400);
        }

        try {
            $service = new GraphicEmailService;
            // Send to all recipients in a single email (service handles parsing)
            $result = $service->sendGraphicEmail($role, $recipientEmails);

            if (! $result) {
                // A failing custom SMTP now falls back to the platform mailer (and
                // returns true), so a false result here means there were no
                // upcoming events to render.
                return response()->json([
                    'success' => false,
                    'message' => __('messages.graphic_nothing_to_send'),
                ], 400);
            }

            // Delivered. If the schedule's custom SMTP is failing, it went out via
            // the platform mailer fallback - tell the owner so they know their
            // custom email settings still need fixing.
            $message = (new ScheduleMailServer($role))->isEmailSettingsFailureActive()
                ? __('messages.test_email_sent_fallback')
                : __('messages.test_email_sent');

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        } catch (\Exception $e) {
            \Log::error('Failed to send graphic test email: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => __('messages.email_failed'),
            ], 500);
        }
    }

    public function generateGraphicData(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isActiveMember($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $graphicSettings = $role->graphic_settings ?? [];

        // Use request parameters if provided, otherwise fall back to saved settings
        $layout = GraphicSettings::resolveLayout($request->get('layout', $graphicSettings['layout'] ?? 'grid'));
        $directRegistration = $role->direct_registration;
        $options = $this->previewOptions($request, $role, $layout);

        // Request-driven for the live preview - do NOT fall back to saved settings, or switching
        // back to Unlimited would keep showing a previously-saved cap.
        $lineup = GraphicLineup::of($request, $role);

        // Allow fetching text and image independently to avoid timeouts
        $type = $request->get('type'); // 'text', 'image', or null (both)

        $response = [];

        // Generate image unless type=text
        if ($type !== 'text') {
            $response = $this->previewImage($lineup, fn ($events) => (new EventGraphicGenerator($role, $events, $layout, $directRegistration, $options)));

            if ($type === 'image') {
                return response()->json(isset($response['image']) ? $response : ['error' => $response['image_error'], 'error_type' => $response['image_error_type']]);
            }
        }

        // Generate text unless type=image
        if ($type !== 'image') {
            // Determine if text should show all events
            $textShowAll = $request->has('text_show_all')
                ? $request->boolean('text_show_all')
                : ($graphicSettings['text_show_all'] ?? false);

            $textEvents = $lineup->caption($options['number_events'], $textShowAll);

            if ($textEvents->isEmpty()) {
                $errorKey = $lineup->hasUpcoming() ? 'no_events_with_flyers' : 'no_events_found';

                return response()->json(['error' => __('messages.'.$errorKey), 'error_type' => $errorKey]);
            }

            // Get text template from request (empty = default template)
            $textTemplate = $request->get('text_template', '');

            // Get URL formatting settings
            $urlSettings = [
                'url_include_https' => $request->has('url_include_https')
                    ? $request->boolean('url_include_https')
                    : ($graphicSettings['url_include_https'] ?? false),
                'url_include_id' => $request->has('url_include_id')
                    ? $request->boolean('url_include_id')
                    : ($graphicSettings['url_include_id'] ?? false),
            ];

            // Generate event text content
            $eventText = EventTextGenerator::generate($role, $textEvents, $directRegistration, $textTemplate, $urlSettings, $options['force_english']);

            // Check if AI processing is available (handled separately to avoid timeouts)
            $aiPrompt = $request->has('ai_prompt')
                ? trim($request->get('ai_prompt', ''))
                : trim($graphicSettings['ai_prompt'] ?? '');
            $aiEnabled = $role->isEnterprise() && ! empty($aiPrompt) && (config('services.google.gemini_key') || config('services.openai.api_key'));

            $response['text'] = $eventText;
            $response['ai_prompt_enabled'] = $aiEnabled;
            $response['download_url'] = route('event.download_graphic', ['subdomain' => $role->subdomain, 'layout' => $layout]);
        }

        return response()->json($response);
    }

    /**
     * The preview's picture and the events on it, which is how the page's list of events says
     * which of the ticked ones found no room, and the color its dates have by themselves; or why
     * there is no picture.
     *
     * @param  \Closure(Collection): EventGraphicGenerator  $of
     */
    private function previewImage(GraphicEvents $lineup, \Closure $of): array
    {
        $events = $lineup->poster();

        if ($events->isEmpty()) {
            // Check if there are future events at all (just without flyers)
            $errorKey = $lineup->nothingChosen() ? 'graphic_unchosen_text' : ($lineup->hasUpcoming() ? 'no_events_with_flyers' : 'no_events_found');

            return ['image_error' => __('messages.'.$errorKey), 'image_error_type' => $errorKey];
        }

        $graphic = $of($events);

        return [
            'image' => base64_encode($graphic->generate()),
            'shown' => $events->map(fn ($event) => UrlUtils::encodeId($event->id))->values()->all(),
            'date_color' => $graphic->getDesign()->automaticDateColor(),
        ];
    }

    /** What the page's "Choose the events" lists (GraphicChoices). */
    public function graphicEvents($subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isActiveMember($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        return response()->json(['events' => GraphicChoices::for($role), 'without_flyer' => GraphicEvents::withoutFlyer($role)]);
    }

    /** How the preview's picture is drawn: the generator's options, from the page's controls. */
    private function previewOptions(Request $request, Role $role, string $layout): array
    {
        $graphicSettings = $role->graphic_settings ?? [];
        // Date position and flyers to a row only apply to grid and row layouts
        $flyerLayout = in_array($layout, ['grid', 'row']);

        return [
            'date_position' => $flyerLayout ? ($request->get('date_position') ?: null) : null,
            'date_style' => $request->get('date_style') ?: null,
            'date_color' => $request->get('date_color') ?: null,
            'qr_codes' => $request->has('qr_codes')
                ? $request->boolean('qr_codes')
                : (bool) ($graphicSettings['qr_codes'] ?? true),
            'border' => $request->get('border') ?: null,
            'max_per_row' => $flyerLayout ? GraphicSettings::resolveMaxPerRow($request->get('max_per_row')) : null,
            // Fixed social format; empty = auto/native. Request-driven for the live preview - do
            // NOT fall back to saved settings, or switching to Auto would keep showing a
            // previously-saved format.
            'image_size' => $request->get('image_size') ?: null,
            'overlay_text' => $request->get('overlay_text', ''),
            'header_design' => HeaderDesign::drawn($role, $request->has('header_design') ? $request->get('header_design') : ($graphicSettings['header_design'] ?? null)),
            'header_image_url' => ($request->has('header_hidden') ? $request->boolean('header_hidden') : ($graphicSettings['header_hidden'] ?? false)) ? null : ($graphicSettings['header_image_url'] ?? null),
            'profile_image' => $request->has('profile_image')
                ? $request->boolean('profile_image')
                : (bool) ($graphicSettings['profile_image'] ?? false),
            // Live-editable schedule-wide text
            'header_text' => $request->has('header_text')
                ? $request->get('header_text', '')
                : ($graphicSettings['header_text'] ?? ''),
            'footer_text' => $request->has('footer_text')
                ? $request->get('footer_text', '')
                : ($graphicSettings['footer_text'] ?? ''),
            'number_events' => $request->has('number_events')
                ? $request->boolean('number_events')
                : (bool) ($graphicSettings['number_events'] ?? false),
            // Generate output in English instead of the schedule language. Only valid when the
            // schedule's translation target is English (the _en columns hold English); for any
            // other target the "force English" export does not apply, so treat it as off.
            'force_english' => $role->canForceEnglish()
                && ($request->has('force_english')
                    ? $request->boolean('force_english')
                    : (bool) ($graphicSettings['force_english'] ?? false)),
        ];
    }

    /**
     * The schedule form's preview of "Event list wording" (App\Services\GuestPages\ListWording): the next three
     * events of the schedule's list, with the time and picture the list gives them, in the wording
     * being chosen ('wording', null when that wording names no event) and as the standard card
     * says them ('name', 'about', 'where'). Nothing is saved: the form posts the choice on Save.
     *
     * The caption's wording is the one stored on the Events graphic page; a wording of the list's
     * own is the one being typed. The language is the one the wording is written in, which is the
     * only one whose visitors see it.
     */
    public function listWordingPreview(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $validated = $request->validate([
            'mode' => 'required|in:caption,custom',
            'template' => 'nullable|string|max:2000',
        ]);

        $settings = $role->graphic_settings ?? [];
        $template = $validated['mode'] === 'custom'
            ? (string) ($validated['template'] ?? '')
            : (($settings['text_template'] ?? '') ?: EventTextGenerator::getDefaultTemplate());
        $english = $validated['mode'] === 'caption' && $role->canForceEnglish() && ! empty($settings['force_english']);
        $lang = $english ? 'en' : ($role->language_code ?: 'en');
        $format = get_use_24_hour_time($role) ? 'H:i' : 'g:i A';

        $rows = app(UpcomingEvents::class)->upcomingForGuest($role, null, 3);

        return response()->json(['cards' => $rows->map(function (array $row) use ($role, $template, $lang, $format) {
            $event = $row['event'];
            $where = ($event->venue && (int) $event->venue->id === (int) $role->id) ? '' : $event->getVenueDisplayName(true, $lang);

            return [
                'time' => $event->getStartDateTime($row['date'], true, $event->scheduleTimezone())->format($format),
                'image' => $event->flyer_image_url ? ($event->getImageUrl(480) ?: null) : null,
                'name' => $event->nameInLanguage($lang, $role),
                'about' => (string) $event->shortDescriptionInLanguage($lang, $role),
                'where' => (string) $where,
                'dir' => content_dir_for_language(null, $lang),
                'wording' => ListWording::render($template, $event, $role, $lang),
            ];
        })->values()->all()]);
    }

    public function processGraphicAIText(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isActiveMember($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.enterprise_feature_ai_prompt')], 403);
        }

        if (! (new ScheduleLimits($role))->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiContentDailyLimit()])], 422);
        }

        $text = $request->input('text', '');
        $aiPrompt = trim($request->input('ai_prompt', ''));
        $aiModel = $request->input('ai_model', '');
        $numberEvents = $request->boolean('number_events', false);
        $forceEnglish = $role->canForceEnglish() && $request->boolean('force_english', false);

        if (empty($aiPrompt) || empty($text)) {
            return response()->json(['error' => __('messages.graphic_ai_failed')]);
        }

        // Re-query events for metadata (same filters as generateGraphicData). When numbering is on,
        // the graphic uses the flyer-only list, so the AI's metadata must match that filtered list
        // (otherwise the "Event N: ..." indices won't line up with the badges).
        $events = GraphicLineup::of($request, $role)->caption($numberEvents, $request->boolean('text_show_all', false));

        $requestId = Str::uuid()->toString();
        Cache::put("ai_text_{$requestId}", ['status' => 'processing'], 300);

        $roleId = $role->id;

        dispatch(function () use ($requestId, $text, $aiPrompt, $events, $aiModel, $roleId, $numberEvents, $forceEnglish, $role) {
            set_time_limit(120); // @phpstan-ignore function.resultUnused (set_time_limit() lifts this request's time limit)

            // Queued, the events come back as rows alone, and each one's price asks for its tickets.
            $events->loadMissing('tickets'); // @phpstan-ignore method.notFound (caption() hands back the Eloquent collection it was given)

            $result = CaptionWriter::rewrite($text, $aiPrompt, $events, $role, $aiModel, $numberEvents, $forceEnglish);

            if ($result) {
                Cache::put("ai_text_{$requestId}", ['status' => 'completed', 'text' => $result], 300);
                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS, $roleId);
            } else {
                Cache::put("ai_text_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollGraphicAIText($subdomain, $requestId)
    {
        if (! auth()->check() || ! auth()->user()->isActiveMember($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_text_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function downloadGraphic(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isActiveMember($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $graphicSettings = $role->graphic_settings ?? [];

        $layout = GraphicSettings::resolveLayout($request->get('layout', $graphicSettings['layout'] ?? 'grid'));

        // Only include events that have their own flyer image (not relying on role image)
        $events = GraphicEvents::saved($role)->poster();

        if ($events->isEmpty()) {
            // Check if there are future events at all (just without flyers)
            $hasFutureEvents = GraphicEvents::upcomingGraphicEvents($role, false, false, 1)->isNotEmpty();

            $errorKey = $hasFutureEvents ? 'no_events_with_flyers' : 'no_events_found';

            return redirect()->back()->with('error', __('messages.'.$errorKey));
        }

        $imageData = (new SavedGraphic($role))->draw($events, $layout);

        // Generate filename based on layout
        $filename = $role->subdomain.'-upcoming-events.png';

        // Return the image as a response
        return response($imageData)
            ->header('Content-Type', 'image/png')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function uploadHeaderImage(Request $request, $subdomain, ChangeGraphicHeader $changeHeader)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $request->hasFile('header_image')) {
            return response()->json(['error' => __('messages.no_file_uploaded')], 400);
        }

        $file = $request->file('header_image');
        $extension = strtolower($file->getClientOriginalExtension());

        // Validate file extension
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (! in_array($extension, $allowedExtensions)) {
            return response()->json(['error' => __('messages.invalid_file_type')], 400);
        }

        // Validate MIME type
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array($file->getMimeType(), $allowedMimeTypes)) {
            return response()->json(['error' => __('messages.invalid_file_type')], 400);
        }

        $filename = $changeHeader->handle($role, $file);

        // Build URL for preview
        $url = StoredFiles::diskUrl($filename);

        return response()->json([
            'success' => true,
            'url' => $url,
            'filename' => $filename,
        ]);
    }

    public function deleteHeaderImage(Request $request, $subdomain, ChangeGraphicHeader $changeHeader)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $changeHeader->handle($role, null);

        return response()->json([
            'success' => true,
        ]);
    }
}
