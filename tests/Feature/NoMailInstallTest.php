<?php

namespace Tests\Feature;

use App\Actions\Newsletters\NewsletterRefused;
use App\Jobs\NotifyWaitlist;
use App\Jobs\ProcessScheduledNewsletters;
use App\Models\AuditLog;
use App\Models\CarpoolOffer;
use App\Models\EventInterest;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Notifications\AddedMemberNotification;
use App\Notifications\VerifyEmail;
use App\Services\Accounts\PersonalDataExportService;
use App\Services\Accounts\StubAccountUtils;
use App\Services\Admin\AuditService;
use App\Services\Graphics\GraphicEmailService;
use App\Services\Mail\InstallMail;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A selfhost install ships with MAIL_MAILER=log: every message is written to a file and nobody gets it.
 * Nothing it shows may say that a mail went (InstallMail::sends()), and what the mail would have
 * carried has another way: a password from the server (app:set-password), a link for the person who
 * invites a team member to pass on, a newsletter that stays a draft.
 */
class NoMailInstallTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'mail.default' => 'log']);
    }

    /** @return array<string, array{0: bool, 1: ?string, 2: bool, 3: bool}> */
    public static function installs(): array
    {
        return [
            'hosted always' => [true, 'log', true, false],
            'selfhost, as it ships' => [false, 'log', false, true],
            'selfhost, mail thrown away' => [false, 'array', false, false],
            'selfhost, no mailer named' => [false, null, false, false],
            'selfhost with SMTP' => [false, 'smtp', true, false],
            'selfhost with sendmail' => [false, 'sendmail', true, false],
        ];
    }

    #[DataProvider('installs')]
    public function test_one_answer_to_whether_this_install_sends_mail(bool $hosted, ?string $mailer, bool $sends, bool $logs): void
    {
        config(['app.hosted' => $hosted, 'app.is_testing' => false, 'mail.default' => $mailer]);

        $this->assertSame([$sends, $logs], [InstallMail::sends(), InstallMail::keepsALog()]);
    }

    // ---- a forgotten password ------------------------------------------------------------------

    public function test_the_forgot_password_page_says_no_mail_comes_and_what_to_do(): void
    {
        $closed = $this->get(route('password.request'))->assertOk()
            ->assertSee(__('messages.no_mail_title'))
            ->assertSee(__('messages.no_mail_reset_ask'))
            ->assertSee('php artisan app:set-password')
            ->assertSee('storage/logs/laravel.log')
            ->assertSee(__('messages.back_to_log_in'))
            ->assertSee(__('messages.no_mail_reset_write'))
            ->assertDontSee('autofocus', false)
            ->assertDontSee(__('messages.email_password_reset_link'));
        // The answer is inside the row, which stays open.
        $asked = $this->withSession(['status' => __('messages.no_mail_reset_logged')])->get(route('password.request'))->assertOk()
            ->assertSee(__('messages.no_mail_reset_logged'));
        $this->assertDoesNotMatchRegularExpression('/<details class="setup-more"\s+open/', $closed->getContent());
        // Whole, on as many lines as it needs: its end is the address the reader puts their own in place of.
        $this->assertMatchesRegularExpression('/<code id="reset-command"[^>]*>php artisan app:set-password [^<]+<\/code>/', $closed->getContent());
        $this->assertMatchesRegularExpression('/<details class="setup-more"\s+open/', $asked->getContent());

        config(['mail.default' => 'array', 'app.is_testing' => false]);
        $this->get(route('password.request'))->assertOk()
            ->assertSee('php artisan app:set-password')
            ->assertDontSee('storage/logs/laravel.log')
            ->assertDontSee('action="'.route('password.email').'"', false);

        config(['mail.default' => 'smtp']);
        $this->get(route('password.request'))->assertOk()
            ->assertSee(__('messages.email_password_reset_link'))
            ->assertSee('autofocus', false)
            ->assertDontSee('setup-more', false)
            ->assertDontSee(__('messages.no_mail_title'));
    }

    public function test_asking_for_a_link_answers_the_same_for_every_address_and_promises_no_mail(): void
    {
        Notification::fake();
        $known = $this->createOwner();

        foreach ([$known->email, 'nobody@example.test'] as $email) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))
                ->assertSessionHas('status', __('messages.no_mail_reset_logged'));
        }
    }

    public function test_an_account_without_a_password_is_not_told_that_a_link_was_sent(): void
    {
        Notification::fake();
        $stub = $this->stub('waiting@example.test');

        $this->assertSame(StubAccountUtils::NO_MAIL, StubAccountUtils::send($stub));
        $this->post(route('login'), ['email' => $stub->email, 'password' => 'whatever-it-is'])
            ->assertSessionHasErrors(['email' => __('messages.no_mail_no_password_yet')]);
        Notification::assertNothingSent();
    }

    // ---- a team member -------------------------------------------------------------------------

    public function test_a_new_member_comes_with_a_link_to_pass_on_that_sets_their_password(): void
    {
        Notification::fake();
        [$owner, $role] = $this->schedule();

        $passOn = $this->invite($owner, $role, 'Dana', 'dana@example.test');

        $this->assertSame([__('messages.no_mail_member_link_title', ['name' => 'Dana']), __('messages.no_mail_member_link')], [$passOn['title'], $passOn['message']]);
        $this->assertNull($passOn['command']);
        Notification::assertNothingSent();
        $member = User::whereEmail('dana@example.test')->firstOrFail();
        $this->assertSame(1, AuditLog::where('action', AuditService::SCHEDULE_INVITE_LINK)->where('user_id', $owner->id)->count());

        // The Team tab shows it, once.
        $page = $this->withSession(['team_invite' => $passOn])->get($this->teamTab($role))->assertOk();
        $page->assertSee($passOn['link'])->assertSee($passOn['title'])
            ->assertSee(__('messages.no_mail_member_link_once', ['button' => __('messages.no_mail_get_invite_link')]));

        $this->post(route('logout'));
        $token = basename(parse_url($passOn['link'], PHP_URL_PATH));
        $this->get($passOn['link'])->assertOk();
        $this->post(route('password.store'), ['token' => $token, 'email' => $member->email, 'password' => 'a-good-password'])
            ->assertSessionHasNoErrors()
            // Nothing was reset: there was no password before.
            ->assertRedirect(route('login'))->assertSessionHas('status', __('messages.password_first_set'));
        $this->assertTrue(Hash::check('a-good-password', $member->fresh()->password));
        $this->assertFalse(Password::tokenExists($member->fresh(), $token), 'The link works once.');

        // A forgotten one is.
        $this->post(route('password.store'), ['token' => Password::createToken($member->fresh()), 'email' => $member->email, 'password' => 'another-password'])
            ->assertSessionHas('status', __('passwords.reset'));
    }

    /** Whoever holds the link signs in as that account, so nobody else's is ever handed out. */
    public function test_no_link_is_made_for_an_account_somebody_has(): void
    {
        [$owner, $role] = $this->schedule();
        $existing = $this->createOwner();

        $passOn = $this->invite($owner, $role, 'Somebody', $existing->email);

        $this->assertNull($passOn['link']);
        $this->assertNull($passOn['command']);
        $this->assertSame([__('messages.no_mail_member_added_title', ['name' => $existing->name]), __('messages.no_mail_member_has_account')], [$passOn['title'], $passOn['message']]);
        $this->assertDatabaseEmpty('password_reset_tokens');
    }

    /** @return array<string, array{0: string}> */
    public static function otherPeoplesWaitingAccounts(): array
    {
        return ['made elsewhere' => ['elsewhere'], 'a ticket waits' => ['ticket'], 'a schedule waits' => ['schedule'], 'on another team' => ['team']];
    }

    #[DataProvider('otherPeoplesWaitingAccounts')]
    public function test_no_link_is_made_for_a_waiting_account_that_is_more_than_this_invite(string $why): void
    {
        [$owner, $role] = $this->schedule();
        [, $other] = $this->schedule();
        if ($why === 'elsewhere') {
            $this->stub('dana@example.test');
        } elseif ($why === 'ticket') {
            $event = $this->createEvent($other, ['creator_role_id' => $other->id]);
            $this->createSale($event, $other, ['email' => 'dana@example.test'], $this->createTicket($event));
        } elseif ($why === 'schedule') {
            Role::whereKey($other->id)->update(['email' => 'dana@example.test', 'user_id' => null]);
        } else {
            $this->invite($owner, $role, 'Dana', 'dana@example.test');
            User::whereEmail('dana@example.test')->firstOrFail()->roles()->attach($other->id, ['level' => 'viewer']);
        }

        $passOn = $why === 'team'
            ? $this->askAgain($owner, $role, User::whereEmail('dana@example.test')->firstOrFail())
            : $this->invite($owner, $role, 'Dana', 'dana@example.test');

        $this->assertNull($passOn['link']);
        $this->assertStringContainsString('app:set-password dana@example.test', $passOn['command']);
    }

    public function test_the_invite_link_is_made_again_from_the_row(): void
    {
        [$owner, $role] = $this->schedule();
        $first = $this->invite($owner, $role, 'Dana', 'dana@example.test');
        $member = User::whereEmail('dana@example.test')->firstOrFail();

        $again = $this->askAgain($owner, $role, $member);
        $this->assertNotNull($again['link']);
        $this->assertNotSame($first['link'], $again['link']);
    }

    public function test_an_install_that_sends_mails_the_invite_and_shows_no_link(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        [$owner, $role] = $this->schedule();

        $this->actingAs($owner)->post(route('role.store_member', ['subdomain' => $role->subdomain]), ['name' => 'Dana', 'email' => 'dana@example.test', 'level' => 'admin'])
            ->assertSessionHas('message', __('messages.member_added'))->assertSessionMissing('team_invite');

        Notification::assertSentTo(User::whereEmail('dana@example.test')->firstOrFail(), AddedMemberNotification::class);
        $this->get($this->teamTab($role))->assertOk()->assertSee(__('messages.resend_invite'));
    }

    public function test_a_transfer_gives_its_owner_the_link_to_pass_on(): void
    {
        [$owner, $role] = $this->schedule();

        $this->actingAs($owner)->post(route('role.transfer.store', ['subdomain' => $role->subdomain]), ['email' => 'next@example.test'])
            ->assertSessionMissing('message');

        $this->get($this->teamTab($role))->assertOk()
            ->assertSee(__('messages.no_mail_transfer', ['email' => 'next@example.test']))
            ->assertSee('/schedule-transfer/'.$role->openTransfer()->token)
            ->assertDontSee(__('messages.resend_invite'));
    }

    // ---- newsletters ---------------------------------------------------------------------------

    public function test_a_newsletter_is_neither_sent_scheduled_nor_tested(): void
    {
        [$owner, $role] = $this->schedule();
        $newsletter = $this->newsletter($role, $owner);
        $at = fn (string $route) => route($route, ['hash' => UrlUtils::encodeId($newsletter->id), 'role_id' => UrlUtils::encodeId($role->id)]);

        $this->actingAs($owner)->post($at('newsletter.send'))->assertSessionHas('error', __('messages.no_mail_newsletter'));
        $this->post($at('newsletter.schedule'), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertSessionHas('error', __('messages.no_mail_newsletter'));
        $this->assertStringContainsString(json_encode(__('messages.no_mail_newsletter')), json_encode($this->postJson($at('newsletter.test_send'), ['email' => $owner->email])->json()) ?: '');

        $this->assertSame('draft', $newsletter->fresh()->status);
        $this->assertDatabaseEmpty('newsletter_recipients');
        // Said before Send, where it is written.
        $this->getJson(route('newsletter.audience', ['role_id' => UrlUtils::encodeId($role->id)]))->assertOk()
            ->assertJsonPath('refusal.message', __('messages.no_mail_newsletter').' '.__('messages.no_mail_ask_admin'))
            ->assertJsonPath('refusal.links', []);
        // Setting mail up is for whoever runs the server: anybody else is told whom to ask.
        $this->get($at('newsletter.edit'))->assertOk()->assertSee(__('messages.no_mail_newsletter'))
            ->assertSee(__('messages.no_mail_ask_admin'))->assertDontSee('docs/selfhost/email#smtp', false);
        $this->get(route('newsletter.index', ['role_id' => UrlUtils::encodeId($role->id)]))->assertOk()->assertSee(__('messages.no_mail_newsletter'));

        $owner->forceFill(['is_admin' => true])->save();
        $this->actingAs($owner->fresh())->get($at('newsletter.edit'))->assertOk()
            ->assertSee('docs/selfhost/email#smtp', false)->assertDontSee(__('messages.no_mail_ask_admin'));
        $this->getJson(route('newsletter.audience', ['role_id' => UrlUtils::encodeId($role->id)]))->assertJsonPath('refusal.links.0.label', __('messages.how_to_set_up_email'));
    }

    public function test_one_that_was_scheduled_goes_back_to_a_draft(): void
    {
        [$owner, $role] = $this->schedule();
        $newsletter = $this->newsletter($role, $owner, ['status' => 'scheduled', 'scheduled_at' => now()->subMinute()]);

        (new ProcessScheduledNewsletters)();

        $this->assertSame(['draft', null], [$newsletter->fresh()->status, $newsletter->fresh()->scheduled_at]);
        $this->assertDatabaseEmpty('newsletter_recipients');
        $this->assertSame('no_mail', NewsletterRefused::NO_MAIL);
    }

    // ---- a visitor -----------------------------------------------------------------------------

    public function test_the_sign_up_box_is_not_offered_and_takes_nobody(): void
    {
        [$owner, $role] = $this->schedule();

        config(['mail.default' => 'smtp']);
        $this->get($role->getGuestUrl())->assertOk()->assertSee('id="gp-subscribe"', false);
        config(['mail.default' => 'log']);
        $this->get($role->getGuestUrl())->assertOk()->assertDontSee('id="gp-subscribe"', false);
        $this->get($role->getGuestUrl().'?subscribe=1')->assertOk()->assertDontSee('id="gp-subscribe"', false);
        $this->get(route('role.view_guest', ['subdomain' => $role->subdomain, 'embed' => 'true', 'form' => 'subscribe']))->assertOk()
            ->assertSee(__('messages.no_mail_subscribe'))->assertDontSee('name="email"', false);

        $this->postJson(route('role.audience.join', ['subdomain' => $role->subdomain]), ['name' => 'A Fan', 'email' => 'fan@fans.test'])
            ->assertOk()->assertJson(['success' => false, 'message' => __('messages.no_mail_subscribe')]);
        $this->assertSame(0, RoleSubscriber::count());

        $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'followers']))
            ->assertOk()->assertSee(__('messages.no_mail_audience'));
    }

    public function test_tell_me_when_tickets_go_on_sale_is_not_offered(): void
    {
        [, $role] = $this->schedule(['show_event_interest' => true]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $join = fn () => $this->postJson(route('event.interest.join', ['subdomain' => $role->subdomain]), [
            'email' => 'fan@fans.test',
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => $event->getStartDateTime(null, true, $event->scheduleTimezone())->format('Y-m-d'),
        ]);

        $this->assertNotTrue($join()->json('success'));
        $this->assertSame(0, EventInterest::count());

        config(['mail.default' => 'smtp']);
        $this->assertTrue($join()->json('success'));
    }

    // --------------------------------------------------------------------------------------------

    public function test_the_newsletter_builder_saves_and_does_not_offer_to_send(): void
    {
        [$owner, $role] = $this->schedule();
        $open = fn () => $this->actingAs($owner)->get(route('newsletter.create', ['role_id' => UrlUtils::encodeId($role->id)]))->assertOk();

        $open()->assertSee('"mailSends":false');
        config(['mail.default' => 'array']);
        $open()->assertSee('"mailSends":true');
    }

    public function test_the_followers_tab_gives_no_way_to_a_form_that_is_closed(): void
    {
        [$owner, $role] = $this->schedule();
        $tab = fn () => $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'followers']))->assertOk();

        $tab()->assertDontSee('id="subscribe-share-url"', false)->assertDontSee('js-open-subscribe-embed"', false)
            ->assertSee(__('messages.qr_code'));
        config(['mail.default' => 'array']);
        $tab()->assertSee('id="subscribe-share-url"', false)->assertSee('js-open-subscribe-embed"', false);
    }

    public function test_the_phones_list_of_tabs_names_the_followers_tab_it_leaves_out(): void
    {
        [$owner, $role] = $this->schedule();
        config(['app.is_testing' => false]);

        $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'followers']))->assertOk()
            ->assertSee('selected disabled>'.__('messages.followers').'<', false);
    }

    public function test_a_guest_who_asked_for_an_appointment_is_sent_back_to_the_page_for_the_answer(): void
    {
        [, $role] = $this->schedule(['name' => 'Harbor Lane']);
        $type = $this->createAppointmentType($role);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'appointment_type_id' => $type->id]);
        $event->roles()->updateExistingPivot($role->id, ['is_accepted' => null]);
        $sale = $this->createSale($event, $role);
        $page = fn () => $this->get(route('appointments.manage', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret], false))->assertOk();

        $page()->assertSee(__('messages.no_mail_appointment_pending', ['schedule' => 'Harbor Lane']));
        config(['mail.default' => 'array']);
        $page()->assertSee(__('messages.appointments_pending_note', ['schedule' => 'Harbor Lane']));
    }

    public function test_nobody_in_the_line_is_given_a_place_they_cannot_be_told_of(): void
    {
        [, $role] = $this->schedule();
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $this->createTicket($event, ['quantity' => 5]);
        $date = $event->getStartDateTime(null, true)->format('Y-m-d');
        $entry = TicketWaitlist::create(['event_id' => $event->id, 'event_date' => $date, 'subdomain' => $role->subdomain, 'name' => 'Lee', 'email' => 'lee@example.test', 'locale' => 'en', 'status' => 'waiting']);

        (new NotifyWaitlist($event->id, $date))->handle();
        $this->assertSame('waiting', $entry->fresh()->status);

        // The day mail is set up the line moves on, with the same person at its head.
        config(['mail.default' => 'array']);
        (new NotifyWaitlist($event->id, $date))->handle();
        $this->assertSame('notified', $entry->fresh()->status);
    }

    // ---- sentences about a mail ----------------------------------------------------------------

    public function test_the_settings_page_promises_no_mail_about_a_backup_or_an_export(): void
    {
        config(['queue.default' => 'database']);
        $owner = $this->schedule()[0];
        $page = fn () => $this->actingAs($owner)->get(route('profile.edit'))->assertOk();

        $page()->assertDontSee(__('messages.backup_export_email_note'))
            ->assertDontSee(__('messages.backup_import_complete'))->assertSee(__('messages.backup_import_complete_sync'));
        config(['mail.default' => 'array']);
        $page()->assertSee(__('messages.backup_export_email_note'))->assertSee(__('messages.backup_import_complete'));
    }

    #[DataProvider('mailersThatSendNothing')]
    public function test_a_copy_of_your_data_is_not_taken_where_its_link_cannot_be_sent(?string $mailer): void
    {
        config(['app.is_testing' => false, 'mail.default' => $mailer]);
        $this->assertFalse(PersonalDataExportService::canDeliver());
    }

    /** @return array<string, array{0: ?string}> */
    public static function mailersThatSendNothing(): array
    {
        return ['written to the log' => ['log'], 'thrown away' => ['array'], 'none named' => [null]];
    }

    public function test_a_rider_is_told_to_come_back_for_the_answer(): void
    {
        [$owner, $role] = $this->schedule(['carpool_enabled' => true]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $driver = $this->createOwner()->fresh();
        $driver->forceFill(['carpool_agreed_at' => now()])->save();
        $owner->forceFill(['carpool_agreed_at' => now()])->save();
        $offer = CarpoolOffer::create(['event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $driver->id, 'direction' => 'to_event', 'city' => 'Springfield', 'total_spots' => 3, 'status' => 'active']);
        $at = ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)];

        $this->actingAs($owner)->post(route('carpool.request_ride', $at + ['offer_hash' => UrlUtils::encodeId($offer->id)]))
            ->assertSessionHas('success', __('messages.carpool_request_sent_no_mail'));

        $board = fn () => $this->actingAs($driver)->get(route('carpool.index', $at))->assertOk();
        $board()->assertSee(__('messages.carpool_cancel_offer_confirm_no_mail'))->assertDontSee(__('messages.carpool_cancel_offer_confirm'));
        config(['mail.default' => 'array']);
        $board()->assertSee(__('messages.carpool_cancel_offer_confirm'));
    }

    public function test_the_graphic_is_not_mailed_and_never_was(): void
    {
        [$owner, $role] = $this->schedule(['plan_type' => 'enterprise', 'graphic_settings' => [
            'enabled' => true, 'frequency' => 'daily', 'send_hour' => 0, 'recipient_emails' => 'desk@harborlane.test',
        ]]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'flyer_image_url' => 'flyer.png']);
        $this->mock(GraphicEmailService::class)->shouldReceive('sendGraphicEmail')->once()->andReturnTrue();
        $page = fn () => $this->actingAs($owner)->get(route('event.generate_graphic', ['subdomain' => $role->subdomain]))->assertOk();

        $this->artisan('app:send-graphic-emails');
        $this->assertNull($role->fresh()->graphic_settings['last_sent_at']);
        $this->actingAs($owner)->postJson(route('event.graphic_test_email', ['subdomain' => $role->subdomain]))
            ->assertStatus(400)->assertJson(['success' => false, 'message' => __('messages.no_mail_nothing_sent')]);
        $page()->assertSee(__('messages.no_mail_until_set_up'))->assertSee(__('messages.no_mail_not_sent_yet'))
            ->assertDontSee(__('messages.graphic_email_test_help'))->assertDontSee(__('messages.graphic_email_never'));

        config(['mail.default' => 'array']);
        $page()->assertDontSee(__('messages.no_mail_until_set_up'))->assertDontSee(__('messages.no_mail_not_sent_yet'))
            ->assertSee(__('messages.graphic_email_test_help'), false);
        $this->artisan('app:send-graphic-emails');
        $this->assertNotNull($role->fresh()->graphic_settings['last_sent_at']);
    }

    public function test_a_repeating_newsletter_names_no_next_send(): void
    {
        [$owner, $role] = $this->schedule(['plan_type' => 'enterprise']);
        $newsletter = $this->newsletter($role, $owner, ['status' => 'scheduled', 'scheduled_at' => now()->addDays(3)]);
        $newsletter->forceFill(['repeat' => ['every' => 'week', 'at' => now()->addDays(3)->format('Y-m-d H:i')]])->save();
        $at = ['role_id' => UrlUtils::encodeId($role->id)];
        $pages = [route('newsletter.index', $at), route('newsletter.edit', $at + ['hash' => UrlUtils::encodeId($newsletter->id)])];

        foreach ($pages as $page) {
            $this->actingAs($owner)->get($page)->assertOk()
                ->assertSee(__('messages.newsletter_status_repeating_week'))->assertSee(__('messages.no_mail_not_sent_yet'));
        }
        config(['mail.default' => 'array']);
        $this->get($pages[0])->assertOk()->assertDontSee(__('messages.no_mail_not_sent_yet'));
        $this->get($pages[1])->assertOk()->assertSee(Str::before(__('messages.newsletter_repeats_notice_week'), ':date'));
    }

    public function test_the_request_forms_promise_no_answer_by_mail(): void
    {
        config(['app.allow_registration' => true]);
        $curator = $this->createCurator($this->createOwner()->fresh(), ['accept_requests' => true, 'require_account' => true]);
        $venue = $this->schedule(['accept_requests' => true, 'require_account' => false, 'event_request_form' => 'booking'])[1];
        $submit = fn () => $this->get(route('event.guest_submit', ['subdomain' => $curator->subdomain]))->assertOk();
        $booking = fn () => $this->get(route('event.booking_request', ['subdomain' => $venue->subdomain]))->assertOk();
        $benefits = __('messages.booking_account_benefits', ['name' => $venue->name]);

        $submit()->assertSee(__('messages.submitted_step_listed'))->assertDontSee(__('messages.submitted_step_email'));
        $booking()->assertDontSee($benefits);
        config(['mail.default' => 'array']);
        $submit()->assertSee(__('messages.submitted_step_email'))->assertDontSee(__('messages.submitted_step_listed'));
        $booking()->assertSee($benefits);
    }

    public function test_the_schedule_form_says_that_its_notifications_wait(): void
    {
        [$owner, $role] = $this->schedule();
        $form = fn () => $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk();

        $form()->assertSee(__('messages.no_mail_until_set_up'));
        config(['mail.default' => 'array']);
        $form()->assertDontSee(__('messages.no_mail_until_set_up'));
    }

    // ---- an address somebody changed ------------------------------------------------------------

    /**
     * A changed address has to be confirmed from a link in a mail. Where no mail comes that link never
     * did, and the account was shut out of every page for good, the admin's own included.
     */
    public function test_an_account_that_changed_its_address_is_not_shut_out(): void
    {
        Notification::fake();
        $owner = $this->schedule()[0];
        $this->changeAddress($owner, 'new-desk@gmail.com');

        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('home'))->assertOk();
        // Nothing waits behind the page that asks for the link, and its button claims nothing.
        $this->get(route('verification.notice'))->assertRedirect(route('home'));
        $this->post(route('verification.send'))->assertSessionHas('error', __('messages.no_mail_nothing_sent'))->assertSessionMissing('status');

        // Nothing was proved, so nothing that waits for the address is handed over.
        $this->assertNull($owner->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_with_mail_the_link_for_a_changed_address_is_sent_and_the_page_names_it(): void
    {
        config(['mail.default' => 'array']);
        Notification::fake();
        $owner = $this->schedule()[0];
        $this->changeAddress($owner, 'new-desk@gmail.com');

        Notification::assertSentToTimes($owner->fresh(), VerifyEmail::class, 1);
        $this->get(route('home'))->assertRedirect();
        $this->get(route('verification.notice'))->assertOk()
            ->assertSee(__('messages.verify_email_open_link', ['email' => '<bdi dir="ltr">new-desk@gmail.com</bdi>']), false)
            ->assertDontSee(__('messages.thanks_for_signing_up'));

        // Whoever runs the site can put a mistyped address right.
        $owner->forceFill(['is_admin' => true])->save();
        $this->actingAs($owner->fresh())->get(route('home'))->assertOk();
    }

    public function test_hosted_still_asks_everybody(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $owner->forceFill(['email_verified_at' => null, 'is_admin' => true])->save();

        $this->actingAs($owner->fresh())->get(route('home'))->assertRedirect();
        $this->get(route('verification.notice'))->assertOk()->assertSee(__('messages.thanks_for_signing_up'));
    }

    private function changeAddress(User $user, string $email): void
    {
        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name, 'email' => $email, 'timezone' => 'America/New_York', 'language_code' => 'en',
        ])->assertSessionHasNoErrors();
        $this->assertSame($email, $user->fresh()->email);
        $this->actingAs($user->fresh());
    }

    /** @return array{0: User, 1: Role} */
    private function schedule(array $attrs = []): array
    {
        $owner = $this->createOwner()->fresh();

        return [$owner, $this->createRole($owner, 'venue', $attrs)];
    }

    private function stub(string $email): User
    {
        $stub = new User(['name' => 'Waiting', 'email' => $email]);
        $stub->password = null;
        $stub->email_verified_at = now();
        $stub->save();

        return $stub;
    }

    private function newsletter(Role $role, User $owner, array $attrs = []): Newsletter
    {
        $fan = User::factory()->create(['is_subscribed' => true, 'email_verified_at' => now()]);
        $role->users()->attach($fan->id, ['level' => 'follower']);

        return Newsletter::create($attrs + [
            'role_id' => $role->id, 'user_id' => $owner->id, 'subject' => 'News', 'status' => 'draft',
            'template' => 'modern', 'blocks' => [], 'type' => 'schedule',
        ]);
    }

    /** @return array{title: string, message: string, link: ?string, command: ?string} */
    private function invite(User $owner, Role $role, string $name, string $email): array
    {
        return $this->actingAs($owner)
            ->post(route('role.store_member', ['subdomain' => $role->subdomain]), ['name' => $name, 'email' => $email, 'level' => 'admin'])
            ->assertRedirect()->assertSessionMissing('message')->assertSessionHas('team_invite')
            ->getSession()->get('team_invite');
    }

    /** @return array{title: string, message: string, link: ?string, command: ?string} */
    private function askAgain(User $owner, Role $role, User $member): array
    {
        return $this->actingAs($owner)
            ->post(route('role.resend_invite', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($member->id)]))
            ->assertSessionHas('team_invite')->getSession()->get('team_invite');
    }

    private function teamTab(Role $role): string
    {
        return route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']);
    }
}
