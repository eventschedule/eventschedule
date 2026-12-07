<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\Media\YouTubeThumbnails;
use App\Services\Venues\StaticMap;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * Pictures this server hands out itself, so that a visitor's browser asks no outside service for
 * them: a video's thumbnail, a map, and an imported event's picture before the event is saved.
 */
class ImageProxyController extends Controller
{
    /**
     * A YouTube video's thumbnail, fetched by this server and cached, so a schedule page that
     * lists videos does not send every visitor's IP address to Google before anyone has chosen
     * to play one. Only the 11-character video id is accepted (the route constrains it), so this
     * cannot be pointed at anything else.
     *
     * Like mapImage(), it only fetches for content this install actually shows: a signed-out
     * request must name a video some schedule, event or newsletter links to, so the route cannot be
     * used to fill the disk with arbitrary thumbnails or to make this server fetch on demand. A
     * signed-in organizer may preview any id (the newsletter editor shows a video before it is
     * saved). Cached files are pruned by app:prune-personal-data.
     */
    public function youtubeThumbnail(Request $request)
    {
        // By name, never by position: on a schedule's own host this route sits inside the
        // Route::domain('{subdomain}...') group, whose {subdomain} would otherwise arrive as the id.
        $id = (string) $request->route('id');

        // mqdefault (320x180) for cards; hqdefault (480x360) where it is shown large, as in emails.
        $quality = $request->query('q') === 'hq' ? 'hq' : 'mq';
        // play=1 is the same thumbnail with a play mark drawn INTO it, for a newsletter: nothing
        // layered over a picture survives Outlook, and a bare thumbnail reads as one more photo.
        $play = $request->query('play') === '1';

        return $this->picture(YouTubeThumbnails::find($id, $quality, $play, anyVideo: auth()->check()), 'image/jpeg');
    }

    public function mapImage(Request $request)
    {
        $id = $request->route('id');

        $apiKey = config('services.google.backend');
        if (! $apiKey) {
            abort(404);
        }

        $roleId = UrlUtils::decodeIdOrFail($id);
        $role = Role::find($roleId);

        if (! $role || ! $role->geo_lat || ! $role->geo_lon) {
            abort(404);
        }

        $size = request('size', '600x200');
        if (! in_array($size, StaticMap::SIZES)) {
            $size = '600x200';
        }

        return $this->picture(StaticMap::of($role, $size, $apiKey), 'image/png');
    }

    public function tempEventImage($filename = null)
    {
        if (! $filename) {
            abort(404);
        }

        $filename = basename($filename);

        if (! preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            abort(404);
        }

        if (! str_starts_with($filename, 'event_')) {
            abort(404);
        }

        $path = storage_path('app/temp/'.$filename);

        if (file_exists($path)) {
            return response()->file($path);
        }

        abort(404);
    }

    /** A picture that was found (a file, or its bytes), for a browser to keep for a day. */
    private function picture(\SplFileInfo|string|null $found, string $type)
    {
        if ($found === null) {
            abort(404);
        }

        $headers = ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=86400'];

        return is_string($found)
            ? response($found, 200, $headers)
            : response()->file($found->getPathname(), $headers);
    }
}
