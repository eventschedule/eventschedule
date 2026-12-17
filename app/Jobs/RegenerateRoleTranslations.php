<?php

namespace App\Jobs;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\EventPart;
use App\Models\Group;
use App\Models\Role;
use App\Services\Ai\Translator;
use App\Services\Events\EventTranslations;
use App\Services\Translation\TranslationGlossary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

/**
 * Clears a schedule's cached translations when its translation TARGET language changes.
 *
 * Translations live in `_en` columns (the column name is historical - the value is whatever
 * the schedule's target language is). When the owner picks a new target, every stored `_en`
 * value is now in the wrong language, so we null them and reset `translation_attempts`; the
 * scheduled `app:translate` cron then regenerates them in the new target. A target change also
 * invalidates any manual `_en` overrides, since those were written in the previous target.
 *
 * Sub-schedule (Group) names are the exception: they are translated inline (never by the cron),
 * so this job re-translates them directly here.
 *
 * Uses bulk query-builder updates and saveQuietly() so it never re-fires model events (which
 * would otherwise re-derive `_html` columns from the values we are nulling, or re-dispatch).
 */
class RegenerateRoleTranslations implements ShouldQueue
{
    use Queueable;

    // The whole job is "re-translate this schedule's columns", so a schedule deleted between
    // dispatch and delivery leaves nothing to do. Without this the payload cannot be
    // deserialized and the job fails permanently instead of being dropped.
    public $deleteWhenMissingModels = true;

    public $tries = 1;

    public $timeout = 120;

    protected Role $role;

    /**
     * True for `app:translate --reset`, which rebuilds the cache in the SAME language: what a
     * person corrected by hand is their wording, not a cached answer, and stays. A change of
     * target (the default) discards it, since it is written in the old language.
     */
    protected bool $keepCorrections;

    public function __construct(Role $role, bool $keepCorrections = false)
    {
        $this->role = $role;
        $this->keepCorrections = $keepCorrections;
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("regen-translations-{$this->role->id}"))->dontRelease(),
        ];
    }

    public function handle(): void
    {
        try {
            $this->resetRole();
            $this->resetEventsAndParts();
            $this->retranslateGroups();
        } catch (\Throwable $e) {
            report($e);
            Log::error('RegenerateRoleTranslations failed', [
                'role_id' => $this->role->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Null the schedule's own cached translations (scalar `_en` columns and the `_en` sub-keys
     * inside JSON columns) and reset its attempt counter so the cron regenerates them.
     */
    protected function resetRole(): void
    {
        $role = Role::find($this->role->id);
        if (! $role) {
            return;
        }

        foreach ([
            'name_en', 'description_en', 'description_html_en', 'short_description_en',
            'address1_en', 'address2_en', 'city_en', 'state_en', 'request_terms_en',
            'banner_message_en', 'banner_message_html_en', 'sponsor_section_title_en',
        ] as $column) {
            $role->{$column} = null;
        }

        // JSON columns keep the translation alongside the source under `_en` sub-keys.
        $role->sponsor_logos = $this->stripJsonKeys($role->sponsor_logos, ['name_en'], true);
        $role->custom_labels = $this->stripJsonKeys($role->custom_labels, ['value_en']);
        $role->event_custom_fields = $this->stripJsonKeys($role->event_custom_fields, ['name_en', 'options_en']);
        $role->event_categories = $this->stripJsonKeys($role->event_categories, ['name_en']);

        $role->translation_attempts = 0;
        $role->saveQuietly();
    }

    /**
     * Remove the given keys from every entry of a list/map that is stored either as a JSON
     * string (sponsor_logos) or an already-cast array (custom_labels, event_custom_fields,
     * event_categories). Returns the same shape it received so the caller can assign it back.
     */
    protected function stripJsonKeys($value, array $keys, bool $isJsonString = false)
    {
        $decoded = $isJsonString ? (is_string($value) ? json_decode($value, true) : $value) : $value;

        if (! is_array($decoded)) {
            return $value;
        }

        foreach ($decoded as &$entry) {
            if (is_array($entry)) {
                foreach ($keys as $key) {
                    unset($entry[$key]);
                }
            }
        }
        unset($entry);

        return $isJsonString ? json_encode($decoded) : $decoded;
    }

    /**
     * Bulk-null the `_en` columns on this schedule's events and their agenda parts, and reset
     * their attempt counters. Query-builder updates skip model events, so no `_html` re-derive.
     */
    protected function resetEventsAndParts(): void
    {
        // A curator drives the target only of the events it wrote that have neither a venue nor a
        // talent (Event::languageCreator()); the events it merely lists keep theirs, and it shows
        // them through the pivot `_translated` columns. scopeToGovernedEvents() narrows to those.
        if ($this->keepCorrections) {
            // Events with a correction one by one, sparing the corrected fields; the rest below.
            Event::whereHas('roles', fn ($q) => $q->where('roles.id', $this->role->id))
                ->where(fn ($q) => $this->scopeToGovernedEvents($q))
                ->whereNotNull('translation_overrides')
                ->get(['id', 'translation_overrides'])
                ->each(function (Event $event) {
                    $reset = ['translation_attempts' => 0];
                    foreach (Event::HAND_TRANSLATABLE_FIELDS as $field) {
                        if (! (new EventTranslations($event))->translationIsManual($field)) {
                            $reset[$field.'_en'] = null;
                            if ($field === 'description') {
                                $reset['description_html_en'] = null;
                            }
                        }
                    }
                    Event::whereKey($event->id)->update($reset);
                });
        }

        Event::whereHas('roles', fn ($q) => $q->where('roles.id', $this->role->id))
            ->where(fn ($q) => $this->scopeToGovernedEvents($q))
            ->when($this->keepCorrections, fn ($q) => $q->whereNull('translation_overrides'))
            ->update([
                'name_en' => null,
                'short_description_en' => null,
                'description_en' => null,
                'description_html_en' => null,
                // A correction made by hand was in the OLD target language, so it goes as well.
                'translation_overrides' => null,
                'translation_attempts' => 0,
            ]);

        EventPart::whereHas('event.roles', fn ($q) => $q->where('roles.id', $this->role->id))
            ->whereHas('event', fn ($q) => $this->scopeToGovernedEvents($q))
            ->update([
                'name_en' => null,
                'description_en' => null,
                'description_html_en' => null,
                'translation_attempts' => 0,
            ]);

        EventFaq::whereHas('event.roles', fn ($q) => $q->where('roles.id', $this->role->id))
            ->whereHas('event', fn ($q) => $this->scopeToGovernedEvents($q))
            ->update([
                'question_en' => null,
                'answer_en' => null,
                'answer_html_en' => null,
                'translation_attempts' => 0,
            ]);
    }

    /**
     * Narrow an Event query to the events whose translation target this role actually decides.
     *
     * EventTranslations::getTranslationLanguageCode() asks the venue first, then the talents, then
     * the schedule that wrote the event, and a venue or talent has a say only when it translates
     * (a target that is not its own language). So a talent decides only where no venue translates,
     * and a curator only for the events it wrote where neither a venue nor a talent translates;
     * the events it merely lists keep theirs. Nulling an event another schedule decides would
     * blank the guest page until the cron re-translated it into the very same language, at full
     * Gemini cost. A venue is reset on every event it is on: the job runs because its target or
     * its translating changed, and before or after that it decided them.
     */
    protected function scopeToGovernedEvents($query)
    {
        if ($this->role->isCurator()) {
            return $query->where('events.creator_role_id', $this->role->id)
                ->whereDoesntHave('roles', fn ($r) => self::translating($r->whereIn('roles.type', ['venue', 'talent'])));
        }

        if (! $this->role->isTalent()) {
            return $query; // a venue governs every event it is attached to
        }

        return $query->whereDoesntHave('roles', fn ($r) => self::translating($r->where('roles.type', 'venue')));
    }

    /** The schedules that translate: EventTranslations::translatesItself(), in SQL. */
    private static function translating($query)
    {
        return $query->whereNotNull('roles.translation_language_code')
            ->where('roles.translation_language_code', '!=', '')
            ->where(fn ($q) => $q->whereNull('roles.language_code')
                ->orWhereColumn('roles.language_code', '!=', 'roles.translation_language_code'));
    }

    /**
     * Sub-schedule names are translated inline (not by the cron), so regenerate them here.
     * When the target equals the authored language there is nothing to translate, so clear them.
     */
    protected function retranslateGroups(): void
    {
        $role = Role::find($this->role->id);
        if (! $role) {
            return;
        }

        $groups = $role->groups()->get();
        if ($groups->isEmpty()) {
            return;
        }

        $target = $role->translation_language_code ?: 'en';

        if ($role->language_code === $target) {
            foreach ($groups as $group) {
                $group->name_en = null;
                $group->saveQuietly();
            }

            return;
        }

        $names = $groups->pluck('name')->filter()->unique()->values()->all();
        if (empty($names)) {
            return;
        }

        $translations = Translator::translateGroupNames($names, $role->language_code, $target, TranslationGlossary::relevant(TranslationGlossary::forRole($role), $names));

        // translateGroupNames returns [] on API failure/quota, indistinguishable from success.
        // Groups are never re-translated by the cron, so blanking name_en here would lose them
        // permanently. On a total failure, leave the existing (stale) values for the next run.
        if (empty($translations)) {
            Log::warning('RegenerateRoleTranslations: group translation returned no results, leaving existing names', [
                'role_id' => $this->role->id,
                'group_count' => $groups->count(),
            ]);

            return;
        }

        foreach ($groups as $group) {
            // Only overwrite groups we actually got a translation for; leave the rest untouched
            // (a partial failure must not blank the ones that were not returned).
            if ($group->name && isset($translations[$group->name])) {
                $group->name_en = $translations[$group->name];
                $group->saveQuietly();
            }
        }
    }
}
