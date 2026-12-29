<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendFeedbackEmail;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\View\Sales\FeedbackTab;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which buyers are asked for feedback after an event, by each place that decides it: the hourly run
 * (app:send-feedback-requests), Send now and Cancel all on the Sales page, and the count of requests
 * still to go out beside them (FeedbackTab). They are one rule, App\Services\Ticketing\FeedbackRequests.
 *
 * Until 2026-12-29 the page left out one of the hourly run's conditions: it counted and mailed the
 * holders of passes, who bought no single night.
 */
class FeedbackRequestsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        // A selfhost install with a real mail transport named, never sent.
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['feedback_enabled' => true]);
        $this->event = $this->endedHoursAgo(72);
    }

    private function endedHoursAgo(int $hours): Event
    {
        return $this->createEvent($this->role, [
            'creator_role_id' => $this->role->id, 'duration' => 2,
            'starts_at' => Carbon::now()->subHours($hours + 2)->format('Y-m-d H:i:s'),
        ]);
    }

    private function sale(array $attrs = [], ?Event $event = null): Sale
    {
        return $this->createSale($event ?? $this->event, $this->role, $attrs + ['email' => 'fan@gmail.com']);
    }

    private function hourlyRun(): int
    {
        $this->artisan('app:send-feedback-requests')->assertExitCode(0);

        return Queue::pushed(SendFeedbackEmail::class)->count();
    }

    private function sendNow(): int
    {
        $response = $this->actingAs($this->owner)->post(route('sales.send_feedback_now'))->assertRedirect(route('sales', ['tab' => 'feedback']));
        $sent = Queue::pushed(SendFeedbackEmail::class)->count();
        $response->assertSessionHas('message', __('messages.feedback_sent_count', ['count' => $sent]));

        return $sent;
    }

    private function cancelAll(): int
    {
        $response = $this->actingAs($this->owner)->post(route('sales.cancel_feedback'))->assertRedirect(route('sales', ['tab' => 'feedback']));
        $cancelled = Sale::where('feedback_sent_at', '2000-01-01 00:00:00')->count();
        $response->assertSessionHas('message', __('messages.feedback_cancelled_count', ['count' => $cancelled]));
        Queue::assertNothingPushed();

        return $cancelled;
    }

    /** @return array{pending: int, ready: int} */
    private function tab(): array
    {
        $tab = (new FeedbackTab)->load($this->owner->fresh(), 'created_at', 'desc');

        return ['pending' => (int) $tab['pendingCount'], 'ready' => (int) $tab['readyToSendCount']];
    }

    /** @return array<string, array{0: \Closure, 1: bool}> what is on sale, and whether its buyer is asked */
    public static function sales(): array
    {
        $refused = [
            'an unpaid sale' => fn (self $t) => $t->sale(['status' => 'unpaid']),
            'a deleted sale' => fn (self $t) => $t->sale(['is_deleted' => true]),
            'a buyer already asked' => fn (self $t) => $t->sale(['feedback_sent_at' => now()->subDay()]),
            'a buyer who has answered' => function (self $t) {
                $sale = $t->sale();
                EventFeedback::create(['event_id' => $sale->event_id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => 5]);
            },
            'a test address' => fn (self $t) => $t->sale(['email' => 'fan@example.com']),
            'the holder of a pass' => fn (self $t) => $t->createSale($t->event, $t->role, ['email' => 'fan@gmail.com'], $t->createTicket($t->event, ['is_pass' => true, 'price' => 100])),
            'an event still to come' => fn (self $t) => $t->sale([], $t->endedHoursAgo(-48)),
            'an event over a month ago' => fn (self $t) => $t->sale([], $t->endedHoursAgo(24 * 31)),
            'an event with its feedback off' => function (self $t) {
                $t->event->forceFill(['feedback_enabled' => false])->save();
                $t->sale();
            },
            'a schedule with its feedback off' => function (self $t) {
                $t->role->forceFill(['feedback_enabled' => false])->save();
                $t->sale();
            },
            'a deleted schedule' => function (self $t) {
                $t->sale();
                Role::whereKey($t->role->id)->update(['is_deleted' => true]);
            },
            'a sale of a schedule that is not there' => function (self $t) {
                $sale = $t->sale();
                Sale::whereKey($sale->id)->update(['subdomain' => 'nobodyhasthisone']);
            },
            'an install that cannot mail' => function (self $t) {
                config(['mail.default' => 'log']);
                $t->sale();
            },
            'a hosted schedule with no mail server of its own' => function (self $t) {
                config(['app.hosted' => true]);
                $t->sale();
            },
            'a hosted schedule that pays for no plan' => function (self $t) {
                config(['app.hosted' => true]);
                $t->ownMailServer();
                Role::whereKey($t->role->id)->update(['plan_type' => 'free', 'plan_expires' => now()->subDay()->format('Y-m-d'), 'trial_ends_at' => null]);
                $t->sale();
            },
            'the demo schedule' => function (self $t) {
                $t->sale();
                Role::whereKey($t->role->id)->update(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);
                Sale::query()->update(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);
            },
        ];
        $asked = [
            'a paid sale' => fn (self $t) => $t->sale(),
            'a hosted schedule with a mail server of its own' => function (self $t) {
                config(['app.hosted' => true]);
                $t->ownMailServer();
                $t->sale();
            },
            'an event with its feedback on where the schedule has it off' => function (self $t) {
                $t->role->forceFill(['feedback_enabled' => false])->save();
                $t->event->forceFill(['feedback_enabled' => true])->save();
                $t->sale();
            },
            'the first ticket of a group, and not the others' => function (self $t) {
                $first = $t->sale();
                $first->forceFill(['group_id' => $first->id])->save();
                $t->sale(['group_id' => $first->id]);
            },
        ];

        return array_map(fn ($set) => [$set, false], $refused) + array_map(fn ($set) => [$set, true], $asked);
    }

    private function ownMailServer(): void
    {
        $this->role->forceFill(['email_settings' => ['host' => 'smtp.venue.test', 'port' => 587, 'username' => 'box', 'password' => 'secret', 'from_address' => 'box@venue.test', 'from_name' => 'Box']])->save();
    }

    #[DataProvider('sales')]
    public function test_who_is_asked(\Closure $set, bool $asked): void
    {
        $set->call($this, $this);
        $expected = $asked ? 1 : 0;

        // The count first, which changes nothing, then the page's two buttons and the hourly run, each
        // on the rows as they were.
        $this->assertSame(['pending' => $expected, 'ready' => $expected], $this->tab(), 'the count beside the buttons');

        $before = Sale::pluck('feedback_sent_at', 'id');
        foreach (['cancelAll', 'sendNow', 'hourlyRun'] as $door) {
            Queue::fake();
            $this->assertSame($expected, $this->{$door}(), $door);

            $changed = Sale::all()->filter(fn (Sale $sale) => (string) $sale->feedback_sent_at !== (string) $before[$sale->id]);
            $this->assertCount($expected, $changed, $door);

            foreach ($before as $id => $at) {
                Sale::whereKey($id)->update(['feedback_sent_at' => $at]);
            }
        }
    }

    /** Ended, and still inside the wait the schedule chose: listed as on its way, and Cancel all takes it, but it is not sent. */
    public function test_a_request_still_waiting_is_counted_and_can_be_cancelled(): void
    {
        $this->sale([], $this->endedHoursAgo(3));

        $this->assertSame(['pending' => 1, 'ready' => 0], $this->tab());
        $this->assertSame([0, 0], [$this->sendNow(), $this->hourlyRun()]);
        $this->assertSame(1, $this->cancelAll());
        $this->assertSame(['pending' => 0, 'ready' => 0], $this->tab());

        // The schedule's own wait is what decides.
        $this->role->forceFill(['feedback_delay_hours' => 2])->save();
        $this->sale([], $this->endedHoursAgo(3));
        $this->assertSame(1, $this->hourlyRun());
    }

    /** They go out on the hour, so that is the time the page gives. */
    public function test_the_page_says_the_hour_a_request_goes_out(): void
    {
        $this->travelTo(Carbon::parse('2026-06-10 12:00:00'));
        foreach (['2026-06-10 09:00:00' => '2026-06-11 11:00', '2026-06-10 09:20:00' => '2026-06-11 12:00'] as $start => $run) {
            Sale::query()->delete();
            $this->sale([], $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'duration' => 2, 'starts_at' => $start]));

            $next = (new FeedbackTab)->load($this->owner->fresh(), 'created_at', 'desc')['nextSendAt'];
            $this->assertSame($run, $next->copy()->setTimezone('UTC')->format('Y-m-d H:i'), $start);
        }
    }

    public function test_one_sale_that_cannot_be_read_holds_up_nobody(): void
    {
        $broken = $this->sale([], $this->endedHoursAgo(72));
        Event::whereKey($broken->event_id)->update(['starts_at' => null]);
        $this->sale();

        $this->assertSame(['pending' => 1, 'ready' => 1], $this->tab());
        $this->assertSame(1, $this->hourlyRun());
        $this->assertNull($broken->fresh()->feedback_sent_at);
    }

    public function test_what_is_queued(): void
    {
        $this->role->forceFill(['language_code' => 'de'])->save();
        $sale = $this->sale();

        foreach (['sendNow', 'hourlyRun'] as $door) {
            Queue::fake();
            Sale::query()->update(['feedback_sent_at' => null]);
            $this->assertSame(1, $this->{$door}());
            $job = Queue::pushed(SendFeedbackEmail::class)->sole();
            $this->assertSame([$sale->id, $this->event->id, $this->role->id, 'de'], (fn () => [$this->saleId, $this->eventId, $this->roleId, $this->locale])->call($job), $door);
            $this->assertEqualsWithDelta(now()->timestamp, Carbon::parse($sale->fresh()->feedback_sent_at)->timestamp, 5, $door);
        }
    }

    /** The page is about the events the person runs; the hourly run is about every schedule's. */
    public function test_the_page_asks_only_about_the_persons_own_events(): void
    {
        $this->sale();
        $elsewhere = $this->createRole($this->createOwner(), 'venue', ['feedback_enabled' => true]);
        $theirs = $this->createEvent($elsewhere, ['creator_role_id' => $elsewhere->id, 'duration' => 2, 'starts_at' => Carbon::now()->subDays(3)->format('Y-m-d H:i:s')]);
        $other = $this->createSale($theirs, $elsewhere, ['email' => 'other@gmail.com']);

        $this->assertSame(['pending' => 1, 'ready' => 1], $this->tab());
        $this->assertSame(1, $this->cancelAll());
        Sale::query()->update(['feedback_sent_at' => null]);
        $this->assertSame(1, $this->sendNow());
        $this->assertNull($other->fresh()->feedback_sent_at);
        $this->assertSame(2, $this->hourlyRun());
        $this->assertNotNull($other->fresh()->feedback_sent_at);
    }
}
