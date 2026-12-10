<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One term of a schedule's translation glossary: a name automatic translation keeps exactly as
 * written (translation NULL), or an expression with a fixed translation. Written only through
 * App\Services\Translation\TranslationGlossary::save(), which caps and cleans the list. See the migration
 * (2026_11_12_000004) for why this is not on `roles`.
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $role_id
 * @property string $term
 * @property string|null $translation
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TranslationGlossaryEntry extends Model
{
    protected $fillable = ['role_id', 'term', 'translation', 'position'];

    protected $casts = [
        'position' => 'integer',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Whether the term is kept as written rather than given a translation. */
    public function keepsAsIs(): bool
    {
        return $this->translation === null || $this->translation === '';
    }
}
