<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * App\Http\Middleware\PlainProxyPrefix. The app trusts its proxies, so what X-Forwarded-Prefix says
 * is put in front of every address: it must never be a visitor's.
 */
class ProxyPrefixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['trustedproxy.proxies' => '*']);
        // A selfhosted install with no account yet sends every page to its setup.
        User::factory()->create();
    }

    public static function notAFolder(): array
    {
        return [['.other.test'], ['@other.test'], ['//other.test'], ['/a//other.test'], ['/\\other.test'], [':1@other.test/'], ['/../other.test'], ['/a?other.test'], ['/a#other.test'], ['/%2fother.test'], ["/other.test\n"], ['/calendar, .other.test'], ['']];
    }

    #[DataProvider('notAFolder')]
    public function test_a_page_never_takes_another_host_from_it(string $prefix): void
    {
        foreach ([true, false] as $hosted) {
            config(['app.hosted' => $hosted]);
            $html = $this->get($this->address('/login'), ['X-Forwarded-Prefix' => $prefix])->assertOk()->getContent();

            $this->assertStringNotContainsString('other.test', $html);
            $this->assertStringContainsString($this->address('/images/'), $html);
        }
    }

    public function test_hosted_reads_none_at_all(): void
    {
        config(['app.hosted' => true]);

        $page = $this->get($this->address('/'), ['X-Forwarded-Prefix' => '/calendar'])->assertOk();

        $this->assertStringNotContainsString($this->address('/calendar/'), $page->getContent());
    }

    #[DataProvider('notAFolder')]
    public function test_the_reset_mail_leads_here(string $prefix): void
    {
        $body = null;
        Event::listen(MessageSending::class, function (MessageSending $sending) use (&$body) {
            $body = $sending->message->getHtmlBody();
        });
        $user = User::factory()->create();

        $this->post($this->address(route('password.email', [], false)), ['email' => $user->email], ['X-Forwarded-Prefix' => $prefix])->assertRedirect();

        $this->assertNotNull($body);
        $this->assertStringContainsString($this->address('/update-password/'), $body);
        $this->assertStringNotContainsString('other.test', $body);
    }

    /** An install behind a proxy that serves it in a folder keeps its addresses. */
    public function test_a_selfhosted_folder_is_kept(): void
    {
        config(['app.hosted' => false]);

        foreach (['/calendar', '/apps/my-calendar_2.0/'] as $folder) {
            $html = $this->get($this->address('/login'), ['X-Forwarded-Prefix' => $folder])->assertOk()->getContent();

            $this->assertStringContainsString($this->address(rtrim($folder, '/').'/images/'), $html);
        }
    }

    private function address(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
