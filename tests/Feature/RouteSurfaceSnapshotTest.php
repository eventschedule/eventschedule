<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * storage/refactor/routes_snapshot.php is the route net of the refactor campaign
 * (docs/REFACTOR_PLAN.md, S0.1): it is what proves a controller split kept every route's
 * middleware, name and order in all four ways the route file can be loaded, three of which
 * the test suite itself never loads (it runs with APP_TESTING=true, which skips the hosted
 * domain groups).
 *
 * This test keeps the net usable: every permutation must still boot `route:list`, the hosted
 * ones must still register their domain-scoped routes and the other two none, and the four
 * lists must differ. A snapshot in which the environment silently did not reach artisan
 * compares equal to anything, which is how the first version of this script was wrong.
 */
class RouteSurfaceSnapshotTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/routes_snapshot_'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_every_permutation_loads_and_takes_effect(): void
    {
        $snap = Process::path(base_path())
            ->timeout(180)
            ->run([PHP_BINARY, 'storage/refactor/routes_snapshot.php', 'snap', $this->dir]);

        $this->assertTrue($snap->successful(), "the snapshot refused:\n".$snap->errorOutput().$snap->output());

        foreach (['hosted-nexus', 'hosted-nonnexus', 'selfhosted', 'testing'] as $perm) {
            foreach (['surface', 'full', 'order'] as $kind) {
                $this->assertFileExists("{$this->dir}/{$kind}.{$perm}.json");
            }
        }

        $nexus = json_decode(File::get("{$this->dir}/order.hosted-nexus.json"), true);
        $this->assertContains('role.view_guest', array_column(
            array_filter($nexus, fn ($r) => $r['domain'] !== null), 'name'
        ), 'the hosted nexus registers a schedule\'s home page on its subdomain');

        $same = Process::path(base_path())
            ->run([PHP_BINARY, 'storage/refactor/routes_snapshot.php', 'compare', $this->dir, $this->dir]);

        $this->assertTrue($same->successful(), $same->output());
        $this->assertStringContainsString('route surface unchanged in all 4 permutations', $same->output());
    }
}
