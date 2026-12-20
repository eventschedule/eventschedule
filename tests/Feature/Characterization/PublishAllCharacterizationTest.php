<?php

namespace Tests\Feature\Characterization;

use App\Jobs\PublishCalendarHolds;
use App\Jobs\SendWebhook;
use App\Models\CalendarImportHold;
use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\Role;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Calendars\CalendarArrival;
use App\Services\Events\EventLifecycleService;
use App\Services\Feeds\FeedActions;
use App\Services\Feeds\FeedImporter;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What each Publish all does to every event it publishes, pinned door by door: Publish all on
 * a feed nobody reads (in the request), a feed's own run (`app:import-feeds`), and the calendar
 * review's Publish all (PublishCalendarHolds). Each event is published by
 * EventLifecycleService::publish(), which reads the schedules the event is on (and their plans,
 * for the webhook's Pro gate), the visibility a calendar sync's hold kept, and the owner's
 * webhooks. These pin what those reads decide for every event of a batch, not only the first:
 * which webhook each event goes to (two owners, each with their own) and what it says, that a
 * hold's Unlisted is given back with its password, that a settled hold is not, and that a plan
 * held through a subscription alone still counts as Pro.
 */
class PublishAllCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /**
     * Events in each batch: past QueryGuard::REPEAT_LIMIT, so a read made once per event in any
     * of the three doors fails the test, and more than one, so a read shared by the batch is
     * tested past its first event.
     */
    private const EVENTS = 12;

    private const SECRET = 'private-0123456789abcdef';

    private User $owner;

    private User $other;

    private Webhook $ownersHook;

    private Webhook $othersHook;

    /** The feed's source answers with an error from here on. */
    private bool $sourceDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
        Storage::fake(config('filesystems.default'));
        Http::preventStrayRequests();
        Http::fake(fn () => $this->sourceDown ? Http::response('', 503) : Http::response($this->calendar(), 200, ['Content-Type' => 'text/calendar']));

        $this->owner = $this->createOwner();
        $this->other = $this->createOwner();

        $this->ownersHook = $this->hook($this->owner, ['event.created']);
        // Neither of these is the owner's to be sent: one is switched off, one is about sales.
        $this->hook($this->owner, ['event.created'], false);
        $this->hook($this->owner, ['sale.created']);
        $this->othersHook = $this->hook($this->other, []);
    }

    private function hook(User $user, array $types, bool $active = true): Webhook
    {
        return Webhook::create(['user_id' => $user->id, 'url' => 'https://example.test/'.$user->id, 'secret' => 'shh', 'event_types' => $types, 'is_active' => $active]);
    }

    private function calendar(): string
    {
        $entries = '';
        foreach (range(1, self::EVENTS) as $n) {
            $start = now('Europe/Vienna')->addDays(10 + $n)->setTime(19, 30);
            $entries .= "BEGIN:VEVENT\r\nUID:e{$n}\r\nSUMMARY:Event {$n}\r\nDTSTART;TZID=Europe/Vienna:".$start->format('Ymd\THis')
                ."\r\nDTEND;TZID=Europe/Vienna:".$start->copy()->addHours(2)->format('Ymd\THis')."\r\nEND:VEVENT\r\n";
        }

        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\n{$entries}END:VCALENDAR\r\n";
    }

    private function feedOf(Role $role): EventFeed
    {
        $url = 'https://93.184.216.34/'.self::SECRET.'/basic.ics';

        $feed = EventFeed::create([
            'role_id' => $role->id, 'added_by' => $this->owner->id, 'name' => 'Town calendar', 'url' => $url,
            'url_hash' => EventFeed::hashOf($url), 'host' => '93.184.216.34', 'kind' => EventFeed::KIND_CALENDAR,
            'source_timezone' => 'Europe/Vienna', 'can_see_leaving' => true, 'publish_mode' => EventFeed::DRAFT,
            'left_action' => EventFeed::LEFT_CANCEL, 'baseline_batch' => 'abcdef012345',
        ]);
        app(FeedImporter::class)->read($feed->fresh(), microtime(true) + 30);

        return $feed->fresh();
    }

    /**
     * The batch's events, in the order they are published: every second one is the other
     * user's, the third was held Unlisted with a password by a calendar sync, the fifth was
     * held Unlisted once and that hold is settled.
     *
     * @return list<Event>
     */
    private function prepare(Role $role, iterable $events): array
    {
        $events = array_values(collect($events)->sortBy(fn (Event $e) => [$e->starts_at, $e->id])->all());
        $this->assertCount(self::EVENTS, $events, 'sanity check: the batch is the size this file means');

        foreach ($events as $i => $event) {
            if ($i % 2 === 1) {
                $event->forceFill(['user_id' => $this->other->id])->save();
            }
        }

        $events[2]->forceFill(['event_password' => 'door-code'])->save();
        CalendarImportHold::updateOrCreate(['event_id' => $events[2]->id], ['role_id' => $role->id, 'reason' => CalendarArrival::HOLD_REVIEW, 'was_visibility' => 'unlisted', 'was_public' => false]);
        CalendarImportHold::updateOrCreate(['event_id' => $events[4]->id], ['role_id' => $role->id, 'reason' => CalendarArrival::HOLD_REVIEW, 'was_visibility' => 'unlisted', 'was_public' => false, 'decided_at' => now()->subDay(), 'decision' => CalendarArrival::DECISION_HIDDEN]);

        return $events;
    }

    /** @param  list<Event>  $events */
    private function assertPublished(array $events, bool $webhooks = true): void
    {
        foreach ($events as $i => $event) {
            $event->refresh();
            $this->assertSame($i === 2 ? 'unlisted' : 'public', $event->visibilityState(), "event {$i}");
            $this->assertSame($i === 2, $event->isPasswordProtected(), "event {$i}'s password");
        }
        $this->assertSame(CalendarArrival::DECISION_PUBLISHED, CalendarImportHold::where('event_id', $events[2]->id)->value('decision'));

        if (! $webhooks) {
            Bus::assertNotDispatched(SendWebhook::class);

            return;
        }

        Bus::assertDispatchedTimes(SendWebhook::class, self::EVENTS);
        foreach ($events as $i => $event) {
            $hook = $i % 2 === 1 ? $this->othersHook : $this->ownersHook;
            Bus::assertDispatchedTimes(fn (SendWebhook $job) => (fn () => $this->webhook->id === $hook->id
                && $this->eventType === 'event.created'
                && $this->payload['data']->id === UrlUtils::encodeId($event->id))->call($job), 1);
        }
    }

    public function test_publish_all_on_a_feed_nobody_reads_publishes_each_as_it_would_alone(): void
    {
        // Read while the schedule could have feeds; then Pro through its subscription alone (the
        // plan on the row says free), so no run reads the feed and Publish all is done here.
        $role = $this->createRole($this->owner, 'talent', ['timezone' => 'Europe/Vienna']);
        $feed = $this->feedOf($role);
        $events = $this->prepare($role, Event::where('creator_role_id', $role->id)->get());
        $role->forceFill(['plan_type' => 'free', 'plan_expires' => null])->save();
        $role->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_publishall', 'stripe_status' => 'active', 'stripe_price' => 'price_publishall', 'quantity' => 1]);
        $this->assertTrue($role->fresh()->isPro(), 'sanity check: Pro by its subscription');
        $this->assertFalse(EventFeed::allowedFor($role->fresh()), 'sanity check: no run reads it');

        Bus::fake([SendWebhook::class]);
        $this->actingAs($this->owner)
            ->post(route('role.feeds.publish_all', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($feed->id)]))
            ->assertSessionHas('message', trans_choice('messages.feeds_published_count', self::EVENTS, ['count' => self::EVENTS]));

        $this->assertPublished($events);
    }

    public function test_a_schedule_that_is_not_pro_sends_no_webhook_for_any_of_them(): void
    {
        $role = $this->createRole($this->owner, 'talent', ['timezone' => 'Europe/Vienna']);
        $feed = $this->feedOf($role);
        $events = $this->prepare($role, Event::where('creator_role_id', $role->id)->get());
        $role->forceFill(['plan_type' => 'free', 'plan_expires' => null])->save();
        $this->assertFalse($role->fresh()->isPro(), 'sanity check: free');

        Bus::fake([SendWebhook::class]);
        $this->actingAs($this->owner)
            ->post(route('role.feeds.publish_all', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($feed->id)]))
            ->assertSessionHas('message', trans_choice('messages.feeds_published_count', self::EVENTS, ['count' => self::EVENTS]));

        $this->assertPublished($events, webhooks: false);
    }

    public function test_a_feeds_own_run_publishes_each_as_it_would_alone(): void
    {
        $role = $this->createRole($this->owner, 'talent', ['timezone' => 'Europe/Vienna']);
        $feed = $this->feedOf($role);
        $events = $this->prepare($role, Event::where('creator_role_id', $role->id)->get());
        $this->assertSame(['asked' => self::EVENTS, 'published' => 0], app(FeedActions::class)->publishAll($feed, $role, $this->owner));

        // What was asked for is published before the source is asked anything, and whatever it
        // answers: down, so the run does nothing else.
        $this->sourceDown = true;
        Bus::fake([SendWebhook::class]);
        $this->artisan('app:import-feeds', ['--feed' => $feed->id])->assertSuccessful();

        $this->assertPublished($events);
        $this->assertSame(0, EventFeedItem::whereNotNull('publish_requested_at')->count());
    }

    /** What a batch read once is not what the next publish reads: that one asks again. */
    public function test_a_publish_after_the_batch_reads_for_itself(): void
    {
        $role = $this->createRole($this->owner, 'talent', ['timezone' => 'Europe/Vienna']);
        $feed = $this->feedOf($role);
        $events = $this->prepare($role, Event::where('creator_role_id', $role->id)->get());
        $role->forceFill(['plan_type' => 'free', 'plan_expires' => null])->save();
        $role->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_publishall', 'stripe_status' => 'active', 'stripe_price' => 'price_publishall', 'quantity' => 1]);
        $this->actingAs($this->owner)
            ->post(route('role.feeds.publish_all', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($feed->id)]));
        $this->assertSame(0, Event::where('is_draft', true)->count(), 'sanity check: the batch is published');

        // The first event is a draft again, held Unlisted this time, and its owner has a second hook.
        $first = $events[0]->fresh();
        $first->forceFill(['is_draft' => true, 'event_password' => 'door-code'])->save();
        CalendarImportHold::updateOrCreate(['event_id' => $first->id], ['role_id' => $role->id, 'reason' => CalendarArrival::HOLD_REVIEW, 'was_visibility' => 'unlisted', 'was_public' => false]);
        $second = $this->hook($this->owner, ['event.created']);

        Bus::fake([SendWebhook::class]);
        $this->assertSame(EventLifecycleService::PUBLISHED, app(EventLifecycleService::class)->publish($first->fresh(), $this->owner->id, $role->fresh()));

        $this->assertSame('unlisted', $first->fresh()->visibilityState());
        Bus::assertDispatchedTimes(SendWebhook::class, 2);
        Bus::assertDispatchedTimes(fn (SendWebhook $job) => (fn () => $this->webhook->id === $second->id)->call($job), 1);
    }

    public function test_the_calendar_reviews_publish_all_publishes_each_as_it_would_alone(): void
    {
        $role = $this->createRole($this->owner, 'talent');
        $events = [];
        foreach (range(1, self::EVENTS) as $n) {
            $event = $this->createEvent($role, ['name' => 'Held '.$n, 'is_draft' => true, 'import_source' => Event::IMPORT_GOOGLE,
                'creator_role_id' => $role->id, 'starts_at' => now()->addDays(10 + $n)->setTime(12, 0)->format('Y-m-d H:i:s')]);
            CalendarImportHold::create(['event_id' => $event->id, 'role_id' => $role->id, 'reason' => CalendarArrival::HOLD_REVIEW, 'was_visibility' => null, 'was_public' => false]);
            $events[] = $event;
        }
        $events = $this->prepare($role, $events);
        // The job publishes what waits for a look; the settled one is published from its form.
        $ids = array_map(fn (Event $e) => $e->id, $events);

        Bus::fake([SendWebhook::class]);
        PublishCalendarHolds::dispatch($role->id, $this->owner->id, $ids);

        unset($events[4]);
        $this->assertSame('draft', Event::find($ids[4])->visibilityState(), 'a settled hold is not the review\'s to publish');
        foreach (array_values($events) as $event) {
            $event->refresh();
            $this->assertSame($event->id === $ids[2] ? 'unlisted' : 'public', $event->visibilityState());
            $this->assertSame($event->id === $ids[2], $event->isPasswordProtected());
        }
        Bus::assertDispatchedTimes(SendWebhook::class, self::EVENTS - 1);
        foreach ($ids as $i => $id) {
            if ($i === 4) {
                continue;
            }
            $hook = $i % 2 === 1 ? $this->othersHook : $this->ownersHook;
            Bus::assertDispatchedTimes(fn (SendWebhook $job) => (fn () => $this->webhook->id === $hook->id
                && $this->payload['data']->id === UrlUtils::encodeId($id))->call($job), 1);
        }
    }
}
