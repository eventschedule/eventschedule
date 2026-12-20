<?php

namespace Tests\Unit;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * curl_close() has done nothing since PHP 8.0 and is deprecated from PHP 8.5, which the hosted
 * install runs: every call printed a deprecation. A handle is freed when its variable goes.
 */
class NoCurlCloseTest extends TestCase
{
    public function test_the_app_never_calls_curl_close(): void
    {
        $callers = [];

        foreach (Finder::create()->files()->name('*.php')->in([app_path(), config_path(), base_path('routes')]) as $file) {
            if (preg_match('/\bcurl_close\s*\(/', $file->getContents())) {
                $callers[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $callers, 'curl_close() is deprecated from PHP 8.5 and does nothing: remove the call');
    }
}
