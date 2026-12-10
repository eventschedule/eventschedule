<?php

namespace App\Models;

use App\Traits\SeatingOwnable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A floor or tier with its own drawing canvas (Stalls, Circle, Balcony). Belongs to
 * exactly one of a SeatingPlan or an EventSeatingMap - see SeatingOwnable.
 */
class SeatingLevel extends Model
{
    use SeatingOwnable;

    protected $fillable = [
        'seating_plan_id',
        'event_seating_map_id',
        'name',
        'position',
        'width',
        'height',
    ];

    protected $casts = [
        'position' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    /** @return HasMany<SeatingSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(SeatingSection::class)->where('is_deleted', false)->orderBy('position');
    }
}
