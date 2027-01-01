<?php

namespace App\Services\Install;

use App\Models\Event;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppUpdateService;
use App\Services\Mail\InstallMail;
use App\Services\Mail\InstallMailTest;
use App\Services\Scheduler\SchedulerHealth;

/**
 * The "Your site" card on the dashboard of a selfhost install's admin: the three things about the
 * install itself that nobody else tells them, each ticked from what is so and never by hand. Its
 * address is the one the browser shows, over https; it can send email; its scheduled tasks run.
 *
 * It is gone once all three are done, or for an admin who hides it, who can take that back from the
 * line that stands in its place once. "I do not need email" is an answer for the whole site. Both
 * are kept in one Setting, as the other dashboard cards' are.
 */
final class YourSite
{
    private const SETTING = 'your_site_card';

    public function __construct(private AppUpdateService $updates) {}

    /** Who the card is for: whoever runs a selfhost install, and nobody on hosted. */
    public static function isFor(User $user): bool
    {
        return ! config('app.hosted') && $user->isAdmin();
    }

    /**
     * @param  string  $seen  the address this page was asked at, scheme and host
     * @param  list<string>  $forwarded  the host and the scheme a proxy in front says the browser used
     * @return array{rows: list<array<string, mixed>>, done: int, open: ?string}|null null when there is nothing to show
     */
    public function card(User $user, string $seen, array $forwarded = ['', '']): ?array
    {
        if (! self::isFor($user) || in_array($user->id, $this->stored()['hidden'], true)) {
            return null;
        }

        $rows = $this->rows($seen, $forwarded);
        $left = array_filter($rows, fn (array $row) => ! $row['done']);

        return $left === [] ? null : ['rows' => $rows, 'done' => count($rows) - count($left), 'open' => $this->openRow($left)];
    }

    /** @return array{hidden: list<string>}|null the rows somebody who just hid the card leaves undone */
    public function justHidden(User $user, string $seen, array $forwarded = ['', '']): ?array
    {
        return self::isFor($user) ? ['hidden' => array_values(array_column(
            array_filter($this->rows($seen, $forwarded), fn (array $row) => ! $row['done']), 'key'
        ))] : null;
    }

    public function hide(User $user, bool $hide = true): void
    {
        $stored = $this->stored();
        $others = array_diff($stored['hidden'], [$user->id]);
        $stored['hidden'] = array_values($hide ? [...$others, $user->id] : $others);
        $this->store($stored);
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $seen, array $forwarded): array
    {
        return [$this->address($seen, ...$forwarded), $this->email(), $this->tasks()];
    }

    /**
     * The row that stands open. Until there is an event the first event is what this page is about, so
     * all of them wait to be pressed, but for an address that makes every link given out a wrong one.
     */
    private function openRow(array $left): ?string
    {
        $first = reset($left);

        return in_array($first['problem'] ?? null, ['other', 'scheme'], true) || Event::exists() ? $first['key'] : null;
    }

    public function needsEmail(bool $needs): void
    {
        $this->store(['no_email' => ! $needs] + $this->stored());
    }

    /**
     * APP_URL against the address in the browser. A proxy that this install was not told to trust still
     * says what the browser asked for, and its word is enough here, because nothing is let in on it.
     *
     * @return array<string, mixed>
     */
    private function address(string $seen, string $forwardedHost, string $forwardedScheme): array
    {
        $ours = rtrim((string) config('app.url'), '/');
        $path = rtrim((string) parse_url($ours, PHP_URL_PATH), '/');
        // A list of proxies puts the browser's own first. Its words are shown, so only a host passes.
        $scheme = strtolower(trim(explode(',', $forwardedScheme)[0]) ?: (string) parse_url($seen, PHP_URL_SCHEME));
        $passedOn = trim(explode(',', $forwardedHost)[0]);
        $host = preg_match('/^[a-z0-9._\[\]:-]+$/i', $passedOn) ? $passedOn : (string) preg_replace('#^https?://#i', '', $seen);
        $host = (string) preg_replace($scheme === 'https' ? '/:443$/' : '/:80$/', '', strtolower($host));
        $ourHost = strtolower((string) parse_url($ours, PHP_URL_HOST).(($port = parse_url($ours, PHP_URL_PORT)) ? ':'.$port : ''));
        $shown = preg_replace('#^https?://#', '', $ours);

        // A proxy that passes on neither leaves the app its own inner address. That says nothing of the
        // browser's, so an APP_URL that could be right is taken to be.
        $sameHost = $host === $ourHost || (self::isInternal($host) && ! self::isInternal($ourHost));
        $https = str_starts_with(strtolower($ours), 'https://');

        $problem = match (true) {
            ! $sameHost => 'other',
            ! $https && $scheme === 'https' => 'scheme',
            // No certificate can be had for a name or a number of somebody's own network.
            ! $https && ! self::isInternal($ourHost) => 'http',
            default => null,
        };

        return [
            'key' => 'address', 'done' => $problem === null, 'problem' => $problem, 'address' => $shown,
            'seen' => $host.$path, 'inside' => self::isInternal($ourHost), 'container' => ServerCommands::inContainer(),
            'line' => match ($problem) {
                'other' => 'APP_URL='.($scheme === 'https' ? 'https' : 'http').'://'.$host.$path,
                'scheme', 'http' => 'APP_URL=https://'.$shown,
                default => null,
            },
            // A container reads .env when it is made, and a cached configuration not at all.
            'then' => match (true) {
                $problem === null => null,
                ServerCommands::inContainer() => 'docker compose up -d',
                app()->configurationIsCached() => ServerCommands::artisan('config:clear'),
                default => null,
            },
        ];
    }

    /** @return array<string, mixed> */
    private function email(): array
    {
        $sends = InstallMail::sends();
        $skipped = ! $sends && $this->stored()['no_email'];
        // What the page saved was accepted once; what .env says may never have been tried. Either is
        // taken at its word until a test of it has gone wrong.
        $failed = $sends && (InstallMailTest::last()['problem'] ?? null) !== null;

        return ['key' => 'email', 'done' => ($sends && ! $failed) || $skipped, 'skipped' => $skipped, 'failed' => $failed];
    }

    /** @return array<string, mixed> */
    private function tasks(): array
    {
        $done = ! SchedulerHealth::isStalled();

        return [
            'key' => 'tasks', 'done' => $done,
            'last' => $done ? null : SchedulerHealth::lastRunAt(),
            // The Docker image runs the scheduler itself: what is wrong there is in its log.
            'container' => ServerCommands::inContainer(),
            'line' => ServerCommands::inContainer() ? ServerCommands::containerLog() : ServerCommands::cronLine(),
            'command' => ServerCommands::cronCommand(),
            'runs_as' => $this->updates->processOwner()[0],
        ];
    }

    /** A host of this machine or of a private network: a number in its ranges, or a name without a domain. */
    private static function isInternal(string $host): bool
    {
        $name = trim((string) preg_replace('/:\d+$/', '', $host), '[]');

        if (filter_var($name, FILTER_VALIDATE_IP)) {
            return filter_var($name, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return ! str_contains($name, '.') || preg_match('/\.(local|lan|internal|home|localhost|home\.arpa)$/', $name) === 1;
    }

    /** @return array{hidden: list<int>, no_email: bool} */
    private function stored(): array
    {
        $stored = json_decode((string) Setting::get(self::SETTING), true);

        return [
            'hidden' => array_map('intval', is_array($stored['hidden'] ?? null) ? array_values($stored['hidden']) : []),
            'no_email' => (bool) ($stored['no_email'] ?? false),
        ];
    }

    private function store(array $stored): void
    {
        Setting::set(self::SETTING, json_encode($stored));
    }
}
