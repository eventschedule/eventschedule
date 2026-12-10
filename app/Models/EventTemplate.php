<?php

namespace App\Models;

use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventTemplate extends Model
{
    protected $fillable = [
        'role_id',
        'user_id',
        'name',
        'template_data',
    ];

    protected $casts = [
        'template_data' => 'array',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function encodeId()
    {
        return UrlUtils::encodeId($this->id);
    }
}
