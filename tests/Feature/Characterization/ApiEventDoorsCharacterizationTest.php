<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\TicketPreset;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The API's two event doors (POST /api/events/{subdomain} and PUT /api/events/{id}), held before
 * ApiEventController::store() and applyUpdate() are shaped into named steps: the answers the
 * other Api* suites did not reach when a break was planted in them.
 *
 * Two plants no test can see, on purpose:
 * - store(): a duplicate external_id whose holder the lookup then cannot find. The unique index
 *   and ExternalIds::eventWithExternalId() ask the same two columns, so only a hard delete of the
 *   holder between the failed insert and the lookup reaches that answer.
 * - applyUpdate(): putting the stored tickets_enabled back when the update did not send it. The
 *   save keeps an absent flag as stored anyway (fill() and SaveEvent::coerceBooleanFlags(), which
 *   asks has()), and a preset that applies names the field itself.
 */
class ApiEventDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function keyFor(User $owner): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $owner->api_key_hash = Hash::make($raw);
        $owner->save();

        return ['X-API-Key' => $raw];
    }

    private function start(): string
    {
        return now()->addWeek()->setTime(18, 0)->format('Y-m-d H:i:s');
    }

    /** On hosted, both doors are a Pro feature: a free schedule's event is refused in so many words. */
    public function test_a_free_schedule_is_refused_on_hosted_by_both_doors(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $free = $this->createRole($owner, 'venue', ['plan_type' => 'free', 'plan_expires' => null]);
        $this->assertFalse($free->fresh()->isPro(), 'sanity check');
        $key = $this->keyFor($owner);

        $this->postJson('/api/events/'.$free->subdomain, ['name' => 'Night', 'starts_at' => $this->start()], $key)
            ->assertForbidden()
            ->assertExactJson(['error' => 'API usage is limited to Pro accounts']);
        $this->assertSame(0, $free->events()->count(), 'nothing was made');

        $event = $this->createEvent($free, ['name' => 'Stored night']);
        $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), ['name' => 'Renamed'], $key)
            ->assertForbidden()
            ->assertExactJson(['error' => 'API usage is limited to Pro accounts']);
        $this->assertSame('Stored night', $event->fresh()->name, 'nothing was written');
    }

    private function pro(string $type = 'venue', array $attrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, $type, $attrs);

        return [$owner, $role, $this->keyFor($owner)];
    }

    /** A new event needs a name, and each ticket type a type; the refusal names the field. */
    public function test_a_new_event_without_a_name_or_a_ticket_type_is_refused(): void
    {
        [, $role, $key] = $this->pro();

        $this->postJson('/api/events/'.$role->subdomain, ['starts_at' => $this->start()], $key)
            ->assertStatus(422)
            ->assertJsonPath('error', 'Validation failed')
            ->assertJsonValidationErrors(['name']);

        $this->postJson('/api/events/'.$role->subdomain, [
            'name' => 'Night',
            'starts_at' => $this->start(),
            'tickets' => [['price' => 10, 'quantity' => 5]],
        ], $key)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tickets.0.type']);

        $this->assertSame(0, $role->events()->count(), 'nothing was made');
    }

    /** 'manual' is the API's old name for cash, and is stored as cash. */
    public function test_manual_is_stored_as_cash(): void
    {
        [, $role, $key] = $this->pro();

        $id = $this->postJson('/api/events/'.$role->subdomain, ['name' => 'Night', 'starts_at' => $this->start(), 'payment_method' => 'manual'], $key)
            ->assertCreated()
            ->json('data.id');

        $this->assertSame('cash', Event::find(UrlUtils::decodeId($id))->payment_method);
    }

    /** A preset named on a new event is applied: its tickets, and the link to it. */
    public function test_a_preset_named_on_a_new_event_is_applied(): void
    {
        [, $role, $key] = $this->pro();
        $preset = TicketPreset::create(['role_id' => $role->id, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Entry', 'price' => 5, 'quantity' => null], ['type' => 'Reduced', 'price' => 3, 'quantity' => null]],
        ]]);

        $id = $this->postJson('/api/events/'.$role->subdomain, ['name' => 'Night', 'starts_at' => $this->start(), 'ticket_preset_id' => $preset->encodeId()], $key)
            ->assertCreated()
            ->json('data.id');

        $event = Event::find(UrlUtils::decodeId($id));
        $this->assertSame($preset->id, (int) $event->ticket_preset_id);
        $this->assertSame(['Entry', 'Reduced'], $event->tickets()->where('is_deleted', false)->orderBy('id')->pluck('type')->all());
    }

    /** A new event that names no visibility takes the schedule's default, whole. */
    public function test_a_new_event_that_names_no_visibility_takes_the_schedules_default(): void
    {
        foreach (['draft' => [true, false, false], 'unlisted' => [false, true, false], 'internal' => [true, false, true]] as $default => [$draft, $private, $internal]) {
            [, $role, $key] = $this->pro('venue', ['default_event_visibility' => $default]);

            $id = $this->postJson('/api/events/'.$role->subdomain, ['name' => 'Night', 'starts_at' => $this->start()], $key)
                ->assertCreated()
                ->json('data.id');

            $event = Event::find(UrlUtils::decodeId($id));
            $this->assertSame([$draft, $private, $internal], [(bool) $event->is_draft, (bool) $event->is_private, (bool) $event->is_internal], $default);
        }
    }

    /** What the save itself refuses (a preset that is not the schedule's) is the API's 422, and nothing is made. */
    public function test_a_new_event_the_save_refuses_is_a_422(): void
    {
        [, $role, $key] = $this->pro();

        $this->postJson('/api/events/'.$role->subdomain, ['name' => 'Night', 'starts_at' => $this->start(), 'ticket_preset_id' => UrlUtils::encodeId(987654)], $key)
            ->assertStatus(422)
            ->assertJsonPath('error', 'Validation failed')
            ->assertJsonValidationErrors(['ticket_preset_id']);

        $this->assertSame(0, $role->events()->count(), 'nothing was made');
    }

    /** An update names a category of the schedule's, and 'manual' is stored as cash there too. */
    public function test_an_update_checks_the_category_and_stores_manual_as_cash(): void
    {
        [, $role, $key] = $this->pro();
        $event = $this->createEvent($role, ['payment_method' => null]);
        $id = UrlUtils::encodeId($event->id);

        $this->putJson('/api/events/'.$id, ['category_id' => 987654], $key)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);

        $this->putJson('/api/events/'.$id, ['payment_method' => 'manual'], $key)->assertOk();
        $this->assertSame('cash', $event->fresh()->payment_method);
    }

    /**
     * An update runs through a schedule the caller runs, never one that turned the event down:
     * the answers are keyed by the fields of the schedule it runs through.
     */
    public function test_an_update_never_runs_through_a_schedule_that_declined_the_event(): void
    {
        $owner = $this->createOwner();
        $key = $this->keyFor($owner);
        $talent = $this->createRole($owner, 'talent', ['event_custom_fields' => [
            'new_0' => ['name' => 'Room', 'type' => 'dropdown', 'options' => 'Garden,Hall', 'index' => 1],
        ]]);
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($venue, ['creator_role_id' => $talent->id, 'is_accepted' => false]);
        $event->roles()->attach($talent->id, ['is_accepted' => true]);

        $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), ['custom_field_values' => ['Room' => 'Hall']], $key)
            ->assertOk();
        $this->assertSame('Hall', $event->fresh()->custom_field_values['new_0'] ?? null);
    }

    /** An event the caller may edit but that is on no schedule they run is refused in so many words. */
    public function test_an_update_with_no_schedule_to_run_through_is_refused(): void
    {
        $owner = $this->createOwner();
        $key = $this->keyFor($owner);
        $talent = $this->createRole($owner, 'talent');
        $theirs = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($theirs, ['creator_role_id' => $talent->id, 'user_id' => $owner->id, 'name' => 'Stored night']);

        $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), ['name' => 'Renamed'], $key)
            ->assertStatus(422)
            ->assertExactJson(['error' => 'No schedule found for this event that you have access to']);
        $this->assertSame('Stored night', $event->fresh()->name);
    }
}
