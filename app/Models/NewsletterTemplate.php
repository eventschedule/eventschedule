<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsletterTemplate extends Model
{
    protected $fillable = [
        'role_id',
        'user_id',
        'name',
        'blocks',
        'style_settings',
        'template',
        'is_system',
    ];

    protected $casts = [
        'blocks' => 'array',
        'style_settings' => 'array',
        'is_system' => 'boolean',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

}
