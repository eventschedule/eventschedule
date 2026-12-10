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

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function newsletters(): HasMany
    {
        return $this->hasMany(Newsletter::class, 'ab_test_id');
    }

    public function variantA(): HasOne
    {
        return $this->hasOne(Newsletter::class, 'ab_test_id')->where('ab_variant', 'A');
    }

    public function variantB(): HasOne
    {
        return $this->hasOne(Newsletter::class, 'ab_test_id')->where('ab_variant', 'B');
    }
}
