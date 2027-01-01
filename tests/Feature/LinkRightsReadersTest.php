<?php

namespace Tests\Feature;

use App\Actions\Schedules\MergeSchedule;
use App\Console\Commands\SendActivationNudges;
use App\Models\AnalyticsEventsDaily;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventPoll;
use App\Models\NewsletterSegment;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\NewPollOptionsNotification;
use App\Services\Accounts\AccountDeletionService;
use App\Services\Admin\AuditService;
use App\Services\Analytics\AnalyticsService;
use App\Services\Backups\BackupExporter;
use App\Services\Dashboard\HomeDashboard;
use App\Services\Dashboard\NextStepFacts;
use App\Services\Dashboard\PendingActions;
use App\Services\Dashboard\SetupGuide;
use App\Services\Events\EventCalendarSync;
use App\Services\Events\EventRights;
use App\Services\Events\LinkRights;
use App\Services\Participants\ParticipantDirectory;
use App\Services\Realtime\ScheduleActivity;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Every place that reads an event's rights off a schedule's link to it, asked about the same event
 * twice: at a venue somebody ran when the event was put on it, and at one somebody came to run since.
 * The first keeps everything it has always had; the second has the listing (LinkRightsTest has the
 * doors people come by, and the requests).
 */
class LinkRightsReadersTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $organizer;

    private Role $act;

    private Event $event;

    private User $person;

    private Role $hall;

    private Sale $sale;

    /** An organizer's event at a hall that somebody ran all along ('then'), or comes to run now ('since'). */
    private function at(string $when, array $event = [], string $type = 'venue'): void
    {
        $this->organizer = $this->createOwner();
        $this->act = $this->createRole($this->organizer, 'talent', ['name' => 'The Act', 'email' => 'act@gmail.com']);
        $this->event = $this->createEvent($this->act, $event + ['name' => 'The Show', 'creator_role_id' => $this->act->id, 'tickets_enabled' => true]);

        $this->person = $this->createOwner();
        $this->hall = $this->createRole($this->person, $type, ['name' => 'The Hall', 'email' => 'hall@gmail.com']);
        if ($when === 'since') {
            $this->empty($this->hall);
        }

        $this->event->roles()->attach($this->hall->id, ['is_accepted' => true]);

        if ($when === 'since') {
            $this->fill($this->hall, $this->person);
        }

        $this->sale = $this->createSale($this->event, $this->act, ['name' => 'The Buyer', 'email' => 'the.buyer@gmail.com', 'payment_amount' => 20], $this->createTicket($this->event, ['price' => 20]));
        $this->fresh();
    }

    private function fresh(): void
    {
        $this->event = Event::findOrFail($this->event->id);
        $this->hall = Role::findOrFail($this->hall->id);
        $this->person = User::findOrFail($this->person->id);
    }

    private function empty(Role $schedule): void
    {
        DB::table('role_user')->where('role_id', $schedule->id)->delete();
        Role::whereKey($schedule->id)->update(['user_id' => null]);
    }

    private function fill(Role $schedule, User $user): void
    {
        Role::whereKey($schedule->id)->update(['user_id' => $user->id]);
        $this->followRole($user, $schedule, 'owner');
    }

    private function mark(Role $schedule): ?int
    {
        $mark = DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $schedule->id)->value('gives_rights');

        return $mark === null ? null : (int) $mark;
    }

    public static function times(): array
    {
        return ['somebody ran it then' => ['then', true], 'somebody runs it since' => ['since', false]];
    }

    #[DataProvider('times')]
    public function test_the_link_says_who_was_there_when_it_was_made(string $when, bool $has): void
    {
        $this->at($when);

        $this->assertSame($has ? LinkRights::RUN_THEN : 0, $this->mark($this->hall));
        $this->assertSame(LinkRights::RUN_THEN, $this->mark($this->act));
        $this->assertSame(! $has, LinkRights::withheldFrom($this->event->roles->firstWhere('id', $this->hall->id), $this->event));

        // Saying yes to it again does not change who was there.
        $this->event->roles()->updateExistingPivot($this->hall->id, ['is_accepted' => true]);
        $this->assertSame($has ? LinkRights::RUN_THEN : 0, $this->mark($this->hall));
    }

    #[DataProvider('times')]
    public function test_what_a_person_may_do_to_the_event(string $when, bool $has): void
    {
        $this->at($when);
        $viewer = $this->createOwner();
        $this->followRole($viewer, $this->hall, 'viewer');
        $rights = new EventRights($this->person);

        $this->assertSame($has, $rights->canEditEvent(Event::find($this->event->id)));
        $this->assertSame($has, $rights->canViewEventData(Event::find($this->event->id)));
        $this->assertSame($has, $rights->canViewEventTraffic(Event::find($this->event->id)));
        $this->assertSame($has, $rights->canScanEvent(Event::find($this->event->id)));
        $this->assertSame($has, (new EventRights($viewer->fresh()))->canScanEvent(Event::find($this->event->id)));
        $this->assertSame($has ? $this->hall->id : null, $rights->scheduleToSaveThrough(Event::find($this->event->id), null)?->id);

        $this->assertSame($has, Event::managedBy($this->person)->whereKey($this->event->id)->exists());
        $this->assertSame($has, Event::editableBy($this->person)->whereKey($this->event->id)->exists());
        $this->assertSame($has, Event::scannableBy($viewer->fresh())->whereKey($this->event->id)->exists());

        $organizer = new EventRights($this->organizer->fresh());
        $this->assertTrue($organizer->canEditEvent(Event::find($this->event->id)), 'the organizer is not touched');
        $this->assertTrue($organizer->canViewEventData(Event::find($this->event->id)));
        $this->assertTrue(Event::managedBy($this->organizer->fresh())->whereKey($this->event->id)->exists());
        $this->assertTrue(Event::editableBy($this->organizer->fresh())->whereKey($this->event->id)->exists());
    }

    public function test_an_invitation_nobody_answered_edits_only_where_somebody_was_asked(): void
    {
        foreach (self::times() as [$when, $has]) {
            $this->at($when);
            $this->event->roles()->updateExistingPivot($this->hall->id, ['is_accepted' => null]);

            $this->assertSame($has, (new EventRights($this->person))->canEditEvent(Event::find($this->event->id)));
            $this->assertSame($has, Event::editableBy($this->person)->whereKey($this->event->id)->exists());
        }
    }

    #[DataProvider('times')]
    public function test_the_analytics_pages(string $when, bool $has): void
    {
        $this->at($when, ['starts_at' => now()->addDays(3)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        AnalyticsEventsDaily::create(['event_id' => $this->event->id, 'date' => now()->toDateString(), 'desktop_views' => 7]);
        $analytics = app(AnalyticsService::class);
        [$from, $to] = [Carbon::now()->subDays(7), Carbon::now()->addDays(7)];

        $this->assertSame($has, $analytics->getEventsForSchedule($this->hall->id)->isNotEmpty());
        $this->assertSame($has, $analytics->getEventsForSchedule($this->hall->id, false)->isNotEmpty());
        $this->assertSame($has ? 1 : 0, $analytics->getTopEvents($this->person, 5, $from, $to)->count());
        $this->assertCount($has ? 1 : 0, $analytics->getChartEvents($this->person, $from, $to));

        $owned = new ReflectionMethod($analytics, 'ownedEventIdsForRoles');
        $this->assertSame($has, $owned->invoke($analytics, $this->person, collect([$this->hall->id]))->contains($this->event->id));
    }

    #[DataProvider('times')]
    public function test_the_live_view(string $when, bool $has): void
    {
        $this->at($when, ['starts_at' => now()->addHour()->format('Y-m-d H:i:s')]);
        Sale::whereKey($this->sale->id)->update(['paid_at' => now()->subMinutes(5)]);

        $live = new ScheduleActivity($this->person, $this->person->manageableRoles(), 'salt', false);
        $this->assertSame($has, str_contains(json_encode($live->rail()), 'The Show'));
        $this->assertSame($has ? 1 : 0, array_sum($live->live(now()->getTimestamp())['marks']['sales']));
    }

    #[DataProvider('times')]
    public function test_the_audience_of_its_newsletters(string $when, bool $has): void
    {
        $this->at($when);
        $segment = NewsletterSegment::create(['role_id' => $this->hall->id, 'name' => 'Buyers', 'type' => 'ticket_buyers', 'filter_criteria' => []]);

        $this->assertSame($has ? ['the.buyer@gmail.com'] : [], $segment->resolveRecipients()->pluck('email')->all());

        $choices = $this->actingAs($this->person)->get(route('newsletter.segments', ['role_id' => UrlUtils::encodeId($this->hall->id)]))->assertOk()->viewData('eventsData');
        $this->assertSame($has, collect($choices)->contains('name', 'The Show'));

        $page = $this->actingAs($this->person)->get(route('newsletter.segment.edit', ['hash' => UrlUtils::encodeId($segment->id), 'role_id' => UrlUtils::encodeId($this->hall->id)]))->assertOk();
        $this->assertSame($has, str_contains($page->getContent(), 'The Show'));
    }

    #[DataProvider('times')]
    public function test_its_backup_and_its_history(string $when, bool $has): void
    {
        $this->at($when);
        $job = BackupJob::create(['user_id' => $this->person->id, 'type' => 'export', 'status' => 'processing', 'role_ids' => [$this->hall->id]]);
        $json = json_encode(app(BackupExporter::class)->exportSchedules([$this->hall->fresh()], false, $job)['json']);
        $this->assertStringContainsString('The Show', $json, 'the public event is in either');
        $this->assertSame($has, str_contains($json, 'the.buyer@gmail.com'));

        $entry = AuditService::log(AuditService::SALE_CHECKOUT, null, 'Sale', $this->sale->id, null, null, 'event_id:'.$this->event->id);
        $logs = $this->actingAs($this->person)->get(route('role.audit_log', ['subdomain' => $this->hall->subdomain]))->assertOk()->viewData('logs');
        $this->assertSame($has, $logs->pluck('id')->contains($entry->id));
    }

    #[DataProvider('times')]
    public function test_the_dashboard_and_the_calendar(string $when, bool $has): void
    {
        $this->at($when);
        AnalyticsEventsDaily::create(['event_id' => $this->event->id, 'date' => now()->toDateString(), 'desktop_views' => 7]);
        DB::table('event_comments')->insert(['event_id' => $this->event->id, 'comment' => 'Nice', 'is_approved' => false, 'created_at' => now(), 'updated_at' => now(), 'user_id' => $this->organizer->id]);

        $this->actingAs($this->person);
        $row = app(HomeDashboard::class)->coming($this->person, $this->person->manageableRoles(), 30, true)['rows'][0];
        $this->assertSame('The Show', $row['name'], 'it is on their calendar either way');
        $this->assertSame($has ? 7 : null, $row['views']);
        $this->assertSame($has, $row['tickets'] !== null);

        $month = Carbon::parse($this->event->starts_at);
        $card = collect($this->getJson(route('role.admin_calendar_events', ['subdomain' => $this->hall->subdomain, 'month' => $month->month, 'year' => $month->year]))->assertOk()->json('events'))->firstWhere('name', 'The Show');
        $this->assertNotNull($card, 'it is on the schedule either way');
        $this->assertSame($has, (bool) $card['can_edit']);

        $this->assertSame($has, str_contains($this->get(route('home'))->assertOk()->getContent(), 'section-engagement'), 'what waits for an answer');

        $tickets = new ReflectionMethod(SetupGuide::class, 'hasTickets');
        $this->assertSame($has, $tickets->invoke(null, $this->hall->fresh()));
        $this->assertSame($has, ParticipantDirectory::ownEventIds($this->hall)->pluck('event_id')->contains($this->event->id));
        $this->assertSame($has, (new NextStepFacts($this->person->manageableRoles(), $this->person))->withPaidTicketType->has($this->hall->id));
    }

    #[DataProvider('times')]
    public function test_the_mail_about_its_buyers(string $when, bool $has): void
    {
        $this->at($when);

        $this->assertSame($has ? $this->hall->id : $this->act->id, Event::find($this->event->id)->getRoleWithEmailSettings()?->id);

        // With a mail server of its own, which is asked first.
        config(['app.hosted' => true]);
        Role::whereKey($this->hall->id)->update(['email_settings' => Crypt::encryptString(json_encode(['host' => 'smtp.hall.test', 'port' => 587, 'username' => 'u', 'password' => 'p', 'from_address' => 'hall@gmail.com']))]);
        $this->assertTrue($this->hall->fresh()->hasEmailSettings(), 'sanity check: it has one');
        $this->assertSame($has ? $this->hall->id : $this->act->id, Event::find($this->event->id)->getRoleWithEmailSettings()?->id);
    }

    #[DataProvider('times')]
    public function test_the_two_mails_about_running_an_event(string $when, bool $has): void
    {
        $this->at($when);
        EventPoll::create(['event_id' => $this->event->id, 'question' => 'Encore?', 'options' => ['Yes', 'No'], 'pending_options' => [['label' => 'Maybe', 'user_id' => $this->organizer->id]], 'allow_user_options' => true, 'is_active' => true]);
        DB::table('role_user')->where('level', 'owner')->update(['notification_settings' => json_encode(['new_poll_option' => true])]);
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Notification::fake();

        $this->artisan('app:notify-poll-option-changes')->assertSuccessful();

        Notification::assertSentTo($this->organizer, NewPollOptionsNotification::class);
        $has ? Notification::assertSentTo($this->person, NewPollOptionsNotification::class) : Notification::assertNotSentTo($this->person, NewPollOptionsNotification::class);

        $owned = new ReflectionMethod(SendActivationNudges::class, 'ownedEvents');
        $this->assertSame($has, Role::whereKey($this->hall->id)->whereHas('events', fn ($q) => $owned->invoke(app(SendActivationNudges::class), $q))->exists());
    }

    public function test_a_venue_nobody_runs_is_not_the_one_the_mail_comes_from(): void
    {
        $this->at('since');
        $this->empty($this->hall);

        $this->assertSame($this->act->id, Event::find($this->event->id)->getRoleWithEmailSettings()?->id);
    }

    public function test_an_old_event_belongs_to_a_schedule_somebody_ran(): void
    {
        foreach (self::times() as [$when, $has]) {
            $this->at($when);
            // From before events.creator_role_id, and first put on the hall.
            DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $this->act->id)->delete();
            Event::whereKey($this->event->id)->update(['creator_role_id' => null]);
            $this->fresh();

            $this->assertSame($has, (new EventRights($this->person))->runsEvent($this->event));
            $this->assertSame($has, Event::managedBy($this->person)->whereKey($this->event->id)->exists());
            $this->assertSame($has, Event::editableBy($this->person)->whereKey($this->event->id)->exists());
            $this->assertSame($has, $this->hall->ownEvents()->whereKey($this->event->id)->exists());
            $this->assertSame(! $has, (new EventRights($this->organizer->fresh()))->runsEvent($this->event), 'otherwise it is its maker\'s');
            $this->assertSame(! $has, Event::editableBy($this->organizer->fresh())->whereKey($this->event->id)->exists());

            $waiting = new ReflectionMethod(PendingActions::class, 'editable');
            $this->actingAs($this->person);
            $this->assertSame($has, $waiting->invoke(null, Event::query(), collect([$this->hall->id]))->exists());

            $ends = new ReflectionMethod(EventCalendarSync::class, 'endsWithCalendarOf');
            $this->assertSame($has, $ends->invoke(new EventCalendarSync($this->event), $this->hall));

            app(AccountDeletionService::class)->handOver($this->organizer);
            $this->assertSame($has ? $this->person->id : $this->organizer->id, (int) $this->event->fresh()->user_id);
        }
    }

    private function merge(Role $source, Role $target): void
    {
        DB::transaction(fn () => app(MergeSchedule::class)->handle($source->fresh(), $target->fresh()));
    }

    /** @return array{0: ?int, 1: mixed} the survivor's mark and answer */
    private function mergedOnto(mixed $sourceAnswer, bool $sourceRun, mixed $targetAnswer, bool $targetRun): array
    {
        $this->at('since');
        $both = [];
        foreach ([[$sourceAnswer, $sourceRun], [$targetAnswer, $targetRun]] as [$answer, $run]) {
            $venue = $this->createRole($this->person, 'venue', ['name' => 'Hall']);
            if (! $run) {
                $this->empty($venue);
            }
            $this->event->roles()->attach($venue->id, ['is_accepted' => $answer]);
            $both[] = $venue;
        }

        $this->merge(...$both);
        $row = DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $both[1]->id)->first();

        return [(int) $row->gives_rights, $row->is_accepted];
    }

    public function test_two_links_to_one_event_made_one_give_no_more_than_either_gave(): void
    {
        // A yes nobody gave does not answer for people who are still asked, or who said no.
        $this->assertSame([1, null], $this->mergedOnto(true, false, null, true));
        $this->assertSame([1, 0], $this->mergedOnto(true, false, false, true));
        // One nobody ran takes nothing from one that was never theirs, and stays listed.
        $this->assertSame([0, 1], $this->mergedOnto(true, false, true, false));
        $this->assertSame([1, 1], $this->mergedOnto(true, false, true, true));
        // The same person's two venues: what they had, they keep.
        $this->assertSame([1, 1], $this->mergedOnto(true, true, true, true));
        $this->assertSame([1, 1], $this->mergedOnto(true, true, null, true));
        $this->assertSame([LinkRights::AGREED, 1], $this->mergedOnto(true, true, true, false));
        $this->assertSame([0, 1], $this->mergedOnto(null, true, true, false));
    }

    public function test_a_link_moved_to_another_schedule_says_what_it_said(): void
    {
        $this->at('since');
        $other = $this->createRole($this->person, 'venue', ['name' => 'The Hall']);
        $this->merge($this->hall, $other);
        $this->assertSame(0, $this->mark($other));

        $this->at('then');
        $other = $this->createRole($this->person, 'venue', ['name' => 'The Hall']);
        $this->merge($this->hall, $other);
        $this->assertSame(LinkRights::RUN_THEN, $this->mark($other));
    }

    public function test_a_schedule_that_lost_its_people_hands_no_rights_on(): void
    {
        $this->at('then');
        DB::table('role_user')->where('role_id', $this->hall->id)->delete();
        $other = $this->createRole($this->person, 'venue', ['name' => 'The Hall']);
        $this->merge($this->hall, $other);

        $this->assertSame(0, $this->mark($other));
    }

    public function test_nor_does_one_that_lost_its_people_get_any_back_with_new_ones(): void
    {
        $this->at('then');
        DB::table('role_user')->where('role_id', $this->hall->id)->delete();
        $this->merge($this->createRole($this->person, 'venue', ['name' => 'The Hall']), $this->hall);

        $this->assertTrue($this->person->fresh()->isEditor($this->hall->subdomain), 'sanity check: the people came with it');
        $this->assertSame(0, $this->mark($this->hall));
    }

    public function test_a_row_that_says_nothing_gives_nothing(): void
    {
        $this->at('then');
        DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $this->hall->id)->update(['gives_rights' => null]);

        $this->assertFalse((new EventRights($this->person))->canEditEvent(Event::find($this->event->id)));
        $this->assertFalse(Event::managedBy($this->person)->whereKey($this->event->id)->exists());
    }

    public function test_the_migration_fills_old_rows_from_who_runs_the_schedule_today(): void
    {
        $this->at('then');
        $nobodys = $this->createRole($this->createOwner(), 'venue');
        $this->empty($nobodys);
        $this->event->roles()->attach($nobodys->id, ['is_accepted' => true]);
        DB::table('event_role')->update(['gives_rights' => null]);

        $migration = require database_path('migrations/2027_01_01_000001_add_gives_rights_to_event_role_table.php');
        $migration->up();

        $this->assertSame(1, $this->mark($this->hall));
        $this->assertSame(1, $this->mark($this->act));
        $this->assertSame(0, $this->mark($nobodys));

        DB::table('event_role')->where('role_id', $this->hall->id)->update(['gives_rights' => 0]);
        $migration->up();
        $this->assertSame(0, $this->mark($this->hall), 'run again, it changes nothing that is written');
    }

    public function test_before_the_migration_nothing_names_the_column_and_no_link_gives_rights(): void
    {
        $this->at('then');
        $ready = new ReflectionProperty(LinkRights::class, 'ready');
        $ready->setValue(null, false);
        Schema::partialMock()->shouldReceive('hasColumn')->with('event_role', 'gives_rights')->andReturn(false);

        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            $asked[] = $query->sql;
        });

        try {
            $this->assertFalse((new EventRights($this->person))->canEditEvent(Event::find($this->event->id)));
            $this->assertFalse((new EventRights($this->person))->canViewEventData(Event::find($this->event->id)));
            $this->assertFalse(Event::managedBy($this->person)->whereKey($this->event->id)->exists());
            $this->assertFalse(Event::editableBy($this->person)->whereKey($this->event->id)->exists());
            $this->assertTrue(Event::managedBy($this->organizer->fresh())->whereKey($this->event->id)->exists());
            $this->assertTrue(Event::editableBy($this->organizer->fresh())->whereKey($this->event->id)->exists());
            $this->act->ownEvents()->count();
            (new ScheduleActivity($this->person, $this->person->manageableRoles(), 'salt', false))->rail();
            $this->actingAs($this->person)->get(route('home'))->assertOk();

            $new = $this->createEvent($this->act, ['creator_role_id' => $this->act->id]);
            $new->roles()->attach($this->hall->id, ['is_accepted' => true]);
            $this->merge($this->createRole($this->person), $this->hall);

            $this->assertStringNotContainsString('gives_rights', implode("\n", $asked));
        } finally {
            Schema::clearResolvedInstances();
            $ready->setValue(null, false);
        }
    }
}
