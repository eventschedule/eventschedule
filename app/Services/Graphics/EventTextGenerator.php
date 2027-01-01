<?php

namespace App\Services\Graphics;

use App\Models\Role;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleUrls;
use App\View\Events\EventPrices;
use Carbon\Carbon;

class EventTextGenerator
{
    /**
     * Generate event text content for a collection of events
     */
    public static function generate($role, $events, $directRegistration = false, $template = null, $urlSettings = [], $forceEnglish = false)
    {
        $text = '';

        if (empty($template)) {
            $template = self::getDefaultTemplate();
        }

        // RTL-language schedules get bidi treatment so the text displays
        // right-to-left when pasted into apps like WhatsApp. Based on the
        // schedule's language_code, not Role::isRtl() (which is viewer-
        // dependent); forced-English text stays LTR.
        $isRtlLang = ! $forceEnglish && ($role->language_code == 'he' || $role->language_code == 'ar');

        // "Add your event: example.com/request" opens the message, on ONE line, when the schedule
        // accepts event requests. It used to close it, as a question on one line and the link on
        // the next: a reader scrolled past every event to find it, and in a right-to-left
        // language the sentence ended in a preposition ("... add it at") with the link dropped
        // to the left edge of the line below. The link ends the line, after a space, so no
        // invisible character touches it (WhatsApp's link detection needs that, see below), and
        // in a right-to-left line it sits at the line's end, after the words, as it should.
        if ((new ScheduleAccess($role))->acceptEventRequests()) {
            $lang = $forceEnglish ? 'en' : strtolower($role->language_code ?? 'en');

            if ($domain = (new ScheduleUrls($role))->handedOutCustomDomain()) {
                $url = $domain.'/request';
            } else {
                $url = route('role.request', ['subdomain' => $role->subdomain]);
            }
            $url = preg_replace('#^https?://#', '', $url);

            $text .= trans('messages.add_your_event_link', [], $lang).' '.$url."\n\n";
        }

        // Normalize to 0-based sequential keys so {number} reflects position regardless of how the caller built the collection.
        $events = collect($events)->values();

        foreach ($events as $i => $event) {
            $text .= self::parseTemplate($template, $event, $role, $directRegistration, $urlSettings, $i + 1, $forceEnglish, $isRtlLang);
            $text .= "\n\n";
        }

        // For RTL languages, prepend a Right-to-Left Mark (U+200F) to every
        // non-empty text line. This forces each line - and, because the very first
        // character of the message is then an RLM, the whole message bubble - to
        // display right-to-left when pasted into apps like WhatsApp (which resolves
        // direction from the first strong directional character).
        //
        // A line that is nothing but a URL is the exception: it must be left
        // completely free of invisible bidi characters. WhatsApp's link
        // auto-detection is unreliable when any invisible char sits next to a URL -
        // a leading mark can stop the match from starting at the URL, and a trailing
        // one can be swallowed into the tapped href and corrupt it. So the isolate
        // added around the {url} token (parseTemplate) is
        // treated as a transient marker here: on a URL-only line it is stripped back
        // off and NO RLM is added, leaving a bare URL that resolves LTR and renders
        // left-aligned inside the RTL bubble (expected for a link). The isolate only
        // survives when a URL sits inline with other text (rare custom templates).
        // LTR-language and forced-English text get no marks at all.
        if ($isRtlLang) {
            $lines = array_map(function ($line) {
                if ($line === '') {
                    return $line;
                }

                // URL-only line: one isolate run alone on the line. Strip the
                // isolate and add no RLM so the URL stays clickable in WhatsApp.
                if (preg_match('/^\x{2066}[^\x{2066}\x{2069}]*\x{2069}$/u', trim($line)) === 1) {
                    return trim(str_replace(["\u{2066}", "\u{2069}"], '', $line));
                }

                // Text line (may contain an inline URL): keep the RLM so it stays
                // right-aligned; any inline isolate is preserved for display.
                return "\u{200F}".$line;
            }, explode("\n", $text));
            $text = implode("\n", $lines);
        }

        return $text;
    }

    /**
     * Get the default text template
     *
     * ONE default, for the Events graphic page and for the server. The page used to carry its
     * own copy with a {short_description} line this one lacked, so what a schedule previewed
     * (and saved, on its first Save) was not what a request with no template produced. A line
     * whose variables are all empty is dropped, so an event with no short description reads as
     * it did before. A schedule whose scheduled email was on with no wording stored had the
     * earlier wording written down for it (migration keep_graphic_email_wording), so no email
     * that was already going out gained the line.
     */
    public static function getDefaultTemplate()
    {
        return "*{day_name}* {date_dmy} | {time}\n*{event_name}*:\n{short_description}\n{venue} | {city}\n{url}";
    }

    /**
     * Parse a template string with event data
     */
    public static function parseTemplate($template, $event, $role, $directRegistration, $urlSettings = [], $eventNumber = null, $forceEnglish = false, $isolateUrl = false)
    {
        $replacements = self::buildReplacements($event, $role, $directRegistration, $urlSettings, $eventNumber, $forceEnglish);

        // Mark the event URL with a Left-to-Right Isolate (U+2066 ... U+2069). For a
        // URL on its own line, generate() strips this back off to leave a bare,
        // link-detectable URL; when the URL sits inline with other text the isolate
        // survives and keeps it a clean LTR run inside the RTL line.
        if ($isolateUrl && ($replacements['{url}'] ?? '') !== '') {
            $replacements['{url}'] = "\u{2066}".$replacements['{url}']."\u{2069}";
        }

        // A template that puts a colon after the name ("*{event_name}*:") doubled the one a name
        // already ends with ("Words of women:" printed "*Words of women:*:").
        if (preg_match('/\{event_name\}[*_~]*[:\x{FF1A}]/u', $template) === 1 && isset($replacements['{event_name}'])) {
            $replacements['{event_name}'] = preg_replace('/\s*[:\x{FF1A}]+\s*$/u', '', (string) $replacements['{event_name}']);
        }

        $result = str_replace(array_keys($replacements), array_values($replacements), $template);

        // Clean up orphaned | separators when venue or city (or other fields) are blank
        $resultLines = explode("\n", $result);
        $resultLines = array_map(function ($line) {
            $line = preg_replace('/\s*\|\s*\|\s*/', ' | ', $line); // collapse "| |" into single "|"
            $line = preg_replace('/^\s*\|\s*/', '', $line);        // trim leading "|"
            $line = preg_replace('/\s*\|\s*$/', '', $line);        // trim trailing "|"

            return $line;
        }, $resultLines);
        $result = implode("\n", $resultLines);

        // Remove lines where all variables were blank (only separators/formatting remain)
        $lines = explode("\n", $result);
        $filteredLines = array_filter($lines, function ($line) {
            // Remove formatting characters and whitespace to check if line has real content
            $stripped = preg_replace('/[\s\*\|\:\-\,\.]+/', '', $line);

            return $stripped !== '';
        });

        return implode("\n", $filteredLines);
    }

    /**
     * Build the {token} => value replacement map shared by parseTemplate() and
     * parseInlineVariables(). Pass $date to target a specific occurrence and
     * $timezone to override the role timezone for date/time tokens.
     */
    private static function buildReplacements($event, $role, $directRegistration, $urlSettings = [], $eventNumber = null, $forceEnglish = false, $date = null, $timezone = null)
    {
        // Set Carbon locale for translated date formats
        $locale = $forceEnglish ? 'en' : ($role->language_code ?: 'en');
        Carbon::setLocale($locale);

        $tz = $timezone ?? $role->timezone ?? 'UTC';
        $startDate = $event->getStartDateTime($date, true, $tz);
        $endDate = $event->getEndDateTime($date, true, $tz);

        // Determine time format based on role's 24h setting
        $timeFormat = $role->use_24_hour_time ? 'H:i' : 'g:i A';

        // The compact date tokens omit the year to stay short, but an event in a
        // different year than "now" then looks out of chronological order in the
        // list (e.g. a Jul 2027 event renders as "11/7" and appears to precede a
        // Jul 2026 "19/7"). Append a 2-digit year only when the event's year
        // differs from the current year in the schedule timezone.
        $showYear = $startDate->year !== Carbon::now($tz)->year;
        $dmyFormat = $showYear ? 'j/n/y' : 'j/n';
        $mdyFormat = $showYear ? 'n/j/y' : 'n/j';

        // Get URL formatting settings
        $urlIncludeHttps = $urlSettings['url_include_https'] ?? false;
        $urlIncludeId = $urlSettings['url_include_id'] ?? false;

        // Build the URL. Passing $urlIncludeId omits the encoded event id (and,
        // for recurring events, the date segment) up front instead of stripping
        // it after, producing a clean slug-only link when the option is unchecked.
        $eventUrl = $event->getGuestUrl($role->subdomain, null, true, $urlIncludeId);
        if ($directRegistration && $event->registrationHref()) {
            if (str_contains($eventUrl, '?')) {
                $eventUrl = str_replace('?', '/?', $eventUrl);
            } else {
                $eventUrl .= '/';
            }
        }

        // Remove HTTPS if not wanted
        if (! $urlIncludeHttps) {
            $eventUrl = preg_replace('#^https?://#', '', $eventUrl);
        }

        // Build replacements array
        $replacements = [
            // Date/Time variables
            '{day_name}' => $startDate->translatedFormat('l'),
            '{day_short}' => $startDate->translatedFormat('D'),
            '{date_dmy}' => $startDate->format($dmyFormat),
            '{date_mdy}' => $startDate->format($mdyFormat),
            '{date_full_dmy}' => $startDate->format('d/m/Y'),
            '{date_full_mdy}' => $startDate->format('m/d/Y'),
            '{month}' => $startDate->format('n'),
            '{month_pad}' => $startDate->format('m'),
            '{month_name}' => $startDate->translatedFormat('F'),
            '{month_short}' => $startDate->translatedFormat('M'),
            '{day}' => $startDate->format('j'),
            '{day_pad}' => $startDate->format('d'),
            '{year}' => $startDate->format('Y'),
            '{time}' => $startDate->format($timeFormat),
            '{end_time}' => $endDate ? $endDate->format($timeFormat) : '',
            '{duration}' => $event->duration ?? '',

            // Event variables. Named by LANGUAGE, as the guest page does (Event::textInLanguage()):
            // `name` is in the event's own language and `name_en` in its translation target, so on
            // a Hebrew curator an English venue's event printed `name` in English, and forced
            // English printed that venue's `name_en`, which is Hebrew.
            '{number}' => $eventNumber !== null ? (string) $eventNumber : '',
            '{event_name}' => $event->nameInLanguage($locale, $role),
            '{short_description}' => $event->shortDescriptionInLanguage($locale, $role) ?? '',
            '{description}' => self::htmlToPlainText($event->descriptionHtmlInLanguage($locale, $role)),
            '{url}' => $eventUrl,

            // Venue variables
            // hasOwnName(): a venue that is only an address is {address} and {city}, never {venue} too.
            '{venue}' => $event->venue?->hasOwnName() ? ($event->venue->textInLanguage('name', $locale) ?? '') : '',
            '{city}' => $event->venue ? ($event->venue->textInLanguage('city', $locale) ?? '') : '',
            '{address}' => $event->venue ? ($event->venue->textInLanguage('address1', $locale) ?? '') : '',
            '{state}' => $event->venue ? ($event->venue->textInLanguage('state', $locale) ?? '') : '',
            '{country}' => $event->venue ? strtoupper((string) $event->venue->country_code) : '',

            // Ticket variables
            '{currency}' => $event->ticket_currency_code ?? '',
            '{price}' => self::getPrice($event),
            '{coupon_code}' => $event->coupon_code ?? '',
            '{coupon_discount}' => $event->formatted_coupon_discount,
            '{discounted_price}' => $event->discounted_price,
            '{original_price}' => $event->original_price,
        ];

        // Add custom field replacements using stable indices
        for ($i = 1; $i <= 10; $i++) {
            $replacements['{custom_'.$i.'}'] = '';
        }
        foreach (self::customFieldTokens($event, $role, $forceEnglish) as $index => $value) {
            $replacements['{custom_'.$index.'}'] = $value;
        }

        return $replacements;
    }

    /**
     * What {custom_N} prints, keyed by N: the schedule's fields by their stored index (or their
     * order, for a field saved before indices existed), a switch as Yes/No, and never a private
     * field. The AI caption rewrite is handed the same list, so it sees no more than the caption.
     * The answers are this schedule's own (CustomFieldDisplay::answersTo()): every
     * schedule's first field has the same key, so another's answers would print under these names.
     *
     * @return array<int, mixed>
     */
    public static function customFieldTokens($event, $role, bool $forceEnglish = false): array
    {
        $tokens = [];
        $customFieldValues = CustomFieldDisplay::answersTo($event, $role);
        $roleCustomFields = $role->event_custom_fields ?? [];
        // Fill in values using stored index, or fallback to iteration order for backward compatibility
        $fallbackIndex = 1;
        foreach ($roleCustomFields as $fieldKey => $fieldConfig) {
            $index = $fieldConfig['index'] ?? $fallbackIndex;
            $fallbackIndex++;
            // A private answer is the owner's alone: it is not written into an address, a text or a
            // graphic that other people are shown. Its token stays empty.
            if (! empty($fieldConfig['private'])) {
                continue;
            }

            if ($index >= 1 && $index <= 10) {
                $value = $customFieldValues[$fieldKey] ?? '';
                // Convert boolean values to Yes/No for switch type
                if (($fieldConfig['type'] ?? '') === 'switch') {
                    $isOn = $value === '1' || $value === 1 || $value === true;
                    $value = trans($isOn ? 'messages.yes' : 'messages.no', [], $forceEnglish ? 'en' : null);
                }
                $tokens[(int) $index] = $value;
            }
        }

        return $tokens;
    }

    /**
     * Substitute {tokens} in free-form text (e.g. event ticket notes) using the
     * same variable vocabulary as parseTemplate(), but WITHOUT its line-level
     * cleanup (which is tailored to the schedule-list format and would mangle
     * prose paragraphs and blank lines). Unknown tokens are left untouched.
     *
     * Options: 'date' (occurrence date), 'forceEnglish', 'urlSettings', and
     * 'escapeHtml' (HTML-escape each substituted value for safe HTML output).
     */
    public static function parseInlineVariables(string $template, $event, $role, array $opts = [])
    {
        if ($template === '' || strpos($template, '{') === false) {
            return $template;
        }

        $replacements = self::buildReplacements(
            $event,
            $role,
            false,
            $opts['urlSettings'] ?? [],
            null,
            $opts['forceEnglish'] ?? false,
            $opts['date'] ?? null,
            $event->timezone ?? $role->timezone ?? null,
        );

        if (! empty($opts['escapeHtml'])) {
            $replacements = array_map(
                fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'),
                $replacements
            );
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * Parse schedule-level variables for header/footer text.
     *
     * Unlike parseTemplate(), these tokens are context-free (no specific event).
     * Date tokens reflect "now" in the schedule's timezone; {first_event_date}
     * and {last_event_date} use the supplied events collection if provided.
     */
    public static function parseScheduleVariables(Role $role, string $text, $events = null, bool $forceEnglish = false): string
    {
        if ($text === '' || strpos($text, '{') === false) {
            return $text;
        }

        $locale = $forceEnglish ? 'en' : ($role->language_code ?? 'en');
        Carbon::setLocale($locale);

        $tz = $role->timezone ?? 'UTC';
        $now = Carbon::now($tz);

        $firstEventDate = '';
        $lastEventDate = '';
        if ($events !== null) {
            $collection = collect($events);
            if ($collection->isNotEmpty()) {
                $first = $collection->first();
                $last = $collection->last();
                if ($first && method_exists($first, 'getStartDateTime')) {
                    $firstEventDate = $first->getStartDateTime(null, true, $tz)->translatedFormat('M j');
                }
                if ($last && method_exists($last, 'getStartDateTime')) {
                    $lastEventDate = $last->getStartDateTime(null, true, $tz)->translatedFormat('M j');
                }
            }
        }

        // The day it is written, under the names the caption has for an event's day.
        $replacements = [
            '{day}' => $now->format('j'),
            '{day_pad}' => $now->format('d'),
            '{date_dmy}' => $now->format('j/n'),
            '{date_mdy}' => $now->format('n/j'),
            '{date_full_dmy}' => $now->format('d/m/Y'),
            '{date_full_mdy}' => $now->format('m/d/Y'),
            '{schedule_name}' => ($forceEnglish ? $role->englishName() : $role->name) ?? '',
            '{year}' => $now->format('Y'),
            '{month}' => $now->format('n'),
            '{month_pad}' => $now->format('m'),
            '{month_name}' => $now->translatedFormat('F'),
            '{month_short}' => $now->translatedFormat('M'),
            '{day_name}' => $now->translatedFormat('l'),
            '{day_short}' => $now->translatedFormat('D'),
            '{first_event_date}' => $firstEventDate,
            '{last_event_date}' => $lastEventDate,
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $text);
    }

    /**
     * What {price} says: getLowestPrice(), or a range typed under "Tickets elsewhere" as two bare
     * figures ("60 - 80", "0 - 80" from free), since the template writes the currency itself, or a
     * starting price as "From 60".
     */
    public static function getPrice($event)
    {
        if (! $event->tickets_enabled && $event->ticket_price !== null) {
            $elsewhere = (new EventPrices($event))->elsewherePrice();
            if ($elsewhere && $elsewhere['range']) {
                return floatval($elsewhere['min']).' - '.floatval($elsewhere['max']);
            }
            // A starting price with no known top: "From 60", as the event page says "From ₪60".
            if ($elsewhere && $elsewhere['open']) {
                return __('messages.price_from', ['price' => floatval($elsewhere['min'])]);
            }
        }

        return self::getLowestPrice($event);
    }

    /**
     * The lowest price as a bare number, or '' when the event is free or has none: the one number
     * a coupon comes off (EventPrices) and that the tickets sold here start from.
     */
    public static function getLowestPrice($event)
    {
        // First check for internal tickets
        if ($event->tickets && ! $event->tickets->isEmpty()) {
            $prices = $event->tickets->pluck('price')->filter(function ($price) {
                return $price !== null;
            });

            if (! $prices->isEmpty()) {
                // Check if all tickets are free
                // tickets.price is decimal(13,3) and comes back as "0.000", so compare the number.
                $allFree = $prices->every(function ($price) {
                    return (float) $price == 0;
                });

                if ($allFree) {
                    return '';
                }

                // Return lowest price
                return floatval($prices->min());
            }
        }

        // Check for external event price (when tickets are disabled)
        if (! $event->tickets_enabled && $event->ticket_price !== null) {
            if ($event->ticket_price == 0) {
                return '';
            }

            return floatval($event->ticket_price);
        }

        return '';
    }

    /**
     * Convert rendered description HTML to clean plain text for text-only template
     * channels (iCal/CalDAV, graphics text layers, SMS). Preserves line/paragraph
     * breaks, strips tags, and decodes entities so markup never appears literally.
     */
    private static function htmlToPlainText(?string $html): string
    {
        if (! $html) {
            return '';
        }

        // Turn line breaks / block boundaries into newlines before stripping so
        // paragraphs don't run together.
        $text = preg_replace('#<br\s*/?>#i', "\n", $html);
        $text = preg_replace('#</(?:p|div|li|h[1-6])>#i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text); // nbsp (incl. blank-line spacers) -> space
        $text = preg_replace("/[ \t]+\n/", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }
}
