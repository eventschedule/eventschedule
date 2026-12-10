<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

/**
 * What a schedule's new events are given (Settings > New events). One row per schedule whose owner
 * has saved the switch; no row reads as the defaults (Role::newEventSetting()). See the migration
 * (2026_12_10_000000) for why this is not on `roles`.
 *
 * add_performers: when off, the events this schedule owns are given no new performers
 * (App\Services\Events\PerformerAdding, which SaveEvent asks).
 *
 * @property int $role_id
 * @property bool $add_performers
 */
class NewEventSetting extends Model
{
    public const DEFAULTS = ['add_performers' => true];

    protected $guarded = [];

    protected $casts = [
        'add_performers' => 'boolean',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Store a schedule's choices, by key of DEFAULTS. */
    public static function store(Role $role, array $values): void
    {
        $values = array_intersect_key($values, self::DEFAULTS);

        if ($values === []) {
            return;
        }

        try {
            self::updateOrCreate(['role_id' => $role->id], $values);
        } catch (QueryException $e) {
            // Two first saves at once (two tabs): the other one made the row between this one's
            // look and its insert. This one's values still win.
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            self::where('role_id', $role->id)->update($values);
        }

        $role->unsetRelation('newEventSetting');
    }
}
