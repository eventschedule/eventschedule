<?php

use App\Services\Schedules\NameMatch;
use App\Utils\CalendarPrivacy;
use App\Utils\ScheduleTypeLabel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every schedule has a name from now on (Role::fillNameFromAddress()). The ones stored without
 * are venues made from an event that gave the place by its address alone, and the guest page of
 * one was a 500 (EVENTSCHEDULE-PHP-52). Each is named after its address as a new one would be.
 *
 * Written through the query builder: a model save would run the geocoding hook and move
 * updated_at, which the sitemap publishes as the page's <lastmod>.
 *
 * The rule is written out here rather than asked of Role: a selfhost install migrates in the
 * process that copied the release in, which still holds the Role class it had loaded, and the
 * one before this release has no fillNameFromAddress(). Asked of it, this migration failed there
 * and every one after it waited for the next process. Only helpers v1.0.149 already has are used.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')
            ->where(fn ($q) => $q->whereNull('name')->orWhereRaw("TRIM(name) = ''"))
            ->select(['id', 'type', 'name', 'name_en', 'address1', 'address1_en', 'city'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    [$name, $nameEn] = $this->nameFor($row);

                    $update = ['name' => $name];
                    $normalized = NameMatch::normalizeForMatch($name);
                    $update['name_normalized'] = $normalized === '' ? null : $normalized;

                    if ($nameEn !== null) {
                        $update['name_en'] = $nameEn;
                        $normalizedEn = NameMatch::normalizeForMatch($nameEn);
                        $update['name_en_normalized'] = $normalizedEn === '' ? null : $normalizedEn;
                    }

                    DB::table('roles')->where('id', $row->id)->update($update);
                }
            });
    }

    /**
     * Role::fillNameFromAddress() and nameFromAddress() as of this release, for a stored row: its
     * English name if it has one, else its street (only the place beside a meeting link), else its
     * town, else its type's word; a name taken from the street takes the street's translation.
     *
     * @return array{0: string, 1: ?string} the name, and a name_en to write (null: leave it)
     */
    private function nameFor(object $row): array
    {
        if (trim((string) $row->name_en) !== '') {
            return [mb_substr(trim((string) $row->name_en), 0, 255), null];
        }

        $street = trim((string) $row->address1);
        if ($street !== '' && preg_match('~https?://|www\.~i', $street)) {
            $street = trim((string) CalendarPrivacy::venueFromLocation($street));
        }

        $name = null;
        foreach ([$street, trim((string) $row->city)] as $value) {
            if ($value !== '') {
                $name = mb_substr($value, 0, 255);
                break;
            }
        }

        $nameEn = null;
        if ($name !== null && $name === trim((string) $row->address1) && trim((string) $row->address1_en) !== '') {
            $nameEn = mb_substr(trim((string) $row->address1_en), 0, 255);
        }

        return [$name ?? ScheduleTypeLabel::for($row->type), $nameEn];
    }

    public function down(): void
    {
        // The names given here cannot be told from ones typed afterwards; nothing to undo.
    }
};
