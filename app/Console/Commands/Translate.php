<?php

namespace App\Console\Commands;

use App\Jobs\RegenerateRoleTranslations;
use App\Models\Event;
use App\Models\EventFaq;
use App\Models\EventPart;
use App\Models\EventRole;
use App\Models\Role;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\Translator;
use App\Services\Events\EventTranslations;
use App\Services\Translation\TranslationGlossary;
use App\Services\Translation\TranslationQueue;
use App\Utils\MarkdownUtils;
use App\Utils\TextUtils;
use App\Utils\UrlUtils;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Fills the `_en` columns (which hold whatever each schedule's translation TARGET language is,
 * not necessarily English) by sending the authored text to the AI provider.
 *
 * Three properties matter and are easy to break:
 *
 * - Fair ordering. Rows are processed never-translated first, then longest-waiting, NOT by id.
 *   With an id ordering a budgeted run always spends its whole slice on the same low-id rows and
 *   a newer schedule is never reached, which is how schedules end up permanently untranslated.
 * - No work, no cost. A row can match the coarse SQL filter while having nothing left to
 *   translate (the JSON-column branches stay true forever once set). Those rows must not sleep
 *   and must not burn budget - they get their timestamp bumped so fair ordering parks them.
 * - `translation_attempts` counts CONSECUTIVE FAILURES, not attempts. A failed AI call is never
 *   persisted, so the column stays selectable and the row retries after a cooldown.
 */
class Translate extends Command
{
    protected $signature = 'app:translate
        {--role_id= : Translate only a specific schedule, by ID}
        {--subdomain= : Translate only a specific schedule, by subdomain}
        {--event_id= : Translate only a specific event, by ID}
        {--event_slug= : Translate only a specific event, by slug}
        {--max-seconds= : Stop cleanly after this many seconds (0 = no limit)}
        {--reset : Discard the target\'s existing translations first, then re-translate (requires a target)}
        {--force : Ignore the stuck-attempt threshold and the retry cooldown}
        {--dry-run : Report what would be translated, in order, without calling the AI}
        {--debug : Enable debug mode with verbose logging}';

    protected $description = 'Translate schedule and event content into each schedule\'s target language';

    /**
     * Rows a single pass will look at per run. Far above what a budgeted run gets through; it is
     * a memory bound on the id query, not a throttle.
     */
    private const BATCH = 500;

    /** Role columns translated one string at a time, source column => target is "{$field}_en". */
    private const ROLE_TEXT_FIELDS = [
        'name', 'description', 'short_description', 'address1', 'address2',
        'city', 'state', 'request_terms', 'banner_message', 'sponsor_section_title',
    ];

    /**
     * Longest value the translation target for each SOURCE field can hold.
     *
     * Only the varchar(255) targets are listed; an absent field means a TEXT target and no ceiling.
     * A field name means the same width in every table these passes write - events.name_en,
     * event_parts.name_en, event_role.name_translated and roles.name_en are all varchar(255) - so
     * one flat map keyed by the field the loops already iterate over covers every call site.
     * TranslateCommandTest asserts that against the live schema, so a new column cannot quietly
     * appear without an entry here.
     */
    private const TARGET_MAX_LENGTH = [
        'name' => 255,
        'address1' => 255,
        'address2' => 255,
        'city' => 255,
        'state' => 255,
        'sponsor_section_title' => 255,
        'question' => 255,
    ];

    /**
     * A result longer than its source by more than this is the model having answered the wrong
     * question - describing or expanding the text instead of translating it - rather than a
     * translation that ran long. The value that reached production was a 19-character venue name
     * that came back as a 322-character description of the venue.
     */
    private const MAX_EXPANSION_RATIO = 3;

    private bool $debug = false;

    private bool $dryRun = false;

    private bool $force = false;

    /** Absolute microtime the whole command must stop by, or null when unbudgeted. */
    private ?float $overallDeadline = null;

    /** Absolute microtime the current pass must stop by, or null when unbudgeted. */
    private ?float $passDeadline = null;

    /**
     * Where the last unattended run leaves its summary, for /admin/queue.
     *
     * The cache, not a table: this is one small row that is rewritten every 15 minutes and is
     * worthless once stale, which is a migration nobody should have to run. It is also the only
     * channel that works - a scheduled command's stdout is discarded on both rails, so the
     * counts the run already prints reach nobody.
     *
     * Seven days matches the per-rail scheduler heartbeat keys. A summary older than that is
     * indistinguishable from no summary, and both render as "not measured yet".
     */
    public const LAST_RUN_CACHE_KEY = 'translate.last_run';

    public const LAST_RUN_CACHE_DAYS = 7;

    /** Rows this run sent to the AI and saved. */
    private int $translatedCount = 0;

    /** Rows this run sent to the AI that came back unusable. */
    private int $failedCount = 0;

    /** Rows this run opened and found nothing to do in. No AI call, no pause, no spend. */
    private int $parkedCount = 0;

    /** Set when a pass stopped on its time budget rather than running out of rows. */
    private bool $budgetReached = false;

    /** The schedule's glossary while translateRole() runs its batch lists; empty otherwise. */
    private array $batchGlossary = [];

    public function handle()
    {
        $this->debug = (bool) $this->option('debug');
        $this->dryRun = (bool) $this->option('dry-run');
        $this->force = (bool) $this->option('force');

        // --dry-run makes no AI calls, so it has to keep working on an install with no key -
        // it is the only way to inspect what the cron would do.
        if (! $this->dryRun && ! config('services.google.gemini_key') && ! config('services.openai.api_key')) {
            $this->info('No AI API key found, skipping...');

            return self::SUCCESS;
        }

        $roleId = $this->resolveRoleId();
        if ($roleId === false) {
            return self::FAILURE;
        }

        $eventId = $this->resolveEventId();
        if ($eventId === false) {
            return self::FAILURE;
        }

        if ($this->option('reset') && ! $this->resetTranslations($roleId, $eventId)) {
            return self::FAILURE;
        }

        $this->startBudget(targeted: (bool) ($roleId || $eventId));

        if ($roleId) {
            $passes = [
                fn () => $this->translateRoles($roleId),
                // Without this the escape hatch cannot fix a schedule: its own events would be
                // left to the unfiltered platform-wide pass that may never reach them.
                fn () => $this->translateEvents(null, $roleId),
                fn () => $this->translateCuratorEvents(null, $roleId),
                fn () => $this->translateEventParts(null, $roleId),
                fn () => $this->translateEventFaqs(null, $roleId),
            ];
        } elseif ($eventId) {
            $passes = [
                fn () => $this->translateEvents($eventId),
                fn () => $this->translateCuratorEvents($eventId),
                fn () => $this->translateEventParts($eventId),
                fn () => $this->translateEventFaqs($eventId),
            ];
        } else {
            $passes = [
                fn () => $this->translateRoles(),
                fn () => $this->translateEvents(),
                fn () => $this->translateCuratorEvents(),
                fn () => $this->translateEventParts(),
                fn () => $this->translateEventFaqs(),
            ];
        }

        $remaining = count($passes);
        $startedAt = microtime(true);

        // Every row of a schedule asks for the same glossary: read each once per run.
        TranslationGlossary::memoize();

        try {
            foreach ($passes as $pass) {
                $this->beginPass($remaining--);
                $this->runTranslateStep($pass);
            }
        } finally {
            TranslationGlossary::forget();
        }

        $this->recordRunSummary($startedAt, targeted: (bool) ($roleId || $eventId));

        return self::SUCCESS;
    }

    /**
     * Leave behind what this run actually got through, so /admin/queue can report a MEASURED
     * drain rate instead of arithmetic over the configured budget.
     *
     * Arithmetic would be wrong in both directions and could not tell which: parked rows cost no
     * pause at all, so a run can clear hundreds of them in the time the estimate allows for
     * sixteen, while a run that spends its budget on failures clears none. The command is the
     * only place that knows, and it already counts all three.
     *
     * Skipped for a dry run (it did nothing) and for a targeted run (an operator translating one
     * schedule by hand is not the cron, and its rate says nothing about how the queue drains).
     * usage_daily cannot serve this: UsageTrackingService::track() returns early when the install
     * is not hosted, so every selfhost install would show a blank rate for ever.
     */
    private function recordRunSummary(float $startedAt, bool $targeted): void
    {
        if ($this->dryRun || $targeted) {
            return;
        }

        Cache::put(self::LAST_RUN_CACHE_KEY, [
            'at' => now()->timestamp,
            'seconds' => round(microtime(true) - $startedAt, 1),
            'translated' => $this->translatedCount,
            'failed' => $this->failedCount,
            'parked' => $this->parkedCount,
            'budget_reached' => $this->budgetReached,
        ], now()->addDays(self::LAST_RUN_CACHE_DAYS));
    }

    private function runTranslateStep(callable $step): void
    {
        try {
            $step();
        } catch (\Throwable $e) {
            $this->error("Translation step failed: {$e->getMessage()}");
            report($e);
        }
    }

    // ------------------------------------------------------------------
    // Reset
    // ------------------------------------------------------------------

    /**
     * Discard the target's cached translations so the passes below regenerate them.
     *
     * This exists because every selection query matches on `whereNull('name_en')`, while older code
     * wrote EMPTY STRINGS whenever a row's source language equalled its target. Those rows are
     * invisible to the command - and `--force` does not reach them either, since it bypasses the
     * attempt threshold rather than the NULL check. Without this the only recovery was a hand-rolled
     * tinker call.
     *
     * @return bool false when the run should abort
     */
    private function resetTranslations(?int $roleId, ?int $eventId): bool
    {
        // Deliberately target-only. A platform-wide reset would discard every translation on the
        // install and re-buy all of them from the AI provider.
        if (! $roleId && ! $eventId) {
            $this->error('--reset needs a target: pass --subdomain, --role_id, --event_id or --event_slug.');

            return false;
        }

        if ($this->dryRun) {
            $this->info('[dry-run] --reset would discard existing translations for the target first.');

            return true;
        }

        $what = $roleId ? "schedule #{$roleId} and its events" : "event #{$eventId}";

        if ($this->input->isInteractive() && ! $this->confirm("Discard existing translations for {$what} and regenerate them?", true)) {
            $this->info('Aborted.');

            return false;
        }

        if ($roleId) {
            $role = Role::find($roleId);

            if (! $role) {
                $this->error("Schedule not found: {$roleId}");

                return false;
            }

            // Same operation the app already performs when an owner changes the target language, so
            // reuse it rather than re-deriving which columns and which related rows to clear: it
            // handles the role's scalar and JSON `_en` values, its events and parts, the attempt
            // counters, and the sub-schedule names the cron never touches. Its curator/talent
            // scoping is the behaviour we want here too.
            // Keeping corrections made by hand: the language is not changing, and the event reset
            // below keeps them too, so both targets of --reset treat them alike.
            RegenerateRoleTranslations::dispatchSync($role, keepCorrections: true);

            $this->info("Reset translations for schedule #{$roleId}.");

            return true;
        }

        $event = Event::find($eventId);

        if (! $event) {
            $this->error("Event not found: {$eventId}");

            return false;
        }

        // Query-builder updates so no model events fire: Event::saving() would re-derive the `_html`
        // columns from the values being nulled.
        // Except what somebody corrected by hand: that is a person's wording, not a cached answer.
        $reset = ['translation_attempts' => 0];
        foreach (['name', 'short_description', 'description'] as $field) {
            if (! (new EventTranslations($event))->translationIsManual($field)) {
                $reset[$field.'_en'] = null;
                if ($field === 'description') {
                    $reset['description_html_en'] = null;
                }
            }
        }
        Event::where('id', $event->id)->update($reset);

        EventPart::where('event_id', $event->id)->update([
            'name_en' => null,
            'description_en' => null,
            'description_html_en' => null,
            'translation_attempts' => 0,
        ]);

        EventFaq::where('event_id', $event->id)->update([
            'question_en' => null,
            'answer_en' => null,
            'answer_html_en' => null,
            'translation_attempts' => 0,
        ]);

        EventRole::where('event_id', $event->id)->update([
            'name_translated' => null,
            'short_description_translated' => null,
            'description_translated' => null,
            'description_html_translated' => null,
            'translation_attempts' => 0,
        ]);

        $this->info("Reset translations for event #{$eventId}.");

        return true;
    }

    // ------------------------------------------------------------------
    // Passes
    // ------------------------------------------------------------------

    public function translateRoles($roleId = null)
    {
        $this->info('Starting translation of schedules...');

        $query = TranslationQueue::roles($roleId);

        if ($roleId) {
            $this->info("Filtering for schedule ID: $roleId");
        }

        $this->applyRetryScope($query);

        $ids = $this->selectIds($query);

        if ($this->dryRun) {
            $this->reportSelection('roles', $ids);

            return;
        }

        $translated = 0;
        $upToDate = 0;

        foreach ($ids as $id) {
            if ($this->outOfTime('roles')) {
                break;
            }

            $role = Role::find($id);
            if (! $role || $this->isCooledDown($role)) {
                continue;
            }

            if (! $this->roleNeedsTranslation($role)) {
                $this->markChecked($role);
                $upToDate++;

                continue;
            }

            try {
                if ($this->translateRole($role)) {
                    $translated++;
                    $this->pause();
                }
            } catch (\Throwable $e) {
                $this->error("Failed to translate schedule ID: {$role->id} - {$e->getMessage()}");
                report($e);
                $this->recordFailure($role, $role->id);
            }
        }

        $this->info("Schedules: {$translated} translated, {$upToDate} already up to date, ".count($ids).' examined.');
    }

    public function translateEvents($eventId = null, $roleId = null)
    {
        $this->info('Starting translation of events...');

        $query = TranslationQueue::events($eventId, $roleId);

        if ($eventId) {
            $this->info("Filtering for event ID: $eventId");
        } elseif ($roleId) {
            $this->info("Filtering for schedule ID: $roleId");
        }

        $this->applyRetryScope($query);

        // Events somebody typed in go first. The order below takes never-translated rows before
        // anything else, and a feed's first read is a hundred of those at once: without this, an
        // event added by hand that afternoon waited behind all of them.
        $query->orderByRaw('(import_source <=> ?) ASC', [Event::IMPORT_FEED]);

        $ids = $this->selectIds($query);

        if ($this->dryRun) {
            $this->reportSelection('events', $ids);

            return;
        }

        $translated = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            if ($this->outOfTime('events')) {
                break;
            }

            // Load the whole row: Event::saving() re-derives every `_html` column from the model,
            // so saving a partially selected Event would blank them.
            $event = Event::with(['roles', 'creatorRole'])->find($id);
            if (! $event || $this->isCooledDown($event)) {
                continue;
            }

            try {
                $toLang = $event->getTranslationLanguageCode();
                $fromLang = $event->getLanguageCode();

                if ($fromLang == $toLang) {
                    // Source already equals the target: mark it done with empty strings so the row
                    // drops out of the query instead of being re-examined every run.
                    // Never over a correction somebody made by hand (EventTranslations::translationIsManual()).
                    foreach (['name', 'description', 'short_description'] as $field) {
                        if (! (new EventTranslations($event))->translationIsManual($field)) {
                            $event->{"{$field}_en"} = '';
                        }
                    }
                    $event->save();
                    $this->parkedCount++;
                    $skipped++;

                    continue;
                }

                // The schedule's name as it is translated, and the glossaries of the schedules
                // the event belongs to (Details > Translation glossary).
                $glossary = TranslationGlossary::forEvent($event, $fromLang, $toLang);

                $calls = 0;
                $successes = 0;

                foreach (['name', 'description', 'short_description'] as $field) {
                    // A correction made by hand is a person's, never the model's to replace.
                    if ($event->{$field} && ! $event->{"{$field}_en"} && ! (new EventTranslations($event))->translationIsManual($field)) {
                        $value = $this->translateText($event->{$field}, $fromLang, $toLang, $glossary, $calls, $successes, $field);
                        if ($value !== null) {
                            $event->{"{$field}_en"} = $value;
                            $this->debugLine("Event {$event->id} {$field}: '{$event->{$field}}' -> '{$value}'");
                        }
                    }
                }

                if ($calls === 0) {
                    $this->markChecked($event);

                    continue;
                }

                $this->recordOutcome($event, $successes, $event->creator_role_id ?? 0);
                $event->save();
                $translated++;
                $this->pause();
            } catch (\Throwable $e) {
                $this->error("Failed to translate event ID: {$event->id} - {$e->getMessage()}");
                report($e);
                $this->recordFailure($event, $event->creator_role_id ?? 0);
            }
        }

        $this->info("Events: {$translated} translated, {$skipped} same-language, ".count($ids).' examined.');
    }

    public function translateCuratorEvents($eventId = null, $roleId = null)
    {
        $this->info('Starting translation of curator events...');

        $query = TranslationQueue::curatorEvents($eventId, $roleId);

        if ($eventId) {
            $this->info("Filtering for event ID: $eventId");
        }

        if ($roleId) {
            $this->info("Filtering for schedule ID: $roleId");
        }

        $this->applyRetryScope($query);

        $ids = $this->selectIds($query);

        if ($this->dryRun) {
            $this->reportSelection('curator-events', $ids);

            return;
        }

        $translated = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            if ($this->outOfTime('curator events')) {
                break;
            }

            $eventRole = EventRole::with('role', 'event')->find($id);
            if (! $eventRole || ! $eventRole->event || ! $eventRole->role || $this->isCooledDown($eventRole)) {
                continue;
            }

            try {
                $fromLang = $eventRole->event->getLanguageCode();
                // A curator shows aggregated events in its OWN authored language, not in its
                // translation target - the target governs the curator's own copy, and the pivot
                // `_translated` columns are what the curator's page reads.
                $toLang = $eventRole->role->language_code;

                if ($fromLang == $toLang) {
                    $eventRole->name_translated = '';
                    $eventRole->description_translated = '';
                    $eventRole->short_description_translated = '';
                    $eventRole->save();
                    $this->parkedCount++;
                    $skipped++;

                    continue;
                }

                $calls = 0;
                $successes = 0;

                foreach (['name', 'description', 'short_description'] as $field) {
                    $target = "{$field}_translated";
                    if ($eventRole->event->{$field} && ! $eventRole->{$target}) {
                        // The owner corrected this field into the curator's own language: that
                        // wording is the translation (Event::textInLanguage() shows it first), so
                        // no second copy is bought.
                        if ((new EventTranslations($eventRole->event))->translationIsManual($field) && $eventRole->event->getTranslationLanguageCode() === $toLang) {
                            continue;
                        }
                        $value = $this->translateText($eventRole->event->{$field}, $fromLang, $toLang, TranslationGlossary::forCurator($eventRole->role, $eventRole->event, $fromLang, $toLang), $calls, $successes, $field);
                        if ($value !== null) {
                            $eventRole->{$target} = $value;
                            if ($field === 'description') {
                                $eventRole->description_html_translated = MarkdownUtils::convertToHtml($value);
                            }
                            $this->debugLine("Curator event {$eventRole->id} {$field} -> '{$value}'");
                        }
                    }
                }

                if ($calls === 0) {
                    $this->markChecked($eventRole);

                    continue;
                }

                $this->recordOutcome($eventRole, $successes, $eventRole->role_id);
                $eventRole->save();
                $translated++;
                $this->pause();
            } catch (\Throwable $e) {
                $this->error("Failed to translate curator event ID: {$id} - {$e->getMessage()}");
                report($e);
                $this->recordFailure($eventRole, $eventRole->role_id);
            }
        }

        $this->info("Curator events: {$translated} translated, {$skipped} same-language, ".count($ids).' examined.');
    }

    public function translateEventParts($eventId = null, $roleId = null)
    {
        $this->info('Starting translation of event parts...');

        $query = TranslationQueue::eventParts($eventId, $roleId);

        if ($eventId) {
            $this->info("Filtering for event ID: $eventId");
        } elseif ($roleId) {
            $this->info("Filtering for schedule ID: $roleId");
        }

        $this->applyRetryScope($query);

        $ids = $this->selectIds($query);

        if ($this->dryRun) {
            $this->reportSelection('event-parts', $ids);

            return;
        }

        $translated = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            if ($this->outOfTime('event parts')) {
                break;
            }

            $part = EventPart::with(['event.roles', 'event.creatorRole'])->find($id);
            if (! $part || ! $part->event || $this->isCooledDown($part)) {
                continue;
            }

            try {
                $fromLang = $part->event->getLanguageCode();
                $toLang = $part->event->getTranslationLanguageCode();

                if ($fromLang == $toLang) {
                    $part->name_en = '';
                    $part->description_en = '';
                    $part->save();
                    $this->parkedCount++;
                    $skipped++;

                    continue;
                }

                $glossary = TranslationGlossary::forEvent($part->event, $fromLang, $toLang);

                $calls = 0;
                $successes = 0;

                foreach (['name', 'description'] as $field) {
                    if ($part->{$field} && ! $part->{"{$field}_en"}) {
                        $value = $this->translateText($part->{$field}, $fromLang, $toLang, $glossary, $calls, $successes, $field);
                        if ($value !== null) {
                            $part->{"{$field}_en"} = $value;
                            $this->debugLine("Event part {$part->id} {$field} -> '{$value}'");
                        }
                    }
                }

                if ($calls === 0) {
                    $this->markChecked($part);

                    continue;
                }

                $this->recordOutcome($part, $successes, $part->event->creator_role_id ?? 0);
                $part->save();
                $translated++;
                $this->pause();
            } catch (\Throwable $e) {
                $this->error("Failed to translate event part ID: {$id} - {$e->getMessage()}");
                report($e);
                $this->recordFailure($part, $part->event->creator_role_id ?? 0);
            }
        }

        $this->info("Event parts: {$translated} translated, {$skipped} same-language, ".count($ids).' examined.');
    }

    public function translateEventFaqs($eventId = null, $roleId = null)
    {
        $this->info('Starting translation of event FAQs...');

        $query = TranslationQueue::eventFaqs($eventId, $roleId);

        if ($eventId) {
            $this->info("Filtering for event ID: $eventId");
        } elseif ($roleId) {
            $this->info("Filtering for schedule ID: $roleId");
        }

        $this->applyRetryScope($query);

        $ids = $this->selectIds($query);

        if ($this->dryRun) {
            $this->reportSelection('event-faqs', $ids);

            return;
        }

        $translated = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            if ($this->outOfTime('event FAQs')) {
                break;
            }

            $faq = EventFaq::with(['event.roles', 'event.creatorRole'])->find($id);
            if (! $faq || ! $faq->event || $this->isCooledDown($faq)) {
                continue;
            }

            try {
                $fromLang = $faq->event->getLanguageCode();
                $toLang = $faq->event->getTranslationLanguageCode();

                if ($fromLang == $toLang) {
                    $faq->question_en = '';
                    $faq->answer_en = '';
                    $faq->save();
                    $this->parkedCount++;
                    $skipped++;

                    continue;
                }

                $glossary = TranslationGlossary::forEvent($faq->event, $fromLang, $toLang);

                $calls = 0;
                $successes = 0;

                foreach (['question', 'answer'] as $field) {
                    if ($faq->{$field} && ! $faq->{"{$field}_en"}) {
                        $value = $this->translateText($faq->{$field}, $fromLang, $toLang, $glossary, $calls, $successes, $field);
                        if ($value !== null) {
                            $faq->{"{$field}_en"} = $value;
                            $this->debugLine("Event FAQ {$faq->id} {$field} -> '{$value}'");
                        }
                    }
                }

                if ($calls === 0) {
                    $this->markChecked($faq);

                    continue;
                }

                $this->recordOutcome($faq, $successes, $faq->event->creator_role_id ?? 0);
                $faq->save();
                $translated++;
                $this->pause();
            } catch (\Throwable $e) {
                $this->error("Failed to translate event FAQ ID: {$id} - {$e->getMessage()}");
                report($e);
                $this->recordFailure($faq, $faq->event->creator_role_id ?? 0);
            }
        }

        $this->info("Event FAQs: {$translated} translated, {$skipped} same-language, ".count($ids).' examined.');
    }

    // ------------------------------------------------------------------
    // Role translation
    // ------------------------------------------------------------------

    /** Returns true when at least one AI call was made for this schedule. */
    private function translateRole(Role $role): bool
    {
        $fromLang = $role->language_code;
        $toLang = $role->translation_language_code;

        $this->debugLine("Processing schedule {$role->id} ({$role->subdomain}): {$fromLang} -> {$toLang}");

        $calls = 0;
        $successes = 0;

        // The owner's glossary (Details > Translation glossary), for every field below and for the
        // lists translated in batches (sponsors, custom fields, labels, categories).
        $ownGlossary = TranslationGlossary::forRole($role, $fromLang, $toLang);
        $this->batchGlossary = $ownGlossary;

        // Translate the name first so every later field can reuse it as a glossary entry and stay
        // consistent with how the schedule is titled.
        if ($role->name && ! $role->name_en) {
            $value = $this->translateText($role->name, $fromLang, $toLang, $ownGlossary, $calls, $successes, 'name');
            if ($value !== null) {
                $role->name_en = $value;
            }
        }

        $glossary = $ownGlossary;
        if ($role->name && $role->name_en && ! array_key_exists($role->name, $glossary)) {
            $glossary[$role->name] = $role->name_en;
        }

        foreach (self::ROLE_TEXT_FIELDS as $field) {
            if ($field === 'name') {
                continue;
            }

            if ($role->{$field} && ! $role->{"{$field}_en"}) {
                $value = $this->translateText($role->{$field}, $fromLang, $toLang, $glossary, $calls, $successes, $field);
                if ($value !== null) {
                    $role->{"{$field}_en"} = $value;
                    $this->debugLine("Schedule {$role->id} {$field} -> '{$value}'");
                }
            }
        }

        try {
            $this->translateSponsorLogos($role, $fromLang, $toLang, $calls, $successes);
            $this->translateCustomFields($role, $fromLang, $toLang, $calls, $successes);
            $this->translateCustomLabels($role, $fromLang, $toLang, $calls, $successes);
            $this->translateEventCategories($role, $fromLang, $toLang, $calls, $successes);
        } finally {
            $this->batchGlossary = [];
        }

        if ($calls === 0) {
            $this->markChecked($role);

            return false;
        }

        $this->recordOutcome($role, $successes, $role->id);
        $role->save();

        return true;
    }

    private function translateSponsorLogos(Role $role, string $from, string $to, int &$calls, int &$successes): void
    {
        $sponsors = $this->decodeSponsorLogos($role);
        $pending = $this->pendingEntries($sponsors, 'name', 'name_en');

        if (empty($pending)) {
            return;
        }

        $translations = $this->translateBatch($pending, $from, $to, $calls, $successes, 'sponsor names');

        foreach ($pending as $idx => $name) {
            if (isset($translations[$name])) {
                $sponsors[$idx]['name_en'] = $translations[$name];
            }
        }

        $role->sponsor_logos = json_encode($sponsors);
    }

    private function translateCustomFields(Role $role, string $from, string $to, int &$calls, int &$successes): void
    {
        $fields = $role->event_custom_fields;
        if (! is_array($fields)) {
            return;
        }

        $pending = $this->pendingEntries($fields, 'name', 'name_en');

        if (! empty($pending)) {
            $translations = $this->translateBatch($pending, $from, $to, $calls, $successes, 'custom field names');
            foreach ($pending as $key => $name) {
                if (isset($translations[$name])) {
                    $fields[$key]['name_en'] = $translations[$name];
                }
            }
        }

        $optionValues = [];
        $dropdownKeys = [];
        foreach ($fields as $key => $config) {
            if (! is_array($config)) {
                continue;
            }
            if (in_array($config['type'] ?? '', ['dropdown', 'multiselect'], true)
                && ! empty($config['options']) && empty($config['options_en'])) {
                foreach ($this->splitOptions($config['options']) as $option) {
                    $optionValues[$option] = $option;
                }
                $dropdownKeys[] = $key;
            }
        }

        if (! empty($optionValues)) {
            $calls++;
            $this->debugLine('Translating '.count($optionValues).' custom field option values');
            $translations = Translator::translateCustomFieldOptions(array_values($optionValues), $from, $to, TranslationGlossary::relevant($this->batchGlossary, array_values($optionValues)));

            // An option that IS a glossary term is answered by the glossary.
            foreach ($optionValues as $option) {
                if (($fixed = TranslationGlossary::exactMatch($this->batchGlossary, $option)) !== null) {
                    $translations[$option] = $fixed;
                }
            }

            if (! empty($translations)) {
                // Only write a dropdown whose options ALL came back. The old code counted any
                // non-empty response as a success and fell back to `?? $option`, so a response
                // whose keys were re-cased or trimmed - the exact failure translateBatch() guards
                // against a few lines below - wrote the untranslated SOURCE into options_en.
                // roleNeedsTranslation() then saw a non-empty options_en for ever: permanently
                // untranslated, never retried, and invisible to the stuck-records panel. A
                // partial write is worse than none, because it locks the bad values in.
                foreach ($dropdownKeys as $key) {
                    $options = $this->splitOptions($fields[$key]['options']);
                    $translated = [];

                    foreach ($options as $option) {
                        if (! isset($translations[$option])) {
                            continue 2;
                        }

                        $translated[] = $translations[$option];
                    }

                    $fields[$key]['options_en'] = implode(', ', $translated);
                    $successes++;
                }
            }
        }

        $role->event_custom_fields = $fields;
    }

    private function translateCustomLabels(Role $role, string $from, string $to, int &$calls, int &$successes): void
    {
        $labels = $role->custom_labels;
        $pending = $this->pendingEntries($labels, 'value', 'value_en');

        if (empty($pending)) {
            return;
        }

        $translations = $this->translateBatch($pending, $from, $to, $calls, $successes, 'custom labels');

        foreach ($pending as $key => $value) {
            if (isset($translations[$value])) {
                $labels[$key]['value_en'] = $translations[$value];
            }
        }

        $role->custom_labels = $labels;
    }

    private function translateEventCategories(Role $role, string $from, string $to, int &$calls, int &$successes): void
    {
        $categories = $role->event_categories;
        $pending = $this->pendingEntries($categories, 'name', 'name_en');

        if (empty($pending)) {
            return;
        }

        $translations = $this->translateBatch($pending, $from, $to, $calls, $successes, 'event categories');

        foreach ($pending as $idx => $name) {
            if (isset($translations[$name])) {
                $categories[$idx]['name_en'] = $translations[$name];
            }
        }

        $role->event_categories = $categories;
    }

    /**
     * @param  array<int|string, string>  $pending  keyed by entry index, valued by the source text
     * @return array<string, string> source text => translation, empty when the call failed
     */
    private function translateBatch(array $pending, string $from, string $to, int &$calls, int &$successes, string $label): array
    {
        $calls++;
        $this->debugLine('Translating '.count($pending).' '.$label);

        $translations = Translator::translateCustomFieldNames(array_values($pending), $from, $to, TranslationGlossary::relevant($this->batchGlossary, array_values($pending)));

        // An entry that IS a glossary term (a sponsor called "Drinx") is answered by the glossary,
        // whatever the model did with it.
        foreach ($pending as $value) {
            if (($fixed = TranslationGlossary::exactMatch($this->batchGlossary, $value)) !== null) {
                $translations[$value] = $fixed;
            }
        }

        // Count a success only when the call actually resolved something we asked for. A non-empty
        // response is not enough: the model can return a map whose keys have been re-cased, trimmed
        // or renamed, in which case the callers write nothing back. Treating that as a success would
        // reset translation_attempts every run, so the row would be re-selected and re-billed
        // forever with the failure counter never rising to reach the cooldown.
        $resolved = 0;
        foreach ($pending as $value) {
            if (isset($translations[$value])) {
                $resolved++;
            }
        }

        if ($resolved > 0) {
            $successes++;
        }

        return $translations;
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    /**
     * Translate one string, counting the call and whether it produced usable text.
     *
     * Translator::translate() returns null on quota, timeout and 503, which is indistinguishable
     * from a genuinely empty translation. Persisting that would leave the column non-selectable
     * (or wipe a good value), so a failure returns null and the caller leaves the column alone.
     *
     * $field is REQUIRED, not defaulted, so a call site added later cannot silently opt out of the
     * length guard: it names the source field, which is how acceptTranslation() finds the ceiling.
     */
    private function translateText(?string $text, string $from, string $to, array $glossary, int &$calls, int &$successes, string $field): ?string
    {
        if (! $text) {
            return null;
        }

        // A text that IS a glossary term ("Drink & Draw" as an event's name) needs nobody to
        // translate it. Counted as a call that succeeded, so the row is saved and stamped.
        if (($fixed = TranslationGlossary::exactMatch($glossary, $text)) !== null) {
            $calls++;
            $successes++;

            return $fixed;
        }

        // Only the glossary terms this text uses (Details > Translation glossary can hold a hundred).
        $glossary = TranslationGlossary::relevant($glossary, $text);

        $calls++;
        $maxLength = self::TARGET_MAX_LENGTH[$field] ?? null;
        $options = [
            // Tell the model what it is looking at. A bare proper noun with no context is what
            // invited the "describe the venue" answer in the first place. Anything else with a
            // ceiling is a short field (address, city, state, a heading); the rest is prose.
            'kind' => $field === 'name' ? 'name' : ($maxLength !== null ? 'short' : 'body'),
            'max_length' => $maxLength,
        ];
        $value = Translator::translate($text, $from, $to, $glossary, $options);

        // A prompt is a request, not a guarantee: a term the glossary keeps as written that the
        // answer lost is asked for once more, naming it. A second miss is kept and logged rather
        // than refused: refusing would leave the text untranslated and buy the same call again
        // after every cooldown, and an otherwise good translation is worth more to a visitor.
        if (is_string($value) && trim($value) !== '' && ($lost = TranslationGlossary::missingKept($glossary, $text, $value))) {
            $retry = Translator::translate($text, $from, $to, $glossary, $options + ['keep_reminder' => $lost]);

            if (is_string($retry) && trim($retry) !== '') {
                $value = $retry;
            }

            if ($stillLost = TranslationGlossary::missingKept($glossary, $text, $value)) {
                Log::warning('Translate: a glossary term was not kept as written', [
                    'field' => $field,
                    'terms' => $stillLost,
                    'source' => Str::limit($text, 120),
                    'value' => Str::limit($value, 200),
                ]);
            }
        }

        // Strictly before the guard below: a null here still means quota/timeout/503, exactly as
        // the docblock says, and must not be conflated with a value we chose to reject.
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $accepted = $this->acceptTranslation($text, $value, $maxLength);

        if ($accepted === null) {
            $this->reportRejectedTranslation($field, $text, $value);

            return null;
        }

        $successes++;

        return $accepted;
    }

    /**
     * Decide what to do with a translation that does not fit its column.
     *
     * Two failure modes, and they need opposite answers. A model that answered from world
     * knowledge instead of translating ("Vakantiepark Sandur" -> a 322-character paragraph about
     * the park) must be REJECTED: storing the first 255 characters of that as an event's English
     * name is worse than leaving it untranslated, because the row then drops out of the
     * whereNull() queue and nothing ever revisits it. A genuine translation that simply ran a
     * little long is CLAMPED, because throwing it away buys the same call again every run.
     *
     * The ratio splits them, and the arithmetic is tidier than it looks: rejecting needs the value
     * to beat BOTH the ceiling and 3x the source, so against a 255-character column a source of 85
     * characters or fewer can never be clamped, only rejected. Clamping applies above that, which
     * is exactly the case where the "name" was really a paragraph to begin with.
     *
     * Pure on purpose: no $this->warn()/error(), because the tests drive this through reflection
     * on a bare `new Translate`, whose output stream is never set.
     */
    private function acceptTranslation(string $source, string $value, ?int $maxLength): ?string
    {
        if ($maxLength === null || mb_strlen($value) <= $maxLength) {
            return $value;
        }

        if (mb_strlen($value) > mb_strlen($source) * self::MAX_EXPANSION_RATIO) {
            return null;
        }

        return TextUtils::clamp($value, $maxLength);
    }

    /**
     * A rejected translation is a paid-for call that produced nothing, so it must be visible.
     *
     * Log::warning, not debugLine(): that one is gated on --debug, which neither entry point
     * passes. Console output would not survive either - routes/console.php and
     * AppController::translateData() both Artisan::call() this command without echoing
     * Artisan::output() - so $this->warn() is only for a hand-run, and the log line is what
     * production actually sees.
     */
    private function reportRejectedTranslation(string $field, string $source, string $value): void
    {
        $context = [
            'field' => $field,
            'source_length' => mb_strlen($source),
            'value_length' => mb_strlen($value),
            'source' => Str::limit($source, 120),
            'value' => Str::limit($value, 200),
        ];

        Log::warning('Translate: rejected an over-long translation', $context);

        $this->warn("Rejected an over-long {$field} translation: {$context['source_length']} chars in, {$context['value_length']} out.");
    }

    /**
     * Record the outcome of a row that made at least one AI call.
     *
     * `translation_attempts` counts CONSECUTIVE failures: any success resets it. Combined with the
     * cooldown in applyRetryScope()/isCooledDown() this means a quota window costs a schedule a
     * retry delay, not a permanent freeze.
     */
    private function recordOutcome($model, int $successes, $usageRoleId): void
    {
        // First, so the tally survives a throw further down this method or in recordFailure()'s
        // save. recordFailure() reaches its fallback branch only AFTER calling this, so a row is
        // counted exactly once either way.
        $successes > 0 ? $this->translatedCount++ : $this->failedCount++;

        $model->translation_attempts = $successes > 0 ? 0 : ((int) $model->translation_attempts) + 1;
        $model->last_translated_at = now();

        UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE, $usageRoleId);
    }

    /**
     * Stamp and save a row whose translation threw part-way through.
     *
     * The per-item catches used to only log. That left translation_attempts at 0 and
     * last_translated_at NULL - and selectIds() orders never-translated rows FIRST - so a row
     * that throws was re-selected and re-billed on EVERY run, indefinitely, while
     * applyRetryScope()'s attempt ceiling and the admin stuck-records panel (which keys on
     * translation_attempts) both stayed blind to it. GeminiClient returns null for quota and 503
     * but rethrows a safety block, an INTERNAL, a malformed body and any non-quota 4xx, all of
     * which are already-billed calls.
     *
     * Saving here also keeps the fields that DID translate before the throw: they were paid for,
     * and the previous behaviour discarded them. Every pass loads the full row, so the derived
     * *_html columns still re-derive correctly on save.
     *
     * recordOutcome() runs exactly once per row either way - the throw happens before the
     * success path reaches it - so this is not a second usage charge for the same pass.
     *
     * When the save itself throws - because the poison is an attribute the model is holding - the
     * stamp still has to land, or the leak above reopens. See the fallback below.
     */
    private function recordFailure($model, $usageRoleId): void
    {
        try {
            $this->recordOutcome($model, 0, $usageRoleId);
            $model->save();

            return;
        } catch (\Throwable $e) {
            // A row we cannot even stamp is not worth aborting the rest of the pass for.
            report($e);
        }

        // The save threw on a value the model is STILL holding, so repeating it would throw again
        // and the row would go out unstamped - straight back to the front of the never-translated
        // ordering, re-selected and re-bought on every run for ever, with both the attempt ceiling
        // and the stuck-records panel blind to it. That is the exact leak this method exists to
        // close, and it reached production as a translation too long for its varchar column
        // (MySQL 1406). So write ONLY the two counter columns, through the query builder, where
        // nothing the model holds travels with them and no model event fires to re-derive an
        // `_html` column from a bad value. The fields that DID translate are lost in this branch
        // alone; the save above still keeps them in every case where the row is savable at all.
        //
        // MySQL only (CLAUDE.md): a statement-level error such as 1406 rolls back the statement
        // and leaves the transaction usable, so this second write can still land.
        try {
            $model->newQuery()->whereKey($model->getKey())->update([
                'translation_attempts' => (int) $model->translation_attempts,
                'last_translated_at' => $model->last_translated_at,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Park a row that matched the coarse filter but has nothing left to translate.
     *
     * Without the timestamp bump these rows sort first forever (fair ordering puts never-translated
     * rows first) and are re-examined ahead of real work on every run. saveQuietly() keeps it to a
     * single column write: no model events, so no `_html` re-derivation and no job dispatch.
     */
    private function markChecked($model): void
    {
        $this->parkedCount++;
        $model->last_translated_at = now();
        $model->saveQuietly();
    }

    private function roleNeedsTranslation(Role $role): bool
    {
        foreach (self::ROLE_TEXT_FIELDS as $field) {
            if ($role->{$field} && ! $role->{"{$field}_en"}) {
                return true;
            }
        }

        if ($this->pendingEntries($this->decodeSponsorLogos($role), 'name', 'name_en')) {
            return true;
        }

        if ($this->pendingEntries($role->event_custom_fields, 'name', 'name_en')) {
            return true;
        }

        if ($this->pendingEntries($role->custom_labels, 'value', 'value_en')) {
            return true;
        }

        if ($this->pendingEntries($role->event_categories, 'name', 'name_en')) {
            return true;
        }

        foreach ((array) $role->event_custom_fields as $config) {
            if (! is_array($config)) {
                continue;
            }
            if (in_array($config['type'] ?? '', ['dropdown', 'multiselect'], true)
                && ! empty($config['options']) && empty($config['options_en'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Entries of a JSON list/map that have a source value but no translation yet, keyed as in the
     * original so the caller can write the translation back in place.
     *
     * @return array<int|string, string>
     */
    private function pendingEntries($entries, string $sourceKey, string $targetKey): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $pending = [];

        foreach ($entries as $key => $entry) {
            if (is_array($entry) && ! empty($entry[$sourceKey]) && empty($entry[$targetKey])) {
                $pending[$key] = $entry[$sourceKey];
            }
        }

        return $pending;
    }

    /** sponsor_logos is a string column holding JSON, unlike the cast-array JSON columns. */
    private function decodeSponsorLogos(Role $role): array
    {
        $decoded = is_string($role->sponsor_logos) ? json_decode($role->sponsor_logos, true) : $role->sponsor_logos;

        return is_array($decoded) ? $decoded : [];
    }

    private function splitOptions(string $options): array
    {
        return array_filter(array_map('trim', explode(',', $options)));
    }

    // ------------------------------------------------------------------
    // Selection, ordering and budget
    // ------------------------------------------------------------------

    /**
     * Select ids in processing order, then load each row individually in the caller.
     *
     * Not ->get(): that materialises every matching row (this pass used to load every event on the
     * platform). Not ->cursor(): the loops write to the table they would be streaming. Not
     * ->chunkById(): that forces an id ordering and would undo the fairness below.
     */
    private function selectIds($query): Collection
    {
        return $query
            // Never-translated rows first, then longest-waiting. This is what makes a budgeted run
            // cumulative - each run advances the frontier instead of restarting from the lowest id.
            ->orderByRaw('last_translated_at IS NULL DESC')
            ->orderBy('last_translated_at')
            ->orderBy('id')
            ->limit(self::BATCH)
            ->pluck('id');
    }

    private function reportSelection(string $label, Collection $ids): void
    {
        $this->info("[dry-run] {$label}: {$ids->count()} selected");

        foreach ($ids as $id) {
            $this->line("[dry-run] {$label} #{$id}");
        }
    }

    /** Exclude rows that have failed too often and are still inside their retry cooldown. */
    private function applyRetryScope($query): void
    {
        if ($this->force) {
            return;
        }

        // Shared with TranslationQueue so /admin/queue counts the rows this excludes using the
        // same ceiling and the same cutoff. Two readings of these config keys is how the panel
        // ends up promising a drain time for rows the command has already parked for a day.
        [$threshold, $cutoff] = TranslationQueue::retryLimits();

        if ($threshold <= 0) {
            return;
        }

        $query->where(function ($q) use ($threshold, $cutoff) {
            $q->where('translation_attempts', '<', $threshold);

            if ($cutoff) {
                $q->orWhere('last_translated_at', '<', $cutoff);
            }
        });
    }

    private function isCooledDown($model): bool
    {
        if ($this->force) {
            return false;
        }

        // The per-row counterpart of applyRetryScope(), and the third reader of these two config
        // keys - so it takes them from the same accessor. The comparison stays strict-greater
        // where the scope is strict-less, which differ only for a row landing exactly on the
        // cutoff second; that is pre-existing and not worth a behaviour change to unify.
        [$threshold, $cutoff] = TranslationQueue::retryLimits();

        if ($threshold <= 0 || $model->translation_attempts < $threshold) {
            return false;
        }

        if ($cutoff === null) {
            return true;
        }

        return $model->last_translated_at && $model->last_translated_at->greaterThan($cutoff);
    }

    private function startBudget(bool $targeted): void
    {
        $option = $this->option('max-seconds');

        // A hand-run single schedule should finish the job; only the cron needs a budget.
        $max = ($option === null || $option === '')
            ? ($targeted ? 0 : (int) config('usage.translation_max_seconds', 240))
            : (int) $option;

        $this->overallDeadline = $max > 0 ? microtime(true) + $max : null;

        if ($max > 0) {
            $this->info("Time budget: {$max}s");
        }
    }

    private function beginPass(int $passesRemaining): void
    {
        if ($this->overallDeadline === null) {
            $this->passDeadline = null;

            return;
        }

        // Split what is left evenly across the passes that have not run yet. Without this a
        // backlog in the first pass consumes the whole budget and the later passes never run,
        // which is how a schedule ends up with a translated name and untranslated events.
        $now = microtime(true);
        $remaining = max(0.0, $this->overallDeadline - $now);

        $this->passDeadline = $now + ($remaining / max(1, $passesRemaining));
    }

    private function outOfTime(string $pass): bool
    {
        if ($this->passDeadline === null || microtime(true) < $this->passDeadline) {
            return false;
        }

        $this->budgetReached = true;
        $this->info("Time budget reached during {$pass}; stopping cleanly. The next run resumes with the longest-waiting rows.");

        return true;
    }

    private function pause(): void
    {
        if ($this->dryRun || config('app.is_testing')) {
            return;
        }

        sleep(rand(12, 18));
    }

    private function debugLine(string $message): void
    {
        if ($this->debug) {
            $this->info($message);
        }
    }

    // ------------------------------------------------------------------
    // Option resolution
    // ------------------------------------------------------------------

    /** @return int|null|false false signals an unresolvable option */
    private function resolveRoleId()
    {
        if ($subdomain = $this->option('subdomain')) {
            $role = Role::where('subdomain', $subdomain)->first();

            if (! $role) {
                $this->error("No schedule found with subdomain: {$subdomain}");

                return false;
            }

            $this->info("Resolved subdomain '{$subdomain}' to schedule ID: {$role->id}");

            return $role->id;
        }

        $given = $this->option('role_id');

        if (! $given) {
            return null;
        }

        $roleId = is_numeric($given) ? $given : UrlUtils::decodeId($given);

        // decodeId() returns null for anything it cannot decode. Falling through with 0 would run
        // every unscoped pass instead - a typo silently translating the whole install rather than
        // the one schedule the operator asked for.
        if (! $roleId) {
            $this->error("Could not resolve schedule ID: {$given}");

            return false;
        }

        if (! is_numeric($given)) {
            $this->info("Decoded schedule ID: {$roleId}");
        }

        return (int) $roleId;
    }

    /** @return int|null|false false signals an unresolvable option */
    private function resolveEventId()
    {
        $given = $this->option('event_id');
        $eventId = null;

        if ($given) {
            $eventId = is_numeric($given) ? $given : UrlUtils::decodeId($given);

            // Same reasoning as resolveRoleId(): an undecodable id must not fall through to a
            // platform-wide run.
            if (! $eventId) {
                $this->error("Could not resolve event ID: {$given}");

                return false;
            }

            if (! is_numeric($given)) {
                $this->info("Decoded event ID: {$eventId}");
            }
        }

        if (! $eventId && $slug = $this->option('event_slug')) {
            $event = Event::where('slug', $slug)->first();

            if (! $event) {
                $this->error("No event found with slug: {$slug}");

                return false;
            }

            $this->info("Resolved event slug '{$slug}' to event ID: {$event->id}");
            $eventId = $event->id;
        }

        return $eventId ? (int) $eventId : null;
    }
}
