<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Until v1.0.156 a venue decided an event's translation target whenever it had one, and every
     * schedule has one (it defaults to English), so an event at a venue that does not translate
     * (an import's placeholder venue, English to English) was parked as already in its target:
     * its `_en` columns written as empty strings, which the translation run never selects again.
     * Now such a venue leaves the target to a talent that translates or to the schedule that wrote
     * the event (EventTranslations::getTranslationLanguageCode()), but the parked rows still read
     * as done. The empty ones go back to NULL here, for coming events with no venue that
     * translates and with a talent or a creator that does, so the next run translates them, or
     * parks them again at no cost where the event is already in its target. A translation, or a
     * correction made by hand, is never an empty string and is left alone.
     */
    public function up(): void
    {
        $translating = fn (Builder $q) => $q->whereNotNull('roles.translation_language_code')
            ->where('roles.translation_language_code', '<>', '')
            ->where(fn ($l) => $l->whereNull('roles.language_code')
                ->orWhereColumn('roles.language_code', '<>', 'roles.translation_language_code'));

        $ids = DB::table('events')
            ->where(fn ($q) => $q->where('events.name_en', '')
                ->orWhere('events.description_en', '')
                ->orWhere('events.short_description_en', ''))
            // Coming events only, as the translation run reads them (start of yesterday).
            ->where(fn ($q) => $q->where('events.starts_at', '>=', now()->startOfDay()->subDay())
                ->orWhereNotNull('events.days_of_week'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('event_role')
                ->join('roles', 'roles.id', '=', 'event_role.role_id')
                ->whereColumn('event_role.event_id', 'events.id')
                ->where('roles.type', 'venue')
                ->where(fn ($r) => $translating($r)))
            ->where(fn ($q) => $q
                ->whereExists(fn ($c) => $translating($c->selectRaw('1')->from('roles')
                    ->whereColumn('roles.id', 'events.creator_role_id')))
                ->orWhereExists(fn ($t) => $t->selectRaw('1')->from('event_role')
                    ->join('roles', 'roles.id', '=', 'event_role.role_id')
                    ->whereColumn('event_role.event_id', 'events.id')
                    ->where('roles.type', 'talent')
                    ->where(fn ($r) => $translating($r))))
            ->pluck('events.id');

        foreach ($ids->chunk(1000) as $chunk) {
            $chunk = $chunk->values()->all();

            DB::table('events')->whereIn('id', $chunk)->update(['translation_attempts' => 0]);
            DB::table('events')->whereIn('id', $chunk)->where('name_en', '')->update(['name_en' => null]);
            DB::table('events')->whereIn('id', $chunk)->where('short_description_en', '')->update(['short_description_en' => null]);
            DB::table('events')->whereIn('id', $chunk)->where('description_en', '')
                ->update(['description_en' => null, 'description_html_en' => null]);

            DB::table('event_parts')->whereIn('event_id', $chunk)->where('name_en', '')->update(['name_en' => null, 'translation_attempts' => 0]);
            DB::table('event_parts')->whereIn('event_id', $chunk)->where('description_en', '')
                ->update(['description_en' => null, 'description_html_en' => null, 'translation_attempts' => 0]);

            DB::table('event_faqs')->whereIn('event_id', $chunk)->where('question_en', '')->update(['question_en' => null, 'translation_attempts' => 0]);
            DB::table('event_faqs')->whereIn('event_id', $chunk)->where('answer_en', '')
                ->update(['answer_en' => null, 'answer_html_en' => null, 'translation_attempts' => 0]);
        }
    }

    public function down(): void
    {
        // The next translation run writes them again; nothing to undo.
    }
};
