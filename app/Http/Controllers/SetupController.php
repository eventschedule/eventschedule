<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Install\DatabaseProbe;
use Illuminate\Http\Request;
use PDO;

/**
 * The setup wizard of an install that has no account yet.
 */
class SetupController extends Controller
{
    public function testDatabase(Request $request)
    {
        // This endpoint is only available for self-hosted setups (not on hosted platform)
        // and should only be used during initial configuration
        if (config('app.hosted')) {
            return response()->json(['success' => false, 'error' => 'Not available'], 403);
        }

        // Only the setup wizard asks this, and only before the install has an account. Open to
        // every signed-in person after that, it had the server open a connection to any host and
        // port they named, on a route that is outside the CSRF check.
        try {
            $hasUsers = User::exists();
        } catch (\Throwable $e) {
            // Table may not exist yet during initial setup
            $hasUsers = false;
        }
        if ($hasUsers) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        // Asked with the driver the app itself uses: tried through mysqli, a PHP without pdo_mysql
        // passed here and then could not create one table.
        if (! in_array('mysql', $this->databaseDrivers(), true)) {
            return response()->json(['success' => false, 'error' => __('messages.setup_php_extension_missing', ['extension' => 'pdo_mysql'])]);
        }

        return response()->json((new DatabaseProbe)->try(
            (string) $request->string('host'),
            (int) $request->input('port'),
            (string) $request->string('database'),
            (string) $request->string('username'),
            (string) $request->string('password'),
        ));
    }

    /** @return list<string> */
    protected function databaseDrivers(): array
    {
        return PDO::getAvailableDrivers();
    }
}
