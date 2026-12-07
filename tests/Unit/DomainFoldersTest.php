<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A class of app/Services is in the folder of what it is about (docs/REFACTOR_PLAN.md, A5).
 *
 * Until 2026-12 some two hundred lay flat in app/Services and app/Utils, and finding one meant
 * knowing its name. They were filed one domain at a time; this keeps the next one from starting
 * the pile again.
 */
class DomainFoldersTest extends TestCase
{
    /** Names that cannot move, with the reason. */
    private const SERVICES = [
        // An update runs inside this class while it replaces the files under it.
        'AppUpdateService',
    ];

    /** Helpers that belong to no one part of the app. */
    private const UTILS = [
        'ColorUtils', 'CountryUtils', 'CssUtils', 'CsvUtils', 'DateUtils', 'HtmlPurifierUtils', 'JsonUtils',
        'MarkdownUtils', 'MoneyUtils', 'PhoneUtils', 'SlugUtils', 'TextUtils', 'TimezoneUtils', 'UrlUtils',
        // Any public form's guards.
        'HoneypotUtils', 'TurnstileUtils',
        // Named in config/sentry.php, which an install may have cached under this name.
        'SentryScrubber',
        // Aliases, for a past migration run by an older version's process (OldClassNamesTest).
        'EdgeAddress', 'ScheduleTypeLabel',
    ];

    public function test_a_service_is_in_the_folder_of_its_domain(): void
    {
        $this->assertSame([], array_values(array_diff($this->classesIn('app/Services'), self::SERVICES)),
            'These lie flat in app/Services. Put each in the folder of what it is about (App\Services\Ticketing, Events, Schedules ...).');
    }

    public function test_a_helper_of_one_domain_is_in_its_folder(): void
    {
        $this->assertSame([], array_values(array_diff($this->classesIn('app/Utils'), self::UTILS)),
            'These are new in app/Utils, which is for helpers no part of the app owns. Put each in the folder of what it is about under app/Services, or list it here.');
    }

    /** @return list<string> */
    private function classesIn(string $directory): array
    {
        return array_map(fn (string $file) => basename($file, '.php'), glob(dirname(__DIR__, 2).'/'.$directory.'/*.php'));
    }
}
