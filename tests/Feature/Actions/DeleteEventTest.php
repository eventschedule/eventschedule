<?php

namespace Tests\Feature\Actions;

use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteEventInput;
use App\Actions\Events\DeleteEventOutcome;
use App\Actions\Events\DeleteEventRefused;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * DeleteEvent on its own, without a door: what each flag of its input does, and that the refusal
 * asks the same one question however many sales an event has. The doors' words and codes are held
 * by EventDeleteDoorsCharacterizationTest.
 */
class DeleteEventTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
    }

    private function input(Event $event, bool $cancelBooking = true): DeleteEventInput
    {
        return new DeleteEventInput(
            event: $event,
            actorUserId: $this->owner->id,
            cancelBooking: $cancelBooking,
            auditBeforeCancellingBooking: true,
            dismissFeedItem: true,
        );
    }

    public function test_an_event_nobody_bought_is_deleted_and_audited_under_the_actor(): void
    {
        $event = $this->createEvent($this->role);

        $result = app(DeleteEvent::class)->handle($this->input($event));

        $this->assertInstanceOf(DeleteEventOutcome::class, $result);
        $this->assertSame(DeleteEventOutcome::DELETED, $result->kind);
        $this->assertNull(Event::find($event->id));
        $this->assertSame($this->owner->id, AuditLog::where('action', AuditService::EVENT_DELETE)->where('model_id', $event->id)->sole()->user_id);
    }

    public function test_a_booking_is_cancelled_or_refused_as_the_input_asks(): void
    {
        $type = $this->createAppointmentType($this->role);
        $event = $this->createEvent($this->role, ['appointment_type_id' => $type->id]);
        $sale = $this->createSale($event, $this->role, ['status' => 'unpaid']);

        $refused = app(DeleteEvent::class)->handle($this->input($event, cancelBooking: false));
        $this->assertInstanceOf(DeleteEventRefused::class, $refused);
        $this->assertSame(DeleteEventRefused::IS_BOOKING, $refused->code);
        $this->assertSame('unpaid', $sale->fresh()->status);

        $this->assertSame(DeleteEventOutcome::BOOKING_CANCELLED, app(DeleteEvent::class)->handle($this->input($event))->kind);
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertNotNull(Event::find($event->id));
        $this->assertSame(1, AuditLog::where('action', AuditService::EVENT_CANCEL)->where('model_id', $event->id)->count());
    }

    public function test_an_event_with_sales_is_refused_with_one_question_however_many_there_are(): void
    {
        $event = $this->createEvent($this->role);
        $ticket = $this->createTicket($event);
        $made = 0;

        $this->assertQueriesDoNotGrow(
            function (int $sales) use ($event, $ticket, &$made) {
                for (; $made < $sales; $made++) {
                    $this->createSale($event, $this->role, ['status' => 'paid'], $ticket);
                }
            },
            function () use ($event) {
                $result = app(DeleteEvent::class)->handle($this->input($event->fresh()));
                $this->assertInstanceOf(DeleteEventRefused::class, $result);
                $this->assertSame(DeleteEventRefused::HAS_SALES, $result->code);
            },
            label: 'DeleteEvent refusing an event with sales',
        );

        $this->assertNotNull(Event::find($event->id));
        $this->assertSame(0, AuditLog::where('action', AuditService::EVENT_DELETE)->count());
    }
}
