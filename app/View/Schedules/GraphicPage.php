<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Queries\Events\GraphicEvents;
use App\Services\Events\Occurrences;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Graphics\GraphicLink;
use App\Services\Graphics\GraphicSettings;
use App\Services\Graphics\HeaderDesign;
use App\Services\Storage\StoredFiles;
use Carbon\Carbon;

/**
 * What the Events graphic page (graphic.show) is drawn from.
 */
final class GraphicPage
{
    /** What the schedule does with its graphic, and no part of the picture: read by owners and admins only. */
    private const EDITORS_ONLY = ['enabled', 'frequency', 'send_days', 'send_day', 'send_hour', 'recipient_emails', 'link_enabled', 'ai_prompt'];

    /**
     * The page's data. Saving, the header image, the scheduled email, the public link and the AI
     * instructions are an editor's; a viewer may look at the picture and try another look.
     */
    public static function build(Role $role, string $layout, bool $canEdit): array
    {
        $isPro = $role->isPro();
        $isEnterprise = $role->isEnterprise();
        $graphicSettings = $role->graphic_settings;
        $hasRecurringEvents = $role->events()->whereNotNull('days_of_week')->exists();

        $headerImagePreviewUrl = null;
        if (! empty($graphicSettings['header_image_url'])) {
            $headerImagePreviewUrl = StoredFiles::diskUrl($graphicSettings['header_image_url']);
        }

        $timezoneMismatchCount = self::eventsInAnotherTimezone($role);

        // AI can rewrite the caption only where a key for it is set (the hosted install; a selfhoster's own).
        $aiReady = $isEnterprise && (config('services.google.gemini_key') || config('services.openai.api_key'));
        $pageSettings = self::pageSettings($role);
        // Only the events still to come are said to be left off: what has passed is dropped here as a save would.
        $pageSettings['events_off'] = GraphicEvents::leftOutToStore($role, $pageSettings['events_off']);
        // In the order the page writes them in, or taking a tick off and putting it back reads as unsaved.
        usort($pageSettings['events_off'], fn (string $a, string $b) => (($b === GraphicSettings::ONLY) <=> ($a === GraphicSettings::ONLY)) ?: strcmp($a, $b));
        if (! $canEdit) {
            // The page's script reads every key, so a viewer's hold what a new schedule's would.
            $pageSettings = array_merge($pageSettings, array_intersect_key(self::pageSettings(new Role), array_flip(self::EDITORS_ONLY)));
        }
        $lastSent = $canEdit ? self::lastSentLabel($role) : null;
        $link = $canEdit ? ['url' => GraphicLink::url($role), 'ready' => GraphicLink::ready($role)] : ['url' => null, 'ready' => false];

        return compact('role', 'layout', 'isPro', 'isEnterprise', 'link', 'hasRecurringEvents', 'headerImagePreviewUrl', 'timezoneMismatchCount', 'canEdit', 'aiReady', 'pageSettings', 'lastSent');
    }

    /**
     * Warn if any event that will appear in the graphic is anchored to a different timezone
     * than this schedule: it would publish at the wrong time in the generated flyer/text/email.
     */
    private static function eventsInAnotherTimezone(Role $role): int
    {
        $timezoneMismatchCount = 0;
        if ($role->timezone) {
            $timezoneMismatchCount = $role->events()
                ->wherePivot('is_accepted', true)
                ->upcomingOrOngoing()
                ->where('events.is_private', false)
                ->where('events.is_draft', false)
                ->whereNull('events.event_password')
                ->with('user:id,timezone')
                ->get()
                ->filter(fn ($event) => (new Occurrences($event))->isOffTimezoneFor($role))
                ->count();
        }

        return $timezoneMismatchCount;
    }

    /**
     * The settings the page starts from: what is stored, read so that the page can post it
     * straight back.
     *
     * Three stored shapes used to make every later save fail, or lose a choice on reload:
     * - send_days is the week's days (0 to 6) and nothing else. A row from before it existed
     *   kept one weekly day in send_day, and a monthly row's day 15 is not a day of the week:
     *   posted back as one, saveSettings() answered 422 on every save.
     * - send_day here is the MONTHLY day only, held to the 1 to 28 the page offers. A weekly
     *   Sunday is 0, which the monthly select cannot show and the cron reads as "already passed".
     * - An hour of 0 (midnight) and a day of 0 (Sunday) are real choices: never read with "or".
     */
    public static function pageSettings(Role $role): array
    {
        $saved = $role->graphic_settings ?? [];

        $weekDays = $saved['send_days'] ?? null;
        if (! is_array($weekDays)) {
            $weekDays = ($saved['frequency'] ?? 'weekly') === 'weekly' ? [(int) ($saved['send_day'] ?? 1)] : [];
        }
        $weekDays = array_values(array_unique(array_filter(
            array_map('intval', $weekDays),
            fn ($day) => $day >= 0 && $day <= 6
        )));

        return [
            'layout' => in_array($saved['layout'] ?? '', ['grid', 'row', 'list'], true) ? $saved['layout'] : 'grid',
            'image_size' => in_array($saved['image_size'] ?? '', ['square', 'portrait', 'story', 'landscape'], true) ? $saved['image_size'] : 'auto',
            'max_per_row' => (string) ($saved['max_per_row'] ?? ''),
            'event_count' => (string) ($saved['event_count'] ?? ''),
            'max_per_schedule' => (string) ($saved['max_per_schedule'] ?? ''),
            'exclude_recurring' => (bool) ($saved['exclude_recurring'] ?? false),
            'events_off' => array_values(array_filter((array) ($saved['events_off'] ?? []), 'is_string')),
            'date_position' => in_array($saved['date_position'] ?? '', ['overlay', 'above'], true) ? $saved['date_position'] : '',
            'date_style' => ($saved['date_style'] ?? '') === 'poster' ? 'poster' : '',
            'qr_codes' => (bool) ($saved['qr_codes'] ?? true),
            'date_color' => GraphicSettings::resolveColor($saved['date_color'] ?? null) ?? '',
            'border' => GraphicSettings::resolveBorder($saved['border'] ?? null) ?? '',
            'overlay_text' => (string) ($saved['overlay_text'] ?? ''),
            'number_events' => (bool) ($saved['number_events'] ?? false),
            'profile_image' => (bool) ($saved['profile_image'] ?? false),
            'header_design' => $role->exists ? HeaderDesign::clean($role, $saved['header_design'] ?? null) : null,
            'header_hidden' => (bool) ($saved['header_hidden'] ?? false),
            'header_text' => (string) ($saved['header_text'] ?? ''),
            'footer_text' => (string) ($saved['footer_text'] ?? ''),
            // The wording the page shows is the wording it previews and saves, as it always has.
            'text_template' => ($saved['text_template'] ?? '') ?: EventTextGenerator::getDefaultTemplate(),
            'text_show_all' => (bool) ($saved['text_show_all'] ?? false),
            'force_english' => $role->canForceEnglish() && ($saved['force_english'] ?? false),
            'url_include_https' => (bool) ($saved['url_include_https'] ?? false),
            'url_include_id' => (bool) ($saved['url_include_id'] ?? false),
            'ai_prompt' => (string) ($saved['ai_prompt'] ?? ''),
            'enabled' => (bool) ($saved['enabled'] ?? false),
            'frequency' => in_array($saved['frequency'] ?? '', ['daily', 'weekly', 'monthly'], true) ? $saved['frequency'] : 'weekly',
            'send_days' => $weekDays,
            'send_day' => min(28, max(1, (int) ($saved['send_day'] ?? 1))),
            'send_hour' => min(23, max(0, (int) ($saved['send_hour'] ?? 9))),
            'recipient_emails' => (string) ($saved['recipient_emails'] ?? ''),
            'link_enabled' => (bool) ($saved['link_enabled'] ?? false),
        ];
    }

    /**
     * When the scheduled email last went, in the schedule's own clock, or null if it never has.
     * The one thing the page can say about a send that did not arrive: only a successful send is
     * recorded (SendGraphicEmails), never a skipped one.
     */
    public static function lastSentLabel(Role $role): ?string
    {
        $sentAt = ($role->graphic_settings ?? [])['last_sent_at'] ?? null;

        if (! $sentAt) {
            return null;
        }

        try {
            return Carbon::parse($sentAt)
                ->setTimezone($role->timezone ?: 'UTC')
                ->translatedFormat('D j M, '.($role->use_24_hour_time ? 'H:i' : 'g:i A'));
        } catch (\Throwable $e) {
            return null;
        }
    }
}
