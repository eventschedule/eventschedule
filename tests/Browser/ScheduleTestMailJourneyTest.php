<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's "Send test feedback email" button (Engagement > Feedback) as someone uses it:
 * it asks first, naming the address the mail goes to, and does nothing when the answer is no; it posts
 * to the schedule's own address with the page's token and no body, sits dimmed and disabled while it
 * waits, and then says what happened in the line under it, green for a mail that left and red, with
 * the server's words and details where there are any, for one that did not, a broken answer or no
 * answer at all.
 *
 * The network and the question are stubbed in the page (window.fetch, window.confirm), so nothing is
 * sent. Its twin, "Send test email" under Integrations > Email settings, is drawn on hosted only, so
 * no selfhost journey reaches it: tests/Feature/ScheduleTestMailButtonsTest.php pins what it reads.
 */
class ScheduleTestMailJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now(), 'email' => 'feedback.owner@gmail.com']);
        $role = new Role;
        $role->forceFill([
            'subdomain' => 'feedbackquartet', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Feedback Quartet',
            'email' => 'feedbackquartet@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'feedback_enabled' => true,
        ])->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/feedbackquartet/edit?visit='.uniqid().'#section-engagement')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(100);
        $browser->script('document.querySelector(\'button.engagement-tab[data-tab="feedback"]\').scrollIntoView({ block: "center" });');
        $browser->pause(150)->click('button.engagement-tab[data-tab="feedback"]')->pause(200);

        // The question and the network, stubbed: each call is recorded, and each answer is set by the
        // test before the press (`hold` keeps the request open until __settle() or __fail()).
        $browser->script('
            window.__asked = []; window.__answer = false; window.__calls = []; window.__mode = "answer"; window.__reply = null;
            window.confirm = function (message) { window.__asked.push(message); return window.__answer; };
            window.fetch = function (url, options) {
                window.__calls.push({ url: String(url), method: options.method, headers: options.headers, hasBody: "body" in options });
                if (window.__mode === "throw") { return Promise.reject(new Error("offline")); }
                if (window.__mode === "badjson") { return Promise.resolve({ ok: true, json: function () { return Promise.reject(new SyntaxError("Unexpected token <")); } }); }
                if (window.__mode === "hold") {
                    return new Promise(function (resolve, reject) {
                        window.__settle = function (reply) { resolve({ ok: reply.ok, json: function () { return Promise.resolve(reply.data); } }); };
                        window.__fail = function () { reject(new Error("offline")); };
                    });
                }
                var reply = window.__reply;
                return Promise.resolve({ ok: reply.ok, json: function () { return Promise.resolve(reply.data); } });
            };
        ');
    }

    private function press(Browser $browser): void
    {
        $browser->script('document.getElementById("send-test-feedback-btn").click();');
        $browser->pause(250);
    }

    private function state(Browser $browser): array
    {
        return $browser->script('
            var btn = document.getElementById("send-test-feedback-btn");
            var out = document.getElementById("test-feedback-result");
            return {
                asked: window.__asked.slice(),
                calls: window.__calls.slice(),
                disabled: btn.disabled,
                opacity: btn.style.opacity,
                className: out.className,
                text: out.textContent,
                whiteSpace: out.style.whiteSpace,
                token: document.querySelector("meta[name=\"csrf-token\"]").getAttribute("content")
            };
        ')[0];
    }

    private const GREEN = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';

    private const RED = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';

    public function test_the_test_feedback_button_asks_posts_waits_and_says_what_happened(): void
    {
        $failed = __('messages.test_email_failed');
        $question = __('messages.feedback_test_confirm', ['email' => 'feedback.owner@gmail.com']);

        $this->browse(function (Browser $browser) use ($failed, $question) {
            $this->open($browser);

            $start = $this->state($browser);
            $this->assertSame('mt-2 hidden', $start['className']);
            $this->assertFalse($start['disabled']);
            $this->assertSame('', $start['opacity']);

            // A no: asked, naming the owner's address, and nothing sent or said.
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertSame([$question], $s['asked']);
            $this->assertSame([], $s['calls']);
            $this->assertSame('mt-2 hidden', $s['className']);
            $this->assertSame('', $s['text']);
            $this->assertFalse($s['disabled']);

            // A yes, held open: posted to the schedule's own address with the page's token and no
            // body, the button dimmed and disabled, the line still hidden.
            $browser->script('window.__answer = true; window.__mode = "hold";');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertCount(2, $s['asked']);
            $this->assertCount(1, $s['calls']);
            $call = $s['calls'][0];
            $this->assertSame(url('/feedbackquartet/test-feedback-email'), $call['url']);
            $this->assertSame('POST', $call['method']);
            $this->assertFalse($call['hasBody']);
            $this->assertSame([
                'Content-Type' => 'application/json',
                'X-CSRF-TOKEN' => $s['token'],
                'X-Requested-With' => 'XMLHttpRequest',
            ], $call['headers']);
            $this->assertNotEmpty($s['token']);
            $this->assertTrue($s['disabled']);
            $this->assertSame('0.5', $s['opacity']);
            $this->assertStringContainsString('hidden', $s['className']);

            // It left: green, in the server's words, the button back.
            $browser->script('window.__settle({ ok: true, data: { success: true, message: "Sent to feedback.owner@gmail.com" } });');
            $browser->pause(200);
            $s = $this->state($browser);
            $this->assertSame(self::GREEN, $s['className']);
            $this->assertSame('Sent to feedback.owner@gmail.com', $s['text']);
            $this->assertFalse($s['disabled']);
            $this->assertSame('', $s['opacity']);
            $this->assertSame('', $s['whiteSpace']);

            // An answer that is fine but not a success, and says nothing: red, in the page's words.
            $browser->script('window.__mode = "answer"; window.__reply = { ok: true, data: { success: false } };');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertSame(self::RED, $s['className']);
            $this->assertSame($failed, $s['text']);
            $this->assertSame('', $s['whiteSpace']);

            // A refusal that claims success is still a refusal.
            $browser->script('window.__reply = { ok: false, data: { success: true, message: "Sent" } };');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertSame(self::RED, $s['className']);
            $this->assertSame($failed, $s['text']);

            // A refusal in the server's words, with details on lines of their own.
            $browser->script('window.__reply = { ok: false, data: { error: "Email is not configured", details: "SMTP said no\nTry again" } };');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertSame(self::RED, $s['className']);
            $this->assertSame("Email is not configured\n\nSMTP said no\nTry again", $s['text']);
            $this->assertSame('pre-wrap', $s['whiteSpace']);

            // A press while a line is showing hides it until the answer comes; no answer at all is red
            // in the page's words, and the button comes back.
            $browser->script('window.__mode = "hold";');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertStringContainsString('hidden', $s['className']);
            $this->assertTrue($s['disabled']);
            $browser->script('window.__fail();');
            $browser->pause(200);
            $s = $this->state($browser);
            $this->assertSame(self::RED, $s['className']);
            $this->assertSame($failed, $s['text']);
            $this->assertFalse($s['disabled']);
            $this->assertSame('', $s['opacity']);

            // An answer that is not JSON is the same.
            $browser->script('window.__mode = "badjson";');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertSame(self::RED, $s['className']);
            $this->assertSame($failed, $s['text']);
            $this->assertFalse($s['disabled']);

            // A thrown request too; every press after the first no was asked and sent once.
            $browser->script('window.__mode = "throw";');
            $this->press($browser);
            $s = $this->state($browser);
            $this->assertSame(self::RED, $s['className']);
            $this->assertSame($failed, $s['text']);
            $this->assertFalse($s['disabled']);
            $this->assertCount(8, $s['asked']);
            $this->assertCount(7, $s['calls']);
        });
    }
}
