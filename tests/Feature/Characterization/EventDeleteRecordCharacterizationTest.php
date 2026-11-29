<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Event;
use App\Services\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The audit row the two ways of deleting an event write: by hand from the event (delete()) and by
 * taking back an import (importUndo()). Both go through one helper, deleteEventRecord(), which
 * S2.8 moves to a trait the event and import controllers share (docs/REFACTOR_PLAN.md); planted
 * breaks there showed nothing held whose name the row carries, or that it is written at all.
 */
class EventDeleteRecordCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_deleting_by_hand_records_who_deleted_it_not_who_made_it(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->actingAs($admin)
            ->delete(route('event.delete', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))
            ->assertSessionHas('message', __('messages.event_deleted'));

        $this->assertNull(Event::find($event->id));
        $row = AuditLog::where('action', AuditService::EVENT_DELETE)->where('model_id', $event->id)->sole();
        $this->assertSame($admin->id, $row->user_id);
        $this->assertSame('Event', $row->model_type);
    }

    public function test_undoing_an_import_records_each_event_it_takes_back(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->actingAs($owner);

        $this->get(route('event.show_import_ai', ['subdomain' => $role->subdomain]))->assertOk();
        $this->postJson(route('event.import', ['subdomain' => $role->subdomain]), [
            'name' => 'Imported night',
            'starts_at' => now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s'),
            'duration' => 2,
            'schedule_type' => 'one_time',
        ])->assertOk();
        $event = Event::query()->latest('id')->firstOrFail();
        $this->get(route('event.import_done', ['subdomain' => $role->subdomain]))->assertRedirect();

        $this->post(route('event.import_undo', ['subdomain' => $role->subdomain]))
            ->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))
            ->assertSessionHas('import_undone', ['removed' => 1, 'kept' => 0]);

        $this->assertNull(Event::find($event->id));
        $row = AuditLog::where('action', AuditService::EVENT_DELETE)->where('model_id', $event->id)->sole();
        $this->assertSame($owner->id, $row->user_id);
    }
}
