<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A selfhost release is never built from a commit whose tests did not pass (owner, 2026-12-02).
 *
 * .github/workflows/build.yml's build job needs the tests-passed job, which looks up the Run Tests
 * workflow's run for the exact commit (github.sha), waits for it, and fails unless it concluded
 * success. Every selfhost install's updater downloads what that build publishes.
 */
class ReleaseWorkflowGateTest extends TestCase
{
    private function workflow(): string
    {
        return (string) file_get_contents(__DIR__.'/../../.github/workflows/build.yml');
    }

    public function test_the_build_waits_for_the_tests_gate(): void
    {
        $this->assertMatchesRegularExpression('/^  build:\n    needs: tests-passed\n/m', $this->workflow(), 'the build job must need tests-passed');
    }

    public function test_the_gate_reads_the_test_workflow_for_this_exact_commit_and_requires_success(): void
    {
        $yaml = $this->workflow();
        $gate = substr($yaml, strpos($yaml, '  tests-passed:'), strpos($yaml, '  build:') - strpos($yaml, '  tests-passed:'));

        $this->assertStringContainsString('actions/workflows/test.yml/runs?head_sha=$SHA', $gate);
        $this->assertStringContainsString('SHA: ${{ github.sha }}', $gate);
        $this->assertStringContainsString('[ "$conclusion" = "success" ]', $gate);
        $this->assertStringContainsString('exit 1', $gate, 'a failed, cancelled or missing run must stop the release');
        $this->assertFileExists(__DIR__.'/../../.github/workflows/test.yml', 'the gate names test.yml by file');
    }
}
