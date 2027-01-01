<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Queries\Events\GraphicEvents;
use App\Services\Graphics\GraphicSettings;
use Illuminate\Http\Request;

/**
 * The events the Events graphic page is showing: what its controls say now, and nothing that is
 * stored. Read alike by the preview, the AI rewrite and the header's editor.
 */
final class GraphicLineup
{
    public static function of(Request $request, Role $role): GraphicEvents
    {
        return new GraphicEvents(
            $role,
            GraphicSettings::resolveGraphicEventLimit($request->get('event_count')),
            GraphicSettings::resolveMaxPerSchedule($request->get('max_per_schedule')),
            $request->boolean('exclude_recurring', false),
            GraphicSettings::resolveLeftOut($request->get('events_off')),
        );
    }
}
