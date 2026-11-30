<?php

namespace Tests\Feature\Actions;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\SubmitEventRequest;
use App\Actions\Events\SubmitEventRequestInput;
use App\Actions\Events\SubmitEventRequestOutcome;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * SubmitEventRequest on its own, without the door: both of its paths from an input, and that
 * filing asks the same queries however many requests the schedule already holds. The door's
 * validation, account and answer are held by GuestSubmitProtectionTest, TwoFactorDoorsTest and
 * EventRequestSubmitCharacterizationTest.
 */
class SubmitEventRequestTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
    }

    private function curator(bool $requiresAccount): Role
    {
        return $this->createCurator($this->createOwner(), [
            'accept_requests' => true,
            'require_account' => $requiresAccount,
            'require_approval' => true,
            'timezone' => 'Europe/Berlin',
        ]);
    }

    private function input(Role $role, ?User $submitter, string $name = 'Jazz Night'): SubmitEventRequestInput
    {
        $fields = Request::create('/', 'POST', [
            'name' => $name,
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00',
            'duration' => 2,
            'custom_field_values' => [],
        ]);

        return new SubmitEventRequestInput(
            role: $role,
            submitter: $submitter,
            eventFields: EventFields::fromRequest($fields),
            selectedTalentId: null,
            scheduleName: 'Night Owls',
            curatorGroupId: null,
            socialImage: null,
        );
    }

    public function test_a_schedule_that_takes_requests_without_an_account_files_it_as_its_own_waiting(): void
    {
        $role = $this->curator(false);

        $filed = app(SubmitEventRequest::class)->handle($this->input($role, null));

        $this->assertInstanceOf(SubmitEventRequestOutcome::class, $filed);
        $this->assertFalse($filed->isAccepted);
        $this->assertNull($filed->talent);
        $this->assertSame($role->id, Event::findOrFail($filed->event->id)->creator_role_id);
    }

    public function test_a_schedule_that_requires_an_account_files_it_on_a_schedule_made_for_the_submitter(): void
    {
        $role = $this->curator(true);
        $user = $this->createOwner();

        $filed = app(SubmitEventRequest::class)->handle($this->input($role, $user));

        $this->assertInstanceOf(SubmitEventRequestOutcome::class, $filed);
        $this->assertSame('Night Owls', $filed->talent->name);
        $this->assertSame('Europe/Berlin', $filed->talent->timezone);
        $this->assertSame($filed->talent->id, $filed->event->creator_role_id);
        $this->assertNull($filed->event->roles()->where('roles.id', $role->id)->first()->pivot->is_accepted);
    }

    public function test_filing_asks_the_same_queries_however_many_requests_the_schedule_holds(): void
    {
        $role = $this->curator(false);
        $made = 0;
        $runs = 0;

        $this->assertQueriesDoNotGrow(
            function (int $requests) use ($role, &$made) {
                for (; $made < $requests; $made++) {
                    $this->createEvent($role, ['creator_role_id' => $role->id, 'is_accepted' => null]);
                }
            },
            function () use ($role, &$runs) {
                $runs++;
                app(SubmitEventRequest::class)->handle($this->input($role, null, 'Request '.$runs));
            },
            label: 'SubmitEventRequest filing a request',
        );
    }
}
