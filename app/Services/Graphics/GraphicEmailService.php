<?php

namespace App\Services\Graphics;

use App\Http\Controllers\GraphicController;
use App\Mail\GraphicEmail;
use App\Models\Role;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\GeminiClient;
use App\Services\Ai\OpenAIUtils;
use App\Services\Mail\RoleMailerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class GraphicEmailService
{
    /**
     * Send the graphic email to the specified recipient(s)
     *
     * @param  string  $recipientEmails  Comma-separated email addresses
     */
    public function sendGraphicEmail(Role $role, string $recipientEmails): bool
    {
        // Skip sending for demo role
        if (is_demo_role($role)) {
            return false;
        }

        try {
            $settings = $role->graphic_settings;
            $directRegistration = $role->direct_registration;
            $excludeRecurring = $settings['exclude_recurring'] ?? false;

            // Use saved event_count setting (default 20, matching web preview)
            $eventLimit = GraphicController::resolveGraphicEventLimit($settings['event_count'] ?? null);

            // Use saved max_per_schedule setting (empty = no cap, matching web preview)
            $maxPerSchedule = GraphicController::resolveMaxPerSchedule($settings['max_per_schedule'] ?? null);
            $poolLimit = GraphicController::resolveGraphicPoolLimit($eventLimit, $maxPerSchedule);

            $events = $this->posterEvents($role);

            if ($events->isEmpty()) {
                return false;
            }

            $numberEvents = (bool) ($settings['number_events'] ?? false);

            // Determine text events: when numbering is on, the text must match
            // the flyer-only list so badges and {number} stay in sync.
            $textShowAll = $settings['text_show_all'] ?? false;
            // $events is the poster. Seeding the cap with it keeps the emailed text
            // describing the same line-up as the attached image.
            $posterEvents = $maxPerSchedule ? $events : null;

            if ($numberEvents) {
                $textEvents = $events;
            } elseif ($textShowAll) {
                $textEvents = GraphicController::applyPerScheduleCap(
                    GraphicController::upcomingGraphicEvents($role, (bool) $excludeRecurring), $maxPerSchedule, $role, $posterEvents
                );
            } else {
                $textEvents = GraphicController::takeWithPosterReserved(
                    GraphicController::applyPerScheduleCap(
                        GraphicController::upcomingGraphicEvents($role, (bool) $excludeRecurring, false, $poolLimit),
                        $maxPerSchedule,
                        $role,
                        $posterEvents
                    ),
                    $eventLimit,
                    $posterEvents
                );
            }

            $forceEnglish = $this->forcesEnglish($role);

            // Generate the graphic image
            $imageData = $this->drawPoster($role, $events);

            // Generate event text using shared template logic
            $textTemplate = $settings['text_template'] ?? '';
            $urlSettings = [
                'url_include_https' => $settings['url_include_https'] ?? false,
                'url_include_id' => $settings['url_include_id'] ?? false,
            ];
            $eventText = EventTextGenerator::generate($role, $textEvents, $directRegistration, $textTemplate, $urlSettings, $forceEnglish);

            // Apply AI prompt if configured (Enterprise feature)
            $aiPrompt = trim($settings['ai_prompt'] ?? '');
            $aiModel = $settings['ai_model'] ?? '';
            if ($role->isEnterprise() && ! empty($aiPrompt) && (config('services.google.gemini_key') || config('services.openai.api_key'))) {
                $transformedText = $this->applyAiPrompt($eventText, $aiPrompt, $aiModel);
                if ($transformedText) {
                    $eventText = $transformedText;
                }
            }

            // Parse comma-separated emails and validate
            $emailList = array_map('trim', explode(',', $recipientEmails));
            $emailList = array_filter($emailList, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

            if (empty($emailList)) {
                Log::warning('No valid recipient emails provided', ['role_id' => $role->id, 'recipient_emails' => $recipientEmails]);

                return false;
            }

            // Send the email to all recipients in a single email. When the
            // schedule's custom SMTP is failing, RoleMailerService marks the
            // role as failed, notifies the owner once, and returns false
            // without sending (it does not fall back to the platform mailer);
            // treat that as "not sent".
            $mailable = new GraphicEmail($role, $imageData, $eventText);
            $recipients = array_values($emailList);

            if (config('app.hosted')) {
                if (! app(RoleMailerService::class)->sendForRole($role, $recipients, $mailable)) {
                    // The schedule's custom SMTP is unavailable/failing, so
                    // sendForRole skipped the send. Graphic emails go to the
                    // owner's own configured recipient addresses (not public
                    // subscribers), so fall back to the platform mailer using
                    // the platform's own From identity (avoids the SPF/DKIM
                    // problems that justify the strict no-fallback rule for
                    // newsletters). The owner is still notified of the SMTP
                    // failure separately via RoleMailerService::markFailed().
                    Mail::to($recipients)->send(new GraphicEmail($role, $imageData, $eventText, usePlatformSender: true));
                }
            } else {
                Mail::to($recipients)->send($mailable);
            }

            UsageTrackingService::track(UsageTrackingService::EMAIL_GRAPHIC, $role->id);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send graphic email: '.$e->getMessage(), [
                'role_id' => $role->id,
                'recipients' => $recipientEmails,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * The events on the saved graphic: upcoming, each series under its next occurrence (as on the
     * page), with a flyer, under the saved count and per-schedule cap.
     */
    public function posterEvents(Role $role): Collection
    {
        $settings = $role->graphic_settings;
        $eventLimit = GraphicController::resolveGraphicEventLimit($settings['event_count'] ?? null);
        $maxPerSchedule = GraphicController::resolveMaxPerSchedule($settings['max_per_schedule'] ?? null);
        $poolLimit = GraphicController::resolveGraphicPoolLimit($eventLimit, $maxPerSchedule);

        return GraphicController::applyPerScheduleCap(
            GraphicController::upcomingGraphicEvents($role, (bool) ($settings['exclude_recurring'] ?? false), true, $poolLimit),
            $maxPerSchedule,
            $role
        )->take($eventLimit);
    }

    /**
     * The saved graphic as the scheduled email attaches it, or null when there is nothing to
     * draw. The public link (GraphicLink) stores the same picture.
     */
    public function posterImage(Role $role): ?string
    {
        $events = $this->posterEvents($role);

        return $events->isEmpty() ? null : $this->drawPoster($role, $events);
    }

    /**
     * Generate output in English instead of the schedule language (no-op for English schedules).
     * canForceEnglish(): the `_en` columns hold the schedule's translation TARGET, so a stale flag
     * left over from when that target was English sent subscribers a graphic in the wrong
     * language with English dates.
     */
    private function forcesEnglish(Role $role): bool
    {
        return $role->canForceEnglish() && (bool) (($role->graphic_settings ?? [])['force_english'] ?? false);
    }

    private function drawPoster(Role $role, Collection $events): string
    {
        $settings = $role->graphic_settings;
        $layout = $settings['layout'] ?? 'grid';
        $flyerLayout = in_array($layout, ['grid', 'row']);

        // Build options array for the generator (matching web preview)
        $options = [
            'date_position' => $flyerLayout ? ($settings['date_position'] ?? null) : null,
            'max_per_row' => $flyerLayout ? GraphicController::resolveMaxPerRow($settings['max_per_row'] ?? null) : null,
            'image_size' => $settings['image_size'] ?? null,
            'overlay_text' => $settings['overlay_text'] ?? '',
            'header_image_url' => $settings['header_image_url'] ?? null,
            'profile_image' => (bool) ($settings['profile_image'] ?? false),
            'header_text' => $settings['header_text'] ?? '',
            'footer_text' => $settings['footer_text'] ?? '',
            'number_events' => (bool) ($settings['number_events'] ?? false),
            'force_english' => $this->forcesEnglish($role),
        ];

        return (new EventGraphicGenerator($role, $events, $layout, $role->direct_registration, $options))->generate();
    }

    /**
     * Apply AI prompt to transform the event text
     */
    protected function applyAiPrompt(string $eventText, string $aiPrompt, string $aiModel = ''): ?string
    {
        try {
            $prompt = "Transform the following event listing text according to these instructions: \"{$aiPrompt}\"\n\n";
            $prompt .= "Original text:\n{$eventText}\n\n";
            $prompt .= "Respond with only the transformed text, preserving the structure and URLs. Return JSON with a single 'text' field containing the result.";

            // Determine model and provider from config
            $models = config('services.ai.graphic_models', []);
            $modelConfig = $models[$aiModel] ?? null;
            $model = $modelConfig ? $aiModel : 'gemini-3-flash-preview';
            $provider = $modelConfig ? $modelConfig['provider'] : 'gemini';

            if ($provider === 'openai') {
                $response = OpenAIUtils::sendTextRequest($prompt, null, 'content', ['model' => $model, 'timeout' => 55]);
            } else {
                $response = GeminiClient::sendPrompt($prompt, 'content', ['model' => $model, 'timeout' => 55]);
            }

            if ($response && isset($response[0]['text'])) {
                return $response[0]['text'];
            }

            return null;
        } catch (\Exception $e) {
            Log::warning('Failed to apply AI prompt to event text: '.$e->getMessage());

            return null;
        }
    }
}
