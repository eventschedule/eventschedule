<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * public/.htaccess answers secret-file probes with Apache's own small 404 before PHP starts
 * (2026-12-02: a scanner sent ~450 requests a minute for .env, .git, wp-config.bak ... and pinned
 * the hosted web instance at 100% CPU, because each got the app's full rendered 404 page).
 *
 * The rules are read from the file and run here with PCRE, which is what mod_rewrite uses, against
 * the path relative to public/ (a per-directory rule never sees the leading slash): every probe
 * shape the scanner used is caught, and no address the app or its files answer is.
 */
class HtaccessScannerRulesTest extends TestCase
{
    /** @return list<string> the patterns of the rules that answer 404 */
    private function blockingPatterns(): array
    {
        preg_match_all('/^\s*RewriteRule\s+(\S+)\s+-\s+\[R=404[^\]]*\]/m', file_get_contents(__DIR__.'/../../public/.htaccess'), $m);

        return $m[1];
    }

    private function blocked(string $path): bool
    {
        foreach ($this->blockingPatterns() as $pattern) {
            if (preg_match('#'.str_replace('#', '\#', $pattern).'#i', ltrim($path, '/'))) {
                return true;
            }
        }

        return false;
    }

    public function test_the_rules_sit_before_the_front_controller(): void
    {
        $file = file_get_contents(__DIR__.'/../../public/.htaccess');
        $this->assertNotEmpty($this->blockingPatterns(), 'the scanner rules are gone from public/.htaccess');
        $this->assertLessThan(strpos($file, 'RewriteRule ^ index.php [L]'), strpos($file, '[R=404'));
    }

    public function test_every_probe_shape_is_answered_by_apache(): void
    {
        foreach (['/.env', '/staging/.env', '/api/.env.example', '/config.env', '/admin/json/wp-config.bak', '/debug.log',
            '/.git/config', '/.aws/config', '/s3/.aws/config', '/.ssh/id_rsa', '/sftp.json', '/x/sftp-config.json',
            '/wp-login.php', '/wp-content/x', '/phpinfo.php', '/storage/x.sql', '/a/b/config.yml', '/.ENV'] as $probe) {
            $this->assertTrue($this->blocked($probe), $probe.' should get Apache\'s 404');
        }
    }

    public function test_nothing_the_app_serves_is_caught(): void
    {
        foreach (['/', '/index.php', '/laura', '/laura/my-event', '/sitemap.xml', '/laura/sitemap.xml', '/sitemap-pages.xml.gz',
            '/embed.js', '/robots.txt', '/.well-known/agents.json', '/.well-known/acme-challenge/abc', '/build/assets/app.1234abcd.js',
            '/events/graphic/abc.png', '/laura/feed.ics', '/api/events', '/docs/search-index.json', '/manifest.webmanifest',
            '/laura/manifest.webmanifest', '/laura/seating/box-office/abc/report.csv', '/storage/flyer_abc.jpg'] as $path) {
            $this->assertFalse($this->blocked($path), $path.' must still reach the app or its file');
        }
    }
}
