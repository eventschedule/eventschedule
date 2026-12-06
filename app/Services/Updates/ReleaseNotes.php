<?php

namespace App\Services\Updates;

use App\Utils\HtmlPurifierUtils;
use App\Utils\MarkdownUtils;
use HTMLPurifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What releases changed, in the words of their notes on GitHub, for the App Update panel and the
 * email. They come with the list of releases the daily version check asks GitHub for, so reading
 * them costs no call of their own, and are kept in the cache with it (PublishedRelease).
 */
final class ReleaseNotes
{
    /** Releases whose notes are kept: an install further behind is shown these and linked the rest. */
    private const KEEP = 10;

    /** Characters of one release's notes; several times the longest yet. */
    private const LENGTH = 20000;

    /** What notes may hold. No pictures: a page of the install loads nothing from anywhere else. */
    private const ALLOWED = 'p,br,ul,ol,li,strong,b,em,i,code,pre,blockquote,h2,h3,h4,a[href]';

    /**
     * Of GitHub's list of releases, newest first, as they are kept.
     *
     * @return list<array{version: string, date: string, body: string}>
     */
    public static function fromGithub(mixed $releases): array
    {
        $notes = [];

        foreach (array_slice(is_array($releases) ? array_values($releases) : [], 0, self::KEEP) as $release) {
            $version = is_array($release) ? ($release['tag_name'] ?? null) : null;
            $body = is_array($release) ? ($release['body'] ?? null) : null;

            if (is_string($version) && $version !== '' && is_string($body) && trim($body) !== '') {
                $date = $release['published_at'] ?? null;
                $notes[] = ['version' => $version, 'date' => is_string($date) ? $date : '', 'body' => mb_substr(trim($body), 0, self::LENGTH)];
            }
        }

        return $notes;
    }

    /**
     * The notes of every release after one version and up to another, newest first, to be shown.
     *
     * @param  array<int, mixed>  $notes  as kept (fromGithub()), perhaps by another version of the app
     * @return list<array{version: string, date: Carbon|null, html: string}>
     */
    public static function between(array $notes, string $after, string $upTo): array
    {
        $shown = [];

        foreach ($notes as $of) {
            $version = is_array($of) ? ($of['version'] ?? null) : null;

            if (is_string($version) && is_string($of['body'] ?? null) && self::compare($version, $after) > 0 && self::compare($version, $upTo) <= 0) {
                $shown[] = ['version' => $version, 'date' => self::date($of['date'] ?? null), 'html' => self::html($of['body'])];
            }
        }

        return $shown;
    }

    /**
     * The notes of one release, to be shown.
     *
     * @param  array<int, mixed>  $notes
     * @return list<array{version: string, date: Carbon|null, html: string}>
     */
    public static function of(array $notes, string $version): array
    {
        $one = array_values(array_filter($notes, fn ($of) => is_array($of) && is_string($of['version'] ?? null) && self::compare($of['version'], $version) === 0));

        return self::between(array_slice($one, 0, 1), '0', $version);
    }

    private static function compare(string $one, string $two): int
    {
        return version_compare(ltrim($one, 'vV'), ltrim($two, 'vV'));
    }

    private static function date(mixed $date): ?Carbon
    {
        try {
            return is_string($date) && $date !== '' ? Carbon::parse($date) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Sanitized twice over: as a description is, then down to what notes may hold. */
    private static function html(string $body): string
    {
        return Cache::remember('app_update.notes.'.md5($body.self::ALLOWED), 86400, function () use ($body) {
            $config = HtmlPurifierUtils::config();
            $config->set('HTML.Allowed', self::ALLOWED);
            $config->set('HTML.TargetBlank', true);
            $config->set('HTML.Nofollow', true);
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            $config->set('AutoFormat.RemoveEmpty', true);

            return (new HTMLPurifier($config))->purify((string) MarkdownUtils::convertToHtml($body));
        });
    }
}
