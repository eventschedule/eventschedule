<?php

namespace App\Http\Controllers;

use App\Services\Install\YourSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The buttons of the dashboard's "Your site" card, which a selfhost install's admins see. */
class YourSiteController extends Controller
{
    public function update(Request $request, YourSite $site): RedirectResponse
    {
        abort_unless(YourSite::isFor($request->user()), 403);

        $do = $request->input('do');

        match ($do) {
            'hide' => $site->hide($request->user()),
            'show' => $site->hide($request->user(), false),
            'no_email' => $site->needsEmail(false),
            'want_email' => $site->needsEmail(true),
            default => null,
        };

        // The line that takes the card's place once, with the way to have it back.
        return redirect()->route('home')->with('your_site_hidden', $do === 'hide');
    }
}
