<?php

namespace Tests\Feature\Actions;

use App\Actions\Newsletters\CancelNewsletterSchedule;
use App\Actions\Newsletters\CancelNewsletterScheduleInput;
use App\Actions\Newsletters\CancelNewsletterScheduleOutcome;
use App\Actions\Newsletters\CloneNewsletter;
use App\Actions\Newsletters\CloneNewsletterInput;
use App\Actions\Newsletters\NewsletterRefused;
use App\Actions\Newsletters\SaveNewsletter;
use App\Actions\Newsletters\SaveNewsletterAsTemplate;
use App\Actions\Newsletters\SaveNewsletterAsTemplateInput;
use App\Actions\Newsletters\SaveNewsletterInput;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_a_copy_keeps_its_author_or_takes_the_one_given(): void
    {
        $newsletter = $this->newsletter();
        $other = $this->createOwner();

        $kept = app(CloneNewsletter::class)->handle(new CloneNewsletterInput($newsletter, authorUserId: null));
        $given = app(CloneNewsletter::class)->handle(new CloneNewsletterInput($newsletter, authorUserId: $other->id));

        $this->assertSame([$this->owner->id, 'draft', 0], [$kept->user_id, $kept->status, $kept->sent_count]);
        $this->assertSame($other->id, $given->user_id);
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
            fn () => app(CloneNewsletter::class)->handle(new CloneNewsletterInput($newsletter->fresh(), authorUserId: null)),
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
}
