<?php

namespace Tests\Feature\Characterization;

use App\Models\Newsletter;
use App\Models\NewsletterClick;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\NewsletterTemplate;
use App\Models\NewsletterUnsubscribe;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the newsletter pages are given to draw, on both doors: the builder new and open, the stats
 * page and a segment's edit page (App\View\Newsletters, docs/REFACTOR_PLAN.md's newsletter
 * domain). Written before those reads moved out of the controllers, when 19 of 21 breaks planted
 * in them reached no test: the pages rendered, and nothing asked what they were given.
 */
class NewsletterPagesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue');
        $this->admin = $this->createOwner(true);
    }

    private function asAdmin()
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->admin);
    }

    private function newsletter(array $attrs = []): Newsletter
    {
        return Newsletter::create($attrs + [
            'role_id' => $this->role->id, 'user_id' => $this->owner->id, 'type' => 'schedule', 'subject' => 'News',
            'template' => 'modern', 'status' => 'draft',
            'blocks' => [['id' => 'b1', 'type' => 'text', 'data' => ['content' => '<p>Hello</p>']]],
        ]);
    }

    private function p(array $more = []): array
    {
        return $more + ['role_id' => UrlUtils::encodeId($this->role->id)];
    }

    private function template(?Role $role, string $design, string $mark): NewsletterTemplate
    {
        return NewsletterTemplate::create([
            'role_id' => $role?->id, 'user_id' => $role ? $this->owner->id : $this->admin->id, 'name' => $mark,
            'template' => $design, 'blocks' => [['id' => 't-'.$mark, 'type' => 'text', 'data' => ['content' => $mark]]],
        ]);
    }

    private function manualSegment(?Role $role, array $emails): NewsletterSegment
    {
        $segment = NewsletterSegment::create(['role_id' => $role?->id, 'name' => 'Picked '.Str::random(4), 'type' => 'manual']);
        foreach ($emails as $i => [$email, $name]) {
            NewsletterSegmentUser::create(['newsletter_segment_id' => $segment->id, 'email' => $email, 'name' => $name, 'created_at' => now()->subDays(10 - $i)]);
        }

        return $segment;
    }

    public function test_the_owners_new_builder_starts_from_the_last_newsletter_and_offers_its_own_segments_and_templates(): void
    {
        $this->createEvent($this->role, ['name' => 'Open Mic', 'creator_role_id' => $this->role->id]);
        $this->manualSegment($this->role, [['a@gmail.com', 'A'], ['b@gmail.com', 'B']]);
        $this->manualSegment(null, [['p@gmail.com', 'P']]);
        $this->newsletter(['template' => 'classic', 'segment_ids' => [7], 'created_at' => now()->subDay()]);
        $this->newsletter(['template' => 'bold', 'status' => 'cancelled']);
        $own = $this->template($this->role, 'minimal', 'OWN-MARK');
        $platform = $this->template(null, 'compact', 'PLATFORM-MARK');

        $view = $this->actingAs($this->owner)->get(route('newsletter.create', $this->p()))->assertOk();
        $this->assertSame([2], $view->viewData('segments')->pluck('recipient_count')->all());
        $this->assertSame(['Open Mic'], array_column($view->viewData('events'), 'name'));
        $this->assertSame('classic', $view->viewData('defaultTemplate'));
        $this->assertSame([7], $view->viewData('defaultSegmentIds'));
        $this->assertSame(['OWN-MARK'], $view->viewData('savedTemplates')->pluck('name')->all());

        $fromOwn = $this->actingAs($this->owner)->get(route('newsletter.create', $this->p(['template_id' => UrlUtils::encodeId($own->id)])));
        $this->assertSame(['minimal', 'OWN-MARK'], [$fromOwn->viewData('defaultTemplate'), $fromOwn->viewData('defaultBlocks')[0]['data']['content']]);

        $fromOther = $this->actingAs($this->owner)->get(route('newsletter.create', $this->p(['template_id' => UrlUtils::encodeId($platform->id)])));
        $this->assertSame('classic', $fromOther->viewData('defaultTemplate'));
    }

    public function test_the_owners_open_builder_offers_the_events_and_counted_segments(): void
    {
        $this->createEvent($this->role, ['name' => 'Open Mic', 'creator_role_id' => $this->role->id]);
        $this->manualSegment($this->role, [['a@gmail.com', 'A']]);
        $newsletter = $this->newsletter();

        $view = $this->actingAs($this->owner)->get(route('newsletter.edit', $this->p(['hash' => UrlUtils::encodeId($newsletter->id)])))->assertOk();

        $this->assertSame(['Open Mic'], array_column($view->viewData('events'), 'name'));
        $this->assertSame([1], $view->viewData('segments')->pluck('recipient_count')->all());
        $this->assertTrue($view->viewData('newsletter')->is($newsletter));
    }

    public function test_the_platform_builder_offers_only_the_platforms_segments_and_templates(): void
    {
        $this->manualSegment($this->role, [['a@gmail.com', 'A']]);
        $this->manualSegment(null, [['p@gmail.com', 'P'], ['q@gmail.com', 'Q'], ['r@gmail.com', 'R']]);
        $own = $this->template($this->role, 'minimal', 'OWN-MARK');
        $platform = $this->template(null, 'compact', 'PLATFORM-MARK');

        $view = $this->asAdmin()->get(route('admin.newsletters.create'))->assertOk();
        $this->assertSame([3], $view->viewData('segments')->pluck('recipient_count')->all());
        $this->assertSame(['PLATFORM-MARK'], $view->viewData('savedTemplates')->pluck('name')->all());
        $this->assertSame('modern', $view->viewData('defaultTemplate'));

        $fromPlatform = $this->asAdmin()->get(route('admin.newsletters.create', ['template_id' => UrlUtils::encodeId($platform->id)]));
        $this->assertSame(['compact', 'PLATFORM-MARK'], [$fromPlatform->viewData('defaultTemplate'), $fromPlatform->viewData('defaultBlocks')[0]['data']['content']]);
        $fromSchedule = $this->asAdmin()->get(route('admin.newsletters.create', ['template_id' => UrlUtils::encodeId($own->id)]));
        $this->assertSame('modern', $fromSchedule->viewData('defaultTemplate'));

        $open = Newsletter::create(['role_id' => null, 'user_id' => $this->admin->id, 'type' => 'admin', 'subject' => 'P', 'template' => 'modern', 'status' => 'draft', 'blocks' => []]);
        $edit = $this->asAdmin()->get(route('admin.newsletters.edit', ['hash' => UrlUtils::encodeId($open->id)]))->assertOk();
        $this->assertSame([3], $edit->viewData('segments')->pluck('recipient_count')->all());
    }

    private function recipient(Newsletter $newsletter, string $email, string $status, ?string $openedHoursAgo = null): NewsletterRecipient
    {
        return NewsletterRecipient::create([
            'newsletter_id' => $newsletter->id, 'email' => $email, 'name' => strtoupper($email[0]), 'token' => Str::random(64),
            'status' => $status, 'opened_at' => $openedHoursAgo === null ? null : now()->subHours((int) $openedHoursAgo),
        ]);
    }

    public function test_stats_sort_as_asked_leave_test_sends_out_and_count_only_this_newsletter(): void
    {
        $sent = $this->newsletter(['status' => 'sent', 'sent_at' => now()->subDay(), 'sent_count' => 3]);
        $other = $this->newsletter(['status' => 'sent', 'sent_at' => now()->subDay()]);
        $c = $this->recipient($sent, 'c@gmail.com', 'sent', '1');
        $this->recipient($sent, 'a@gmail.com', 'sent', '5');
        $this->recipient($sent, 'b@gmail.com', 'sent');
        $this->recipient($sent, 'test@gmail.com', 'test', '2');
        NewsletterClick::create(['newsletter_recipient_id' => $c->id, 'url' => 'https://mine.example.com', 'clicked_at' => now()]);
        NewsletterClick::create(['newsletter_recipient_id' => $this->recipient($other, 'z@gmail.com', 'sent')->id, 'url' => 'https://other.example.com', 'clicked_at' => now()]);
        NewsletterUnsubscribe::create(['role_id' => $this->role->id, 'email' => 'a@gmail.com', 'newsletter_id' => $sent->id, 'unsubscribed_at' => now()]);
        $params = $this->p(['hash' => UrlUtils::encodeId($sent->id)]);

        $byEmail = $this->actingAs($this->owner)->get(route('newsletter.stats', $params + ['sort_by' => 'email', 'sort_dir' => 'ASC']))->assertOk();
        $this->assertSame(['a@gmail.com', 'b@gmail.com', 'c@gmail.com'], collect($byEmail->viewData('recipients')->items())->pluck('email')->all());
        $this->assertSame(['email', 'asc'], [$byEmail->viewData('sortBy'), $byEmail->viewData('sortDir')]);
        $this->assertSame(['https://mine.example.com'], $byEmail->viewData('topLinks')->pluck('url')->all());
        $this->assertSame(1, $byEmail->viewData('unsubscribeCount'));
        $this->assertSame(2, (int) $byEmail->viewData('openTimeline')->sum('count'));

        $unknown = $this->actingAs($this->owner)->get(route('newsletter.stats', $params + ['sort_by' => 'token', 'sort_dir' => 'sideways']));
        $this->assertSame(['opened_at', 'desc'], [$unknown->viewData('sortBy'), $unknown->viewData('sortDir')]);
        $this->assertSame('c@gmail.com', $unknown->viewData('recipients')->items()[0]->email);

        $platform = Newsletter::create(['role_id' => null, 'user_id' => $this->admin->id, 'type' => 'admin', 'subject' => 'P', 'template' => 'modern', 'status' => 'sent', 'blocks' => []]);
        $this->recipient($platform, 'y@gmail.com', 'sent', '3');
        $this->recipient($platform, 'x@gmail.com', 'sent', '1');
        $this->recipient($platform, 'w@gmail.com', 'test', '1');
        $admin = $this->asAdmin()->get(route('admin.newsletters.stats', ['hash' => UrlUtils::encodeId($platform->id), 'sort_by' => 'email', 'sort_dir' => 'asc']))->assertOk();
        $this->assertSame(['x@gmail.com', 'y@gmail.com'], collect($admin->viewData('recipients')->items())->pluck('email')->all());
        $this->assertSame([], $admin->viewData('topLinks')->pluck('url')->all());
    }

    public function test_a_manual_segment_lists_its_people_sorted_as_asked(): void
    {
        $segment = $this->manualSegment($this->role, [['b@gmail.com', 'Zed'], ['a@gmail.com', 'Amy'], ['c@gmail.com', 'Mo']]);
        $params = $this->p(['hash' => UrlUtils::encodeId($segment->id)]);

        $byName = $this->actingAs($this->owner)->get(route('newsletter.segment.edit', $params + ['sort_by' => 'name', 'sort_dir' => 'asc']))->assertOk();
        $this->assertSame(['Amy', 'Mo', 'Zed'], collect($byName->viewData('subscribers')->items())->pluck('name')->all());
        $this->assertSame(3, $byName->viewData('recipientCount'));

        $unknown = $this->actingAs($this->owner)->get(route('newsletter.segment.edit', $params + ['sort_by' => 'token']));
        $this->assertSame(['created_at', 'desc'], [$unknown->viewData('sortBy'), $unknown->viewData('sortDir')]);
        $this->assertSame(['Mo', 'Amy', 'Zed'], collect($unknown->viewData('subscribers')->items())->pluck('name')->all());

        $platform = $this->manualSegment(null, [['p@gmail.com', 'Pat'], ['q@gmail.com', 'Quin']]);
        $admin = $this->asAdmin()->get(route('admin.newsletters.segment.edit', ['hash' => UrlUtils::encodeId($platform->id)]))->assertOk();
        $this->assertSame(['Quin', 'Pat'], collect($admin->viewData('subscribers')->items())->pluck('name')->all());
        $this->assertSame(2, $admin->viewData('recipientCount'));

        $rule = NewsletterSegment::create(['role_id' => null, 'name' => 'Admins', 'type' => 'admins']);
        $admins = $this->asAdmin()->get(route('admin.newsletters.segment.edit', ['hash' => UrlUtils::encodeId($rule->id)]))->assertOk();
        $this->assertSame(User::where('is_admin', true)->count(), $admins->viewData('recipientCount'));
    }

    public function test_a_buyers_segment_offers_the_published_events_and_keeps_the_one_it_is_narrowed_to(): void
    {
        $listed = $this->createEvent($this->role, ['name' => 'Listed Night', 'creator_role_id' => $this->role->id]);
        $draft = $this->createEvent($this->role, ['name' => 'Draft Night', 'creator_role_id' => $this->role->id, 'is_draft' => true]);
        $segment = NewsletterSegment::create(['role_id' => $this->role->id, 'name' => 'Buyers', 'type' => 'ticket_buyers', 'filter_criteria' => ['event_id' => $draft->id]]);

        $view = $this->actingAs($this->owner)->get(route('newsletter.segment.edit', $this->p(['hash' => UrlUtils::encodeId($segment->id)])))->assertOk();

        $this->assertSame([$draft->id, $listed->id], array_column($view->viewData('filterEvents'), 'id'));
        $this->assertSame('Draft Night', $view->viewData('filterEvents')[0]['name']);

        $this->createGroup($this->role, ['name' => 'Main room']);
        $groupSegment = NewsletterSegment::create(['role_id' => $this->role->id, 'name' => 'Room', 'type' => 'group']);
        $groups = $this->actingAs($this->owner)->get(route('newsletter.segment.edit', $this->p(['hash' => UrlUtils::encodeId($groupSegment->id)])))->assertOk();
        $this->assertSame(['Main room'], $groups->viewData('groups')->pluck('name')->all());
    }
}
