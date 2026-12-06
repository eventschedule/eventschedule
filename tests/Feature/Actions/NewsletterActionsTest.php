<?php

namespace Tests\Feature\Actions;

use App\Actions\Newsletters\CancelNewsletterSchedule;
use App\Actions\Newsletters\CancelNewsletterScheduleInput;
use App\Actions\Newsletters\CancelNewsletterScheduleOutcome;
use App\Actions\Newsletters\CloneNewsletter;
use App\Actions\Newsletters\CloneNewsletterInput;
use App\Actions\Newsletters\NewsletterRefused;
use App\Actions\Newsletters\NewsletterScheduled;
use App\Actions\Newsletters\SaveNewsletter;
use App\Actions\Newsletters\SaveNewsletterAsTemplate;
use App\Actions\Newsletters\SaveNewsletterAsTemplateInput;
use App\Actions\Newsletters\SaveNewsletterInput;
use App\Actions\Newsletters\ScheduleNewsletter;
use App\Actions\Newsletters\ScheduleNewsletterInput;
use App\Actions\Newsletters\SendNewsletter;
use App\Actions\Newsletters\SendNewsletterInput;
use App\Actions\Newsletters\TestSendNewsletter;
use App\Actions\Newsletters\TestSendNewsletterInput;
use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\Role;
use App\Models\User;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Newsletters\NewsletterSendGates;
use App\Services\Schedules\ScheduleLimits;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The newsletter Actions both doors share, on their own: what each input switch does (the doors'
 * differences, kept as they are until the owner decides), and that copying a newsletter asks the
 * same queries however many people it went to. The doors' words are held by
 * NewsletterOwnerRoutesCharacterizationTest and AdminNewsletterRoutesCharacterizationTest.
 */
class NewsletterActionsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
    }

    private function newsletter(array $attrs = []): Newsletter
    {
        $newsletter = new Newsletter;
        $newsletter->forceFill($attrs + [
            'role_id' => $this->role->id, 'user_id' => $this->owner->id, 'type' => 'schedule', 'subject' => 'News',
            'template' => 'modern', 'status' => 'sent', 'sent_count' => 4, 'blocks' => [['id' => 'b1', 'type' => 'text', 'data' => ['content' => 'Hi']]],
        ])->save();

        return $newsletter->fresh();
    }

    public function test_a_copy_is_by_whoever_made_it(): void
    {
        $newsletter = $this->newsletter();
        $other = $this->createOwner();

        $given = app(CloneNewsletter::class)->handle(new CloneNewsletterInput($newsletter, authorUserId: $other->id));

        $this->assertSame([$other->id, 'draft', 0], [$given->user_id, $given->status, $given->sent_count]);
        $this->assertSame($this->owner->id, $newsletter->fresh()->user_id);
    }

    public function test_copying_asks_the_same_queries_however_many_people_it_went_to(): void
    {
        $newsletter = $this->newsletter();
        $made = 0;

        $this->assertQueriesDoNotGrow(
            function (int $recipients) use ($newsletter, &$made) {
                for (; $made < $recipients; $made++) {
                    NewsletterRecipient::create(['newsletter_id' => $newsletter->id, 'email' => 'r'.$made.'@gmail.com', 'name' => 'R', 'token' => Str::random(64), 'status' => 'sent']);
                }
            },
            fn () => app(CloneNewsletter::class)->handle(new CloneNewsletterInput($newsletter->fresh(), authorUserId: $this->owner->id)),
            label: 'CloneNewsletter',
        );
    }

    public function test_cancelling_refuses_what_is_not_scheduled_and_clears_a_repeat_only_when_asked(): void
    {
        $draft = $this->newsletter(['status' => 'draft']);
        $refused = app(CancelNewsletterSchedule::class)->handle(new CancelNewsletterScheduleInput($draft, clearRepeat: true));
        $this->assertInstanceOf(NewsletterRefused::class, $refused);
        $this->assertSame(NewsletterRefused::NOT_SCHEDULED, $refused->code);

        $repeat = ['every' => 'week', 'at' => now()->addDay()->format('Y-m-d H:i')];
        $weekly = $this->newsletter(['status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'repeat' => $repeat]);
        $outcome = app(CancelNewsletterSchedule::class)->handle(new CancelNewsletterScheduleInput($weekly, clearRepeat: true));
        $this->assertInstanceOf(CancelNewsletterScheduleOutcome::class, $outcome);
        $this->assertTrue($outcome->wasRepeating);
        $this->assertSame(['draft', null, null], [$weekly->fresh()->status, $weekly->fresh()->scheduled_at, $weekly->fresh()->repeat]);

        $kept = $this->newsletter(['status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'repeat' => $repeat]);
        app(CancelNewsletterSchedule::class)->handle(new CancelNewsletterScheduleInput($kept, clearRepeat: false));
        $this->assertSame('draft', $kept->fresh()->status);
        $this->assertEquals($repeat, $kept->fresh()->repeat);
    }

    private function saveInput(?Newsletter $newsletter, ?Role $role, string $subject, array $blocks, bool $doorRules): SaveNewsletterInput
    {
        return new SaveNewsletterInput(
            newsletter: $newsletter, role: $role, authorUserId: $this->owner->id, subject: $subject, blocks: $blocks,
            template: 'modern', styleSettings: Newsletter::defaultStyleSettings(), segmentIds: null,
            listsEvents: $doorRules, resetsApprovalOnChange: $doorRules,
        );
    }

    public function test_a_save_lists_its_events_only_when_asked(): void
    {
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $blocks = [['id' => 'e1', 'type' => 'events', 'data' => ['useAllEvents' => false, 'eventIds' => [$event->id]]]];

        $schedules = app(SaveNewsletter::class)->handle($this->saveInput(null, $this->role, 'Ours', $blocks, true));
        $platform = app(SaveNewsletter::class)->handle($this->saveInput(null, null, 'Everyone', $blocks, false));

        $this->assertSame([$event->id, 'schedule', 'draft'], [$schedules->fresh()->event_ids[0], $schedules->type, $schedules->status]);
        $this->assertSame([null, 'admin', null], [$platform->fresh()->event_ids, $platform->type, $platform->role_id]);
    }

    public function test_an_approval_survives_a_save_only_while_what_was_approved_stands_and_only_when_asked(): void
    {
        $blocks = [['id' => 'b1', 'type' => 'text', 'data' => ['content' => 'Hi']]];
        $approved = $this->newsletter(['status' => 'draft', 'subject' => 'Approved', 'blocks' => $blocks, 'approved_at' => now()]);

        app(SaveNewsletter::class)->handle($this->saveInput($approved, $this->role, 'Approved', $blocks, true));
        $this->assertNotNull($approved->fresh()->approved_at);

        app(SaveNewsletter::class)->handle($this->saveInput($approved->fresh(), $this->role, 'Changed', $blocks, true));
        $this->assertNull($approved->fresh()->approved_at);

        $kept = $this->newsletter(['status' => 'draft', 'subject' => 'Kept', 'blocks' => $blocks, 'approved_at' => now()]);
        app(SaveNewsletter::class)->handle($this->saveInput($kept, $this->role, 'Changed', $blocks, false));
        $this->assertNotNull($kept->fresh()->approved_at);
        $this->assertSame('Changed', $kept->fresh()->subject);
    }

    public function test_a_template_takes_the_design_and_leaves_the_preview_text(): void
    {
        $newsletter = $this->newsletter(['style_settings' => ['backgroundColor' => '#123456', 'previewText' => 'One mail only']]);

        $template = app(SaveNewsletterAsTemplate::class)->handle(new SaveNewsletterAsTemplateInput($newsletter, roleId: $this->role->id, userId: $this->owner->id, name: 'Design'));

        $this->assertSame([$this->role->id, 'Design', 'modern'], [$template->role_id, $template->name, $template->template]);
        $this->assertSame('', $template->style_settings['previewText']);
        $this->assertSame('#123456', $template->style_settings['backgroundColor']);
    }

    /** AudienceMailGuard runs on hosted outside the test switch, as NewsletterAntiAbuseTest sets it. */
    private function pauseTheOwner(): void
    {
        config(['app.hosted' => true, 'app.is_testing' => false]);
        AudienceMailGuard::pause($this->owner, AudienceMailGuard::REASON_ADMIN, $this->createOwner(true));
    }

    private function scheduleInput(Newsletter $newsletter, ?Role $role, array $typed, array $checks, bool $offersRepeat): ScheduleNewsletterInput
    {
        return new ScheduleNewsletterInput($newsletter, $role, $this->owner->fresh(), $typed, singleSendZone: 'UTC', checks: $checks, offersRepeat: $offersRepeat);
    }

    public function test_the_order_a_door_names_decides_which_refusal_is_said(): void
    {
        $this->pauseTheOwner();
        $sent = $this->newsletter(['status' => 'sent']);
        $gates = app(NewsletterSendGates::class);

        $this->assertSame(NewsletterRefused::MAIL_PAUSED, $gates->refusal([NewsletterSendGates::MAIL_PAUSED, NewsletterSendGates::STATUS], $sent, $this->role, $this->owner->fresh())->code);
        $this->assertSame(NewsletterRefused::ALREADY_SENT, $gates->refusal(NewsletterSendGates::SEND_ORDER, $sent, $this->role, $this->owner->fresh())->code);
        $this->assertSame(NewsletterRefused::ALREADY_SENT, $gates->refusal(NewsletterSendGates::PLATFORM_ORDER, $sent, null, $this->owner->fresh())->code);

        // The platform's order asks the status alone: a paused schedule's draft passes it.
        $draft = $this->newsletter(['status' => 'draft']);
        $this->assertNull($gates->refusal(NewsletterSendGates::PLATFORM_ORDER, $draft, $this->role, $this->owner->fresh()));

        // Both Actions ask the order they are given.
        $this->assertSame(NewsletterRefused::ALREADY_SENT, app(ScheduleNewsletter::class)->handle($this->scheduleInput($sent, $this->role, [], NewsletterSendGates::SEND_ORDER, true))->code);
        $this->assertSame(NewsletterRefused::MAIL_PAUSED, app(ScheduleNewsletter::class)->handle($this->scheduleInput($sent, $this->role, [], [NewsletterSendGates::MAIL_PAUSED], true))->code);
        $this->assertSame(NewsletterRefused::ALREADY_SENT, app(SendNewsletter::class)->handle(new SendNewsletterInput($sent, $this->role, $this->owner->fresh(), NewsletterSendGates::SEND_ORDER))->code);
    }

    public function test_a_schedule_writes_a_repeat_only_where_one_is_offered(): void
    {
        $at = now()->addDays(2)->format('Y-m-d H:i');
        $owners = $this->newsletter(['status' => 'draft']);
        $platform = $this->newsletter(['status' => 'draft', 'role_id' => null, 'type' => 'admin']);

        $weekly = app(ScheduleNewsletter::class)->handle($this->scheduleInput($owners, $this->role, ['scheduled_at' => $at, 'repeat' => 'week'], NewsletterSendGates::SEND_ORDER, true));
        $once = app(ScheduleNewsletter::class)->handle($this->scheduleInput($platform, null, ['scheduled_at' => $at, 'repeat' => 'week'], NewsletterSendGates::PLATFORM_ORDER, false));

        $this->assertInstanceOf(NewsletterScheduled::class, $weekly);
        $this->assertSame('week', $weekly->every);
        $this->assertEquals(['every' => 'week', 'at' => $at], $owners->fresh()->repeat);
        $this->assertNull($once->every);
        $this->assertSame(['scheduled', null], [$platform->fresh()->status, $platform->fresh()->repeat]);

        // Turning a repeat off writes it away; a time gone by is refused, and nothing is written.
        app(ScheduleNewsletter::class)->handle($this->scheduleInput($owners->fresh(), $this->role, ['scheduled_at' => $at], NewsletterSendGates::SEND_ORDER, true));
        $this->assertNull($owners->fresh()->repeat);
        $past = $this->newsletter(['status' => 'draft']);
        $refused = app(ScheduleNewsletter::class)->handle($this->scheduleInput($past, $this->role, ['scheduled_at' => now()->subHour()->format('Y-m-d H:i')], NewsletterSendGates::SEND_ORDER, true));
        $this->assertSame(NewsletterRefused::IN_PAST, $refused->code);
        $this->assertSame('draft', $past->fresh()->status);
    }

    public function test_scheduling_asks_the_same_queries_however_many_people_it_goes_to(): void
    {
        $made = 0;

        $this->assertQueriesDoNotGrow(
            function (int $followers) use (&$made) {
                for (; $made < $followers; $made++) {
                    $this->followRole($this->createOwner(), $this->role);
                }
            },
            fn () => app(ScheduleNewsletter::class)->handle($this->scheduleInput(
                $this->newsletter(['status' => 'draft']), $this->role->fresh(),
                ['scheduled_at' => now()->addDays(2)->format('Y-m-d H:i'), 'repeat' => 'month'],
                NewsletterSendGates::SEND_ORDER, true,
            )),
            label: 'ScheduleNewsletter',
        );
    }

    public function test_a_test_send_finds_its_newsletter_where_its_door_did_and_goes_where_it_is_told(): void
    {
        Mail::fake();
        $draft = $this->newsletter(['status' => 'draft']);
        $input = fn (mixed $id, bool $first, bool $toSchedule = false, bool $gates = true) => new TestSendNewsletterInput(
            $id, $this->role->fresh(), $this->owner->fresh(), toSchedule: $toSchedule, rateKey: 'test-'.Str::random(8),
            asksAudienceGates: $gates, findsNewsletterFirst: $first,
        );

        $toSchedule = app(TestSendNewsletter::class)->handle($input($draft->id, false, toSchedule: true));
        $this->assertSame($this->role->email, $toSchedule);
        $this->assertNull(NewsletterRecipient::where('newsletter_id', $draft->id)->sole()->user_id);

        $this->pauseTheOwner();
        $this->assertSame(NewsletterRefused::MAIL_PAUSED, app(TestSendNewsletter::class)->handle($input(999999, false))->code);
        $this->assertSame($this->owner->email, app(TestSendNewsletter::class)->handle($input($draft->id, false, gates: false)));

        $this->expectException(ModelNotFoundException::class);
        app(TestSendNewsletter::class)->handle($input(999999, true));
    }

    public function test_both_orders_refuse_a_plan_whose_newsletters_are_used_up_with_the_figures(): void
    {
        config(['app.hosted' => true]);
        $this->newsletter(['status' => 'sent', 'sent_at' => now(), 'sent_count' => 1000000]);
        $draft = $this->newsletter(['status' => 'draft']);
        $gates = app(NewsletterSendGates::class);

        foreach ([NewsletterSendGates::SEND_ORDER, array_reverse(NewsletterSendGates::SEND_ORDER)] as $order) {
            $refused = $gates->refusal($order, $draft, $this->role->fresh(), $this->owner->fresh());
            $this->assertSame(NewsletterRefused::PLAN_LIMIT, $refused?->code);
            $this->assertSame(['used' => 1000000, 'limit' => (new ScheduleLimits($this->role->fresh()))->newsletterLimit()], $refused->params);
        }
        $this->assertNull($gates->refusal(NewsletterSendGates::PLATFORM_ORDER, $draft, null, $this->owner->fresh()));
    }

    public function test_send_now_asks_for_verification_itself_before_anything_is_sent(): void
    {
        // NewsletterService::send() asks the same gate again and is worded the same, so only
        // the Action can tell that Send now refused before sending.
        config(['app.hosted' => true, 'app.is_testing' => false, 'usage.audience_mail_unverified_max_recipients' => 1]);
        foreach (range(1, 3) as $i) {
            $this->followRole($this->createOwner(), $this->role);
        }
        $draft = $this->newsletter(['status' => 'draft']);

        $refused = app(SendNewsletter::class)->handle(new SendNewsletterInput($draft, $this->role->fresh(), $this->owner->fresh(), NewsletterSendGates::SEND_ORDER));

        $this->assertInstanceOf(NewsletterRefused::class, $refused);
        $this->assertSame(NewsletterRefused::NEEDS_VERIFICATION, $refused->code);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_a_schedule_refuses_a_repeat_of_an_ab_test_and_validates_what_was_typed(): void
    {
        $at = now()->addDays(2)->format('Y-m-d H:i');
        $test = new NewsletterAbTest;
        $test->forceFill(['role_id' => $this->role->id, 'name' => 'Subjects', 'test_field' => 'subject', 'status' => 'completed'])->save();
        $variant = $this->newsletter(['status' => 'draft', 'ab_test_id' => $test->id]);

        $refused = app(ScheduleNewsletter::class)->handle($this->scheduleInput($variant, $this->role, ['scheduled_at' => $at, 'repeat' => 'week'], [], true));
        $this->assertSame(NewsletterRefused::REPEAT_AB_TEST, $refused->code);
        $this->assertSame('draft', $variant->fresh()->status);

        foreach ([[], ['scheduled_at' => 'not a date'], ['scheduled_at' => $at, 'repeat' => 'fortnight']] as $typed) {
            try {
                app(ScheduleNewsletter::class)->handle($this->scheduleInput($this->newsletter(['status' => 'draft']), $this->role, $typed, [], true));
                $this->fail('accepted '.json_encode($typed));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_a_test_send_asks_for_verification_on_the_owners_door_only(): void
    {
        Mail::fake();
        config(['app.hosted' => true, 'app.is_testing' => false, 'usage.audience_mail_unverified_max_recipients' => 0]);
        $draft = $this->newsletter(['status' => 'draft']);
        $input = fn (bool $gates) => new TestSendNewsletterInput(
            $draft->id, $this->role->fresh(), $this->owner->fresh(), toSchedule: false, rateKey: 'test-'.Str::random(8),
            asksAudienceGates: $gates, findsNewsletterFirst: false,
        );

        $this->assertSame(NewsletterRefused::NEEDS_VERIFICATION, app(TestSendNewsletter::class)->handle($input(true))->code);
        $this->assertSame($this->owner->email, app(TestSendNewsletter::class)->handle($input(false)));
    }
}
