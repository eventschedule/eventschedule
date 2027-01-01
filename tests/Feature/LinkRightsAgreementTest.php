<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Services\Events\EventRights;
use App\Services\Events\LinkRights;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The event's own people give a schedule the rights its link was made without (LinkRights), from the
 * event's form, for one event at a time. Nobody else can, and the schedule's people are told why an
 * event on their page is not theirs to open.
 */
class LinkRightsAgreementTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $organizer;

    private Role $act;

    private Event $event;

    private Role $hall;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->createOwner();
        $this->act = $this->createRole($this->organizer, 'talent', ['name' => 'The Act']);
        $this->event = $this->eventAt($this->act);
        $this->person = $this->createOwner();
        $this->hall = $this->nobodys('Harbour {{ 7 * 7 }} Hall');
        $this->event->roles()->attach($this->hall->id, ['is_accepted' => true]);
    }

    private function eventAt(Role $role, array $with = []): Event
    {
        return $this->createEvent($role, $with + ['creator_role_id' => $role->id, 'user_id' => $role->user_id, 'starts_at' => now()->addDays(7)->setTime(20, 0)]);
    }

    private function nobodys(string $name, string $type = 'venue'): Role
    {
        $schedule = $this->createRole($this->createOwner(), $type, ['name' => $name]);
        DB::table('role_user')->where('role_id', $schedule->id)->delete();
        Role::whereKey($schedule->id)->update(['user_id' => null, 'email' => $this->person->email, 'email_verified_at' => null]);

        return $schedule->fresh();
    }

    /** Somebody runs the hall now. */
    private function claimed(): void
    {
        (new AccountClaims($this->person))->claimRolesByEmail();
        $this->person = $this->person->fresh();
        $this->assertTrue($this->person->isEditor($this->hall->subdomain), 'sanity check: they run it');
    }

    private function form(User $as, ?Role $through = null)
    {
        return $this->actingAs($as)->get(route('event.edit', ['subdomain' => ($through ?? $this->act)->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]));
    }

    private function give(User $as, ?Role $schedule = null, ?Event $event = null, ?Role $through = null)
    {
        return $this->actingAs($as)->post(route('event.give_access', [
            'subdomain' => ($through ?? $this->act)->subdomain,
            'hash' => UrlUtils::encodeId(($event ?? $this->event)->id),
            'schedule_hash' => UrlUtils::encodeId(($schedule ?? $this->hall)->id),
        ]));
    }

    private function mark(?Role $schedule = null, ?Event $event = null): int
    {
        return (int) DB::table('event_role')->where('role_id', ($schedule ?? $this->hall)->id)->where('event_id', ($event ?? $this->event)->id)->value('gives_rights');
    }

    public function test_the_form_says_so_once_somebody_runs_the_schedule(): void
    {
        $this->form($this->organizer)->assertOk()->assertDontSee(__('messages.event_access_give'));

        $this->claimed();

        $this->form($this->organizer)->assertOk()
            ->assertSee(__('messages.event_access_give'))
            // Their name, which the page's Vue must not read as its own.
            ->assertSee('<span v-pre>'.e(__('messages.event_access_notice', ['name' => $this->hall->getDisplayName(false)])).'</span>', false);
    }

    public function test_pressing_it_gives_that_schedule_that_event(): void
    {
        $other = $this->eventAt($this->act);
        $other->roles()->attach($this->hall->id, ['is_accepted' => true]);
        $another = $this->nobodys('The Other Act', 'talent');
        $this->event->roles()->attach($another->id, ['is_accepted' => true]);
        $this->claimed();
        $this->assertFalse((new EventRights($this->person))->canEditEvent($this->event->fresh()));

        $this->give($this->organizer)->assertRedirect(route('event.edit', ['subdomain' => $this->act->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]))
            ->assertSessionHas('message', __('messages.event_access_given', ['name' => $this->hall->name]));

        $this->assertSame(LinkRights::AGREED, $this->mark());
        $this->assertSame(0, $this->mark($another), 'nor was the other schedule');
        $this->assertTrue((new EventRights($this->person))->canEditEvent($this->event->fresh()));
        $this->assertTrue((new EventRights($this->person))->canViewEventData($this->event->fresh()));
        $this->assertFalse((new EventRights($this->person))->runsEvent($this->event->fresh()), 'the event is still its own people\'s to cancel and delete');
        $this->assertFalse((new EventRights($this->person))->canEditEvent($other->fresh()), 'the other event was not asked about');
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.give_rights', 'model_id' => $this->event->id, 'user_id' => $this->organizer->id]);

        $this->form($this->organizer)->assertOk()->assertSee('The Other Act')->assertDontSee(e(__('messages.event_access_notice', ['name' => $this->hall->getDisplayName(false)])), false);
        $this->form($this->person, $this->hall)->assertOk();
    }

    public function test_nobody_but_the_events_own_people_gives_it(): void
    {
        $second = $this->createRole($this->createOwner(), 'talent', ['name' => 'Also Playing']);
        $this->event->roles()->sync([$this->act->id => ['is_accepted' => true], $second->id => ['is_accepted' => true]]);
        $this->event->roles()->attach($this->hall->id, ['is_accepted' => true]);
        $this->claimed();
        $viewer = $this->createOwner();
        $this->act->users()->attach($viewer->id, ['level' => 'viewer']);

        foreach ([$this->person, $viewer, $this->createOwner(), $second->users()->first()] as $i => $somebody) {
            foreach ([$this->act, $this->hall, $second] as $through) {
                $this->give($somebody, through: $through)->assertSessionHas('error', __('messages.not_authorized'));
                $this->assertSame(0, $this->mark(), "person {$i}");
            }
        }

        // Somebody with a say over the event opens its form and is not asked what is not theirs to answer.
        $this->form($second->users()->first(), $second)->assertOk()->assertDontSee(__('messages.event_access_give'));
    }

    public function test_there_is_nothing_to_give_to_a_schedule_nobody_runs_a_list_or_one_the_event_is_not_on(): void
    {
        $curator = $this->createCurator($this->createOwner());
        DB::table('event_role')->insert(['event_id' => $this->event->id, 'role_id' => $curator->id, 'is_accepted' => true]);
        $elsewhere = $this->createRole($this->createOwner(), 'venue');

        foreach ([$this->hall, $curator, $elsewhere] as $schedule) {
            $this->give($this->organizer, $schedule)->assertSessionHas('message', __('messages.event_access_nothing_to_give'));
            $this->assertSame(0, $this->mark($schedule));
        }

        $this->form($this->organizer)->assertOk()->assertDontSee(__('messages.event_access_give'));
    }

    public function test_the_schedules_people_are_told_why(): void
    {
        $this->eventAt($this->hall->fresh(), ['user_id' => $this->organizer->id]);
        $past = $this->eventAt($this->act, ['starts_at' => now()->subDays(30)]);
        $past->roles()->attach($this->hall->id, ['is_accepted' => true]);
        $this->claimed();
        $words = trans_choice('messages.event_access_listed_only', 1, ['count' => 1]);
        $tab = fn (User $as, Role $role) => $this->actingAs($as)->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))->assertOk();

        $this->assertSame(1, LinkRights::listedOnly($this->hall));
        $tab($this->person, $this->hall)->assertSee($words);
        $tab($this->organizer, $this->act)->assertDontSee('id="listed-only-notice"', false);

        $viewer = $this->createOwner();
        $this->hall->users()->attach($viewer->id, ['level' => 'viewer']);
        $tab($viewer, $this->hall)->assertDontSee('id="listed-only-notice"', false);

        $this->give($this->organizer);
        $tab($this->person, $this->hall)->assertDontSee('id="listed-only-notice"', false);
    }
}
