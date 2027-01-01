<?php

namespace App\Http\Controllers;

use App\Http\Requests\GraphicLineup;
use App\Models\Role;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Graphics\HeaderDesign;
use App\Services\Graphics\HeaderDrawing;
use App\Services\Graphics\HeaderPictures;
use App\Services\Graphics\LogoShape;
use App\Services\Storage\StoredFiles;
use App\View\Schedules\HeaderLogos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * The editor of the Events graphic's built header (resources/js/pages/graphic/GraphicHeader.vue):
 * the header as it will be drawn, and the pictures put on it. Nothing here saves a design: that is
 * the page's own Save (GraphicController::saveSettings()).
 */
class GraphicHeaderController extends Controller
{
    /** The width the editor is sent: the drawing itself is always made at one size. */
    private const PREVIEW_WIDTH = 1600;

    public function draw(Request $request, $subdomain): JsonResponse
    {
        $role = $this->editable($subdomain);
        $design = HeaderDesign::clean($role, $request->input('header_design'));
        if (! $design) {
            return response()->json(['error' => __('messages.invalid_request')], 422);
        }

        // Only a line that names the first or last event needs the events.
        $events = null;
        $drawing = new HeaderDrawing($design, function (string $text) use ($request, $role, &$events) {
            if (str_contains($text, '_event_date}')) {
                $events ??= GraphicLineup::of($request, $role)->poster();
            }

            return EventTextGenerator::parseScheduleVariables($role, $text, $events, $role->canForceEnglish() && $request->boolean('force_english'));
        });

        ob_start();
        imagejpeg(imagescale($drawing->image(), self::PREVIEW_WIDTH), null, 92);

        return response()->json([
            'image' => 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean()),
            'boxes' => $drawing->boxes(),
        ]);
    }

    /** The logos that can be added with one press, the venues that have none, and the dates the lineup runs from and to. */
    public function logos(Request $request, $subdomain): JsonResponse
    {
        $role = $this->editable($subdomain);
        $events = GraphicLineup::of($request, $role)->poster();
        $date = fn (string $token) => EventTextGenerator::parseScheduleVariables($role, $token, $events, $role->canForceEnglish() && $request->boolean('force_english'));

        return response()->json(HeaderLogos::for($role) + [
            'dates' => ['{first_event_date}' => $date('{first_event_date}'), '{last_event_date}' => $date('{last_event_date}')],
        ]);
    }

    /** A picture for the header: an uploaded file, or a copy of a profile picture that is on offer. */
    public function addPicture(Request $request, $subdomain): JsonResponse
    {
        $role = $this->editable($subdomain);

        if ($request->filled('logo')) {
            $from = HeaderLogos::find($role, $request->input('logo'));
            $file = $from ? HeaderPictures::addProfilePicture($role, $from) : null;
            $name = (string) $from?->name;
        } else {
            $upload = $request->file('picture');
            $file = $upload instanceof UploadedFile && $upload->isValid()
                ? HeaderPictures::add($role, (string) $upload->getRealPath(), $request->boolean('background'))
                : null;
            $name = $upload instanceof UploadedFile ? pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) : '';
        }

        if (! $file) {
            $full = count(HeaderPictures::shelf($role->fresh())) >= HeaderPictures::MOST;

            return response()->json(['error' => __($full ? 'messages.graphic_header_full' : 'messages.graphic_header_bad_picture')], 422);
        }

        // What the editor needs to place it: its shape, and the color to go around it in a circle.
        $shape = LogoShape::stored($file);

        return response()->json(['file' => $file, 'name' => mb_substr($name, 0, 80), 'url' => StoredFiles::url($file), 'ratio' => $shape->ratio ?? 1, 'fill' => $shape->ground ?? '#ffffff']);
    }

    private function editable(string $subdomain): Role
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        abort_unless(auth()->user()->isEditor($subdomain), 403, __('messages.not_authorized'));

        return $role;
    }
}
