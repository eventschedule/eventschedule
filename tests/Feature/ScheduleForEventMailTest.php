<?php

namespace Tests\Feature;

use App\Jobs\SendFeedbackEmail;
use App\Jobs\SendQueuedEmail;
use App\Mail\FeedbackNotification;
use App\Mail\NewSaleNotification;
use App\Mail\TicketPurchase;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\NewFanContentNotification;
use App\Services\Mail\RoleMailerService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which schedule an event's mail goes through, and whose people are told about its buyers: the
 * event's own, or a venue or performer that said yes to it and has rights over it. Listing an event
 * is not running it, so a curator's list is never the one, whatever mail server it has and however
 * the schedules are ordered (App\Services\Events\ScheduleForEvent).
 */
class ScheduleForEventMailTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $organizer;

    private Role $act;

    private Event $event;

    private User $lister;

    private Role $list;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->createOwner();
        $this->act = $this->createRole($this->organizer, 'talent', ['name' => 'The Act', 'email' => 'act@gmail.com', 'feedback_enabled' => true]);
        $this->event = $this->createEvent($this->act, ['name' => 'The Show', 'creator_role_id' => $this->act->id, 'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD']);

        $this->lister = $this->createOwner();
        $this->list = $this->createCurator($this->lister, ['name' => 'The List', 'email' => 'list@gmail.com', 'feedback_enabled' => true]);
        $this->giveMailServer($this->list);
        $this->actingAs($this->lister)->post(route('event.curate', ['subdomain' => $this->list->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]));
        $this->assertTrue($this->event->roles()->where('roles.id', $this->list->id)->exists(), 'fixture: the curator lists the event');
        auth()->logout();

        DB::table('role_user')->where('level', 'owner')->update(['notification_settings' => json_encode(['new_sale' => true, 'new_feedback' => true, 'new_fan_content' => true])]);
    }

    private function giveMailServer(Role $schedule): void
    {
        $schedule->forceFill(['email_settings' => Crypt::encryptString(json_encode(['host' => 'smtp.'.$schedule->type.'.test', 'port' => 587, 'username' => 'u', 'password' => 'p', 'from_address' => $schedule->email]))])->save();
        $this->assertTrue($schedule->fresh()->hasEmailSettings(), 'fixture: it has a mail server of its own');
    }

    /** The link of the curator's list older than the event's own, so that it is the first read. */
    private function listFirst(): void
    {
        $link = DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $this->act->id)->first();
        DB::table('event_role')->where('id', $link->id)->update(['id' => DB::table('event_role')->max('id') + 1]);
        $this->assertSame($this->list->id, Event::find($this->event->id)->roles->first()->id, 'fixture: the list is read first');
    }

    private function chosen(): ?int
    {
        return Event::find($this->event->id)->getRoleWithEmailSettings()?->id;
    }

    /** @return array<int, array{mail: object, to: string, through: ?int}> */
    private function queued(string $mail): array
    {
        $read = fn ($job, string $name) => (new ReflectionProperty(SendQueuedEmail::class, $name))->getValue($job);

        return Queue::pushed(SendQueuedEmail::class)
            ->map(fn ($job) => ['mail' => $read($job, 'mailable'), 'to' => $read($job, 'recipient'), 'through' => $read($job, 'roleId')])
            ->filter(fn (array $sent) => $sent['mail'] instanceof $mail)->values()->all();
    }

    private function assertNothingReachedTheList(): void
    {
        foreach ($this->queued(Mailable::class) as $sent) {
            $this->assertNotSame($this->list->id, $sent['through'], $sent['mail']::class.' goes through the curator\'s mail server');
            $this->assertNotContains($sent['to'], [$this->lister->email, $this->list->email], $sent['mail']::class.' is sent to the curator');
        }
    }

    /** A ticket bought, and paid for, or a place taken, on the page of this schedule. */
    private function comesIn(string $what, Role $on): Sale
    {
        $who = ['event_id' => UrlUtils::encodeId($this->event->id), 'event_date' => $this->event->saleEventDateFromStartsAt(), 'name' => 'The Buyer', 'email' => 'the.buyer@gmail.com'];

        if ($what === 'a registration') {
            $this->event->forceFill(['tickets_enabled' => false, 'rsvp_enabled' => true])->save();
            $this->post(route('event.rsvp', ['subdomain' => $on->subdomain]), $who)->assertRedirect()->assertSessionMissing('error');
        } else {
            $ticket = $this->createTicket($this->event, ['type' => 'General', 'quantity' => 50, 'price' => 10]);
            $this->post(route('event.checkout', ['subdomain' => $on->subdomain]), $who + ['tickets' => [UrlUtils::encodeId($ticket->id) => 1]])->assertRedirect()->assertSessionMissing('error');
            $this->actingAs($this->organizer)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId(Sale::sole()->id)]), ['action' => 'mark_paid']);
        }

        $sale = Sale::sole();
        $this->assertSame(['paid', $on->subdomain], [$sale->status, $sale->subdomain], 'fixture: paid, on that page');

        return $sale;
    }

    /** @return array<string, array{0: string, 1: string, 2: bool, 3: bool}> */
    public static function sales(): array
    {
        $cases = [];
        foreach (['a sale', 'a registration'] as $what) {
            foreach (['its own page', 'the list\'s page'] as $page) {
                foreach (['hosted' => true, 'selfhost' => false] as $install => $hosted) {
                    $cases[$what.', on '.$page.', '.$install] = [$what, $page, $hosted, false];
                }
            }
            $cases[$what.', the list read first'] = [$what, 'its own page', false, true];
        }

        return $cases;
    }

    #[DataProvider('sales')]
    public function test_the_ticket_and_the_news_of_it_are_the_events_own(string $what, string $page, bool $hosted, bool $listFirst): void
    {
        config(['app.hosted' => $hosted, 'mail.default' => 'smtp']);
        if ($listFirst) {
            $this->listFirst();
        }
        Queue::fake();

        $this->comesIn($what, $page === 'its own page' ? $this->act : $this->list);

        $tickets = $this->queued(TicketPurchase::class);
        $this->assertSame([['the.buyer@gmail.com', $this->act->id]], array_map(fn ($sent) => [$sent['to'], $sent['through']], $tickets), 'the buyer has the ticket, from the event\'s own schedule');
        $this->assertNothingReachedTheList();

        // On hosted an owner's notice needs a mail server of the schedule's own, which the act has none of.
        $told = array_map(fn ($sent) => $sent['to'], $this->queued(NewSaleNotification::class));
        $this->assertSame($hosted ? [] : [$this->organizer->email], $told);
    }

    public function test_an_organizer_with_a_mail_server_keeps_it(): void
    {
        config(['app.hosted' => true]);
        $this->giveMailServer($this->act);
        Queue::fake();

        $this->comesIn('a sale', $this->list);

        $this->assertSame([$this->act->id], array_column($this->queued(TicketPurchase::class), 'through'));
        $this->assertSame([[$this->organizer->email, $this->act->id]], array_map(fn ($sent) => [$sent['to'], $sent['through']], $this->queued(NewSaleNotification::class)));
        $this->assertNothingReachedTheList();
    }

    public function test_a_curators_own_event_is_its_own(): void
    {
        $this->event->forceFill(['creator_role_id' => $this->list->id, 'user_id' => $this->lister->id])->save();

        $this->assertSame($this->list->id, $this->chosen());

        // Nor does it depend on the list being the one with a mail server.
        $this->list->forceFill(['email_settings' => null])->save();
        DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $this->act->id)->delete();
        $this->assertSame($this->list->id, $this->chosen());
    }

    /** @return array<string, array{0: string, 1: mixed, 2: bool, 3: bool}> */
    public static function links(): array
    {
        $cases = [];
        foreach (['venue', 'talent'] as $type) {
            $cases[$type.' that said yes'] = [$type, true, true, true];
            $cases[$type.' that has not answered'] = [$type, null, true, false];
            $cases[$type.' that said no'] = [$type, false, true, false];
            $cases[$type.' nobody runs'] = [$type, true, false, false];
        }

        return $cases;
    }

    /** What a schedule may not read of an event, its mail server and its people are not handed. */
    #[DataProvider('links')]
    public function test_another_schedule_speaks_for_the_event_once_it_may_read_its_buyers(string $type, mixed $answer, bool $run, bool $speaks): void
    {
        $person = $this->createOwner();
        $other = $this->createRole($person, $type, ['name' => 'The Other', 'email' => 'other@gmail.com']);
        $this->giveMailServer($other);
        if (! $run) {
            $other->users()->detach();
            $other->forceFill(['user_id' => null])->save();
        }
        $this->event->roles()->attach($other->id, ['is_accepted' => $answer]);

        $this->assertSame($speaks ? $other->id : $this->act->id, $this->chosen());
        $this->assertSame($speaks, $person->fresh()->canViewEventData(Event::find($this->event->id)), 'the same rule as reading its buyers');
    }

    public function test_an_old_event_with_no_schedule_of_its_own(): void
    {
        // Before events.creator_role_id: the schedule it was first put on is its own.
        $this->event->forceFill(['creator_role_id' => null])->save();
        $this->assertSame($this->act->id, $this->chosen());

        // First put on a name nobody answered to: the name stands on the ticket, and nobody is told.
        $this->act->users()->detach();
        DB::table('event_role')->where('event_id', $this->event->id)->where('role_id', $this->act->id)->update(['gives_rights' => 0]);
        $this->assertSame($this->act->id, $this->chosen());

        // Somebody runs it since: it is not theirs, and the list is still not the one.
        $this->act->users()->attach($this->createOwner()->id, ['level' => 'owner']);
        $this->assertNull($this->chosen());
    }

    public function test_a_buyer_is_asked_for_feedback_by_the_events_own_schedule(): void
    {
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Queue::fake();
        $sale = $this->comesIn('a sale', $this->list);
        auth()->logout();
        $this->event->forceFill(['starts_at' => Carbon::now()->subHours(74)->format('Y-m-d H:i:s')])->save();
        $sale->forceFill(['event_date' => Event::find($this->event->id)->saleEventDateFromStartsAt()])->save();

        $this->artisan('app:send-feedback-requests')->assertSuccessful();

        $asked = Queue::pushed(SendFeedbackEmail::class);
        $this->assertCount(1, $asked);
        $this->assertSame($this->act->id, (new ReflectionProperty(SendFeedbackEmail::class, 'roleId'))->getValue($asked->first()));

        $at = ['event_id' => UrlUtils::encodeId($this->event->id), 'secret' => $sale->secret];
        $this->get(route('feedback.show', $at))->assertOk()->assertSee('The Act')->assertDontSee('The List');
        $this->post(route('feedback.store', $at), ['rating' => 5, 'comment' => 'Loved it'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([$this->organizer->email], array_column($this->queued(FeedbackNotification::class), 'to'));
        $this->assertNothingReachedTheList();
    }

    public function test_feedback_asked_for_again_is_asked_by_the_events_own_schedule(): void
    {
        $sale = $this->comesIn('a sale', $this->list);

        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        $this->mock(RoleMailerService::class)->shouldReceive('sendForRole')->once()
            ->withArgs(fn (Role $through, string $to) => $through->id === $this->act->id && $to === 'the.buyer@gmail.com')->andReturnTrue();
        $this->actingAs($this->organizer)->postJson(route('sales.resend_feedback', ['sale_id' => UrlUtils::encodeId($sale->id)]))->assertOk();
    }

    public function test_a_fans_comment_is_told_under_the_events_own_schedule(): void
    {
        $this->listFirst();
        $this->event->comments()->create(['user_id' => $this->lister->id, 'comment' => 'What a night', 'is_approved' => false]);
        Notification::fake();

        $this->artisan('app:notify-fan-content-changes')->assertSuccessful();

        Notification::assertSentTo($this->organizer, NewFanContentNotification::class,
            fn ($news) => str_contains($news->toMail($this->organizer)->viewData['actionUrl'], '/'.$this->act->subdomain.'/'));
    }
}
