<?php

namespace App\Http\Controllers;

use App\Models\User;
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

        $host = (string) $request->input('host');

        try {
            $connection = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s', $host, (int) $request->input('port'), $request->input('database')),
                (string) $request->input('username'),
                (string) $request->input('password'),
                [PDO::ATTR_TIMEOUT => 10, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\Throwable $e) {
            // Don't expose detailed MySQL errors - they can reveal server information
            \Log::warning('Database connection test failed', ['host' => $host, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => __('messages.setup_database_unreachable')]);
        }

        try {
            if ((int) $connection->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                return response()->json(['success' => true, 'has_existing_user' => true]);
            }
        } catch (\PDOException $e) {
            // Table doesn't exist - that's fine, it's a fresh database
        }

        return response()->json(['success' => true]);
    }

    /** @return list<string> */
    protected function databaseDrivers(): array
    {
        return PDO::getAvailableDrivers();
    }
}
