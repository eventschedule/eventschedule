<?php

namespace Tests\Feature\Characterization;

use App\Models\DismissedNextStep;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Dashboard\NextSteps;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Dashboard\NextSteps::items(), held before it is cut into steps (lane 14k): one account with a
 * schedule on each side of every rule that decides its one suggestion, all asked for at once, as
 * the dashboard does. A schedule is named after its case, and the case says which row it gets (or
 * none). DashboardNextStepsTest holds the same rows as a person meets them, one at a time, and the
 * dismissing, the Undo and the off switch.
 *
 * Every schedule has an Instagram account unless its case is about having none, and an upcoming
 * date that needs nothing more has tickets and an FAQ, so no later suggestion answers in place of
 * the one a case is about.
 */
class NextStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $stranger;

    /** @var array<string, string> the case's schedule => the row it is given */
    private array $expected = [];

    /** @var array<int, string> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        config(['app.hosted' => true, 'app.is_nexus' => false]);

        $this->owner = $this->createOwner();
        $this->stranger = $this->createRole($this->createOwner(), 'talent', ['name' => 'Somebody else']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A schedule named after its case, and the row it is expected to get (null for none). */
    private function schedule(string $case, ?string $row, array $attrs = [], string $type = 'venue'): Role
    {
        $this->cases[] = $case;
        if ($row !== null) {
            $this->expected[$case] = $row;
        }

        return $this->createRole($this->owner, $type, $attrs + [
            'name' => $case,
            'social_links' => json_encode([['url' => 'https://www.instagram.com/fixture']]),
        ]);
    }

    private function freeSchedule(string $case, ?string $row, array $attrs = []): Role
    {
        return $this->schedule($case, $row, $attrs + ['plan_type' => 'free', 'plan_expires' => '2025-12-02', 'trial_ends_at' => null]);
    }

    /** An event the schedule made, ten days off unless told. */
    private function event(Role $role, array $attrs = [], int $days = 10): Event
    {
        return $this->createEvent($role, $attrs + ['creator_role_id' => $role->id, 'starts_at' => now()->addDays($days)->format('Y-m-d H:i:s')]);
    }

    /** Somebody else's event, on this schedule with this answer. */
    private function foreign(Role $role, ?bool $accepted, array $attrs = [], int $days = 10): Event
    {
        $event = $this->createEvent($role, $attrs + ['creator_role_id' => $this->stranger->id, 'user_id' => $this->stranger->user_id,
            'starts_at' => now()->addDays($days)->format('Y-m-d H:i:s')]);
        $this->answer($role, $event, $accepted);

        return $event;
    }

    private function answer(Role $role, Event $event, ?bool $accepted): void
    {
        DB::table('event_role')->where('role_id', $role->id)->where('event_id', $event->id)->update(['is_accepted' => $accepted]);
    }

    private function faq(Event $event): Event
    {
        DB::table('event_faqs')->insert(['event_id' => $event->id, 'question' => 'Is there parking?', 'anchor' => 'is-there-parking']);

        return $event;
    }

    /** An upcoming event with tickets (free ones unless told) and an FAQ: nothing is left to ask about it. */
    private function settled(Role $role, int $price = 0): Event
    {
        $event = $this->faq($this->event($role));
        $this->createTicket($event, ['price' => $price]);

        return $event;
    }

    private function dismissed(Role $role, string $type, ?User $by = null): void
    {
        DismissedNextStep::create(['user_id' => ($by ?? $this->owner)->id, 'role_id' => $role->id, 'step_type' => $type]);
    }

    private function waiting(Event $event, string $email, bool $confirmed = true): void
    {
        DB::table('event_interests')->insert(['event_id' => $event->id, 'email' => $email, 'token' => Str::random(64),
            'confirmed_at' => $confirmed ? now() : null]);
    }

    private function galleryImage(Role $role, Event $event, ?string $draft = null): void
    {
        DB::table('gallery_images')->insert(['role_id' => $role->id, 'event_id' => $event->id, 'filename' => 'night.jpg', 'draft_token' => $draft]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(?array $ids = null): array
    {
        $this->actingAs($this->owner->fresh());

        return (new NextSteps)->items(collect($ids ?? Role::where('user_id', $this->owner->id)->pluck('id')))->all();
    }

    /** Every case's schedule got the row its case names, and no other schedule got one. */
    private function assertEachCase(array $rows): void
    {
        $got = array_column($rows, 'type', 'subtitle');
        $this->assertCount(count($rows), $got, 'one row a schedule at the most');
        foreach ($this->cases as $case) {
            $this->assertSame($this->expected[$case] ?? null, $got[$case] ?? null, $case);
        }
        $this->assertCount(count($this->expected), $got);
    }

    private function row(array $rows, string $case): array
    {
        return collect($rows)->firstWhere('subtitle', $case);
    }

    public function test_which_events_make_a_page_busy_unpublished_or_empty(): void
    {
        $this->schedule('no events', 'next_step_first_event');
        $this->schedule('deleted', null, ['is_deleted' => true]);
        $this->event($this->schedule('a public date', 'next_step_tickets'));
        $this->event($this->schedule('a past date', 'next_step_next_event'), days: -40);
        $this->event($this->schedule('an unlisted date', 'next_step_next_event'), ['is_private' => true]);
        $this->event($this->schedule('an internal date', 'next_step_next_event'), ['is_internal' => true]);
        $this->event($this->schedule('an internal draft', 'next_step_next_event'), ['is_internal' => true, 'is_draft' => true]);
        $this->event($this->schedule('a past draft', 'next_step_next_event'), ['is_draft' => true], -40);

        $drafts = $this->schedule('two drafts', 'next_step_publish_event');
        $this->event($drafts, ['is_draft' => true], 20);
        $sooner = $this->event($drafts, ['is_draft' => true], 5);

        // Kept back by a calendar sync: not one to offer publishing.
        $held = $this->event($heldOn = $this->schedule('a draft a calendar sync holds', 'next_step_next_event'), ['is_draft' => true]);
        DB::table('calendar_import_holds')->insert(['event_id' => $held->id, 'role_id' => $heldOn->id, 'reason' => 'private']);

        $this->settled($both = $this->schedule('a draft beside a public date', null));
        $this->event($both, ['is_draft' => true], 5);

        // Its own event counts whatever its own answer to it says.
        $own = $this->schedule('its own event, not answered', 'next_step_tickets');
        $this->answer($own, $this->event($own), null);
        $ownPast = $this->schedule('its own past event, not answered', 'next_step_next_event');
        $this->answer($ownPast, $this->event($ownPast, days: -40), null);
        $ownDraft = $this->schedule('its own draft, not answered', 'next_step_publish_event');
        $this->answer($ownDraft, $this->event($ownDraft, ['is_draft' => true]), null);
        $ownSettled = $this->schedule('its own event, not answered, with tickets', null);
        $this->answer($ownSettled, $this->settled($ownSettled), null);

        // Somebody else's only once accepted.
        $this->foreign($this->schedule('accepted from another', 'next_step_tickets'), true);
        $this->foreign($this->schedule('turned down', 'next_step_first_event'), false);
        $this->foreign($this->schedule('not answered yet', 'next_step_first_event'), null);
        $this->foreign($this->schedule('a draft accepted from another', 'next_step_publish_event'), true, ['is_draft' => true]);
        $this->foreign($this->schedule('a draft turned down', 'next_step_first_event'), false, ['is_draft' => true]);

        // A curator's page is what it lists, and what it merely lists is not its to price or publish.
        $this->foreign($this->schedule('a curator listing', null, type: 'curator'), true);
        $this->foreign($this->schedule('a curator listing a past one', 'next_step_next_event', type: 'curator'), true, days: -40);
        $this->foreign($this->schedule('a curator listing a draft', 'next_step_next_event', type: 'curator'), true, ['is_draft' => true]);
        $this->event($this->schedule('a curator that made one', 'next_step_tickets', type: 'curator'));

        $rows = $this->rows();
        $this->assertEachCase($rows);

        $publish = $this->row($rows, 'two drafts');
        $this->assertSame(__('messages.next_step_publish_event'), $publish['title']);
        $this->assertStringContainsString(UrlUtils::encodeId($sooner->id), $publish['url']);
        $this->assertSame([
            'type' => 'next_step_next_event', 'count' => 1, 'title' => __('messages.next_step_add_next_event'), 'subtitle' => 'a past date',
            'color' => 'blue', 'initial' => 'A', 'photo' => '',
        ], collect($this->row($rows, 'a past date'))->except('url', 'dismiss_schedule')->all());
        $this->assertSame(__('messages.next_step_add_first_event'), $this->row($rows, 'no events')['title']);
        foreach ($rows as $row) {
            $role = Role::where('name', $row['subtitle'])->first();
            $this->assertSame(UrlUtils::encodeId($role->id), $row['dismiss_schedule']);
            $this->assertStringContainsString($role->subdomain, $row['url']);
        }
    }

    public function test_which_tickets_and_sign_ups_answer_the_tickets_row(): void
    {
        $this->settled($this->schedule('free tickets', null));

        $this->createTicket($this->event($this->schedule('a ticket type taken off', 'next_step_tickets')), ['is_deleted' => true]);
        $this->createTicket($this->event($this->schedule('only an add-on', 'next_step_tickets')), ['is_addon' => true, 'price' => 5]);
        $this->event($foreign = $this->schedule('tickets of an event turned down', 'next_step_tickets'));
        $this->createTicket($this->foreign($foreign, false));

        // Sign-ups on everything coming up answer it on a plan that sells, and on any event at all
        // where it cannot sell. One date with no way in is asked about.
        $this->faq($this->event($this->schedule('sign-ups on a paid plan', null), ['rsvp_enabled' => true]));
        $this->event($some = $this->schedule('sign-ups on one of two', 'next_step_tickets'), ['rsvp_enabled' => true]);
        $this->event($some, days: 12);
        $this->faq($this->event($free = $this->freeSchedule('sign-ups on the free plan', null)));
        $this->event($free, ['rsvp_enabled' => true], -40);
        $this->event($freeForeign = $this->freeSchedule('sign-ups of an event turned down', 'next_step_tickets'));
        $this->foreign($freeForeign, false, ['rsvp_enabled' => true]);
        $this->event($this->freeSchedule('the free plan', 'next_step_tickets'));

        // People who asked to be told: two, once each, by an address that was confirmed and for a
        // date to come on an event of the schedule's.
        $asked = $this->schedule('people waiting', 'next_step_tickets');
        $night = $this->event($asked);
        $second = $this->event($asked, days: 12);
        foreach ([[$night, 'ann@gmail.com'], [$night, 'bob@gmail.com'], [$second, 'ann@gmail.com']] as [$event, $email]) {
            $this->waiting($event, $email);
        }
        $this->waiting($night, 'unconfirmed@gmail.com', false);
        $this->waiting($this->event($asked, days: -40), 'past@gmail.com');
        $this->waiting($this->foreign($asked, false), 'declined@gmail.com');

        $noAccounts = $this->schedule('no accounts behind it', 'next_step_tickets', ['social_links' => null]);
        $this->event($noAccounts);

        $rows = $this->rows();
        $this->assertEachCase($rows);

        $waiting = $this->row($rows, 'people waiting');
        $this->assertSame('2 people are waiting to buy - add a ticket type', $waiting['title']);
        $this->assertSame(2, $waiting['waiting']);
        $this->assertFalse($waiting['social_behind']);
        $this->assertSame([
            'type' => 'next_step_tickets', 'count' => 1, 'title' => __('messages.next_step_add_ticket_type'), 'subtitle' => 'no accounts behind it',
            'url' => route('role.view_admin', ['subdomain' => $noAccounts->subdomain, 'tab' => 'schedule']), 'color' => 'blue',
            'dismiss_schedule' => UrlUtils::encodeId($noAccounts->id), 'waiting' => 0, 'social_behind' => true, 'initial' => 'N', 'photo' => '',
        ], $this->row($rows, 'no accounts behind it'));
        $this->assertSame(__('messages.next_step_add_registration'), $this->row($rows, 'the free plan')['title']);
        $this->assertSame(__('messages.next_step_add_ticket_type'), $this->row($rows, 'sign-ups on one of two')['title']);
    }

    public function test_who_is_asked_to_connect_payments(): void
    {
        $this->settled($this->schedule('priced tickets', 'next_step_payments'), 25);
        // A date to come is not asked about here, so a priced past event is still told.
        $this->createTicket($this->event($this->schedule('priced tickets in the past', 'next_step_payments'), days: -40), ['price' => 25]);

        $this->settled($off = $this->schedule('a priced type taken off', null));
        $this->createTicket($this->faq($this->event($off)), ['price' => 25, 'is_deleted' => true]);
        $this->settled($addon = $this->schedule('a priced add-on', null));
        $this->createTicket($this->faq($this->event($addon)), ['price' => 25, 'is_addon' => true]);
        $this->settled($declined = $this->schedule('a priced event turned down', null));
        $this->createTicket($this->foreign($declined, false), ['price' => 25]);

        // Where the plan cannot sell, only an event that may go on selling counts.
        $this->settled($this->freeSchedule('the free plan', null), 25);
        $this->settled($this->freeSchedule('an event that may go on selling', 'next_step_payments'), 25)
            ->forceFill(['tickets_grandfathered_at' => now()])->save();
        $old = function (string $case, array $attrs, array $ticket, int $days = 12) {
            $role = $this->freeSchedule($case, null);
            $this->settled($role, 25);
            $this->createTicket($this->faq($this->event($role, ['tickets_grandfathered_at' => now()] + $attrs, $days)), $ticket);
        };
        $old('one that was cancelled', ['is_cancelled' => true], ['price' => 25]);
        $old('one that has passed', [], ['price' => 25], -40);
        $old('one with free tickets', [], ['price' => 0]);
        $old('one whose priced type was taken off', [], ['price' => 25, 'is_deleted' => true]);
        $old('one with a priced add-on', [], ['price' => 25, 'is_addon' => true]);

        $rows = $this->rows();
        $this->assertEachCase($rows);
        $this->assertSame([
            'type' => 'next_step_payments', 'count' => 1, 'title' => __('messages.next_step_connect_payments'), 'subtitle' => 'priced tickets',
            'url' => route('profile.edit').'#section-payment-methods', 'color' => 'blue', 'initial' => 'P', 'photo' => '',
        ], collect($this->row($rows, 'priced tickets'))->except('dismiss_schedule')->all());

        // A connected gateway answers it for every schedule (the one whose only event has passed
        // is then asked for its next date); a "no" on any schedule, a deleted one too, does as well,
        // and keeps the slot.
        $this->owner->forceFill(['payment_url' => 'https://pay.gmail.com/me'])->save();
        $this->assertSame(['next_step_next_event'], array_column($this->rows(), 'type'));
        $this->owner->forceFill(['payment_url' => null])->save();
        $this->dismissed($this->stranger, 'next_step_payments', User::find($this->stranger->user_id));
        $this->assertCount(3, $this->rows(), 'another person\'s answer is theirs');
        $this->dismissed($this->createRole($this->owner, 'venue', ['is_deleted' => true]), 'next_step_payments');
        $this->assertSame([], $this->rows());
    }

    public function test_the_rows_for_a_schedule_with_nothing_more_pressing(): void
    {
        $gallery = function (string $case, ?string $row, array $attrs = [], int $hours = -72, bool $free = false) {
            $role = $free ? $this->freeSchedule($case, $row) : $this->schedule($case, $row);
            if ($free) {
                $this->faq($this->event($role, ['rsvp_enabled' => true]));
            } else {
                $this->settled($role);
            }

            return [$role, $this->createEvent($role, $attrs + ['creator_role_id' => $role->id, 'name' => 'Spring Social',
                'starts_at' => now()->addHours($hours)->format('Y-m-d H:i:s')])];
        };
        [$recent] = $gallery('a night just over', 'next_step_gallery');
        $this->event($recent, ['name' => 'Older'], -6);
        $gallery('a draft just over', null, ['is_draft' => true]);
        $gallery('an unlisted one', null, ['is_private' => true]);
        $gallery('an internal one', null, ['is_internal' => true]);
        $gallery('a series', null, ['days_of_week' => '1111111', 'recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-12-01']);
        $gallery('fifteen days ago', null, hours: -15 * 24);
        $gallery('five hours ago', null, hours: -5);
        $gallery('on the free plan', null, free: true);
        [$role, $event] = $gallery('a gallery', null);
        $this->galleryImage($role, $event);
        [$role, $event] = $gallery('pictures not saved yet', 'next_step_gallery');
        $this->galleryImage($role, $event, Str::random(32));
        $this->settled($foreign = $this->schedule('somebody else\'s night', null));
        $this->foreign($foreign, true, days: -3);

        $this->settled($this->schedule('no accounts', 'next_step_social', ['social_links' => null]));
        $this->createTicket($unanswered = $this->event($this->schedule('no questions answered', 'next_step_faq'), ['name' => 'Gala']));
        $this->createTicket($this->event($this->schedule('neither', 'next_step_social', ['social_links' => null])));

        $rows = $this->rows();
        $this->assertEachCase($rows);

        $photos = $this->row($rows, 'a night just over');
        $this->assertSame(__('messages.next_step_add_gallery', ['event' => 'Spring Social']), $photos['title']);
        $this->assertStringEndsWith('#section-gallery', $photos['url']);
        $social = $this->row($rows, 'no accounts');
        $this->assertSame(__('messages.next_step_add_social'), $social['title']);
        $this->assertStringEndsWith('?focus=links-tab-social_links#links-tab-social_links', $social['url']);
        $this->assertStringContainsString(UrlUtils::encodeId($unanswered->id), $this->row($rows, 'no questions answered')['url']);

        config(['app.is_nexus' => true]);
        $this->assertSame(__('messages.next_step_add_social_tag'), $this->row($this->rows(), 'no accounts')['title']);
    }

    public function test_a_no_is_remembered_by_schedule_and_suggestion(): void
    {
        $past = fn (Role $role) => $this->event($role, days: -3);

        $this->dismissed($this->schedule('first event: no', null), 'next_step_first_event');
        $this->dismissed($this->schedule('next event: no, first still asked', 'next_step_first_event'), 'next_step_next_event');
        $this->dismissed($role = $this->schedule('next event: no', null), 'next_step_next_event');
        $past($role);
        $this->dismissed($role = $this->schedule('publish: no', null), 'next_step_publish_event');
        $this->event($role, ['is_draft' => true]);
        $this->dismissed($role = $this->schedule('tickets: no', null), 'next_step_tickets');
        $this->event($role);
        $this->dismissed($role = $this->schedule('tickets: no, accounts still asked', 'next_step_social', ['social_links' => null]), 'next_step_tickets');
        $this->event($role);
        $this->dismissed($role = $this->schedule('photos: no, and its place kept', null, ['social_links' => null]), 'next_step_gallery');
        $this->settled($role);
        $past($role);
        $this->dismissed($role = $this->schedule('accounts: no', null, ['social_links' => null]), 'next_step_social');
        $this->settled($role);
        $this->dismissed($role = $this->schedule('accounts: no, questions still asked', 'next_step_faq', ['social_links' => null]), 'next_step_social');
        $this->createTicket($this->event($role));
        $this->dismissed($role = $this->schedule('questions: no', null), 'next_step_faq');
        $this->createTicket($this->event($role));
        $this->dismissed($role = $this->schedule('another editor\'s no', 'next_step_tickets'), 'next_step_tickets', User::factory()->create());
        $this->event($role);

        // The setup guide's "No tickets needed" and "not now" about accounts are answers as well.
        $guided = $this->schedule('both answered in the guide', null, ['social_links' => null]);
        $this->event($guided);
        $guide = ['role_id' => $guided->id, 'started_at' => now()->subDays(5)->toIso8601String(), 'skipped' => ['tickets', 'social']];
        $this->owner->forceFill(['setup_guide' => $guide])->save();

        $this->actingAs($this->owner->fresh());
        $steps = new NextSteps;
        $ids = $this->owner->editor()->pluck('roles.id');
        $this->assertEachCase($steps->items($ids)->all());
        $this->assertTrue($steps->nextStepsDismissedBefore);

        // Long after the guide began, "not now" about accounts has worn off; "No tickets needed" has not.
        $this->owner->forceFill(['setup_guide' => ['started_at' => now()->subDays(60)->toIso8601String()] + $guide])->save();
        $this->assertSame('next_step_social', $this->row($this->rows(), 'both answered in the guide')['type']);

        // Nothing is offered, and nothing remembered, for no schedules or with suggestions off.
        $this->assertSame([], $steps->items(collect())->all());
        $this->assertFalse($steps->nextStepsDismissedBefore);
        $this->assertSame([], $steps->items(collect([0]))->all());
        $steps->items($ids);
        $this->owner->forceFill(['suggestions_off_at' => now()])->save();
        $this->actingAs($this->owner->fresh());
        $this->assertSame([], $steps->items($ids)->all());
        $this->assertFalse($steps->nextStepsDismissedBefore);

        // Nobody signed in at all.
        auth()->logout();
        $this->assertSame([], $steps->items($ids)->all());
    }

    /** The network prompt's and the home address prompt's answers share the table and are not this list's. */
    public function test_another_prompts_no_is_not_this_lists(): void
    {
        $role = $this->schedule('busy', 'next_step_tickets');
        $this->event($role);
        $this->dismissed($role, DismissedNextStep::FEDERATION_LISTING);
        $this->actingAs($this->owner);

        $steps = new NextSteps;
        $this->assertEachCase($steps->items(collect([$role->id]))->all());
        $this->assertFalse($steps->nextStepsDismissedBefore);
    }

    public function test_the_rows_come_in_the_order_of_what_they_are_worth(): void
    {
        $this->createTicket($this->event($this->schedule('questions', 'next_step_faq')));
        $this->settled($this->schedule('accounts', 'next_step_social', ['social_links' => null]));
        $this->settled($gallery = $this->schedule('photos', 'next_step_gallery', ['profile_image_url' => 'face.png']));
        $this->event($gallery, days: -3);
        $this->event($this->schedule('publish', 'next_step_publish_event'), ['is_draft' => true]);
        $this->event($this->schedule('next', 'next_step_next_event'), days: -40);
        $this->schedule('first', 'next_step_first_event');
        $this->settled($this->schedule('payments', 'next_step_payments'), 25);
        $this->event($this->schedule('tickets', 'next_step_tickets'));

        $rows = $this->rows();

        $this->assertEachCase($rows);
        $this->assertSame(['tickets', 'payments', 'publish', 'next', 'first', 'photos', 'accounts', 'questions'], array_column($rows, 'subtitle'));
        $this->assertSame(range(0, 7), array_keys($rows));
        $this->assertSame('P', $this->row($rows, 'photos')['initial']);
        $this->assertStringContainsString('face', $this->row($rows, 'photos')['photo']);

        // Only the schedules it is asked about.
        $this->assertSame(['tickets'], array_column($this->rows([Role::where('name', 'tickets')->value('id')]), 'subtitle'));
    }
}
