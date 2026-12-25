<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use App\Services\Links\ShortLinks;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The links of the schedule form's Page content tab: the Add Link dialog (what was typed becomes the address that is
 * looked up, and the answer a row of its list), the four networks' buttons, a link's short link, Hide from page and
 * Remove; and what each writes into the hidden field the form sends.
 *
 * The lookup is answered here (window.__replies, or window.__answer() while window.__hold is on): the server's own
 * answer asks the address itself, and no test may.
 */
class ScheduleLinksJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const INSTAGRAM = 'https://www.instagram.com/theband';

    private const PROMEE = 'https://promee.example/shows';

    private User $owner;

    private array $scripts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
    }

    protected function tearDown(): void
    {
        // The browser is the next test's too: it must not find this one's network.
        if ($this->scripts) {
            $this->browse(fn (Browser $browser) => $this->beforeThePage($browser, null));
        }

        parent::tearDown();
    }

    private function role(string $sub, array $attrs = []): Role
    {
        $role = new Role;
        $role->forceFill(array_merge([
            'subdomain' => $sub, 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => ucfirst($sub),
            'email' => $sub.'@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
        ], $attrs))->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    private function beforeThePage(Browser $browser, ?string $source): void
    {
        $cdp = fn (string $command, array $params) => $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $command, 'params' => $params]);
        foreach ($this->scripts as $id) {
            $cdp('Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $id]);
        }
        $this->scripts = $source === null ? [] : [$cdp('Page.addScriptToEvaluateOnNewDocument', ['source' => $source])['identifier']];
    }

    private function open(Browser $browser, string $sub, string $hash = 'links-tab-social_links'): void
    {
        $this->beforeThePage($browser, <<<'JS'
        (function () {
            window.__errors = []; window.__calls = []; window.__replies = []; window.__hold = false;
            window.addEventListener('error', function (e) { window.__errors.push(String(e.message)); });
            window.addEventListener('unhandledrejection', function (e) { window.__errors.push(String(e.reason)); });
            var real = window.fetch;
            window.fetch = function (url, options) {
                if (! /\/preview-link$/.test(String(url))) { return real.apply(this, arguments); }
                window.__calls.push({ url: String(url), method: options.method, headers: options.headers, body: options.body });
                var say = function (r) { return new Response(typeof r.body === 'string' ? r.body : JSON.stringify(r.body), { status: r.status }); };
                if (window.__hold) { return new Promise(function (resolve) { window.__answer = function (r) { resolve(say(r)); }; }); }
                return Promise.resolve(say(window.__replies.shift() || { status: 422, body: { error: 'No answer was prepared.' } }));
            };
        })();
        JS);
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/'.$sub.'/edit?visit='.uniqid().'#'.$hash);
        $this->ready($browser);
    }

    private function ready(Browser $browser): void
    {
        $browser->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function act(Browser $browser, string $script, int $pause = 150): void
    {
        $browser->script($script);
        $browser->pause($pause);
    }

    private function press(Browser $browser, string $selector): void
    {
        $this->act($browser, 'document.querySelector('.json_encode($selector).').click();');
    }

    private function noErrors(Browser $browser): void
    {
        $this->assertSame([], $this->js($browser, 'window.__errors'));
    }

    /** What the form sends for this list. */
    private function sent(Browser $browser, string $list = 'social_links'): array
    {
        $value = $this->js($browser, 'new FormData(document.getElementById("edit-form")).get('.json_encode($list).')');

        return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    /** What a person reads and can press on every row of the social links. */
    private function rows(Browser $browser): array
    {
        return $this->js($browser, <<<'JS'
        Array.prototype.map.call(document.querySelectorAll('#links-tab-social_links .link-list > li'), function (li) {
            var one = function (s) { return li.querySelector(s); };
            var say = function (el) { return el ? el.textContent.replace(/\s+/g, ' ').trim() : null; };
            var drawn = function (el) { return !! el && ! el.hidden && el.style.display !== 'none'; };
            return {
                data: Object.keys(li.dataset).filter(function (k) { return k !== 'linkClicks'; }).sort().reduce(function (d, k) { d[k] = li.dataset[k]; return d; }, {}),
                name: say(one('h4')), line: say(one('a p')), href: one('a').getAttribute('href'), target: one('a').target,
                icon: !! one('svg'), note: drawn(one('.link-hidden-note')) ? say(one('.link-hidden-note')) : null,
                address: drawn(one('.link-slug-display')) ? say(one('.link-slug-url')) : null, live: ! one('.link-slug-url').classList.contains('italic'),
                quiet: one('.link-slug-url').classList.contains('text-gray-400'), direction: one('.link-slug-url').getAttribute('dir'),
                copy: drawn(one('.link-slug-copy')) ? one('.link-slug-copy').dataset.url : null, copyAction: one('.link-slug-copy').dataset.action, copyTitle: one('.link-slug-copy').title,
                clicks: drawn(one('.link-slug-clicks')), toggle: say(one('.link-slug-toggle')),
                editing: drawn(one('.link-slug-editor')), typed: one('.link-slug-input').value, most: one('.link-slug-input').maxLength, offered: one('.link-slug-input').placeholder,
                before: say(one('.link-slug-editor span')), boxDirection: one('.link-slug-input').parentElement.getAttribute('dir'),
                keyboard: one('.link-slug-input').getAttribute('spellcheck') + ' ' + one('.link-slug-input').getAttribute('autocapitalize'),
                help: say(one('.link-slug-help')), wrong: drawn(one('.link-slug-error')) ? say(one('.link-slug-error')) : null,
                buttons: Array.prototype.map.call(li.querySelectorAll('button'), function (b) { return b.type + ' ' + say(b); }),
                remove: one('.btn-remove-link').dataset.linkType + ' ' + one('.btn-remove-link').dataset.linkUrl
            };
        })
        JS);
    }

    private function row(Browser $browser, string $url): array
    {
        return collect($this->rows($browser))->firstWhere('data.linkUrl', $url) ?? $this->fail("no row for {$url}");
    }

    private function inRow(Browser $browser, string $url, string $selector): void
    {
        $this->press($browser, '#links-tab-social_links li[data-link-url="'.$url.'"] '.$selector);
    }

    /** Which of the two is drawn: the list, or the line that says it is empty. */
    private function shown(Browser $browser, string $tab): string
    {
        return $this->js($browser, '["link-list", "link-empty-state"].filter(function (c) { return document.querySelector("#links-tab-'.$tab.' ." + c).style.display !== "none"; }).join(" ")');
    }

    /** The networks still asked for, and whether the line above them is there. */
    private function asked(Browser $browser): array
    {
        return $this->js($browser, '(function () { var ask = document.querySelector("[data-social-ask]"); return [ask.hidden ? "gone" : "there", ask.querySelector(".social-ask-why").hidden ? "" : "why"].concat(Array.prototype.filter.call(ask.querySelectorAll(".social-ask-button"), function (b) { return ! b.hidden; }).map(function (b) { return b.dataset.platform; })); })()');
    }

    private function openDialog(Browser $browser, string $button = '#links-tab-social_links .btn-show-add-link'): void
    {
        $this->press($browser, $button);
        $this->assertTrue($this->dialogOpen($browser), 'the dialog is open');
    }

    private function dialogOpen(Browser $browser): bool
    {
        return (bool) $this->js($browser, '! document.getElementById("add_link_modal").classList.contains("hidden") && document.getElementById("add_link_modal").style.display !== "none"');
    }

    private function refusal(Browser $browser): ?string
    {
        return $this->js($browser, '(function () { var p = document.getElementById("link-error"); return p.style.display === "none" ? null : p.textContent; })()');
    }

    /** The answer the server gives for this address, as RoleController::previewLink() words it. */
    private function answer(string $url, array $more = []): array
    {
        return ['status' => 200, 'body' => array_merge([
            'url' => $url, 'name' => 'Its page', 'thumbnail_url' => null, 'brand' => 'Brand', 'clean_url' => preg_replace('#^https://(www\.)?#', '', $url),
            'platform' => 'website', 'asked_platform' => null, 'auto_slug' => '', 'suggested_slug' => '',
        ], $more)];
    }

    private function add(Browser $browser, string $typed, array $answer): void
    {
        $this->act($browser, 'window.__replies.push('.json_encode($answer).'); document.getElementById("link").value = '.json_encode($typed).';', 0);
        $this->press($browser, '#btn-save-link');
        $browser->waitUntil('document.getElementById("btn-save-link").disabled === false', 5)->pause(100);
    }

    private function save(Browser $browser, string $sub): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/'.$sub.'/schedule', 30);
    }

    public function test_a_link_is_looked_up_added_and_kept_by_save(): void
    {
        $role = $this->role('linkfirst');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkfirst');
            $this->assertSame([], $this->js($browser, 'window.FormKit.dirtySections()'), 'nothing is changed by opening the page');
            $this->assertSame('link-empty-state', $this->shown($browser, 'social_links'));
            $this->assertSame(['there', 'why', 'instagram', 'facebook', 'linkedin', 'twitter'], $this->asked($browser));
            $this->assertFalse($this->dialogOpen($browser));

            $this->openDialog($browser);
            $this->assertSame([__('messages.add_link'), '', 'social_links', 'link'], $this->js($browser, '[document.getElementById("add-link-modal-title").textContent.trim(), document.getElementById("link").value, document.getElementById("link_type").value, document.activeElement.id]'));
            $this->assertNull($this->refusal($browser));

            // Nothing typed asks nothing.
            $this->press($browser, '#btn-save-link');
            $this->assertSame(__('messages.field_required'), $this->refusal($browser));
            $this->assertSame([], $this->js($browser, 'window.__calls'));

            // While it is looked up the button says so and cannot be pressed again.
            $this->act($browser, 'window.__hold = true; document.getElementById("link").value = "  https://www.facebook.com/theband ";', 0);
            $browser->keys('#link', '{enter}')->pause(150);
            $this->assertNull($this->refusal($browser), 'the last refusal is gone');
            $this->assertSame([true, __('messages.checking')], $this->js($browser, '[document.getElementById("btn-save-link").disabled, document.getElementById("btn-save-link").textContent]'));
            $calls = $this->js($browser, 'window.__calls');
            $this->assertCount(1, $calls, 'Enter looks it up, and does not send the form');
            $this->assertStringEndsWith('/linkfirst/preview-link', $calls[0]['url']);
            $this->assertSame('POST', $calls[0]['method']);
            $this->assertSame($this->js($browser, 'document.querySelector("#edit-form input[name=_token]").value'), $calls[0]['headers']['X-CSRF-TOKEN']);
            $this->assertSame(['application/json', 'application/json'], [$calls[0]['headers']['Accept'], $calls[0]['headers']['Content-Type']]);
            $this->assertSame(['url' => 'https://www.facebook.com/theband'], json_decode($calls[0]['body'], true));

            $this->act($browser, 'window.__answer('.json_encode($this->answer('https://www.facebook.com/theband', ['brand' => 'Facebook', 'platform' => 'facebook', 'asked_platform' => 'facebook', 'auto_slug' => 'facebook', 'suggested_slug' => 'facebook'])).');', 300);
            $this->assertFalse($this->dialogOpen($browser), 'the dialog closes');
            $this->assertSame(['', false, __('messages.add')], $this->js($browser, '[document.getElementById("link").value, document.getElementById("btn-save-link").disabled, document.getElementById("btn-save-link").textContent.trim()]'));
            $this->assertSame([['name' => 'Its page', 'url' => 'https://www.facebook.com/theband', 'thumbnail_url' => null]], $this->sent($browser));
            $this->assertSame('link-list', $this->shown($browser, 'social_links'));
            $this->assertSame(['there', '', 'instagram', 'linkedin', 'twitter'], $this->asked($browser), 'Facebook is no longer asked for, nor why');
            $this->assertSame(['section-page'], $this->js($browser, 'window.FormKit.dirtySections()'));

            // The row drawn here says what the page says of the same link once it is saved.
            $drawn = $this->rows($browser);
            $this->noErrors($browser);
            $this->save($browser, 'linkfirst');
            $this->open($browser, 'linkfirst');
            $this->assertCount(1, $drawn);
            $this->assertSame($this->rows($browser), $drawn);
            $this->assertStringEndsWith('/facebook', $drawn[0]['address']);
            $this->assertStringEndsWith('/facebook', $drawn[0]['copy']);
        });

        $this->assertSame(['https://www.facebook.com/theband'], array_map(fn ($l) => $l->url, $role->fresh()->decodeLinks('social_links')));
    }

    public function test_a_link_with_no_address_of_its_own_offers_one(): void
    {
        $this->role('linkoffer', ['social_links' => json_encode([['url' => self::PROMEE]])]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkoffer');
            $this->openDialog($browser);
            // The domain's own name is taken by the first link: the second is offered a numbered one, in grey, not to copy.
            $this->add($browser, 'https://promee.example/more', $this->answer('https://promee.example/more', ['brand' => 'Promee', 'suggested_slug' => 'promee-2']));
            $row = $this->row($browser, 'https://promee.example/more');
            $this->assertStringEndsWith('/promee-2', $row['address']);
            $this->assertSame([false, false, null, __('messages.add'), 'promee-2'], [$row['live'], $row['quiet'], $row['copy'], $row['toggle'], $row['offered']]);

            // Neither a name of its own nor one to offer: the address line is not drawn. No brand or short form: the address itself.
            $this->openDialog($browser);
            $this->add($browser, 'https://promee.example/third', $this->answer('https://promee.example/third', ['brand' => '', 'clean_url' => '', 'platform' => '']));
            $row = $this->row($browser, 'https://promee.example/third');
            $this->assertSame([null, 'https://promee.example/third', 'https://promee.example/third'], [$row['address'], $row['name'], $row['line']]);
            $this->assertSame(['there', 'why', 'instagram', 'facebook', 'linkedin', 'twitter'], $this->asked($browser), 'neither is one of the four networks');

            // A row drawn here is hidden like one the page came with.
            $this->inRow($browser, 'https://promee.example/third', '.btn-toggle-link-shown');
            $this->assertSame([null, null, __('messages.link_hidden_from_page')], array_column($this->rows($browser), 'note'));
            $this->noErrors($browser);
        });
    }

    public function test_a_refused_lookup_says_why_and_adds_nothing(): void
    {
        $this->role('linkrefused');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkrefused');
            $this->openDialog($browser);
            foreach ([
                [['status' => 422, 'body' => ['error' => 'That address is not valid.', 'errors' => ['url' => ['not this one']]]], 'That address is not valid.'],
                [['status' => 422, 'body' => ['message' => 'x', 'errors' => ['url' => ['The url field must be a valid URL.']]]], 'The url field must be a valid URL.'],
                [['status' => 500, 'body' => ['message' => 'Server Error']], __('messages.error_occurred')],
                [['status' => 502, 'body' => '<html>down</html>'], __('messages.error_occurred')],
            ] as [$reply, $said]) {
                $this->add($browser, 'https://down.example/', $reply);
                $this->assertSame($said, $this->refusal($browser));
                $this->assertSame([false, __('messages.add')], $this->js($browser, '[document.getElementById("btn-save-link").disabled, document.getElementById("btn-save-link").textContent.trim()]'));
            }
            $this->assertTrue($this->dialogOpen($browser));
            $this->assertSame([], $this->sent($browser));
            $this->assertSame([], $this->rows($browser));
            $this->assertSame([], $this->js($browser, 'window.FormKit.dirtySections()'));

            // Cancel closes it, and the next opening starts clean.
            $this->press($browser, '.btn-hide-add-link');
            $this->assertFalse($this->dialogOpen($browser));
            $this->openDialog($browser);
            $this->assertNull($this->refusal($browser));
            $this->assertSame('', $this->js($browser, 'document.getElementById("link").value'));
            $this->noErrors($browser);
        });
    }

    public function test_what_is_typed_becomes_the_address_that_is_looked_up(): void
    {
        $this->role('linktyped');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linktyped');
            $look = function (string $typed) use ($browser) {
                $this->act($browser, 'window.__calls = [];', 0);
                $this->add($browser, $typed, ['status' => 422, 'body' => ['error' => 'looked up']]);
                $calls = $this->js($browser, 'window.__calls');

                return $calls ? json_decode($calls[0]['body'], true)['url'] : $this->refusal($browser);
            };

            // "+ Add link": an address as people copy it, and nothing else is guessed.
            $this->openDialog($browser);
            foreach ([
                'instagram.com/band' => 'https://instagram.com/band', 'promee.example' => 'https://promee.example',
                'http://promee.example/a' => 'http://promee.example/a', 'band' => 'band', '@band' => '@band', 'ftp://promee.example' => 'ftp://promee.example',
                'mailto:band@promee.example' => 'mailto:band@promee.example',
            ] as $typed => $asked) {
                $this->assertSame($asked, $look($typed), $typed);
            }

            // A network's button: named after it, its address typed in, the cursor after it.
            $this->press($browser, '.btn-hide-add-link');
            $this->openDialog($browser, '.social-ask-button[data-platform="instagram"]');
            $this->assertSame([__('messages.add_social_platform', ['platform' => 'Instagram']), 'https://www.instagram.com/', 'link'], $this->js($browser, '[document.getElementById("add-link-modal-title").textContent, document.getElementById("link").value, document.activeElement.id]'));
            $needsName = __('messages.social_link_handle_required');
            foreach ([
                'https://www.instagram.com/band' => self::insta('band'), 'https://www.instagram.com/@the.band' => self::insta('the.band'),
                'band' => self::insta('band'), '@band' => self::insta('band'), 'the.band' => self::insta('the.band'),
                'https://www.instagram.com/https://instagram.com/other?igsh=1' => 'https://instagram.com/other?igsh=1',
                'https://www.instagram.com/http://instagram.com/other' => 'http://instagram.com/other', 'https://www.instagram.com/m.facebook.com/band' => 'https://m.facebook.com/band',
                'https://www.instagram.com/instagram.com/other' => 'https://instagram.com/other', 'www.instagram.com/other' => 'https://www.instagram.com/other',
                'threads.net/@band' => 'https://threads.net/@band', 'http://fb.com/band' => 'http://fb.com/band',
                'https://www.instagram.com/' => $needsName, '@' => $needsName, 'instagram.com' => $needsName, 'HTTPS://WWW.INSTAGRAM.COM/' => $needsName, 'www.instagram.com' => $needsName,
            ] as $typed => $asked) {
                $this->assertSame($asked, $look($typed), $typed);
            }

            // LinkedIn's button holds the address of a company, and a person's page is typed after it too.
            $this->press($browser, '.btn-hide-add-link');
            $this->openDialog($browser, '.social-ask-button[data-platform="linkedin"]');
            foreach ([
                'https://www.linkedin.com/company/in/jane-doe' => 'https://www.linkedin.com/in/jane-doe', '/in/jane-doe' => 'https://www.linkedin.com/in/jane-doe',
                'https://www.linkedin.com/company/acme' => 'https://www.linkedin.com/company/acme', 'linkedin.com' => $needsName,
                'https://www.linkedin.com/company/' => $needsName, 'https://www.linkedin.com/company' => $needsName,
            ] as $typed => $asked) {
                $this->assertSame($asked, $look($typed), $typed);
            }

            // The other opening forgets the network.
            $this->press($browser, '.btn-hide-add-link');
            $this->openDialog($browser);
            $this->assertSame([__('messages.add_link'), ''], $this->js($browser, '[document.getElementById("add-link-modal-title").textContent.trim(), document.getElementById("link").value]'));
            $this->assertSame('band', $look('band'));
            $this->noErrors($browser);
        });
    }

    private static function insta(string $name): string
    {
        return 'https://www.instagram.com/'.$name;
    }

    /** The caret after the address is where the username goes: typed by hand, not set. */
    public function test_a_username_is_typed_after_a_networks_address(): void
    {
        $this->role('linkcaret');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkcaret');
            $this->openDialog($browser, '.social-ask-button[data-platform="twitter"]');
            $browser->driver->switchTo()->activeElement()->sendKeys('band');
            $this->assertSame('https://x.com/band', $browser->value('#link'));
        });
    }

    public function test_the_networks_asked_for_follow_the_list_and_the_website(): void
    {
        // The website is a Facebook page, and counts.
        $this->role('linkasked', ['website' => 'https://www.facebook.com/theband', 'social_links' => json_encode([['url' => self::INSTAGRAM], ['url' => 'https://x.com/theband']])]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkasked');
            $this->assertSame(['there', '', 'linkedin'], $this->asked($browser));

            $this->openDialog($browser, '.social-ask-button[data-platform="linkedin"]');
            $this->add($browser, 'acme', $this->answer('https://www.linkedin.com/company/acme', ['platform' => 'linkedin', 'asked_platform' => 'linkedin', 'auto_slug' => 'linkedin']));
            $this->assertSame(['gone', ''], $this->asked($browser), 'none is missing');

            foreach ([self::INSTAGRAM, 'https://x.com/theband', 'https://www.linkedin.com/company/acme'] as $url) {
                $this->inRow($browser, $url, '.btn-remove-link');
            }
            $this->assertSame(['there', '', 'instagram', 'linkedin', 'twitter'], $this->asked($browser), 'the website still stands for Facebook');
            $this->assertSame([], $this->sent($browser));
            $this->assertSame('link-empty-state', $this->shown($browser, 'social_links'));
            $this->noErrors($browser);
        });
    }

    public function test_a_short_link_is_named_refused_and_given_back(): void
    {
        $role = $this->role('linkslug', ['social_links' => json_encode([['url' => self::INSTAGRAM], ['url' => self::PROMEE], ['url' => 'https://chat.example/room', 'slug' => 'chatroom']])]);
        $role->groups()->create(['name' => 'Workshops', 'slug' => 'Workshops']);
        $reserved = collect(ShortLinks::reservedPathSlugs())->first(fn ($slug) => preg_match('/^[a-z]{4,20}$/', $slug));

        $this->browse(function (Browser $browser) use ($reserved) {
            $this->open($browser, 'linkslug');
            $base = preg_replace('#^https?://#', '', $this->js($browser, 'document.querySelector("#links-tab-social_links .link-slug-copy").dataset.url'));
            $base = substr($base, 0, strrpos($base, '/'));
            $type = function (string $url, string $typed) use ($browser) {
                $this->act($browser, 'document.querySelector("#links-tab-social_links li[data-link-url=\''.$url.'\'] .link-slug-input").value = '.json_encode($typed).';', 0);
                $this->inRow($browser, $url, '.btn-save-link-slug');
            };

            // Edit opens on the name it has, selected; Cancel puts the box back and changes nothing.
            $this->inRow($browser, self::PROMEE, '.btn-edit-link-slug');
            $row = $this->row($browser, self::PROMEE);
            $this->assertSame([true, null, 'promee'], [$row['editing'], $row['address'], $row['typed']]);
            $this->assertSame(['promee', true], $this->js($browser, '[document.activeElement.value.slice(document.activeElement.selectionStart, document.activeElement.selectionEnd), document.activeElement.classList.contains("link-slug-input")]'));
            $this->inRow($browser, self::PROMEE, '.btn-cancel-link-slug');
            $this->assertSame([], $this->js($browser, 'window.FormKit.dirtySections()'));

            // Refused, then taken back: the reason goes too.
            $this->inRow($browser, self::PROMEE, '.btn-edit-link-slug');
            $type(self::PROMEE, '!!!');
            $this->assertSame(__('messages.short_link_invalid', ['slug' => '']), $this->row($browser, self::PROMEE)['wrong']);
            $this->inRow($browser, self::PROMEE, '.btn-cancel-link-slug');
            $row = $this->row($browser, self::PROMEE);
            $this->assertSame([false, $base.'/promee', '', null], [$row['editing'], $row['address'], $row['typed'], $row['wrong']]);

            // Names it may not take, each with its reason, and the box stays open.
            $this->inRow($browser, self::PROMEE, '.btn-edit-link-slug');
            foreach ([
                'Facebook' => __('messages.short_link_reserved', ['slug' => 'facebook']),
                'instagram' => __('messages.short_link_reserved', ['slug' => 'instagram']), $reserved => __('messages.short_link_reserved', ['slug' => $reserved]),
                'workshops' => __('messages.short_link_taken', ['slug' => 'workshops']), 'chatroom' => __('messages.short_link_taken', ['slug' => 'chatroom']),
            ] as $typed => $wrong) {
                $type(self::PROMEE, $typed);
                $row = $this->row($browser, self::PROMEE);
                $this->assertSame([true, $wrong], [$row['editing'], $row['wrong']], $typed);
            }
            $this->assertArrayNotHasKey('slug', $this->sent($browser)[1]);

            // One it may: made of what was typed, live at once, on the row and in what is sent.
            $typed = '  --My Tickets!  & More_ '.str_repeat('x', 40);
            $type(self::PROMEE, $typed);
            // Cut at 30 before the dashes at its ends come off.
            $slug = substr('my-tickets-more-'.str_repeat('x', 40), 0, 29);
            $row = $this->row($browser, self::PROMEE);
            $this->assertSame([false, null, $base.'/'.$slug, true, __('messages.edit'), $slug], [$row['editing'], $row['wrong'], $row['address'], $row['live'], $row['toggle'], $row['data']['linkCustom']]);
            $this->assertStringEndsWith($base.'/'.$slug, $row['copy']);
            $this->assertSame([null, $slug, 'chatroom'], array_map(fn ($l) => $l['slug'] ?? null, $this->sent($browser)));
            $this->assertSame(['section-page'], $this->js($browser, 'window.FormKit.dirtySections()'));

            // A network's own name is its own link's to have.
            $this->inRow($browser, self::INSTAGRAM, '.btn-edit-link-slug');
            $type(self::INSTAGRAM, 'website');
            $this->assertSame(__('messages.short_link_reserved', ['slug' => 'website']), $this->row($browser, self::INSTAGRAM)['wrong'], 'the name of a link on no network');
            $type(self::INSTAGRAM, 'instagram');
            $this->assertSame('instagram', $this->sent($browser)[0]['slug']);

            // Letters the page cannot spell in a to z are the server's to spell.
            $this->inRow($browser, self::PROMEE, '.btn-edit-link-slug');
            $this->assertSame($typed, $this->row($browser, self::PROMEE)['typed'], 'opened again on what was typed, not on the offer');
            $type(self::PROMEE, ' כרטיסים ');
            $this->assertSame('כרטיסים', $this->sent($browser)[1]['slug']);

            // Emptied: back to the name its domain gives it, and nothing is sent for it.
            $this->inRow($browser, 'https://chat.example/room', '.btn-edit-link-slug');
            $this->assertSame('chatroom', $this->row($browser, 'https://chat.example/room')['typed'], 'the name it has, not the one offered');
            $type('https://chat.example/room', 'Chatroom');
            $row = $this->row($browser, 'https://chat.example/room');
            $this->assertSame([false, null, 'chatroom'], [$row['editing'], $row['wrong'], $this->sent($browser)[2]['slug']], 'its own name is not taken');
            $this->inRow($browser, 'https://chat.example/room', '.btn-edit-link-slug');
            $type('https://chat.example/room', ' ');
            $row = $this->row($browser, 'https://chat.example/room');
            $this->assertSame([$base.'/chat', '', true], [$row['address'], $row['data']['linkCustom'], $row['live']]);
            $this->assertArrayNotHasKey('slug', $this->sent($browser)[2]);
            $this->noErrors($browser);
        });
    }

    /** A second link on a network has no free name: emptied, its row goes back to an offer. */
    public function test_a_name_given_back_with_no_free_one_leaves_an_offer(): void
    {
        $second = 'https://www.instagram.com/othertwo';
        $this->role('linkback', ['social_links' => json_encode([['url' => self::INSTAGRAM], ['url' => $second, 'slug' => 'second']])]);

        $this->browse(function (Browser $browser) use ($second) {
            $this->open($browser, 'linkback');
            $this->act($browser, 'document.querySelector("#links-tab-social_links li[data-link-url=\''.$second.'\']").dataset.linkSuggestion = "instagram-2";', 0);
            $this->inRow($browser, $second, '.btn-edit-link-slug');
            $this->act($browser, 'document.querySelector("#links-tab-social_links li[data-link-url=\''.$second.'\'] .link-slug-input").value = "";', 0);
            $this->inRow($browser, $second, '.btn-save-link-slug');
            $row = $this->row($browser, $second);
            $this->assertStringEndsWith('/instagram-2', $row['address']);
            $this->assertSame([false, null, __('messages.add')], [$row['live'], $row['copy'], $row['toggle']]);
            $this->noErrors($browser);
        });
    }

    public function test_a_link_is_hidden_shown_again_and_removed(): void
    {
        $role = $this->role('linkhide', ['social_links' => json_encode([['url' => self::INSTAGRAM], ['url' => self::PROMEE, 'hidden' => true]])]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkhide');
            $this->assertSame([null, __('messages.link_hidden_from_page')], array_column($this->rows($browser), 'note'));

            $this->inRow($browser, self::INSTAGRAM, '.btn-toggle-link-shown');
            $this->inRow($browser, self::PROMEE, '.btn-toggle-link-shown');
            $rows = $this->rows($browser);
            $this->assertSame([__('messages.link_hidden_from_page'), null], array_column($rows, 'note'));
            $this->assertContains('button '.__('messages.link_show_on_page'), $rows[0]['buttons']);
            $this->assertContains('button '.__('messages.link_hide_from_page'), $rows[1]['buttons']);
            $this->assertSame([['url' => self::INSTAGRAM, 'hidden' => true], ['url' => self::PROMEE]], $this->sent($browser));
            $this->assertSame(['section-page'], $this->js($browser, 'window.FormKit.dirtySections()'));

            // Hidden, it still counts as an account the schedule has.
            $this->assertSame(['there', '', 'facebook', 'linkedin', 'twitter'], $this->asked($browser));
            $this->inRow($browser, self::INSTAGRAM, '.btn-toggle-link-shown');
            $this->assertSame([['url' => self::INSTAGRAM], ['url' => self::PROMEE]], $this->sent($browser), 'shown again, nothing is stored about it');
            $this->inRow($browser, self::INSTAGRAM, '.btn-toggle-link-shown');

            $this->inRow($browser, self::PROMEE, '.btn-remove-link');
            $this->assertSame([self::INSTAGRAM], array_column(array_column($this->rows($browser), 'data'), 'linkUrl'));
            $this->assertSame('link-list', $this->shown($browser, 'social_links'));
            $this->noErrors($browser);
            $this->save($browser, 'linkhide');
        });

        $this->assertSame([['url' => self::INSTAGRAM, 'hidden' => true]], json_decode($role->fresh()->social_links, true));
    }

    public function test_a_video_joins_the_videos_and_leaves_them(): void
    {
        $role = $this->role('linkvideo', ['social_links' => json_encode([['url' => self::INSTAGRAM]])]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkvideo', 'page-tab-videos');
            $videos = 'Array.prototype.map.call(document.querySelectorAll("#links-tab-youtube_videos .link-list > li"), function (li) { var a = li.querySelector("a"), i = li.querySelector("img"), b = li.querySelector("button"); return [li.dataset.linkUrl, a.getAttribute("href"), a.target, li.querySelector("h4").textContent.trim(), i ? i.getAttribute("src") : null, b.type, b.textContent.trim(), b.dataset.linkType, b.dataset.linkUrl, !! li.querySelector("svg"), ! li.dataset.linkPlatform]; })';
            $picture = $this->js($browser, 'location.origin + "/images/demo/demo_profile_vinyl.jpg"');
            $first = 'https://www.youtube.com/watch?v=abcdefghijk';
            $second = 'https://vimeo.com/12345';

            $this->assertSame('link-empty-state', $this->shown($browser, 'youtube_videos'));
            $this->openDialog($browser, '#links-tab-youtube_videos .btn-show-add-link');
            $this->assertSame('youtube_links', $this->js($browser, 'document.getElementById("link_type").value'));
            $this->add($browser, $first, $this->answer($first, ['name' => 'Live at <b>home</b>', 'thumbnail_url' => $picture]));
            $this->openDialog($browser, '#links-tab-youtube_videos .btn-show-add-link');
            $this->add($browser, $second, $this->answer($second, ['name' => null]));

            $said = ['button', __('messages.remove'), 'youtube_links'];
            $this->assertSame([
                [$first, $first, '_blank', 'Live at <b>home</b>', $picture, ...$said, $first, true, true],
                [$second, $second, '_blank', $second, null, ...$said, $second, true, true],
            ], $this->js($browser, $videos));
            $this->assertSame('link-list', $this->shown($browser, 'youtube_videos'));
            $this->assertSame([['name' => 'Live at <b>home</b>', 'url' => $first, 'thumbnail_url' => $picture], ['name' => null, 'url' => $second, 'thumbnail_url' => null]], $this->sent($browser, 'youtube_links'));
            $this->assertSame([['url' => self::INSTAGRAM]], $this->sent($browser), 'the social links are left alone');

            $this->press($browser, '#links-tab-youtube_videos .btn-remove-link');
            $this->assertSame([$second], array_column($this->sent($browser, 'youtube_links'), 'url'));
            $this->noErrors($browser);
            $this->save($browser, 'linkvideo');
        });

        $this->assertSame(['https://vimeo.com/12345'], array_map(fn ($l) => $l->url, $role->fresh()->decodeLinks('youtube_links')));
        $this->assertSame([self::INSTAGRAM], array_map(fn ($l) => $l->url, $role->fresh()->decodeLinks('social_links')));
    }

    /** Its answer still joined the list, and whichever list the dialog had been opened for since. */
    public function test_a_lookup_that_was_cancelled_adds_nothing(): void
    {
        $this->role('linkcancel');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkcancel');
            $video = 'https://www.youtube.com/watch?v=abcdefghijk';
            $videos = '#links-tab-youtube_videos .btn-show-add-link';
            // Looks this up and leaves it unanswered: window.__first answers it later.
            $start = function (string $typed) use ($browser) {
                $this->act($browser, 'window.__hold = true; document.getElementById("link").value = '.json_encode($typed).'; document.getElementById("btn-save-link").click(); window.__first = window.__answer;');
            };
            $button = fn () => $this->js($browser, '[document.getElementById("btn-save-link").disabled, document.getElementById("btn-save-link").textContent.trim()]');
            $late = function (array $answer) use ($browser) {
                $this->act($browser, 'window.__first('.json_encode($answer).');', 300);
                $this->assertSame([[], []], [$this->sent($browser), $this->sent($browser, 'youtube_links')], 'neither list was given the link that was taken back');
                $this->assertSame([], $this->rows($browser));
                $this->assertTrue($this->dialogOpen($browser), 'the dialog opened since stays open');
                $this->assertNull($this->refusal($browser));
            };

            // Answered with the dialog closed.
            $this->press($browser, $videos);
            $start($video);
            $this->press($browser, '.btn-hide-add-link');
            $this->act($browser, 'window.__first('.json_encode($this->answer($video)).');', 300);
            $this->assertSame([[], [], false], [$this->sent($browser), $this->sent($browser, 'youtube_links'), $this->dialogOpen($browser)]);

            // Answered with the dialog open for the other list.
            $this->press($browser, $videos);
            $start($video);
            $this->press($browser, '.btn-hide-add-link');
            $this->openDialog($browser);
            $this->assertSame([false, __('messages.add')], $button());
            $this->act($browser, 'document.getElementById("link").value = "https://promee.example";', 0);
            $late($this->answer($video));
            $this->assertSame('https://promee.example', $browser->value('#link'), 'with what was typed in it');

            // The same for a refusal, while the next address is looked up: that one goes on.
            $start($video);
            $this->press($browser, '.btn-hide-add-link');
            $this->openDialog($browser);
            $this->act($browser, 'document.getElementById("link").value = "https://promee.example"; document.getElementById("btn-save-link").click();');
            $late(['status' => 422, 'body' => ['error' => 'Too late.']]);
            $this->assertSame([true, __('messages.checking')], $button());
            $this->act($browser, 'window.__answer('.json_encode($this->answer('https://promee.example')).');', 300);
            $this->assertSame(['https://promee.example'], array_column($this->sent($browser), 'url'));
            $this->inRow($browser, 'https://promee.example', '.btn-remove-link');

            // Opened for another list from the keyboard, behind the dialog, with no Cancel between.
            $this->press($browser, $videos);
            $start($video);
            $this->openDialog($browser);
            $this->assertSame([false, __('messages.add')], $button());
            $late($this->answer($video));
            $this->noErrors($browser);
        });
    }

    /** One address in a list twice: both used to leave what is sent, and one row stayed on the page. */
    public function test_removing_one_of_two_equal_links_leaves_the_other(): void
    {
        $this->role('linktwice', ['social_links' => json_encode([['url' => self::PROMEE, 'name' => 'first'], ['url' => self::INSTAGRAM], ['url' => self::PROMEE, 'name' => 'second'], ['url' => self::PROMEE, 'name' => 'third']]), 'youtube_links' => json_encode([['url' => 'https://vimeo.com/1', 'name' => 'One'], ['url' => 'https://vimeo.com/2', 'name' => 'Two']])]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linktwice');
            $this->press($browser, '#links-tab-social_links .link-list > li:nth-child(3) .btn-remove-link');
            $this->assertSame([['url' => self::PROMEE, 'name' => 'first'], ['url' => self::INSTAGRAM], ['url' => self::PROMEE, 'name' => 'third']], $this->sent($browser), 'the one the row stands for');
            $this->press($browser, '#links-tab-social_links .link-list > li:nth-child(1) .btn-remove-link');
            $this->assertSame([['url' => self::INSTAGRAM], ['url' => self::PROMEE, 'name' => 'third']], $this->sent($browser));
            $this->assertSame([self::INSTAGRAM, self::PROMEE], array_column(array_column($this->rows($browser), 'data'), 'linkUrl'), 'what is on screen is what is sent');
            $this->assertSame('link-list', $this->shown($browser, 'social_links'));

            $this->press($browser, '#links-tab-youtube_videos .btn-remove-link');
            $this->assertSame([['url' => 'https://vimeo.com/2', 'name' => 'Two']], $this->sent($browser, 'youtube_links'), 'a video saved before stays');
            $this->noErrors($browser);
        });
    }

    /** It used to send the whole form, without the name. */
    public function test_enter_saves_a_short_links_name_and_not_the_form(): void
    {
        $this->role('linkenter', ['social_links' => json_encode([['url' => self::PROMEE]])]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'linkenter');
            $this->act($browser, 'document.getElementById("edit-form").addEventListener("submit", function (e) { e.preventDefault(); e.stopImmediatePropagation(); window.__sent = true; }, true);', 0);
            $this->inRow($browser, self::PROMEE, '.btn-edit-link-slug');
            // The Enter that ends a word being composed (Japanese, Chinese) is the keyboard's own.
            $browser->driver->switchTo()->activeElement()->sendKeys('ticket');
            $this->act($browser, 'document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key: "Enter", isComposing: true, bubbles: true, cancelable: true }));');
            $this->assertTrue($this->row($browser, self::PROMEE)['editing']);
            $browser->driver->switchTo()->activeElement()->sendKeys(['s', WebDriverKeys::ENTER]);
            $browser->pause(200);
            $this->assertNotTrue($this->js($browser, 'window.__sent'), 'the form is not sent');
            $this->assertSame('tickets', $this->sent($browser)[0]['slug'] ?? null);
            $this->assertFalse($this->row($browser, self::PROMEE)['editing']);

            // Enter on Cancel is Cancel.
            $this->inRow($browser, self::PROMEE, '.btn-edit-link-slug');
            $browser->driver->switchTo()->activeElement()->sendKeys(['other', WebDriverKeys::TAB]);
            $this->assertStringContainsString('btn-cancel-link-slug', $this->js($browser, 'document.activeElement.className'));
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ENTER);
            $browser->pause(200);
            $this->assertFalse($this->row($browser, self::PROMEE)['editing']);
            $this->assertSame('tickets', $this->sent($browser)[0]['slug']);
            $this->noErrors($browser);
        });
    }
}
