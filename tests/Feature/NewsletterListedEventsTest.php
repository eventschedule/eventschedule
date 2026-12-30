<?php

namespace Tests\Feature;

use App\Jobs\ProcessScheduledNewsletters;
use App\Models\Event;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\Role;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Whose buyers and waitlist a schedule's newsletter reaches: those of its own events, and of the
 * events it takes part in as a venue or a performer and has accepted. A curator that only lists an
 * event has no part in its sales, here as on the sales pages, whichever door reads the segment.
 */
class NewsletterListedEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const THEIRS = 'theirs@buyers.dev';

    private const OURS = 'ours@buyers.dev';

    private Role $seller;

    private User $owner;

    private Role $curator;

    private Event $listed;

    private int $groupId;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['queue.default' => 'database']);

        $this->seller = $this->createRole($this->createOwner());
        $this->owner = $this->createOwner();
        $this->curator = $this->createRole($this->owner, 'curator');
        $this->groupId = $this->curator->groups()->create(['name' => 'Picks', 'slug' => 'picks'])->id;

        $this->listed = $this->sold($this->seller, self::THEIRS);
        $this->listed->roles()->attach($this->curator->id, ['is_accepted' => true, 'group_id' => $this->groupId]);
        $this->sold($this->curator, self::OURS)->roles()->updateExistingPivot($this->curator->id, ['group_id' => $this->groupId]);
    }

    /** An event of this schedule's, with one buyer and one person waiting, of the same address. */
    private function sold(Role $role, string $email): Event
    {
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $sale = $this->createSale($event, $role, ['name' => 'Buyer', 'email' => $email, 'status' => 'paid'], $this->createTicket($event, ['price' => 20]));
        TicketWaitlist::create([
            'event_id' => $event->id, 'event_date' => $sale->event_date, 'name' => 'Waiting',
            'email' => $email, 'subdomain' => $role->subdomain, 'status' => 'waiting',
        ]);

        return $event;
    }

    private function segment(Role $role, string $type, array $criteria = []): NewsletterSegment
    {
        return NewsletterSegment::create(['role_id' => $role->id, 'name' => $type, 'type' => $type, 'filter_criteria' => $criteria]);
    }

    /** @return list<string> */
    private function reaches(NewsletterSegment $segment): array
    {
        return $segment->resolveRecipients()->pluck('email')->all();
    }

    private function newsletter(NewsletterSegment $segment, array $attrs = []): Newsletter
    {
        return Newsletter::create($attrs + [
            'role_id' => $this->curator->id, 'user_id' => $this->owner->id, 'type' => 'schedule', 'status' => 'draft',
            'subject' => 'Hello', 'template' => 'modern', 'segment_ids' => [$segment->id],
            'blocks' => [['type' => 'text', 'data' => ['content' => 'Hello']]],
        ]);
    }

    private function at(string $route, array $more = []): string
    {
        return route($route, ['role_id' => UrlUtils::encodeId($this->curator->id)] + $more);
    }

    /** Our own buyer is a recipient, and nobody who bought from the schedule whose event is listed. */
    private function assertOnlyOurs(array $newsletterIds, string $by): void
    {
        $emails = NewsletterRecipient::whereIn('newsletter_id', $newsletterIds)->pluck('email')->all();
        $this->assertContains(self::OURS, $emails, "{$by}: our own buyer");
        $this->assertNotContains(self::THEIRS, $emails, "{$by}: a buyer of an event we only list");
    }

    /** @return array<string, array{0: string}> */
    public static function kinds(): array
    {
        return ['ticket buyers' => ['ticket_buyers'], 'waitlist' => ['waitlist'], 'sub-schedule' => ['group']];
    }

    #[DataProvider('kinds')]
    public function test_a_segment_holds_the_curators_own_events_and_not_the_ones_it_lists(string $type): void
    {
        $criteria = $type === 'group' ? ['group_id' => $this->groupId] : [];

        $this->assertSame([self::OURS], $this->reaches($this->segment($this->curator, $type, $criteria)));

        // One saved before, narrowed to an event the curator only lists.
        if ($type !== 'group') {
            $this->assertSame([], $this->reaches($this->segment($this->curator, $type, ['event_id' => $this->listed->id])));
        }
    }

    public function test_a_venue_and_a_performer_reach_the_buyers_of_an_event_they_accepted_and_no_other(): void
    {
        foreach (['venue', 'talent'] as $kind) {
            $partner = $this->createRole($this->createOwner(), $kind);
            foreach (['ticket_buyers', 'waitlist'] as $type) {
                foreach ([[true, [self::THEIRS]], [null, []], [false, []]] as [$answer, $expected]) {
                    $this->listed->roles()->syncWithoutDetaching([$partner->id => ['is_accepted' => $answer]]);
                    $this->assertSame($expected, $this->reaches($this->segment($partner, $type)), "{$kind}, {$type}, ".json_encode($answer));
                }
            }
        }

        $this->assertSame([self::THEIRS], $this->reaches($this->segment($this->seller, 'ticket_buyers')));
    }

    /** A paid sale on an event somebody only lists is no yes to that schedule's mail. */
    public function test_buying_a_ticket_to_a_listed_event_is_no_opt_in_to_the_curator(): void
    {
        $this->assertSame([self::OURS => true], NewsletterSegment::optedInAmong($this->curator, [self::OURS, self::THEIRS]));
        $this->assertSame([self::THEIRS => true], NewsletterSegment::optedInAmong($this->seller, [self::OURS, self::THEIRS]));
    }

    #[DataProvider('kinds')]
    public function test_the_segments_page_and_the_builders_count_name_nobody_from_a_listed_event(string $type): void
    {
        $segment = $this->segment($this->curator, $type, $type === 'group' ? ['group_id' => $this->groupId] : []);
        $this->actingAs($this->owner);

        $page = $this->get($this->at('newsletter.segment.edit', ['hash' => UrlUtils::encodeId($segment->id)]))->assertOk();
        $page->assertSee(self::OURS)->assertDontSee(self::THEIRS);

        // The builder's count: our buyer and the owner, who is always copied in.
        $this->getJson($this->at('newsletter.audience', ['segment_ids' => [$segment->id]]))->assertOk()->assertJsonPath('count', 2);
    }

    public function test_sent_now_sent_as_a_copy_and_its_figures(): void
    {
        $draft = $this->newsletter($this->segment($this->curator, 'ticket_buyers'));
        $this->actingAs($this->owner);

        $this->post($this->at('newsletter.clone', ['hash' => UrlUtils::encodeId($draft->id)]))->assertRedirect();
        $copy = Newsletter::where('role_id', $this->curator->id)->latest('id')->firstOrFail();
        $this->assertNotSame($draft->id, $copy->id);

        foreach (['sent now' => $draft, 'a copy' => $copy] as $by => $newsletter) {
            $this->post($this->at('newsletter.send', ['hash' => UrlUtils::encodeId($newsletter->id)]))->assertRedirect();
            $this->assertOnlyOurs([$newsletter->id], $by);
            $this->get($this->at('newsletter.stats', ['hash' => UrlUtils::encodeId($newsletter->id)]))
                ->assertOk()->assertSee(self::OURS)->assertDontSee(self::THEIRS);
        }
    }

    /** One that was scheduled earlier reads its audience when it goes. */
    public function test_a_scheduled_and_a_repeating_newsletter_already_waiting(): void
    {
        $segment = $this->segment($this->curator, 'ticket_buyers');
        $due = ['status' => 'scheduled', 'scheduled_at' => now()->subMinute()];
        $once = $this->newsletter($segment, $due);
        $weekly = $this->newsletter($segment, $due);
        $weekly->forceFill(['repeat' => ['every' => 'week', 'at' => now()->subMinute()->format('Y-m-d H:i')]])->save();

        app()->call(new ProcessScheduledNewsletters);

        $this->assertOnlyOurs([$once->id], 'scheduled');
        $this->assertOnlyOurs(Newsletter::where('repeat_parent_id', $weekly->id)->pluck('id')->all(), 'repeating');
    }

    public function test_an_ab_test_and_the_rest_of_it(): void
    {
        $a = $this->newsletter($this->segment($this->curator, 'ticket_buyers'));
        $this->actingAs($this->owner);
        $this->post($this->at('newsletter.ab_test', ['hash' => UrlUtils::encodeId($a->id)]), [
            'test_field' => 'subject', 'sample_percentage' => 50, 'winner_criteria' => 'open_rate', 'winner_wait_hours' => 1,
        ])->assertRedirect();
        $this->post($this->at('newsletter.ab_send', ['hash' => UrlUtils::encodeId($a->id)]))->assertRedirect();

        $test = $a->fresh()->abTest;
        $this->assertNotNull($test);
        app(NewsletterService::class)->selectAbTestWinner($test->fresh());

        $this->assertOnlyOurs(Newsletter::where('ab_test_id', $test->id)->pluck('id')->all(), 'A/B test');
    }
}
