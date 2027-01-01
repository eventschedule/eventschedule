<?php

namespace Tests\Feature;

use App\Jobs\ProcessBackupImport;
use App\Models\BackupJob;
use App\Models\Role;
use App\Services\Backups\BackupExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

class BackupImportJobTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** "Import failed. Please try again." after the schedules were in had them imported a second time. */
    public function test_an_import_whose_mail_could_not_be_sent_is_still_a_finished_import(): void
    {
        Storage::fake('local');
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['name' => 'Harbor Lane']);
        $export = BackupJob::create(['user_id' => $owner->id, 'type' => 'export', 'status' => 'processing']);
        $data = app(BackupExporter::class)->exportSchedules([$role->fresh()], false, $export)['json'];

        Storage::disk('local')->makeDirectory('backups/'.$owner->id);
        $path = 'backups/'.$owner->id.'/up.zip';
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($path), \ZipArchive::CREATE);
        $zip->addFromString('backup.json', json_encode($data));
        $zip->close();

        $job = BackupJob::create(['user_id' => $owner->id, 'type' => 'import', 'status' => 'pending', 'file_path' => $path]);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Connection could not be established'));

        ProcessBackupImport::dispatchSync($job->id, [0]);

        $job->refresh();
        $this->assertSame(['completed', null], [$job->status, $job->error_message]);
        $this->assertSame('Harbor Lane', $job->report[0]['name'] ?? null);
        $this->assertSame(2, Role::where('user_id', $owner->id)->count());
    }
}
