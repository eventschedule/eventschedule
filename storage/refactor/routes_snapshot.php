<?php

/*
 * Route-surface snapshot for the refactor campaign (docs/REFACTOR_PLAN.md, step S0.1, Section 3.6).
 *
 *   php storage/refactor/routes_snapshot.php snap <dir>
 *   php storage/refactor/routes_snapshot.php compare <baseline-dir> <current-dir> [--split]
 *
 * routes/web.php branches on IS_HOSTED, IS_NEXUS, APP_TESTING and APP_ENV, and the test suite only
 * ever loads ONE of those branches (the phpunit environment never registers the hosted domain-group
 * routes), so a green suite says nothing about most of the route file. `snap` runs `route:list --json
 * --sort=definition` once per permutation below (route:list sorts by URI unless told otherwise), each in its own process with every variable passed separately (a zsh
 * `env $p` with several settings in one word does not split, and all four permutations came back
 * identical without a word), and writes three files per permutation:
 *
 *   surface.<perm>.json  sorted, no action column. Must compare equal after ANY refactor step.
 *   full.<perm>.json     sorted, with the action. A controller split (an X step) may change the
 *                        action and nothing else; `compare --split` prints that mapping.
 *   order.<perm>.json    the raw list in registration order. Order is behaviour (Landmine L8: a
 *                        domain-less route shadows every host, and the catch-all must stay last).
 *
 * `middleware` is the resolved list, constructor middleware included, which is the thing a split
 * most often loses without a test noticing.
 *
 * It refuses to run with a cached config or route file, either of which would make every
 * permutation read the same routes. It also refuses to write a snapshot in which the permutations
 * did not take effect: the hosted ones must register domain-scoped routes, the other two none, and
 * all four must differ.
 *
 * Snapshots are machine-local and gitignored (storage/refactor/.gitignore). Take the baseline from
 * the commit before the step, the current one after it, then compare.
 */

const PERMUTATIONS = [
    // What the hosted install runs (the nexus: eventschedule.com).
    'hosted-nexus' => ['IS_HOSTED' => 'true', 'IS_NEXUS' => 'true', 'APP_TESTING' => 'false', 'APP_ENV' => 'production'],
    // A hosted install that is not the nexus.
    'hosted-nonnexus' => ['IS_HOSTED' => 'true', 'IS_NEXUS' => 'false', 'APP_TESTING' => 'false', 'APP_ENV' => 'production'],
    // Every selfhost install.
    'selfhosted' => ['IS_HOSTED' => 'false', 'IS_NEXUS' => 'false', 'APP_TESTING' => 'false', 'APP_ENV' => 'production'],
    // What the test suite loads (CI's .env plus phpunit.xml's APP_ENV).
    'testing' => ['IS_HOSTED' => 'true', 'IS_NEXUS' => 'true', 'APP_TESTING' => 'true', 'APP_ENV' => 'testing'],
];

// Pinned so the domain column does not depend on the machine's .env. Nexus::claimed() accepts
// a .test host, so the nexus permutation still registers the nexus routes.
const APP_URL = 'https://eventschedule.test';

$root = dirname(__DIR__, 2);

function fail(string $message): never
{
    fwrite(STDERR, "routes_snapshot: {$message}\n");
    exit(1);
}

function encode(array $value): string
{
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
}

function project(array $routes, bool $withAction): array
{
    $rows = array_map(function (array $r) use ($withAction) {
        $row = [
            'domain' => $r['domain'],
            'method' => $r['method'],
            'uri' => $r['uri'],
            'name' => $r['name'],
            'middleware' => $r['middleware'],
        ];
        if ($withAction) {
            $row['action'] = $r['action'];
        }

        return $row;
    }, $routes);

    usort($rows, fn ($a, $b) => [$a['uri'], (string) $a['name'], $a['method'], (string) $a['domain']]
        <=> [$b['uri'], (string) $b['name'], $b['method'], (string) $b['domain']]);

    return $rows;
}

function routesFor(string $root, array $vars): array
{
    $env = getenv();
    foreach ($vars + ['APP_URL' => APP_URL] as $key => $value) {
        $env[$key] = $value;
    }
    // A config cached from another permutation, or Laravel's own route cache, must not answer.
    unset($env['APP_CONFIG_CACHE'], $env['APP_ROUTES_CACHE']);

    $process = proc_open(
        [PHP_BINARY, 'artisan', 'route:list', '--json', '--sort=definition'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root,
        $env,
    );
    if (! is_resource($process)) {
        fail('could not start artisan');
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);

    $routes = json_decode((string) $out, true);
    if ($code !== 0 || ! is_array($routes)) {
        fail("route:list failed (exit {$code}) for ".json_encode($vars).":\n".trim($err ?: (string) $out));
    }

    return $routes;
}

function snap(string $root, string $dir): void
{
    foreach (['bootstrap/cache/config.php', 'bootstrap/cache/routes-v7.php'] as $cached) {
        if (file_exists("{$root}/{$cached}")) {
            fail("{$cached} exists; every permutation would read it. Run `php artisan optimize:clear` first.");
        }
    }

    $taken = [];
    foreach (PERMUTATIONS as $perm => $vars) {
        $routes = routesFor($root, $vars);
        $scoped = count(array_filter($routes, fn ($r) => $r['domain'] !== null));
        $hosted = $vars['IS_HOSTED'] === 'true' && $vars['APP_TESTING'] === 'false';

        if ($hosted && $scoped === 0) {
            fail("{$perm}: no domain-scoped routes, so the permutation did not take effect.");
        }
        if (! $hosted && $scoped !== 0) {
            fail("{$perm}: {$scoped} domain-scoped routes where there should be none.");
        }

        $taken[$perm] = ['routes' => $routes, 'scoped' => $scoped];
    }

    $hashes = array_map(fn ($t) => md5(serialize($t['routes'])), $taken);
    if (count(array_unique($hashes)) !== count($hashes)) {
        fail('two permutations produced the same route list; the environment did not reach artisan.');
    }

    if (! is_dir($dir) && ! mkdir($dir, 0777, true)) {
        fail("cannot create {$dir}");
    }

    foreach ($taken as $perm => $t) {
        file_put_contents("{$dir}/surface.{$perm}.json", encode(project($t['routes'], false)));
        file_put_contents("{$dir}/full.{$perm}.json", encode(project($t['routes'], true)));
        file_put_contents("{$dir}/order.{$perm}.json", encode($t['routes']));
        printf("%-16s %5d routes, %4d domain-scoped\n", $perm, count($t['routes']), $t['scoped']);
    }

    $head = trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-parse --short HEAD 2>/dev/null'));
    $dirty = trim((string) shell_exec('git -C '.escapeshellarg($root).' status --porcelain -- routes app/Http 2>/dev/null'));
    file_put_contents("{$dir}/SOURCE", $head.($dirty !== '' ? " (routes/ or app/Http/ had uncommitted changes)\n" : "\n"));
    echo "wrote {$dir} from {$head}".($dirty !== '' ? ' with uncommitted changes in routes/ or app/Http/' : '')."\n";
}

function load(string $file): array
{
    if (! is_file($file)) {
        fail("missing {$file}");
    }

    return json_decode(file_get_contents($file), true);
}

function compare(string $base, string $current, bool $split): void
{
    $failed = false;

    foreach (array_keys(PERMUTATIONS) as $perm) {
        $surfaceSame = true;
        foreach (['surface', 'order'] as $kind) {
            if ($kind === 'order' && $split) {
                // A split changes the action inside the ordered list; compare its order without it.
                $a = array_map(fn ($r) => array_diff_key($r, ['action' => 1]), load("{$base}/order.{$perm}.json"));
                $b = array_map(fn ($r) => array_diff_key($r, ['action' => 1]), load("{$current}/order.{$perm}.json"));
            } else {
                $a = load("{$base}/{$kind}.{$perm}.json");
                $b = load("{$current}/{$kind}.{$perm}.json");
            }

            if ($a !== $b) {
                $failed = true;
                $surfaceSame = $surfaceSame && $kind !== 'surface';
                echo "DIFFERS  {$kind}.{$perm}.json (diff -u {$base}/{$kind}.{$perm}.json {$current}/{$kind}.{$perm}.json)\n";
            } else {
                echo "same     {$kind}.{$perm}.json\n";
            }
        }

        $a = load("{$base}/full.{$perm}.json");
        $b = load("{$current}/full.{$perm}.json");
        if ($a === $b) {
            echo "same     full.{$perm}.json\n";

            continue;
        }
        if (! $surfaceSame) {
            echo "DIFFERS  full.{$perm}.json\n";

            continue;
        }
        if (! $split) {
            $failed = true;
            echo "DIFFERS  full.{$perm}.json: only actions moved; pass --split if this step is a controller split\n";

            continue;
        }

        // Surface is equal, so both sorted lists line up row for row.
        $moved = [];
        foreach ($a as $i => $row) {
            if (($b[$i]['action'] ?? null) !== $row['action']) {
                $moved[$row['action'].'  ->  '.$b[$i]['action']] = true;
            }
        }
        echo "moved    full.{$perm}.json: ".count($moved)." action mappings\n";
        foreach (array_keys($moved) as $line) {
            echo "           {$line}\n";
        }
    }

    if ($failed) {
        echo "\nroute surface CHANGED\n";
        exit(1);
    }
    echo "\nroute surface unchanged in all ".count(PERMUTATIONS)." permutations\n";
}

$args = array_slice($argv, 1);
$command = $args[0] ?? '';

if ($command === 'snap' && isset($args[1])) {
    snap($root, rtrim($args[1], '/'));
} elseif ($command === 'compare' && isset($args[1], $args[2])) {
    compare(rtrim($args[1], '/'), rtrim($args[2], '/'), in_array('--split', $args, true));
} else {
    fwrite(STDERR, "usage:\n  php storage/refactor/routes_snapshot.php snap <dir>\n  php storage/refactor/routes_snapshot.php compare <baseline-dir> <current-dir> [--split]\n");
    exit(2);
}
