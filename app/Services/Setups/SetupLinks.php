<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;

/** The address of a request's page, on the app's own host, which is where a visitor is signed in. */
final class SetupLinks
{
    public static function page(SetupRequest|string $request): string
    {
        return app_url(route('setup.show', is_string($request) ? $request : $request->secret, false));
    }
}
