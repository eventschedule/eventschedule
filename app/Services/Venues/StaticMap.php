<?php

namespace App\Services\Venues;

use App\Models\Role;
use Illuminate\Support\Facades\Http;

/**
 * The picture of a Google map around a schedule's address, fetched by this server and kept for a
 * month, so a visitor's browser asks Google for nothing (ImageProxyController::mapImage()).
 */
final class StaticMap
{
    /** The sizes a page may ask for. The first is the one it gets when it asks for another. */
    public const SIZES = ['600x200', '600x400'];

    /** The picture, as a file already cached or as its bytes, or null when Google gave none. */
    public static function of(Role $role, string $size, string $apiKey): \SplFileInfo|string|null
    {
        $cacheDir = storage_path('app/map_cache');
        $cachePath = $cacheDir.'/'.$role->id.'_'.$size.'.png';
        $cacheTtl = 30 * 24 * 60 * 60; // 30 days

        if (file_exists($cachePath) && (time() - filemtime($cachePath)) < $cacheTtl) {
            return new \SplFileInfo($cachePath);
        }

        $url = 'https://maps.googleapis.com/maps/api/staticmap?'.http_build_query([
            'center' => $role->geo_lat.','.$role->geo_lon,
            'zoom' => 15,
            'size' => $size,
            'scale' => 2,
            'markers' => 'color:red|'.$role->geo_lat.','.$role->geo_lon,
            'key' => $apiKey,
        ]);

        try {
            $response = Http::timeout(10)->get($url);

            if (! $response->successful()) {
                return null;
            }

            if (! is_dir($cacheDir)) {
                mkdir($cacheDir, 0755, true);
            }

            file_put_contents($cachePath, $response->body());

            return $response->body();
        } catch (\Exception $e) {
            report($e);

            return null;
        }
    }
}
