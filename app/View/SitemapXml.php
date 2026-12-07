<?php

namespace App\View;

use Illuminate\Support\Carbon;

/**
 * The pieces of XML a sitemap is written in.
 */
final class SitemapXml
{
    public static function urlNode(string $loc, $lastmod = null): string
    {
        $xml = '    <url>'."\n";
        $xml .= '        <loc>'.self::escape($loc).'</loc>'."\n";

        // An empty <lastmod> is schema-invalid, and updated_at can be null on legacy rows.
        if ($lastmod = self::iso($lastmod)) {
            $xml .= '        <lastmod>'.$lastmod.'</lastmod>'."\n";
        }

        return $xml.'    </url>'."\n";
    }

    /**
     * XML-escape a URL for a <loc>.
     *
     * htmlspecialchars covers & < > " ' but leaves XML-illegal control characters in place, and a
     * single one of those makes the whole document non-well-formed - Google rejects the file, not
     * the offending row. Percent-encoding is NOT applied here: route() already encodes its own
     * parameters, so doing it again would double-encode every URL. Hand-concatenated segments are
     * encoded at the point they are joined instead.
     */
    public static function escape(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? $value;

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public static function iso($value): ?string
    {
        if (! $value) {
            return null;
        }

        return $value instanceof \DateTimeInterface
            ? Carbon::instance($value)->toIso8601String()
            : Carbon::parse($value)->toIso8601String();
    }
}
