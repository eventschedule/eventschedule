<?php

namespace Tests\Feature;

use App\Models\BackupJob;
use App\Models\EventPoll;
use App\Models\Role;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Rows a restore used to lose or refuse (the owner's decisions of 2026-12-03).
 */
class BackupRestoreRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** The restore's report, as it came back. */
    private array $report = [];

    private function roundTrip(Role $role, ?callable $mutate = null): Role
    {
        $exportJob = BackupJob::create(['user_id' => $role->user_id, 'type' => 'export', 'status' => 'processing']);
        $data = app(BackupExporter::class)->exportSchedules([$role->fresh()], false, $exportJob)['json'];
        // What the file carries, not what the exporter holds.
        $data = json_decode(json_encode($data), true);

        if ($mutate) {
            $data = $mutate($data);
        }

        $importJob = BackupJob::create(['user_id' => $role->user_id, 'type' => 'import', 'status' => 'processing']);
        $this->report = app(BackupImporter::class)->importSchedules($data, [0], $role->user_id, $importJob);

        return Role::where('user_id', $role->user_id)->where('id', '!=', $role->id)->latest('id')->firstOrFail();
    }

    /** A backup names no voter, so every vote comes back without one; all of them used to be lost. */
    public function test_a_polls_votes_come_back_without_their_voters(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $poll = EventPoll::create(['event_id' => $event->id, 'question' => 'Which song?', 'options' => ['Blue', 'Green']]);
        foreach ([0, 1, 1] as $option) {
            $poll->votes()->create(['user_id' => $this->createOwner()->id, 'option_index' => $option, 'event_date' => '2031-04-01']);
        }

        $restored = $this->roundTrip($role);

        $copy = EventPoll::whereRelation('event', 'creator_role_id', $restored->id)->sole();
        $this->assertSame([0 => 1, 1 => 2], $copy->getResults('2031-04-01'));
        $this->assertSame([null, null, null], DB::table('event_poll_votes')->where('event_poll_id', $copy->id)->pluck('user_id')->all());

        // One vote a person still holds for the people who vote on it here.
        $voter = $this->createOwner();
        $copy->votes()->create(['user_id' => $voter->id, 'option_index' => 0, 'event_date' => '2031-04-01']);
        $this->expectException(UniqueConstraintViolationException::class);
        $copy->votes()->create(['user_id' => $voter->id, 'option_index' => 1, 'event_date' => '2031-04-01']);
    }
}
