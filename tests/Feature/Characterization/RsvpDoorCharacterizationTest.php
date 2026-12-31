<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Jobs\SendWebhook;
use App\Models\AnalyticsEventsDaily;
use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\Sale;
use App\Models\User;
use App\Models\Webhook;
use App\Queries\Events\EventStock;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What TicketCheckoutController::rsvp() does, pinned before Stage 4 of docs/REFACTOR_PLAN.md
 * moves its transaction into the Rsvp Action: the door's refusals (validation, the event's
 * visibility, a closed registration), the transaction's (a full house, a second registration, a
 * party with one address twice), every column of the registration and its party's rows, and what
 * follows it (the audit row, the day's count, the webhooks in order, the mail).
 */
class RsvpDoorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const FROM = 'https://eventschedule.test/from-the-event-page';

    private function prop(object $object, string $name): mixed
    {
        return (new \ReflectionProperty($object, $name))->getValue($object);
    }

    /** @return array{User, Role, Event} */
    private function rsvpEvent(array $attrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, $attrs + ['rsvp_enabled' => true, 'creator_role_id' => $role->id]);

        return [$owner, $role, $event];
    }

    private function payload(Event $event, array $extra = []): array
    {
        return $extra + [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'Rae Guest',
            'email' => 'rae@gmail.com',
        ];
    }

    private function rsvp(Role $role, array $payload)
    {
        return $this->from(self::FROM)->post(route('event.rsvp', ['subdomain' => $role->subdomain]), $payload);
    }

    public function test_the_door_refuses_before_anything_is_written(): void
    {
        [, $role, $event] = $this->rsvpEvent(['ask_phone' => true, 'require_phone' => true]);

        $this->rsvp($role, $this->payload($event, ['website' => 'x']))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.invalid_request'))->assertSessionHasInput('name', 'Rae Guest');

        $this->rsvp($role, $this->payload($event))->assertSessionHasErrors(['phone']);

        $this->rsvp($role, $this->payload($event, ['event_id' => UrlUtils::encodeId(999999), 'phone' => '1']))->assertNotFound();

        [, , $elsewhere] = $this->rsvpEvent();
        $this->rsvp($role, $this->payload($elsewhere))->assertForbidden();

        $this->assertSame(0, Sale::count());
    }

    public function test_a_party_must_give_each_guest_an_address(): void
    {
        [, $role, $event] = $this->rsvpEvent(['individual_tickets' => true]);

        $this->rsvp($role, $this->payload($event, ['guests' => [['name' => 'Rae', 'email' => 'rae@gmail.com'], ['name' => 'Sam']]]))
            ->assertSessionHasErrors(['guests.1.email']);
    }

    public function test_a_draft_or_a_private_event_answers_as_missing_unless_unlocked(): void
    {
        [, $role, $draft] = $this->rsvpEvent(['is_draft' => true]);
        $this->rsvp($role, $this->payload($draft))->assertNotFound();

        [, $role, $private] = $this->rsvpEvent(['is_private' => true, 'event_password' => 'opensesame']);
        $this->rsvp($role, $this->payload($private))->assertNotFound();

        $this->withSession(['event_password_'.$private->id => true])->rsvp($role, $this->payload($private))->assertRedirect();
        $this->assertSame(1, Sale::count());
    }

    public function test_a_closed_registration_says_so(): void
    {
        [, $role, $event] = $this->rsvpEvent(['rsvp_enabled' => false]);

        $this->rsvp($role, $this->payload($event))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.rsvp_unavailable'))->assertSessionHasInput('email', 'rae@gmail.com');
    }

    public function test_a_hosted_stub_account_is_opened_beside_the_registration(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $owner->forceFill(['timezone' => 'Asia/Tokyo'])->save();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['rsvp_enabled' => true, 'creator_role_id' => $role->id]);
        User::factory()->create(['email' => 'taken@gmail.com']);

        $this->rsvp($role, $this->payload($event, ['email' => 'taken@gmail.com', 'create_account' => 1, 'password' => 'secret-pass-1', 'terms' => 1]))
            ->assertSessionHasErrors(['email']);

        $this->withSession(['utm_params' => ['utm_source' => 'from-session']])
            ->withCookie('utm_params', json_encode(['utm_source' => 'from-cookie']))
            ->rsvp($role, $this->payload($event, ['email' => 'fresh@gmail.com', 'create_account' => 1, 'password' => 'secret-pass-1', 'terms' => 1]))
            ->assertRedirect();

        $user = User::where('email', 'fresh@gmail.com')->sole();
        $this->assertSame(['Asia/Tokyo', 'from-session', 'ticket'], [$user->timezone, $user->utm_source, $user->signup_intent]);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertFalse(session()->has('utm_params'));

        $sale = Sale::where('email', 'fresh@gmail.com')->sole();
        $this->assertSame([$user->id, 'from-cookie'], [$sale->user_id, $sale->utm_source], 'the account forgot the session attribution first');
    }

    public function test_the_transaction_refuses_a_bad_date_a_full_house_and_a_second_registration(): void
    {
        [, $role, $event] = $this->rsvpEvent(['rsvp_limit' => 2]);

        $this->rsvp($role, $this->payload($event, ['event_date' => '2031-02-03']))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.event_date_has_changed'));

        $this->rsvp($role, $this->payload($event))->assertRedirect();
        $this->rsvp($role, $this->payload($event))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.rsvp_already_registered'))->assertSessionHasInput('email', 'rae@gmail.com');

        $this->rsvp($role, $this->payload($event, ['email' => 'two@gmail.com']))->assertRedirect();
        $this->rsvp($role, $this->payload($event, ['email' => 'three@gmail.com']))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.rsvp_full'));

        $this->assertSame(['rae@gmail.com', 'two@gmail.com'], Sale::orderBy('id')->pluck('email')->all());
        $this->assertSame(2, (new EventStock($event->fresh()))->rsvpSoldCount(Carbon::parse($event->starts_at)->format('Y-m-d')));
    }

    public function test_a_party_counts_every_guest_and_refuses_an_address_twice(): void
    {
        [, $role, $event] = $this->rsvpEvent(['individual_tickets' => true, 'rsvp_limit' => 4]);
        $party = fn (array $emails) => ['guests' => array_map(fn ($e) => ['name' => 'G '.$e, 'email' => $e], $emails)];

        $this->rsvp($role, $this->payload($event, $party(['rae@gmail.com', 'rae@gmail.com'])))
            ->assertSessionHas('error', __('messages.duplicate_guest_emails'));

        $this->rsvp($role, $this->payload($event, $party(['rae@gmail.com', 'sam@gmail.com'])))->assertRedirect();
        $this->assertSame(2, (new EventStock($event->fresh()))->rsvpSoldCount(Carbon::parse($event->starts_at)->format('Y-m-d')));

        // A guest already registered stops a new party.
        $this->rsvp($role, $this->payload($event, ['email' => 'lee@gmail.com'] + $party(['lee@gmail.com', 'sam@gmail.com'])))
            ->assertSessionHas('error', __('messages.rsvp_already_registered'));

        // The house is counted before anybody is looked up: three more would pass four.
        $this->rsvp($role, $this->payload($event, ['email' => 'kim@gmail.com'] + $party(['kim@gmail.com', 'sam@gmail.com', 'bob@gmail.com'])))
            ->assertSessionHas('error', __('messages.rsvp_full'));
    }

    public function test_every_column_of_a_party_registration(): void
    {
        config(['app.hosted' => true]);
        [, $role, $event] = $this->rsvpEvent([
            'individual_tickets' => true,
            // The note has no index of its own, so it takes its place in the list: the first.
            'custom_fields' => [
                'note' => ['name' => 'Note', 'type' => 'string'],
                'diet' => ['name' => 'Diet', 'type' => 'multiselect', 'index' => 3],
            ],
        ]);
        $role->forceFill(['translation_language_code' => 'he', 'language_code' => 'en'])->save();
        $campaign = BoostCampaign::create([
            'event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $role->user_id, 'channel' => 'meta',
            'name' => 'Boost', 'status' => 'active', 'billing_status' => 'charged', 'user_budget' => 100,
            'total_charged' => 120, 'actual_spend' => 40,
        ])->id;
        $link = PromoterLink::create(['role_id' => $role->id, 'name' => 'Sam Rivera', 'code' => 'sam', 'commission_percent' => 10]);

        $this->withUnencryptedCookie('cookie_consent', 'analytics.marketing.'.now()->timestamp)
            ->withSession(['utm_params' => ['utm_source' => 'boost', 'utm_medium' => 'paid', 'utm_campaign' => UrlUtils::encodeId($campaign)]])
            ->rsvp($role, $this->payload($event, [
                'lang' => 'en',
                'via' => 'sam',
                'phone' => ' <b>555</b> ',
                'audience_opt_in' => 1,
                'event_custom_values' => ['diet' => [' vegan ', 'nuts'], 'note' => '<i>hi</i> '],
                'guests' => [
                    ['name' => 'Rae Guest', 'email' => 'rae@gmail.com'],
                    ['name' => ' <b>Sam</b> ', 'email' => ' sam@gmail.com ', 'phone' => '<i>777</i>'],
                ],
            ]))
            ->assertRedirect();

        $primary = Sale::where('email', 'rae@gmail.com')->sole();
        $guest = Sale::where('email', 'sam@gmail.com')->sole();

        $this->assertSame(
            ['+555', 'rsvp', 'paid', 0.0, $primary->id, 1, 'en', 'boost', 'paid', UrlUtils::encodeId($campaign), $campaign, $link->id, 'vegan, nuts', 'hi'],
            [$primary->phone, $primary->payment_method, $primary->status, (float) $primary->payment_amount, $primary->group_id, (int) $primary->ad_consent,
                $primary->language_code, $primary->utm_source, $primary->utm_medium, $primary->utm_campaign, $primary->boost_campaign_id,
                $primary->promoter_link_id, $primary->custom_value3, $primary->custom_value1]
        );
        $this->assertSame(
            ['Sam', '+777', 'rsvp', 'paid', $primary->id, $link->id, 'en', 'vegan, nuts', 'hi', null, $primary->event_date],
            [$guest->name, $guest->phone, $guest->payment_method, $guest->status, $guest->group_id, $guest->promoter_link_id,
                $guest->language_code, $guest->custom_value3, $guest->custom_value1, $guest->user_id, $guest->event_date]
        );
        $this->assertSame(32, strlen($primary->secret));
        $this->assertNotSame($primary->secret, $guest->secret);

        $this->assertTrue(RoleSubscriber::where('role_id', $role->id)->where('email', 'rae@gmail.com')->whereNotNull('confirmed_at')->exists());
    }

    public function test_a_newsletter_click_is_kept_on_the_registration(): void
    {
        [, $role, $event] = $this->rsvpEvent();

        $this->withSession(['utm_params' => ['utm_source' => 'newsletter', 'utm_campaign' => UrlUtils::encodeId(4242)]])
            ->rsvp($role, $this->payload($event))->assertRedirect();

        $this->assertSame(4242, (int) Sale::sole()->newsletter_id);
    }

    public function test_what_follows_a_registration(): void
    {
        Bus::fake([SendWebhook::class]);
        [$owner, $role, $event] = $this->rsvpEvent(['individual_tickets' => true]);
        Webhook::create(['user_id' => $owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);

        $response = $this->rsvp($role, $this->payload($event, ['embed' => 1, 'guests' => [
            ['name' => 'Rae Guest', 'email' => 'rae@gmail.com'],
            ['name' => 'Sam Guest', 'email' => 'sam@gmail.com'],
        ]]));

        $primary = Sale::where('email', 'rae@gmail.com')->sole();
        $guest = Sale::where('email', 'sam@gmail.com')->sole();
        $response->assertRedirect(route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $primary->secret]).'?embed=true');

        $audit = AuditLog::where('action', 'sale.checkout')->sole();
        $this->assertSame([$primary->id, 'rsvp:event_id:'.$event->id], [$audit->model_id, $audit->metadata]);

        $this->assertSame(1, (int) AnalyticsEventsDaily::where('event_id', $event->id)->sum('sales_count'));

        $sent = Bus::dispatchedAfterResponse(SendWebhook::class)
            ->map(fn ($job) => $this->prop($job, 'eventType').':'.$this->prop($job, 'payload')['data']->id)
            ->values()->all();
        $p = UrlUtils::encodeId($primary->id);
        $g = UrlUtils::encodeId($guest->id);
        $this->assertSame(["sale.created:$p", "sale.paid:$p", "sale.created:$g", "sale.paid:$g"], $sent);
    }

    public function test_the_confirmation_mail_is_sent(): void
    {
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Queue::fake();
        [, $role, $event] = $this->rsvpEvent();

        $this->rsvp($role, $this->payload($event))->assertRedirect();

        Queue::assertPushed(SendQueuedEmail::class, fn ($job) => $this->prop($job, 'recipient') === 'rae@gmail.com');
    }
}
