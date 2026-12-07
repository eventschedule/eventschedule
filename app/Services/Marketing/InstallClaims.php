<?php

namespace App\Services\Marketing;

/**
 * What this install may say about itself on a marketing page.
 */
final class InstallClaims
{
    /**
     * Comparison and replacement data as this install can stand behind it. The data itself is
     * pinned by golden fixtures (MarketingDataCharacterizationTest), so what the install does not
     * have is taken out here, on its way to the page: with no Azure app (outlook_sync_enabled())
     * no row, FAQ or summary sells Outlook sync or the Teams links that come with it.
     */
    public static function shown(array $data): array
    {
        if (outlook_sync_enabled()) {
            return $data;
        }

        $patterns = [
            // A clause about the Teams meetings the Outlook sync creates goes with it.
            '~,? and (?:the Outlook sync|with Outlook connected|a schedule synced with Outlook)[^.]*\.~' => '.',
            '~, and Outlook offers the same choices~' => '',
            '~, or an Outlook one,~' => '',
            '~Google Calendar, Outlook and (any )?CalDAV~' => 'Google Calendar and $1CalDAV',
            '~Google Calendar, Outlook or (a )?CalDAV~' => 'Google Calendar or $1CalDAV',
            '~Google, Outlook and CalDAV~' => 'Google and CalDAV',
            '~Google, Outlook or CalDAV~' => 'Google or CalDAV',
            '~Google, Outlook, CalDAV~' => 'Google, CalDAV',
            '~Google or Outlook~' => 'Google',
            '~Outlook and CalDAV~' => 'CalDAV',
        ];

        array_walk_recursive($data, function (&$value) use ($patterns) {
            if (is_string($value) && str_contains($value, 'Outlook')) {
                $value = preg_replace(array_keys($patterns), array_values($patterns), $value) ?? $value;
            }
        });

        return $data;
    }
}
