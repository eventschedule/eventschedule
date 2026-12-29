<?php

namespace Tests\Feature\Characterization;

use App\Jobs\ExportPersonalData;
use App\Jobs\ProcessBackupExport;
use App\Jobs\ProcessBackupImport;
use App\Models\BackupJob;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The three things the settings page starts that take a while: a backup of schedules, a backup brought
 * back, and everything the account holds about its person. Each leaves a row the page then watches, and
 * one of a kind runs at a time.
 */
class BackupDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private string $upload;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database', 'mail.default' => 'smtp']);
        Queue::fake();
        Storage::fake('local');
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $this->upload = 'backups/'.$this->owner->id.'/import-1.zip';
        Storage::disk('local')->put($this->upload, 'zip');
        $this->actingAs($this->owner);
    }

    private function start(string $type): TestResponse
    {
        return match ($type) {
            'export' => $this->postJson(route('backup.export'), ['role_ids' => [$this->role->id], 'include_images' => '1']),
            'import' => $this->postJson(route('backup.confirm'), ['file_path' => $this->upload, 'selected_indices' => [0, 2]]),
            'personal' => $this->post(route('profile.data_export')),
        };
    }

    /** @return array<string, array{0: string}> */
    public static function types(): array
    {
        return ['a backup' => ['export'], 'a backup brought back' => ['import'], 'my data' => ['personal']];
    }

    private const JOBS = ['export' => ProcessBackupExport::class, 'import' => ProcessBackupImport::class, 'personal' => ExportPersonalData::class];

    #[DataProvider('types')]
    public function test_it_leaves_a_row_and_starts_its_job(string $type): void
    {
        $response = $this->start($type);
        $row = BackupJob::sole();

        $type === 'personal'
            ? $response->assertRedirect(route('profile.edit').'#section-data')->assertSessionHas('message', __('messages.data_export_requested'))
            : $response->assertOk()->assertJson(['job_id' => $row->id]);
        $this->assertSame([$this->owner->id, $type, 'pending'], [$row->user_id, $row->type, $row->status]);
        $this->assertSame(match ($type) {
            'export' => [[$this->role->id], true, null],
            'import' => [null, false, $this->upload],
            'personal' => [[], false, null],
        }, [$row->role_ids, (bool) $row->include_images, $row->file_path]);
        Queue::assertPushed(self::JOBS[$type], 1);
    }

    #[DataProvider('types')]
    public function test_one_of_a_kind_runs_at_a_time(string $type): void
    {
        foreach (['pending', 'processing'] as $status) {
            $running = BackupJob::create(['user_id' => $this->owner->id, 'type' => $type, 'status' => $status]);
            $response = $this->start($type);

            $type === 'personal'
                ? $response->assertSessionHas('message', __('messages.data_export_requested'))
                : $response->assertStatus(422)->assertExactJson(['error' => __('messages.backup_already_processing')]);
            $this->assertSame([$running->id], BackupJob::pluck('id')->all());
            Queue::assertNothingPushed();
            $running->delete();
        }

        // Neither one that is over, one of another kind, nor somebody else's stands in the way.
        BackupJob::create(['user_id' => $this->owner->id, 'type' => $type, 'status' => 'completed']);
        BackupJob::create(['user_id' => $this->owner->id, 'type' => $type, 'status' => 'failed']);
        BackupJob::create(['user_id' => $this->owner->id, 'type' => $type === 'export' ? 'import' : 'export', 'status' => 'processing']);
        BackupJob::create(['user_id' => $this->createOwner()->id, 'type' => $type, 'status' => 'pending']);
        $this->start($type);
        Queue::assertPushed(self::JOBS[$type], 1);
    }

    /** One's own data waits an hour for a job that never ended; the other two are freed by the nightly sweep. */
    #[DataProvider('types')]
    public function test_how_long_one_that_never_ended_stands_in_the_way(string $type): void
    {
        $this->travelTo(now()->subHours(2), fn () => BackupJob::create(['user_id' => $this->owner->id, 'type' => $type, 'status' => 'processing']));

        $this->start($type);

        Queue::assertPushed(self::JOBS[$type], $type === 'personal' ? 1 : 0);
    }

    /** Two presses at once: the second finds the first's row under the lock, and one job runs. */
    #[DataProvider('types')]
    public function test_two_presses_at_once_start_one(string $type): void
    {
        $locked = false;
        DB::listen(function ($query) use (&$locked, $type) {
            if (! $locked && preg_match('/ from `users` .* for update$/', $query->sql)) {
                $locked = true;
                // The other press had the lock first and has let go of it.
                BackupJob::create(['user_id' => $this->owner->id, 'type' => $type, 'status' => 'pending']);
            }
        });

        $this->start($type);

        $this->assertTrue($locked, 'nothing was locked');
        $this->assertSame(1, BackupJob::count());
        Queue::assertNothingPushed();
    }
}
