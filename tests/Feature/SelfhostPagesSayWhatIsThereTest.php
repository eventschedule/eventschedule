<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Install\ServerCommands;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A selfhosted site has no plans, no advertising account and, at first, no mail. Its pages are the hosted
 * ones, and used to speak of all three: who manages the plan, a Boost button that could only say no, a
 * link to another company's privacy policy that the owner was never told of. What hosted says is its own
 * and is asked for beside each.
 */
class SelfhostPagesSayWhatIsThereTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => false, 'mail.default' => 'log', 'services.meta.app_id' => null]);
        $this->admin = $this->createOwner(true);
    }

    private function page(string $url): TestResponse
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->admin)->get($url)->assertOk();
    }

    private function schedule(array $attrs = []): Role
    {
        return $this->createRole($this->admin, 'talent', $attrs);
    }

    // ---- the documents a visitor agrees to -----------------------------------------------------

    public function test_the_owner_is_told_whose_policy_their_visitors_are_sent_to(): void
    {
        $page = $this->page(route('admin.legal'));
        $told = e(__('messages.legal_using_ours', ['host' => parse_url(policy_url('privacy'), PHP_URL_HOST)]));

        $this->assertSame(3, substr_count($page->getContent(), $told));
        $this->assertSame(3, substr_count($page->getContent(), __('messages.legal_view_page')), 'each of them can be opened');
        $page->assertSee('href="'.policy_url('terms').'"', false)->assertDontSee(__('messages.legal_using_builtin'));
        $this->assertSame(3, substr_count($page->getContent(), ' data-quiet-until-change'), 'no Save is solid until its own form is changed');

        config(['app.hosted' => true]);
        $this->page(route('admin.legal'))->assertSee(__('messages.legal_using_builtin'))->assertDontSee(__('messages.legal_view_page'));
    }

    // ---- what an owner sets up by hand ---------------------------------------------------------

    public function test_stripe_says_which_two_lines_go_where(): void
    {
        config(['services.stripe_platform.secret' => null]);
        $this->page(route('profile.edit'))->assertSee(__('messages.stripe_copy_keys'))
            ->assertSee('value="STRIPE_PLATFORM_KEY=pk_live_..."', false)->assertSee('value="STRIPE_PLATFORM_SECRET=sk_live_..."', false)
            ->assertSee('https://eventschedule.com/docs/selfhost/stripe', false);

        config(['services.stripe_platform.secret' => 'sk_test_x']);
        $this->page(route('profile.edit'))->assertDontSee('STRIPE_PLATFORM_SECRET=')->assertSee(__('messages.stripe_configured_help'));
    }

    public function test_the_import_page_says_once_what_an_ai_key_is_for(): void
    {
        $role = $this->schedule();
        $html = $this->page(route('event.show_import_ai', ['subdomain' => $role->subdomain]))->assertSee(__('messages.ai_setup_title'))
            ->assertSee(__('messages.ai_setup_key'))->assertSee(__('messages.ai_setup_reload'))->getContent();

        $this->assertSame(1, substr_count($html, e(__('messages.import_ai_optional'))));
    }

    public function test_a_page_says_what_there_is_to_do_on_it(): void
    {
        // The words are in the page's data: both pages are drawn in the browser.
        $this->page(route('admin.translations'))->assertSee(substr(json_encode(__('messages.translations_already_done')), 1, -1), false);
        $this->page(route('event.create', ['subdomain' => $this->schedule()->subdomain]))->assertSee(substr(json_encode(__('messages.payment_in_person_hint')), 1, -1), false);
    }

    public function test_a_phone_number_is_asked_for_only_where_something_can_be_sent_to_it(): void
    {
        $role = $this->schedule();
        $member = route('role.create_member', ['subdomain' => $role->subdomain]);
        config(['services.twilio' => []]);

        $this->page($member)->assertDontSee('name="phone"', false);
        $this->page(route('profile.edit'))->assertDontSee('id="phone-field"', false);

        $this->admin->forceFill(['phone' => '+12015550123'])->save();
        $this->page(route('profile.edit'))->assertSee('id="phone-field"', false);

        config(['app.hosted' => true]);
        $this->page($member)->assertSee('name="phone"', false);
    }

    // ---- the operator's pages ------------------------------------------------------------------

    public function test_the_audit_log_says_what_happened_and_keeps_its_own_name(): void
    {
        $this->page(route('admin.audit_log'));
        AuditLog::create(['user_id' => $this->admin->id, 'action' => AuditService::ADMIN_PASSWORD_CONFIRMED, 'ip_address' => '127.0.0.1', 'created_at' => now()]);
        AuditLog::create(['user_id' => $this->admin->id, 'action' => 'admin.mail_paused', 'ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->page(route('admin.audit_log'))->assertSee(__('messages.audit_admin_password_confirmed'))
            ->assertSee('<bdi dir="ltr">admin.password_confirmed</bdi>', false)->assertSee('<bdi dir="ltr">admin.mail_paused</bdi>', false);
    }

    public function test_the_operators_pages_leave_out_what_only_hosted_has(): void
    {
        $this->schedule();
        $this->page(route('admin.analytics'))->assertDontSee('stripeFunnel')->assertSee(__('messages.total_schedules_count', ['count' => 1]));
        $settings = $this->page(route('admin.settings'))->getContent();
        $this->assertGreaterThan(strrpos($settings, 'class="ap-card'), strpos($settings, 'id="custom_header_code"'), 'the code card is for few, and stands last');

        config(['app.hosted' => true]);
        $this->page(route('admin.analytics'))->assertSee('stripeFunnelChart');
    }

    // ---- the dashboard -------------------------------------------------------------------------

    public function test_the_dashboards_month_is_named_in_the_readers_language(): void
    {
        $role = $this->schedule();
        $this->createEvent($role, ['tickets_enabled' => true, 'starts_at' => now()->addMonths(2)->startOfMonth()->addDays(9)->format('Y-m-d H:i:s')]);
        $role->users()->attach($this->createOwner()->id, ['level' => 'follower']);
        $this->admin->forceFill(['language_code' => 'he'])->save();

        $month = now('America/New_York')->locale('he')->translatedFormat('F Y');
        $html = $this->page(route('home'))->getContent();

        $this->assertMatchesRegularExpression('/id="month-year-title".*?<time[^>]*>'.preg_quote($month, '/').'</s', $html);
        $this->assertStringContainsString(__('messages.no_events_in_month', ['month' => $month], 'he'), $html);
        $this->assertMatchesRegularExpression('/<span class="w-\[5\.25rem\][^"]*">\s*<span class="block">[^<]+<\/span>\s*<span class="block[^"]*"><bdi dir="ltr">/', $html, 'the time of a coming event stands under its date, on the side the page reads from');
        $this->assertStringNotContainsString(__('messages.no_scheduled_events', [], 'he'), $html, 'it stands right under what is coming up');

        // The amount is held left to right, and not the line it stands on.
        $this->assertMatchesRegularExpression('/<span class="block [^"]*"><bdi dir="ltr">/', $html);
    }

    public function test_a_visitors_empty_page_keeps_its_own_words(): void
    {
        $role = $this->schedule();
        auth()->logout();

        $this->get(route('role.view_guest', ['subdomain' => $role->subdomain]))->assertOk()->assertSee(__('messages.no_scheduled_events'));
    }

    // ---- advertising ---------------------------------------------------------------------------

    public function test_boost_is_not_in_the_way_of_an_install_that_cannot_use_it(): void
    {
        $group = fn (string $html) => preg_match('/<a href="([^"]+)" class="ap-tab" data-admin-group="manage"/', $html, $m) ? $m[1] : null;

        $html = $this->page(route('admin.schedules'))->getContent();
        $this->assertSame(route('admin.schedules'), $group($html));
        $this->assertStringNotContainsString(route('admin.boost'), $html);
        // Asked for by its address, it is still a page with a name.
        $this->page(route('admin.boost'))->assertSee('value="'.route('admin.boost').'"', false);

        // Campaigns from when there was an account are still there to look at.
        $role = $this->schedule();
        $this->campaign($role, $this->createEvent($role));
        $html = $this->page(route('admin.schedules'))->getContent();
        $this->assertSame(route('admin.schedules'), $group($html));
        $this->assertStringContainsString(route('admin.boost'), $html);

        config(['app.hosted' => true]);
        $this->assertSame(route('admin.boost'), $group($this->page(route('admin.schedules'))->getContent()));
    }

    public function test_an_event_is_not_offered_an_advert_that_cannot_be_bought(): void
    {
        $role = $this->schedule();
        $event = $this->createEvent($role);
        $form = route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);
        $button = '/<button type="button" @click="showMessage\([^"]*"[^>]*>(?:(?!<\/button>).)*'.preg_quote(__('messages.boost_event'), '/').'/s';

        $this->assertDoesNotMatchRegularExpression($button, $this->page($form)->getContent());

        $this->campaign($role, $event);
        $this->assertMatchesRegularExpression($button, $this->page($form)->getContent(), 'an event that was boosted keeps the way to it');

        BoostCampaign::query()->delete();
        config(['app.hosted' => true]);
        $this->assertMatchesRegularExpression($button, $this->page($form)->getContent());
    }

    // ---- plans ---------------------------------------------------------------------------------

    public function test_no_plan_is_spoken_of_where_there_is_none(): void
    {
        $role = $this->schedule();
        $pages = [
            [route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']), 'team_lead', 'team_lead_selfhost'],
            [route('role.create_member', ['subdomain' => $role->subdomain]), 'team_lead', 'team_lead_selfhost'],
            [route('admin.revenue'), 'admin_revenue_lead', 'admin_revenue_lead_selfhost'],
            [route('admin.settings'), 'platform_currency_description', 'default_currency_description'],
            [route('admin.settings'), 'platform_currency_help', 'default_currency_help'],
        ];

        foreach ($pages as [$url, $hosted, $selfhost]) {
            $this->page($url)->assertSee(__('messages.'.$selfhost))->assertDontSee(__('messages.'.$hosted));
        }
        $this->page(route('admin.revenue'))->assertDontSee(__('messages.boost_markup_revenue'));

        config(['app.hosted' => true]);
        foreach ($pages as [$url, $hosted, $selfhost]) {
            $this->page($url)->assertSee(__('messages.'.$hosted))->assertDontSee(__('messages.'.$selfhost));
        }
        $this->page(route('admin.revenue'))->assertSee(__('messages.boost_markup_revenue'));
    }

    // ---- mail ----------------------------------------------------------------------------------

    public function test_the_sites_own_newsletters_say_that_none_can_be_sent(): void
    {
        foreach (['admin.newsletters.index', 'admin.newsletters.create'] as $route) {
            $this->page(route($route))->assertSee(__('messages.no_mail_newsletter'));
        }
        $this->page(route('admin.newsletters.index'))->assertSee(__('messages.admin_newsletters_empty'));

        config(['mail.default' => 'smtp']);
        $this->page(route('admin.newsletters.index'))->assertDontSee(__('messages.no_mail_newsletter'));
    }

    public function test_an_empty_list_of_newsletters_has_one_button_to_write_the_first(): void
    {
        $role = $this->schedule();

        $this->assertSame(1, substr_count($this->page(route('admin.newsletters.index'))->getContent(), 'href="'.route('admin.newsletters.create').'"'));
        $html = $this->page(route('newsletter.index', ['role_id' => UrlUtils::encodeId($role->id)]))->getContent();
        $this->assertSame(1, substr_count($html, 'href="'.e(route('newsletter.create', ['role_id' => UrlUtils::encodeId($role->id)])).'"'));
        // The other tabs have no empty list with a button in it.
        $html = $this->page(route('newsletter.segments', ['role_id' => UrlUtils::encodeId($role->id)]))->getContent();
        $this->assertSame(1, substr_count($html, 'href="'.e(route('newsletter.create', ['role_id' => UrlUtils::encodeId($role->id)])).'"'));
    }

    public function test_the_settings_page_promises_no_mail_and_does_not_send_an_admin_to_the_admin(): void
    {
        $this->schedule();

        $this->page(route('profile.edit'))
            ->assertSee(__('messages.no_mail_data_export'))->assertDontSee(__('messages.data_export_unavailable'))
            ->assertSee(__('messages.no_mail_email_updates'))->assertDontSee(__('messages.email_updates_help'));

        $this->admin->forceFill(['is_admin' => false])->save();
        $this->page(route('profile.edit'))->assertSee(__('messages.data_export_unavailable'))->assertDontSee(__('messages.no_mail_data_export'));

        // The button's own line says that a link is mailed, where one can be.
        $this->assertStringNotContainsStringIgnoringCase('email you', __('messages.data_export_description'));
        config(['mail.default' => 'smtp']);
        $this->page(route('profile.edit'))->assertSee(__('messages.settings_data_export_how'));
        $this->page(route('profile.edit'))->assertSee(__('messages.email_updates_help'))->assertDontSee(__('messages.no_mail_email_updates'));
    }

    public function test_a_ticket_that_no_mail_follows_says_to_keep_the_page(): void
    {
        $sale = $this->registration('paid');
        $ticket = fn () => $this->get(route('ticket.view', ['event_id' => UrlUtils::encodeId($sale->event_id), 'secret' => $sale->secret]))->assertOk();

        $ticket()->assertSee('data-keep-ticket', false)->assertSee(__('messages.no_mail_ticket'));

        config(['mail.default' => 'smtp']);
        $ticket()->assertDontSee('data-keep-ticket', false);

        config(['mail.default' => 'log']);
        $sale->forceFill(['status' => 'cancelled'])->save();
        $ticket()->assertDontSee('data-keep-ticket', false);
    }

    // ---- a registration ------------------------------------------------------------------------

    public function test_nobody_paid_for_a_registration(): void
    {
        $sale = $this->registration('paid');
        $paid = '/<span class="sales-when">\s*<span[^>]*event-status/';
        $sales = fn () => $this->page(route('sales'))->assertSee($sale->name)->getContent();

        $this->assertDoesNotMatchRegularExpression($paid, $sales());

        $sale->forceFill(['status' => 'cancelled'])->save();
        $this->assertMatchesRegularExpression($paid, $sales(), 'what became of it is still said');

        $sale->forceFill(['status' => 'paid', 'payment_method' => 'cash'])->save();
        $this->assertMatchesRegularExpression($paid, $sales(), 'a ticket was paid for');
    }

    public function test_the_operators_revenue_page_says_registered_too(): void
    {
        $sale = $this->registration('paid');
        $status = function () use ($sale): string {
            $html = $this->page(route('admin.revenue'))->assertSee($sale->name)->getContent();
            preg_match('/<bdi>'.preg_quote($sale->name, '/').'<\/bdi>.*?<span class="event-status[^"]*">([^<]+)</s', $html, $found);

            return trim($found[1] ?? '');
        };

        $this->assertSame(__('messages.registered'), $status());

        $sale->forceFill(['status' => 'cancelled'])->save();
        $this->assertSame(__('messages.cancelled'), $status());

        $sale->forceFill(['status' => 'paid', 'payment_method' => 'cash'])->save();
        $this->assertSame(__('messages.paid'), $status());
    }

    /** The dashboard's card gives the line, and can be hidden; the page its alert leads to had none. */
    public function test_the_queue_page_gives_the_line_that_starts_the_scheduled_tasks(): void
    {
        $line = e(ServerCommands::cronLine());

        $this->page(route('admin.queue'))
            ->assertSee(__('messages.scheduler_add_line'))->assertSee($line, false)
            ->assertSee(__('messages.scheduled_tasks_not_known'))->assertDontSee('All tasks healthy');

        Cache::put('scheduler.last_run_at', now()->timestamp);
        $this->page(route('admin.queue'))->assertDontSee($line, false)
            ->assertSee('All tasks healthy')->assertDontSee(__('messages.scheduled_tasks_not_known'));

        config(['app.hosted' => true]);
        $this->travel(3)->hours();
        $this->page(route('admin.queue'))->assertDontSee($line, false);
    }

    public function test_the_last_button_of_a_registration_says_what_it_does(): void
    {
        $view = file_get_contents(resource_path('views/event/rsvp.blade.php'));

        $this->assertStringContainsString("<span v-else>{{ __('messages.register') }}</span>", $view);
    }

    // ---- small things --------------------------------------------------------------------------

    public function test_a_time_is_written_by_the_installs_clock_wherever_the_form_writes_one(): void
    {
        preg_match_all('/Intl\.DateTimeFormat\([^)]*hour:[^)]*\)/', file_get_contents(resource_path('js/pages/event-edit.js')), $times);

        $this->assertCount(2, $times[0]);
        foreach ($times[0] as $time) {
            $this->assertStringContainsString("hourCycle: EventEditConfig.use24hr ? 'h23' : 'h12'", $time);
        }
    }

    private function campaign(Role $role, Event $event): BoostCampaign
    {
        return BoostCampaign::create([
            'event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $this->admin->id, 'name' => 'Spring', 'status' => 'completed',
            'user_budget' => 10, 'currency_code' => 'USD',
        ]);
    }

    private function registration(string $status): Sale
    {
        $role = $this->schedule();
        $event = $this->createEvent($role, ['rsvp_enabled' => true]);

        return $this->createSale($event, $role, ['status' => $status, 'payment_method' => 'rsvp', 'name' => 'Riley Winter', 'email' => 'riley@gmail.com']);
    }
}
