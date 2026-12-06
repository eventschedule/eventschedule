<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\View\Sales\FeedbackTab;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Feedback tab of /sales (App\View\Sales\FeedbackTab), held before its load() is cut into steps
 * (lane 14k): the answers and their order, the averages, the requests still to go out and when, the
 * ones waiting for an answer, and the sales that will never be asked, each over sales on both sides
 * of its rule. SalesTabsCharacterizationTest holds the tab through the page.
 */
class FeedbackTabCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private int $buyers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        // A selfhost install with a mail server: the tab lists what its hourly run would send.
        config(['app.hosted' => false, 'mail.default' => 'smtp']);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['name' => 'Mine', 'feedback_enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** An event that ended yesterday at 14:00 UTC unless told, two hours long. */
    private function event(string $name, ?Role $role = null, array $attrs = []): Event
    {
        $role ??= $this->role;

        return $this->createEvent($role, $attrs + ['name' => $name, 'creator_role_id' => $role->id, 'starts_at' => '2026-12-01 12:00:00']);
    }

    private function sale(Event $event, array $attrs = [], ?Role $role = null): Sale
    {
        return $this->createSale($event, $role ?? $this->role, $attrs + ['email' => 'buyer'.(++$this->buyers).'@gmail.com']);
    }

    /** A sale whose buyer answered. */
    private function answered(Event $event, int $rating, array $sale = [], int $daysAgo = 1): EventFeedback
    {
        $sale = $this->sale($event, $sale + ['feedback_sent_at' => now()->subDays(3)]);
        $feedback = new EventFeedback(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => $rating, 'comment' => $sale->name]);
        $feedback->created_at = now()->subDays($daysAgo);
        $feedback->save();

        return $feedback;
    }

    private function load(string $sortBy = 'created_at', string $sortDir = 'desc'): array
    {
        return (new FeedbackTab)->load($this->owner->fresh(), $sortBy, $sortDir);
    }

    /** The requests to go out, as [event, date, when (UTC), how many, the buyers listed]. */
    private function pending(array $tab): array
    {
        return $tab['pendingGroups']->map(fn ($group) => [$group->event_name, $group->event_date,
            $group->estimated_send_at->copy()->utc()->format('Y-m-d H:i'), $group->count, $group->sales->count()])->all();
    }

    public function test_the_page_is_given_exactly_these_names(): void
    {
        $tab = $this->load();

        $this->assertSame(['feedbacks', 'feedbackCount', 'averageRating', 'responseRate', 'sortBy', 'sortDir', 'pendingGroups', 'pendingCount',
            'readyToSendCount', 'nextSendAt', 'awaitingSales', 'awaitingCount', 'excludedCount'], array_keys($tab));
        $this->assertSame([0, null, 0, 'created_at', 'desc', [], 0, 0, null, 0, 0], [(int) $tab['feedbackCount'], $tab['averageRating'], $tab['responseRate'],
            $tab['sortBy'], $tab['sortDir'], $tab['pendingGroups']->all(), $tab['pendingCount'], $tab['readyToSendCount'], $tab['nextSendAt'],
            $tab['awaitingCount'], $tab['excludedCount']]);
    }

    public function test_the_answers_and_their_order(): void
    {
        $apple = $this->event('Apple');
        $pear = $this->event('Pear', null, ['starts_at' => '2026-11-20 12:00:00']);
        $this->answered($apple, 2, ['name' => 'Cid'], 1);
        $this->answered($pear, 5, ['name' => 'Ann'], 3);
        $this->answered($pear, 4, ['name' => 'Bob', 'event_date' => '2026-11-10'], 2);
        $this->answered($apple, 1, ['name' => 'Deleted', 'is_deleted' => true]);
        $stranger = $this->createRole($this->createOwner());
        $this->answered($this->event('Elsewhere', $stranger), 1, ['name' => 'Stranger']);

        foreach ([
            'rating' => ['Cid', 'Bob', 'Ann'], 'created_at' => ['Ann', 'Bob', 'Cid'], 'event_date' => ['Bob', 'Ann', 'Cid'],
            'attendee_name' => ['Ann', 'Bob', 'Cid'],
        ] as $by => $asc) {
            $this->assertSame($asc, $this->load($by, 'asc')['feedbacks']->pluck('comment')->all(), $by);
            $tab = $this->load($by, 'desc');
            $this->assertSame(array_reverse($asc), $tab['feedbacks']->pluck('comment')->all(), $by.' desc');
            $this->assertSame([$by, 'desc'], [$tab['sortBy'], $tab['sortDir']]);
        }
        $this->assertSame('Cid', $this->load('event_name', 'asc')['feedbacks']->first()->comment);
        $this->assertSame('Cid', $this->load('event_name', 'desc')['feedbacks']->last()->comment);

        // A column that is not one of these is read as the date of the answer.
        $tab = $this->load('comment', 'asc');
        $this->assertSame('created_at', $tab['sortBy']);
        $this->assertSame(['Ann', 'Bob', 'Cid'], $tab['feedbacks']->pluck('comment')->all());
        $this->assertTrue($tab['feedbacks']->first()->relationLoaded('event') && $tab['feedbacks']->first()->relationLoaded('sale'));
        $this->assertSame([50, 'feedback_page', 3], [$tab['feedbacks']->perPage(), $tab['feedbacks']->getPageName(), $tab['feedbacks']->total()]);

        request()->query->set('tab', 'feedback');
        $this->assertStringContainsString('tab=feedback&feedback_page=2', $this->load()['feedbacks']->url(2));
    }

    public function test_the_average_and_how_many_answered(): void
    {
        $event = $this->event('Night');
        $this->answered($event, 5);
        $this->answered($event, 4);
        $this->answered($event, 4);
        // Listed, but the sale is no longer a sale; a deleted one is in neither.
        $this->answered($event, 1, ['status' => 'refunded']);
        $this->answered($event, 1, ['is_deleted' => true]);
        // Asked and silent, and answered without being asked: both count among the people asked.
        $this->sale($event, ['feedback_sent_at' => now()->subDay()]);
        $this->answered($event, 5, ['feedback_sent_at' => null]);
        // Not asked yet, switched off (the year 2000), unpaid, deleted, somebody else's.
        $this->sale($event);
        $this->sale($event, ['feedback_sent_at' => '2000-01-01 00:00:00']);
        $this->sale($event, ['feedback_sent_at' => now()->subDay(), 'status' => 'unpaid']);
        $this->sale($event, ['feedback_sent_at' => now()->subDay(), 'is_deleted' => true]);
        $stranger = $this->createRole($this->createOwner());
        $this->sale($theirs = $this->event('Elsewhere', $stranger), ['feedback_sent_at' => now()->subDay()], $stranger);
        $this->answered($theirs, 1);

        $tab = $this->load();

        $this->assertSame(5, $tab['feedbacks']->total());
        $this->assertSame([4, 4.5, 80.0], [(int) $tab['feedbackCount'], $tab['averageRating'], (float) $tab['responseRate']]);
    }

    public function test_the_requests_still_to_go_out(): void
    {
        // Two buyers of one night, one of another date of it.
        $night = $this->event('Night');
        $this->sale($night);
        $this->sale($night);
        $late = $this->createRole($this->owner, 'venue', ['name' => 'Late', 'feedback_enabled' => true, 'feedback_delay_hours' => 48]);
        // Two days after it ended at 14:30, at the next full hour: the run is hourly.
        $this->sale($this->event('Half past', $late, ['starts_at' => '2026-12-01 12:30:00']), [], $late);
        $seconds = $this->createRole($this->owner, 'venue', ['name' => 'Seconds', 'feedback_enabled' => true, 'feedback_delay_hours' => 1]);
        $this->sale($this->event('Seconds', $seconds, ['starts_at' => '2026-12-02 09:00:20']), [], $seconds);
        // Its own yes over a schedule that says no, and one that has no say of its own.
        $quiet = $this->createRole($this->owner, 'venue', ['name' => 'Quiet', 'feedback_enabled' => false]);
        $this->sale($this->event('Its own yes', $quiet, ['feedback_enabled' => true]), [], $quiet);
        $this->sale($this->event('A quiet schedule', $quiet), [], $quiet);
        $this->sale($this->event('Its own no', null, ['feedback_enabled' => false]));

        // Not over yet, and over for more than thirty days.
        $this->sale($this->event('Tonight', null, ['starts_at' => '2026-12-02 14:00:00']));
        $this->sale($this->event('Long ago', null, ['starts_at' => '2026-10-30 12:00:00']));
        $this->sale($this->event('A month ago', null, ['starts_at' => '2026-11-03 12:00:00']));

        // Never asked: answered, asked, unpaid, deleted, a test address, another ticket of one order,
        // the demo, a schedule that is gone, and somebody else's event.
        $this->answered($night, 5, ['feedback_sent_at' => null]);
        $this->sale($night, ['feedback_sent_at' => now()]);
        $this->sale($night, ['status' => 'unpaid']);
        $this->sale($night, ['is_deleted' => true]);
        $this->sale($night, ['email' => 'someone@test.com']);
        $first = $this->sale($night);
        $first->forceFill(['group_id' => $first->id])->save();
        $this->sale($night, ['group_id' => $first->id]);
        $demo = $this->createRole($this->owner, 'venue', ['name' => 'Demo', 'subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN, 'feedback_enabled' => true]);
        $this->sale($this->event('The demo', $demo), [], $demo);
        $gone = $this->createRole($this->owner, 'venue', ['name' => 'Gone', 'feedback_enabled' => true, 'is_deleted' => true]);
        $this->sale($this->event('A schedule gone', $gone), [], $gone);
        $stranger = $this->createRole($this->createOwner(), 'venue', ['feedback_enabled' => true]);
        $this->sale($this->event('Elsewhere', $stranger), [], $stranger);

        $tab = $this->load();

        $this->assertSame([
            ['A month ago', '2026-11-03', '2026-11-04 14:00', 1, 1],
            ['Night', '2026-12-01', '2026-12-02 14:00', 3, 3],
            ['Its own yes', '2026-12-01', '2026-12-02 14:00', 1, 1],
            ['Seconds', '2026-12-02', '2026-12-02 13:00', 1, 1],
            ['Half past', '2026-12-01', '2026-12-03 15:00', 1, 1],
        ], collect($this->pending($tab))->sortBy(fn ($row) => array_search($row[0], ['A month ago', 'Night', 'Its own yes', 'Seconds', 'Half past']))->values()->all());
        $this->assertSame(['2026-11-04 14:00', '2026-12-02 13:00', '2026-12-02 14:00', '2026-12-02 14:00', '2026-12-03 15:00'], array_column($this->pending($tab), 2));
        $this->assertSame([7, 6], [$tab['pendingCount'], $tab['readyToSendCount']]);
        $this->assertSame('2026-11-04 14:00', $tab['nextSendAt']->copy()->utc()->format('Y-m-d H:i'));
        $this->assertSame(range(0, 4), $tab['pendingGroups']->keys()->all());

        // The same night sold for another date is a list of its own.
        $this->sale($night, ['event_date' => '2026-11-28']);
        $this->assertCount(2, $tab = array_filter($this->pending($this->load()), fn ($row) => $row[0] === 'Night'));
        $this->assertSame(['2026-11-28', '2026-12-01'], array_column($tab, 1));
    }

    public function test_a_list_shows_a_hundred_buyers_and_counts_them_all(): void
    {
        $night = $this->event('Night');
        foreach (range(1, 101) as $n) {
            $this->sale($night);
        }

        $this->assertSame([['Night', '2026-12-01', '2026-12-02 14:00', 101, 100]], $this->pending($this->load()));
    }

    /** It read every schedule of the install to look up the few the sales were made through, and each one's owner and subscription on its own. */
    public function test_only_the_schedules_the_sales_were_made_through_are_read(): void
    {
        config(['app.hosted' => true]);
        $mail = ['host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'me', 'password' => 'x', 'from_address' => 'me@gmail.com'];
        $sell = function () use ($mail) {
            $role = $this->createRole($this->owner, 'venue', ['feedback_enabled' => true, 'email_settings' => $mail, 'plan_type' => 'free']);
            DB::table('subscriptions')->insert(['role_id' => $role->id, 'type' => 'default', 'stripe_id' => 'sub_'.$role->id, 'stripe_status' => 'active', 'stripe_price' => 'price']);
            $this->sale($this->event('Night', $role), [], $role);
        };
        foreach (range(1, 2) as $n) {
            $sell();
        }
        $strangers = collect(range(1, 2))->map(fn () => $this->createRole($this->createOwner())->id)->all();
        $owner = $this->owner->fresh();
        $read = [];
        Role::retrieved(function ($role) use (&$read) {
            $read[] = $role->id;
        });

        $this->assertCount(2, (new FeedbackTab)->load($owner, 'created_at', 'desc')['pendingGroups']);
        $this->assertSame([], array_intersect($strangers, $read));
    }

    /** Only where the run would really send: a mail server that sends, and on hosted the schedule's own. */
    public function test_nothing_is_to_go_out_where_nothing_would_be_sent(): void
    {
        $pro = $this->createRole($this->owner, 'venue', ['name' => 'Own mail', 'feedback_enabled' => true]);
        $pro->email_settings = ['host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'me', 'password' => 'x', 'from_address' => 'me@gmail.com'];
        $pro->save();
        $this->sale($this->event('Own mail', $pro), [], $pro);
        $this->sale($this->event('Our mail'));
        $free = $this->createRole($this->owner, 'venue', ['name' => 'Free', 'feedback_enabled' => true, 'plan_type' => 'free', 'plan_expires' => '2025-12-02', 'trial_ends_at' => null]);
        $free->email_settings = ['host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'me', 'password' => 'x', 'from_address' => 'me@gmail.com'];
        $free->save();
        $this->sale($this->event('Free', $free), [], $free);
        $names = fn () => collect($this->pending($this->load()))->pluck(0)->sort()->values()->all();

        $this->assertSame(['Free', 'Our mail', 'Own mail'], $names());

        foreach (['log', 'array'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->assertSame([], $names(), $mailer);
        }

        config(['app.hosted' => true]);
        $this->assertSame(['Own mail'], $names());
    }

    public function test_what_is_waiting_for_an_answer(): void
    {
        $night = $this->event('Night');
        $older = $this->sale($night, ['feedback_sent_at' => now()->subDays(2)]);
        $newer = $this->sale($night, ['feedback_sent_at' => now()->subDay()]);
        $this->sale($night);
        $this->sale($night, ['feedback_sent_at' => '2000-01-01 00:00:00']);
        $this->sale($night, ['feedback_sent_at' => now()->subDay(), 'status' => 'refunded']);
        $this->sale($night, ['feedback_sent_at' => now()->subDay(), 'is_deleted' => true]);
        $this->answered($night, 4);
        $stranger = $this->createRole($this->createOwner());
        $this->sale($this->event('Elsewhere', $stranger), ['feedback_sent_at' => now()->subDay()], $stranger);

        $tab = $this->load();

        $this->assertSame([$newer->id, $older->id], $tab['awaitingSales']->pluck('id')->all());
        $this->assertTrue($tab['awaitingSales']->first()->relationLoaded('event'));
        $this->assertSame(2, $tab['awaitingCount']);

        foreach (range(1, 50) as $n) {
            $this->sale($night, ['feedback_sent_at' => now()->subHour()]);
        }
        $tab = $this->load();
        $this->assertSame([50, 52], [$tab['awaitingSales']->count(), $tab['awaitingCount']]);
    }

    /** Counted on the events of the two lists above, and on no other. */
    public function test_the_sales_that_will_never_be_asked(): void
    {
        $neverAsked = function (Event $event) {
            $this->sale($event, ['email' => '']);
            foreach (['example.com', 'example.org', 'example.net', 'test.com', 'test.org', 'test.net', 'localhost'] as $domain) {
                $this->sale($event, ['email' => 'someone@'.$domain]);
            }
            $first = $this->sale($event);
            $first->forceFill(['group_id' => $first->id])->save();
            $this->sale($event, ['group_id' => $first->id]);
        };

        $pending = $this->event('To be asked');
        $neverAsked($pending);
        $asked = $this->event('Asked', null, ['feedback_enabled' => false]);
        $this->sale($asked, ['feedback_sent_at' => now()]);
        $this->sale($asked, ['email' => 'someone@test.com']);
        // None of these: asked or answered all the same, unpaid, deleted, and an event of neither list.
        $this->sale($asked, ['email' => 'a@test.com', 'feedback_sent_at' => now()]);
        $this->answered($asked, 5, ['email' => 'b@test.com', 'feedback_sent_at' => null]);
        $this->sale($asked, ['email' => 'c@test.com', 'status' => 'unpaid']);
        $this->sale($asked, ['email' => 'd@test.com', 'is_deleted' => true]);
        $neverAsked($this->event('Feedback off', null, ['feedback_enabled' => false]));

        // Nine on the first (the empty address, seven test ones, the second of an order) and one on the second.
        $this->assertSame(10, $this->load()['excludedCount']);
    }
}
