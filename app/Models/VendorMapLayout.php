<?php

namespace App\Models;

use App\Services\VendorMaps\VendorMapImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved way of setting up a vendor map's space (VendorMapLayouts). The drawing only: no
 * vendor, no name on a stall.
 */
class VendorMapLayout extends Model
{
    protected $fillable = ['vendor_map_id', 'name', 'structure'];

    protected $casts = [
        'structure' => 'array',
        'background_public' => 'boolean',
    ];

    /** Its picture is its own copy, so it goes with it. */
    protected static function booted(): void
    {
        static::deleted(function (VendorMapLayout $layout) {
            VendorMapImages::deletePrivate($layout->background_path);
        });
    }

    /** @return BelongsTo<VendorMap, $this> */
    public function map(): BelongsTo
    {
        return $this->belongsTo(VendorMap::class, 'vendor_map_id');
    }

    public function spotCount(): int
    {
        return count((array) ($this->structure['spots'] ?? []));
    }
}
