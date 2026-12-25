<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An account-less member of a schedule's audience. See the migration for why there is no
 * unsubscribed_at column: newsletter_unsubscribes (role_id, email) is the single suppression list,
 * shared with the newsletter composer.
 *
 * origin is added in a loop over table names (2026_11_18_100000), which Larastan's migration
 * reader does not follow.
 *
 * @property string|null $origin
 */
class RoleSubscriber extends Model
{
    protected $fillable = [
        'role_id',
        'email',
        'name',
        'locale',
        'source',
        'confirmed_at',
        'token',
        'confirm_token',
        'ip_address',
        'held_at',
    ];

    protected $casts = [
        'confirmed_at' => 'datetime',
        'held_at' => 'datetime',
        'confirm_reminded_at' => 'datetime',
    ];

    /**
     * Lowercased and trimmed on the way in so it matches what NewsletterService lowercases in PHP
     * when it subtracts newsletter_unsubscribes, and so the (role_id, email) unique index actually
     * catches a resubmission that differs only in case.
     */
    public function setEmailAttribute($value): void
    {
        $this->attributes['email'] = strtolower(trim((string) $value));
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Only confirmed rows are ever mailed. */
    public function scopeConfirmed($query)
    {
        return $query->whereNotNull('confirmed_at');
    }

    public function isConfirmed(): bool
    {
        return ! is_null($this->confirmed_at);
    }

    /**
     * Held for the owner to look at (issue #144, AudienceSetting::reviewsSignups()): nothing has been
     * mailed for it, and it carries no live confirm link, until the owner approves it.
     */
    public function scopeHeld($query)
    {
        return $query->whereNotNull('role_subscribers.held_at');
    }

    public function scopeNotHeld($query)
    {
        return $query->whereNull('role_subscribers.held_at');
    }

    public function isHeld(): bool
    {
        return ! is_null($this->held_at);
    }

    /**
     * Put the row in the owner's review queue instead of mailing it. The confirm link an earlier
     * email carried stops working too: until the owner approves, nobody joins from this row.
     */
    public function hold(): void
    {
        $this->forceFill([
            'held_at' => $this->held_at ?: now(),
            'confirm_token' => null,
        ])->save();
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }
}
