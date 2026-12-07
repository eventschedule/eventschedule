<?php

use App\Http\Controllers\ImageProxyController;
use Illuminate\Support\Facades\Route;

// Images served by the app: an event's temporary upload, a static map, a YouTube thumbnail.
// Required by routes/web.php in its place in the route table: see the note there.

Route::get('/tmp/event-image/{filename?}', [ImageProxyController::class, 'tempEventImage'])->name('event.tmp_image');
Route::get('/map-image/{id}', [ImageProxyController::class, 'mapImage'])->name('map.image');
Route::get('/yt-thumb/{id}', [ImageProxyController::class, 'youtubeThumbnail'])->where('id', '[A-Za-z0-9_-]{11}')->middleware('throttle:300,1')->name('youtube.thumbnail');
