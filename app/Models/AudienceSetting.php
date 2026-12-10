<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/**
 * How a schedule takes sign-ups from its public signup forms (issue #144). One row per schedule
 * whose owner has saved the Followers tab's switch; no row reads as off. See the migration
 * (2026_12_03_000000) for why this is not on `roles`.
 *
 * review_signups: a sign-up from the schedule page's panel, the Follow dialog or the embedded form
 * is held (role_subscribers.held_at) and nobody is mailed until the owner approves it. A fake
 * address then costs the schedule's mail server nothing, which is what a flood of them is after.
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $role_id
 * @property bool $review_signups
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AudienceSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'review_signups' => 'boolean',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Whether the schedule holds new sign-ups for review. The one reader, so no row reads as off. */
    public static function reviewsSignups(Role $role): bool
    {
        return (bool) self::where('role_id', $role->id)->value('review_signups');
    }

    public static function storeReviewSignups(Role $role, bool $review): void
    {
        try {
            self::updateOrCreate(['role_id' => $role->id], ['review_signups' => $review]);
        } catch (QueryException $e) {
            // Two first saves at once (two tabs): the other one made the row between this one's
            // look and its insert. This one's value still wins.
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            self::where('role_id', $role->id)->update(['review_signups' => $review]);
        }
    }
}
