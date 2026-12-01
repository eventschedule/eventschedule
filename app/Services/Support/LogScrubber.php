<?php

namespace App\Services\Support;

use App\Models\Setting;
use App\Utils\SentryScrubber;
use Dotenv\Dotenv;

/**
 * Takes what we can recognise as a secret or as somebody's personal details out of an error-log
 * excerpt before a selfhost admin is shown it (and again on whatever they send). It is a filter
 * for the admin's review, not a guarantee: the page says that names and other details about the
 * people who use the site can remain, and the admin edits or deletes before sending.
 *
 * What it removes, in this order:
 * - the install's own paths (base path to [app], a home directory's user name);
 * - every secret this install holds in .env (by name: KEY, SECRET, TOKEN, PASS, CREDENTIAL, DSN,
 *   CERT, ACCOUNT, AUTH, SALT) and in its config (by path), as exact values. Read from the .env
 *   file and not through env(), which answers null under config:cache. Values under 8 characters
 *   are left, so a DB_PASSWORD of "root" does not blank the word everywhere;
 * - credentials a schedule keeps in the database, which only their shape gives away: Stripe keys
 *   and webhook secrets, Google API keys and OAuth tokens, JWTs, AWS keys, Basic and Bearer
 *   credentials, the user and password in an address, secret query parameters, and long random
 *   path segments (ticket, reset and unsubscribe links carry their secret in the path);
 * - SentryScrubber::scrub() (email addresses, the appointment secret path, bearer, query secrets);
 * - the values in a SQL statement and the database host and name of a QueryException;
 * - stack frame arguments, JSON context values under personal or secret keys, an HTTP client's
 *   quoted response body, base64 blobs, IP addresses and phone numbers.
 */
class LogScrubber
{
    /** A .env name that holds a secret. */
    private const SECRET_ENV_NAME = '/(KEY|SECRET|TOKEN|PASS|CREDENTIAL|DSN|CERT|ACCOUNT|AUTH|SALT)/i';

    /** A config path that holds a secret. */
    private const SECRET_CONFIG_PATH = '/(key|secret|token|password|passwd|credential|dsn|sasl|cert|backend|maps|webhook)/i';

    private const MIN_SECRET_LENGTH = 8;

    /** JSON context keys whose values are a person's details or a secret. */
    private const PERSONAL_KEYS = 'name|first_name|last_name|full_name|mobile|address|address1|address2|street|ip|ip_address|card|card_number|payload|body|input|[\w-]*(?:token|secret|password|key|email|phone)';

    /** @var array<string, string>|null */
    private ?array $replacements = null;

    /** Said in place of the text when a pattern could not run over it (preg_* answered null). */
    public const UNSCRUBBABLE = '[this part could not be checked, so it was left out]';

    public function scrub(string $text): string
    {
        $text = $this->paths($text);
        $text = strtr($text, $this->knownSecrets());

        foreach (['shapes', 'sentry', 'sql', 'frames', 'context', 'blobs', 'addresses', 'phones'] as $step) {
            $text = $step === 'sentry' ? SentryScrubber::scrub($text) : $this->{$step}($text);

            // A pattern that gave up (backtracking, bad UTF-8) answers null, and (string) null
            // would send nothing while the page still counted errors: say so instead, and send
            // none of the unchecked text.
            if (preg_last_error() !== PREG_NO_ERROR) {
                return self::UNSCRUBBABLE;
            }
        }

        return $text;
    }

    private function paths(string $text): string
    {
        $base = rtrim(base_path(), '/');
        if ($base !== '') {
            $text = str_replace($base, '[app]', $text);
        }

        return (string) preg_replace('#/(home|Users)/[^/\s]+/#', '/$1/[user]/', $text);
    }

    /**
     * Exact values, longest first so a secret that contains another is replaced whole.
     *
     * @return array<string, string>
     */
    private function knownSecrets(): array
    {
        if ($this->replacements !== null) {
            return $this->replacements;
        }

        $values = [];

        try {
            $file = base_path('.env');
            if (is_readable($file)) {
                foreach (Dotenv::parse((string) file_get_contents($file)) as $name => $value) {
                    if (is_string($value) && preg_match(self::SECRET_ENV_NAME, (string) $name)) {
                        $values[] = $value;
                    }
                }
            }
        } catch (\Throwable $e) {
            // An .env Dotenv cannot parse is the config's problem, not this excerpt's.
        }

        $walk = function ($node, string $path) use (&$walk, &$values) {
            if (is_array($node)) {
                foreach ($node as $key => $child) {
                    $walk($child, $path === '' ? (string) $key : $path.'.'.$key);
                }

                return;
            }

            // A secret path's value, unless it is a plain lower-case word under 16 characters:
            // auth.passwords.users.table is "password_reset_tokens", not a secret.
            if (is_string($node) && preg_match(self::SECRET_CONFIG_PATH, $path)
                && (strlen($node) >= 16 || ! preg_match('/^[a-z_]+$/', $node))) {
                $values[] = $node;
            }
        };
        $walk(config()->all(), '');

        foreach (['support_secret', 'federation_secret'] as $setting) {
            $values[] = (string) Setting::get($setting);
        }

        $values = array_filter($values, fn ($value) => is_string($value) && strlen(trim($value)) >= self::MIN_SECRET_LENGTH);
        // As a JSON log context writes them too ("/" and quotes escaped).
        foreach ($values as $value) {
            $values[] = substr((string) json_encode($value), 1, -1);
        }
        $values = array_unique(array_filter($values, fn ($value) => strlen($value) >= self::MIN_SECRET_LENGTH));
        usort($values, fn ($a, $b) => strlen($b) <=> strlen($a));

        return $this->replacements = array_fill_keys($values, '[redacted]');
    }

    private function shapes(string $text): string
    {
        $rules = [
            // Email addresses, here as well as in SentryScrubber, whose own failure would pass
            // the text through unmasked: here a failure is caught by scrub().
            '/[A-Za-z0-9._%+\-]+@([A-Za-z0-9\-]+\.[A-Za-z0-9.\-]+)/' => '[email]@$1',
            '/\b(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{8,}/' => '[redacted]',
            '/\bwhsec_[A-Za-z0-9]{8,}/' => '[redacted]',
            '/\bAIza[0-9A-Za-z_\-]{30,}/' => '[redacted]',
            '/\bya29\.[0-9A-Za-z_\-.]+/' => '[redacted]',
            '#\b1//[0-9A-Za-z_\-]{20,}#' => '[redacted]',
            '/\beyJ[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+/' => '[redacted]',
            '/\bAKIA[A-Z0-9]{16}\b/' => '[redacted]',
            // Case-sensitive, and the credential must hold a digit or a base64 sign, so "Basic
            // authentication" and "CSRF token mismatch" stay as written.
            '/\b(Basic|Bearer)\s+(?=[A-Za-z0-9+\/=._\-]*[\d+\/=])[A-Za-z0-9+\/=._\-]{8,}/' => '$1 [redacted]',
            // scheme://user:password@host keeps the scheme and the host.
            '#\b([a-z][a-z0-9+.\-]*://)[^/\s:@]+(?::[^/\s@]*)?@#i' => '$1[redacted]@',
            '/([?&;](?:key|apikey|api_key|password|pass|pwd|token|access_token|refresh_token|secret|client_secret|signature|sig|code|hash|email|X-Amz-[A-Za-z\-]+)=)[^&\s"\'#)]+/i' => '$1[redacted]',
            // A long path segment with a digit in it is a token, not a word.
            '#/(?=[A-Za-z0-9_\-]*\d)[A-Za-z0-9_\-]{20,}(?=[/?\s"\'\#)\],]|$)#m' => '/[token]',
        ];

        return (string) preg_replace(array_keys($rules), array_values($rules), $text);
    }

    /**
     * A QueryException carries its connection's host and database name, and its SQL with the
     * bindings inlined unquoted, so the values cannot be told apart: everything after WHERE,
     * VALUES or SET goes. Same for MySQL's own quotes of a value.
     */
    private function sql(string $text): string
    {
        $text = (string) preg_replace('/\b(Host|Port|Database|Username): [^,)\n]+/', '$1: [redacted]', $text);

        // Across lines: a query written over several lines keeps its values on the later ones.
        // To the ")" that closes Laravel's "(Connection: ..." note, or to the end.
        $text = (string) preg_replace_callback('/(SQL: )(.*?)(\)(?= at |\s*\{"|\s*\n#|\s*\n\[stacktrace\])|\z)/s', function ($m) {
            if (preg_match('/^(.*?\b(?:where|values|set|having)\b)/is', $m[2], $head)) {
                return $m[1].$head[1].' [values removed])';
            }

            return $m[0];
        }, $text);

        return (string) preg_replace(
            ["/(Duplicate entry )'[^'\n]*'/", "/(Incorrect [a-z ]+ value: )'[^'\n]*'/i", "/(Data truncated for column '[^'\n]*' at row \\d+)/"],
            ["$1'[redacted]'", "$1'[redacted]'", '$1'],
            $text
        );
    }

    /** "#3 [app]/x.php(12): Foo->bar('abc', Object(User))" keeps the call and drops its arguments. */
    private function frames(string $text): string
    {
        return (string) preg_replace('/^(#\d+ [^\n]*?: [^\n(]+)\(.*\)[ \t]*$/m', '$1()', $text);
    }

    private function context(string $text): string
    {
        $text = (string) preg_replace(
            '/("(?:'.self::PERSONAL_KEYS.')"\s*:\s*)(?:"(?:[^"\\\\]|\\\\.)*"|\{[^{}]*\}|\[[^\[\]]*\]|-?\d[\d.]*)/i',
            '$1"[redacted]"',
            $text
        );

        // An HTTP client's error quotes the other side's response, which can be anything: the
        // body Guzzle quotes runs to three lines at most before its trace.
        $text = (string) preg_replace('/(resulted in a `[^`\n]*` response)(:?)[^\n]*(\n(?!#\d|\[stacktrace\]|\[previous exception\]|\[\d{4}-)[^\n]*){0,3}/', '$1 [response body removed]', $text);

        // Laravel's own RequestException ("HTTP request returned status code 422:" and the body),
        // and a whole response logged after "response:", which is often an AI answer full of
        // someone's event: the body goes.
        return (string) preg_replace('/((?:returned status code \d+|[Rr]esponse):)[ \t]*[^\n]*(\n(?!#\d|\[stacktrace\]|\[previous exception\]|\[\d{4}-)[^\n]*){0,3}/', '$1 [response body removed]', $text);
    }

    private function blobs(string $text): string
    {
        return (string) preg_replace(
            ['#data:[\w/+.\-]+;base64,[A-Za-z0-9+/=]+#', '#[A-Za-z0-9+/]{200,}={0,2}#'],
            ['[binary]', '[binary]'],
            $text
        );
    }

    private function addresses(string $text): string
    {
        $text = (string) preg_replace('/(?<![\d.])(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)(?![\d.])/', '[ip]', $text);

        // The full eight groups, or a compressed form with its "::", holding a digit somewhere:
        // a clock time ("10:30:45") and "Foo::bar" are not addresses. Every repeat is bounded and
        // introduced by its colon, so nothing here can backtrack without end.
        $h = '[0-9a-f]{1,4}';

        return (string) preg_replace("/(?<![\\w:.])(?=[0-9a-f:]*\\d)(?:(?:$h:){7}$h|(?:$h(?::$h){0,6})?::(?:$h(?::$h){0,6})?)(?![\\w:.])/i", '[ip]', $text);
    }

    /**
     * Nine digits or more, with the spaces, dashes and brackets a phone number is written with.
     * A date and a time are left alone, and so is anything glued to a word, a dot or a slash
     * (versions, ids in paths, line numbers).
     */
    private function phones(string $text): string
    {
        return (string) preg_replace_callback('/(?<![\w.\/\[:-])\+?\(?\d[\d ()\-]{7,}\d(?![\w.\]:\/-])/', function ($m) {
            $candidate = $m[0];

            // A bare run of digits is a size, an id or a timestamp ("134217728 bytes"): a phone
            // number is written with a + or with separators.
            if (! str_starts_with($candidate, '+') && ! preg_match('/[ ()\-]/', $candidate)) {
                return $candidate;
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $candidate) || strlen((string) preg_replace('/\D/', '', $candidate)) < 9) {
                return $candidate;
            }

            return '[phone]';
        }, $text);
    }
}
