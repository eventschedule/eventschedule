<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class NewsletterAbTest extends Model
{
    protected $fillable = [
        'role_id',
        'name',
        'test_field',
        'sample_percentage',
        'winner_criteria',
        'winner_wait_hours',
        'winner_selected_at',
        'winner_variant',
        'status',
    ];

    protected $casts = [
        'winner_selected_at' => 'datetime',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return HasMany<Newsletter, $this> */
    public function newsletters(): HasMany
    {
        return $this->hasMany(Newsletter::class, 'ab_test_id');
    }

    /** @return HasOne<Newsletter, $this> */
    public function variantA(): HasOne
    {
        return $this->hasOne(Newsletter::class, 'ab_test_id')->where('ab_variant', 'A');
    }

    /** @return HasOne<Newsletter, $this> */
    public function variantB(): HasOne
    {
        return $this->hasOne(Newsletter::class, 'ab_test_id')->where('ab_variant', 'B');
    }
}
