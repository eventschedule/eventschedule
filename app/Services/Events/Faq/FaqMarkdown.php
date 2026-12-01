<?php

namespace App\Services\Events\Faq;

use App\Utils\HtmlPurifierUtils;
use HTMLPurifier;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\MarkdownConverter;

/**
 * An FAQ answer's HTML: light Markdown (paragraphs, line breaks, lists, bold, italics and links,
 * a bare address made a link) and nothing else. Not MarkdownUtils::convertToHtml(), which a
 * description needs and an answer does not: headings, images and ids would let one answer restyle
 * the page or take an id a script looks for. Raw HTML is shown as typed. HTMLPurifier is still the
 * boundary, and keeps a link's nofollow and new tab as a description's links have them.
 */
final class FaqMarkdown
{
    public const ALLOWED = 'p,br,ul,ol,li,strong,em,a[href|target|rel]';

    public static function toHtml(?string $markdown): ?string
    {
        if ($markdown === null || trim($markdown) === '') {
            return null;
        }

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => '<br>'],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new AutolinkExtension);

        $html = (new MarkdownConverter($environment))->convert($markdown)->getContent();
        // A line typed with a leading # is a paragraph here, not a heading in the middle of the page.
        $html = preg_replace('#<(/?)h[1-6]>#', '<$1p>', $html) ?? $html;

        $config = HtmlPurifierUtils::config();
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.Nofollow', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);

        return trim((new HTMLPurifier($config))->purify($html));
    }

    /** One line of plain text, for a preview or a mail: Markdown links as their words. */
    public static function plain(?string $markdown, int $limit = 0): string
    {
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', (string) $markdown) ?? (string) $markdown;
        $text = preg_replace('/[*_`#>]+/u', '', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return $limit > 0 ? Str::limit($text, $limit) : $text;
    }
}
