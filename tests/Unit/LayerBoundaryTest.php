<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\CodeScan;
use Tests\Support\Ratchet;

/**
 * Nothing below a controller reaches for the request, the session or a response (docs/REFACTOR_PLAN.md,
 * A1: "Nothing below a controller reads request() or session(), builds a redirect or a JSON
 * response, or flashes a message"). A controller turns the request into an input, calls what does
 * the work and shapes the answer; an Action or a service that reads `request()` itself cannot be
 * called by the API, an import or the scheduler without pretending to be a form, and one that
 * builds a redirect has decided what the door answers.
 *
 * Counted by CodeScan::layerBoundary(), with PHP's tokenizer: a call of request(), session(),
 * redirect(), back(), response() (or app('request') and its kin), and every place a file names
 * Illuminate\Http\Request or the Request, Session and Redirect facades, under DIRECTORIES. The
 * verbatim moves of 2026-11 and 12 carried some down with the code they moved; those files are
 * listed in tests/layer-boundary-baseline.php with their count that day, and the count only falls:
 * a new use fails, and a use taken out is taken off the entry in the same change
 * (ARCH_BASELINE_WRITE=1 lowers every entry it can and drops those at zero).
 */
class LayerBoundaryTest extends TestCase
{
    public const DIRECTORIES = ['app/Actions', 'app/Services', 'app/Queries', 'app/View', 'app/Models'];

    private const BASELINE = __DIR__.'/../layer-boundary-baseline.php';

    /**
     * Uses that are the class's job, by file and what is used, never counted. A class is here only
     * when the request IS its input by design, named as such in CLAUDE.md; anything that merely
     * reads a field of the request belongs in the baseline, to be moved up to its door.
     */
    public const ALLOWED = [
        // CLAUDE.md: "The address a visitor comes from is Blocklist::address()": the one reader of
        // a visitor's network address, which every door that refuses a sign-up hands its request.
        'app/Services/Accounts/Blocklist.php' => ['Illuminate\\Http\\Request'],
        // The realtime beacon's reader: the visitor's address, country, path, consent cookie and
        // referrer ARE the request (RealtimeTracker::clientIp(), ::consentCoversOrganizers(),
        // CLAUDE.md's realtime bullet), and every door that records a hit hands it the request.
        'app/Services/Realtime/RealtimeTracker.php' => ['Illuminate\\Http\\Request'],
    ];

    /**
     * Every file's uses that count, ALLOWED left out.
     *
     * @return array<string, list<array{line: int, what: string}>>
     */
    public static function found(string $root): array
    {
        $found = CodeScan::layerBoundary($root, self::DIRECTORIES);

        foreach (self::ALLOWED as $path => $whats) {
            if (isset($found[$path])) {
                $found[$path] = array_values(array_filter($found[$path], fn ($hit) => ! in_array($hit['what'], $whats, true)));
                if ($found[$path] === []) {
                    unset($found[$path]);
                }
            }
        }

        return $found;
    }

    /** @return array<string, int> */
    public static function counted(string $root): array
    {
        return CodeScan::counts(self::found($root));
    }

    public function test_nothing_below_a_controller_reaches_for_the_request_more_than_it_did(): void
    {
        $root = dirname(__DIR__, 2);
        $found = self::found($root);
        $now = CodeScan::counts($found);

        if (getenv('ARCH_BASELINE_WRITE') === '1') {
            Ratchet::tighten(self::BASELINE, $now, 0);
        }

        $problems = Ratchet::problems($now, Ratchet::read(self::BASELINE), 'tests/layer-boundary-baseline.php', 0, true, 'uses', 'ARCH_BASELINE_WRITE');
        $where = [];
        foreach ($problems as $problem) {
            $path = strtok($problem, ' ');
            foreach ($found[$path] ?? [] as $hit) {
                $where[] = "{$path}:{$hit['line']} {$hit['what']}";
            }
        }

        $this->assertSame([], $problems, "Layer boundary (docs/REFACTOR_PLAN.md, A1):\n  ".implode("\n  ", $problems)
            .($where ? "\n\nThe uses in those files now:\n  ".implode("\n  ", $where) : '')
            ."\n\nRead the request, the session and the old input at the door (the controller, a FormRequest) and hand what was read down as an argument or an input object; build the redirect or the JSON answer there too. Never raise an entry or add one without a comment on its line saying why.");
    }

    public function test_the_baseline_names_each_file_once(): void
    {
        $this->assertSame([], Ratchet::duplicateKeys(self::BASELINE), 'listed more than once in tests/layer-boundary-baseline.php');
    }

    /** An allowance that stopped matching anything is a hole a new use could slip through. */
    public function test_every_allowance_still_names_a_use(): void
    {
        $raw = CodeScan::layerBoundary(dirname(__DIR__, 2), self::DIRECTORIES);

        foreach (self::ALLOWED as $path => $whats) {
            foreach ($whats as $what) {
                $this->assertContains($what, array_column($raw[$path] ?? [], 'what'), "{$path} no longer uses {$what}: take it off LayerBoundaryTest::ALLOWED.");
            }
        }
    }

    /** The measure finds what it is meant to, so a change to it cannot empty the check in silence. */
    public function test_the_measure_reads_code_and_nothing_else(): void
    {
        $source = <<<'PHP'
        <?php
        namespace App\Services\X;

        use Illuminate\Http\Request;
        use Illuminate\Support\Facades\Session as S;

        class Y
        {
            // request() in a comment, and 'session()' in a string, do not count
            public function a(Request $request) { return request('x'); }
            public function b() { S::put('k', 1); return session()->get('k'); }
            public function c($q) { return $q->request() . $q->session() . self::response(); }
            public function d() { return \redirect('/') ?? back() ?? response()->json([]) ?? app('request'); }
            public function request() { return 'not a call of the helper'; }
            public function e() { return \Illuminate\Http\Request::capture(); }
        }
        PHP;

        $found = CodeScan::inSource($source, CodeScan::layerFinder());

        $this->assertSame([
            ['line' => 10, 'what' => 'Illuminate\\Http\\Request'],
            ['line' => 10, 'what' => 'request()'],
            ['line' => 11, 'what' => 'Illuminate\\Support\\Facades\\Session'],
            ['line' => 11, 'what' => 'session()'],
            ['line' => 13, 'what' => 'app(\'request\')'],
            ['line' => 13, 'what' => 'back()'],
            ['line' => 13, 'what' => 'redirect()'],
            ['line' => 13, 'what' => 'response()'],
            ['line' => 15, 'what' => 'Illuminate\\Http\\Request'],
        ], $found);

        // One that stays by decision (the baseline says why), so this does not fall with the list.
        $this->assertArrayHasKey('app/Services/Admin/AuditService.php', self::counted(dirname(__DIR__, 2)), 'the uses in app/ were found');
    }
}
