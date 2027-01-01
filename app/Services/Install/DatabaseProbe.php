<?php

namespace App\Services\Install;

use Illuminate\Support\Facades\Log;
use PDO;
use PDOException;
use Throwable;

/**
 * Tries the database the setup wizard was given, and says in words what is wrong with it.
 *
 * MySQL's own message never reaches the page (it names accounts and addresses of the server); it is
 * in the log. Each reason is a sentence of its own, because "check your credentials" for all of them
 * sent people to the one field that was right.
 */
final class DatabaseProbe
{
    /** Codes of the MySQL client for a server that was not reached, or hung up. */
    private const NOT_REACHED = [2002, 2003, 2005, 2006, 2013];

    /** Wrong user or password, and an account that signs in some other way. */
    private const LOGIN = [1045, 1698];

    private const MAY_NOT_USE = [1044, 1142];

    private const NO_SUCH_DATABASE = [1049];

    /**
     * @return array{success: bool, reason?: string, title?: string, error?: string, can_continue?: bool}
     */
    public function try(string $host, int $port, string $name, string $user, string $password): array
    {
        $words = ['server' => $host.':'.$port, 'name' => $name, 'user' => $user];
        // On a right-to-left page a name keeps its own direction, and the full stop after it its place.
        $words = is_rtl() ? array_map(fn (string $word) => "\u{2068}{$word}\u{2069}", $words) : $words;

        try {
            $connection = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s', $host, $port, $name),
                $user,
                $password,
                [PDO::ATTR_TIMEOUT => 10, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (Throwable $e) {
            Log::warning('Database connection test failed', ['host' => $host, 'error' => $e->getMessage()]);

            return $this->refusal(self::reasonOf($e), $words);
        }

        $found = $this->whatIsIn($connection);

        return $found === null ? ['success' => true] : $this->refusal($found, $words);
    }

    /** What MySQL meant, as one of the words refusal() has sentences for. */
    public static function reasonOf(Throwable $e): string
    {
        $code = (int) ($e instanceof PDOException ? ($e->errorInfo[1] ?? $e->getCode()) : $e->getCode());

        return match (true) {
            in_array($code, self::LOGIN, true) => 'login',
            in_array($code, self::NO_SUCH_DATABASE, true) => 'missing',
            in_array($code, self::MAY_NOT_USE, true) => 'denied',
            in_array($code, self::NOT_REACHED, true) => 'server',
            default => 'other',
        };
    }

    /**
     * What stands in the way in a database that answered: an install that has an account, or the
     * tables of another app. Null for an empty one, and for our own that was cut off or has no
     * account yet.
     */
    private function whatIsIn(PDO $connection): ?string
    {
        try {
            $tables = array_map('strtolower', $connection->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN));
            $ours = array_map('strtolower', array_keys((require database_path(ReadySchema::FILE))['tables']));
            $known = array_intersect($tables, $ours);

            if ($known !== [] && $this->isOurs($connection, $tables)) {
                return in_array('users', $tables, true) && (int) $connection->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0
                    ? 'installed'
                    : null;
            }

            return match (true) {
                // Its tables have the names of ours: the migrations cannot run beside them.
                $known !== [] => 'other_app',
                array_diff($tables, $ours, [$this->migrationsTable()]) !== [] => 'shared',
                default => null,
            };
        } catch (Throwable $e) {
            // What could not be asked stops nobody: the migrations say what is wrong.
            Log::warning('The database could be reached, and not read', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Whether the migrations on record are this app's, a cut-off first load included. Every Laravel
     * app has that table and a `users` beside it, so neither says whose the database is.
     *
     * @param  list<string>  $tables
     */
    private function isOurs(PDO $connection, array $tables): bool
    {
        if (! in_array($this->migrationsTable(), $tables, true)) {
            return false;
        }

        $ran = $connection->query('SELECT migration FROM `'.$this->migrationsTable().'`')->fetchAll(PDO::FETCH_COLUMN);
        $foreign = array_filter($ran, fn (string $name) => ! str_starts_with($name, ReadySchema::MARKER) && ! is_file(database_path("migrations/{$name}.php")));

        return $ran !== [] && $foreign === [];
    }

    private function migrationsTable(): string
    {
        $table = config('database.migrations');

        return is_array($table) ? $table['table'] : $table;
    }

    /** @param  array<string, string>  $words */
    private function refusal(string $reason, array $words): array
    {
        $says = match ($reason) {
            'login' => ['setup_db_login_title', 'setup_db_login_text'],
            'server' => ['setup_db_server_title', 'setup_db_server_text'],
            'missing' => ['setup_db_missing_title', 'setup_db_missing_text'],
            'denied' => ['setup_db_denied_title', 'setup_db_denied_text'],
            'shared', 'other_app' => ['setup_db_other_app_title', 'setup_db_other_app_text'],
            'installed' => ['setup_db_installed_title', 'setup_db_installed_text'],
            default => ['setup_db_other_title', 'setup_db_other_text'],
        };

        return [
            'success' => false,
            'reason' => $reason,
            'title' => __('messages.'.$says[0], $words),
            'error' => __('messages.'.$says[1], $words),
        ] + ($reason === 'shared' ? ['can_continue' => true] : []);
    }
}
