<?php

namespace App\Support;

use App\View\RefusedPost;

/** Reads what a refused save left in the session for the page that draws its form again. */
final class RefusedPosts
{
    public static function read(): RefusedPost
    {
        return new RefusedPost((array) session()->getOldInput(), session('errors')?->getBag('default'));
    }
}
