<?php

use App\Http\Controllers\BlogController;
use Illuminate\Support\Facades\Route;

// The blog, path-based: local dev and the suite.
// Required by routes/web.php in its place in the route table: see the note there.

// Blog routes, path-based for local dev and testing. Nexus only, like the blog host above: a
// plain selfhost used to serve /blog and /blog/feed here with no screen to write a post, so they
// were always empty. The production nexus uses the blog.{domain} host instead.
if (config('app.is_nexus') && (config('app.is_testing') || config('app.env') == 'local')) {
    Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
    Route::get('/blog/feed', [BlogController::class, 'feed'])->name('blog.feed');
    Route::get('/blog/topics/{category}', [BlogController::class, 'index'])->name('blog.category');
    Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');
}
