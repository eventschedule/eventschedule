<?php

namespace Tests\Feature;

use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** A boost and a promotion are paid by a schedule of the person who buys them, never by another one the event is on. */
class BoostPayerTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $act;

    private Role $venue;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        $this->owner = $this->createOwner();
        $this->act = $this->createRole($this->owner, 'talent', ['name' => 'Act']);
        $this->venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'Hall']);
        $this->venue->forceFill(['boost_credit' => 500, 'pm_last_four' => '4242', 'pm_type' => 'visa'])->save();
        $this->event = $this->createEvent($this->act, ['name' => 'Night', 'creator_role_id' => $this->act->id, 'user_id' => $this->owner->id]);
        $this->event->roles()->attach($this->venue->id, ['is_accepted' => true]);
        // The order the event's schedules come in is not what decides.
        $this->event->roles()->detach($this->act->id);
        $this->event->roles()->attach($this->act->id, ['is_accepted' => true]);
    }

    private function named(?Role $role = null): array
    {
        return array_filter(['event_id' => UrlUtils::encodeId($this->event->id), 'role_id' => $role ? UrlUtils::encodeId($role->id) : null]);
    }

    public function test_a_boost_cannot_name_somebody_elses_schedule_as_the_payer(): void
    {
        $this->actingAs($this->owner)->postJson('/boost', $this->named($this->venue) + ['budget' => 10, 'budget_type' => 'lifetime'])->assertForbidden();

        $this->assertSame(0, BoostCampaign::count());
        $this->assertSame('500.00', (string) $this->venue->fresh()->boost_credit);
    }

    public function test_a_schedule_the_person_only_views_does_not_pay_either(): void
    {
        $this->followRole($this->owner, $this->venue, 'viewer');

        $this->actingAs($this->owner)->postJson('/boost', $this->named($this->venue) + ['budget' => 10, 'budget_type' => 'lifetime'])->assertForbidden();
        $this->assertSame('500.00', (string) $this->venue->fresh()->boost_credit);
    }

    public function test_the_payment_never_opens_on_somebody_elses_schedule(): void
    {
        $this->actingAs($this->owner)->postJson('/boost/payment-intent', $this->named($this->venue) + ['budget' => 10])->assertForbidden();

        // With none named, one of the person's own.
        $this->actingAs($this->owner)->postJson('/boost/payment-intent', $this->named() + ['budget' => 10])
            ->assertOk()->assertJsonMissingPath('use_credit')->assertJsonPath('payment_intent_id', fn ($id) => str_starts_with($id, 'test_pi_'));
    }

    public function test_the_page_shows_the_credit_and_the_card_of_the_persons_own_schedule(): void
    {
        foreach ([$this->named(), $this->named($this->venue)] as $asked) {
            $page = $this->actingAs($this->owner)->get('/boost/create?'.http_build_query($asked))->assertOk();

            $this->assertTrue($page->viewData('role')->is($this->act));
            $page->assertDontSee('4242');
        }
    }

    public function test_the_schedule_that_runs_the_event_and_the_venue_each_pay_for_themselves(): void
    {
        $this->actingAs($this->owner)->postJson('/boost', $this->named($this->act) + ['budget' => 10, 'budget_type' => 'lifetime'])->assertOk();
        $this->actingAs($this->venue->user)->postJson('/boost', $this->named($this->venue) + ['budget' => 10, 'budget_type' => 'lifetime'])->assertOk();

        $this->assertEqualsCanonicalizing([$this->act->id, $this->venue->id], BoostCampaign::pluck('role_id')->all());
        $this->assertLessThan(500, (float) $this->venue->fresh()->boost_credit);
    }

    public function test_a_promotion_is_not_paid_by_a_schedule_the_person_only_views(): void
    {
        config(['ads.enabled' => true, 'app.is_nexus' => false]);
        Setting::set('ads_native_enabled', '1');
        $this->followRole($this->owner, $this->venue, 'viewer');

        $this->actingAs($this->owner)->post('/promotions', $this->named($this->venue) + ['budget' => 10, 'pricing_model' => 'cpm'])->assertForbidden();
        $this->assertSame('500.00', (string) $this->venue->fresh()->boost_credit);
    }
}
