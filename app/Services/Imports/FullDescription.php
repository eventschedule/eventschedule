<?php

namespace App\Services\Imports;

use App\Models\Role;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\GeminiClient;
use App\Utils\MarkdownUtils;

/**
 * The whole description of a page's one event, when its event data carried only a summary.
 *
 * Ticket sites publish a sentence or two as the event's schema.org description and keep the
 * full text in the page, so a link import gave one sentence and no AI ran. This looks further,
 * cheapest first: the page's own markup (a microdata description, og:description, the meta
 * description), and only then one model call that copies the description from the page text.
 *
 * Nothing here writes a description. A markup candidate must hold the summary it replaces, and
 * the model's answer must be found in the page text, paragraph by paragraph, or it is not used.
 */
class FullDescription
{
    /** Under this many characters a description is a summary worth looking past. */
    public const THIN = 400;

    /** One paragraph under this is still a summary; a full description in one block is left alone. */
    private const ONE_PARAGRAPH = 1000;

    /** Under this after every look, the preview says the page had only a summary. */
    public const SUMMARY_ONLY = 200;

    /** The model is asked only when the page has at least this much more text than the summary. */
    public const MORE_TEXT = 300;

    /** Share of the model's answer that must be found in the page text. */
    private const COPIED = 0.9;

    public static function isThin(string $description): bool
    {
        $description = trim($description);
        $length = mb_strlen($description);

        return $length < self::THIN || ($length < self::ONE_PARAGRAPH && ! preg_match('/\n\s*\n/', $description));
    }

    public static function isSummaryOnly(string $description): bool
    {
        return mb_strlen(trim($description)) < self::SUMMARY_ONLY;
    }

    /**
     * The longest description the page's markup gives that holds the current one and is longer.
     * A microdata description that belongs to something other than an event (its organizer, an
     * offer) is not a candidate.
     */
    public static function fromMarkup(string $html, string $current): ?string
    {
        $xpath = new \DOMXPath(self::document($html));
        $currentKey = self::key($current);
        $best = null;
        $bestLength = mb_strlen($currentKey);

        foreach (self::candidates($xpath) as [$plain, $markdown, $isMeta]) {
            $key = self::key($plain);

            // A page's meta description is often the site's tagline: it stands in for the event's
            // only when it holds the summary the event data gave.
            if ($isMeta && $currentKey === '') {
                continue;
            }

            if (mb_strlen($key) > $bestLength && ($currentKey === '' || str_contains($key, $currentKey))) {
                $best = $markdown;
                $bestLength = mb_strlen($key);
            }
        }

        return $best;
    }

    /**
     * One model call that copies the description from the page text. Counted as an AI request
     * when the provider answered. Null when the answer is empty, not longer, or not the page's.
     */
    public static function fromModel(Role $role, string $eventName, string $current, string $pageText): ?string
    {
        $prompt = strtr((string) config('ai_prompts.event_description.base'), [
            ':event_name' => $eventName,
            ':summary' => trim($current) !== '' ? trim($current) : '-',
            ':text' => $pageText,
        ]);

        $answer = GeminiClient::structured($prompt, [
            'stage' => 'event_description',
            'schema' => ['type' => 'OBJECT', 'properties' => ['description' => ['type' => 'STRING']], 'required' => ['description']],
            'temperature' => 0,
            'timeout' => 55,
        ]);

        if ($answer === null) {
            return null;
        }

        UsageTrackingService::track(UsageTrackingService::GEMINI_PARSE_EVENT, $role->id);

        $description = trim((string) ($answer['description'] ?? ''));

        if (mb_strlen(self::key($description)) <= mb_strlen(self::key($current)) || ! self::isCopiedFrom($description, $pageText)) {
            return null;
        }

        return $description;
    }

    /**
     * Whether the text is the page's own: each paragraph, by its letters and digits, found in the
     * page text, for nearly all of it. A word the model fixed or a line it left out is not a
     * reason to refuse; a paragraph it wrote is.
     */
    public static function isCopiedFrom(string $text, string $pageText): bool
    {
        $page = self::key($pageText);
        $total = 0;
        $found = 0;

        // A link written as markdown is its words on the page.
        $text = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? $text;

        foreach (preg_split('/\n+/u', $text) ?: [] as $line) {
            $key = self::key($line);
            $total += mb_strlen($key);

            if ($key !== '' && str_contains($page, $key)) {
                $found += mb_strlen($key);
            }
        }

        return $total > 0 && $found / $total >= self::COPIED;
    }

    /** @return iterable<array{0: string, 1: string, 2: bool}> each candidate as plain text and as markdown, and whether it is the page's meta description */
    private static function candidates(\DOMXPath $xpath): iterable
    {
        foreach ($xpath->query('//*[@itemprop="description"]') ?: [] as $node) {
            if (! $node instanceof \DOMElement || ! self::describesAnEvent($node)) {
                continue;
            }

            if (strtolower($node->nodeName) === 'meta') {
                $plain = trim($node->getAttribute('content'));
                yield [$plain, $plain, false];

                continue;
            }

            $html = '';
            foreach ($node->childNodes as $child) {
                $html .= $node->ownerDocument->saveHTML($child);
            }

            $markdown = preg_match('/<(p|br|a|b|i|strong|em|ul|ol|li|div|span|h[1-6])\b[^>]*>/i', $html)
                ? trim(MarkdownUtils::convertHtmlToMarkdown($html))
                : trim(html_entity_decode($node->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            yield [$node->textContent, $markdown, false];
        }

        foreach (['//meta[@property="og:description"]/@content', '//meta[@name="description"]/@content'] as $query) {
            $node = $xpath->query($query)->item(0);
            if ($node && ($plain = trim($node->textContent)) !== '') {
                yield [$plain, $plain, true];
            }
        }
    }

    /** A microdata description belongs to the nearest item around it, which must be an event or none. */
    private static function describesAnEvent(\DOMElement $node): bool
    {
        for ($parent = $node->parentNode; $parent instanceof \DOMElement; $parent = $parent->parentNode) {
            if ($parent->hasAttribute('itemscope')) {
                $type = $parent->getAttribute('itemtype');

                return $type === '' || (bool) preg_match('/Event\b/', $type);
            }
        }

        return true;
    }

    private static function document(string $html): \DOMDocument
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // The XML declaration is how DOMDocument is told the bytes are UTF-8.
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * Letters and digits only, in lower case: how two copies of one text are compared whatever
     * their markup, spacing, punctuation and entities. A summary cut off mid-word ("a night of
     * mus...") is still found in the whole.
     */
    private static function key(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text));
    }
}
