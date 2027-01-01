<?php

namespace App\Jobs;

use App\Mail\BackupImportComplete;
use App\Models\BackupJob;
use App\Services\Backups\BackupImporter;
use App\Services\Messaging\OneSignalService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;

class ProcessBackupImport implements ShouldQueue
{
    use Localizable, Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    protected int $backupJobId;

    protected array $selectedIndices;

    public function __construct(int $backupJobId, array $selectedIndices)
    {
        $this->backupJobId = $backupJobId;
        $this->selectedIndices = $selectedIndices;
    }

    public function handle(): void
    {
        $job = BackupJob::find($this->backupJobId);
        if (! $job || $job->status !== 'pending') {
            return;
        }

        $job->update([
            'status' => 'processing',
            'started_at' => now(),
        ]);

        try {
            $filePath = $job->file_path;
            if (! $filePath || ! Storage::disk('local')->exists($filePath)) {
                $job->update([
                    'status' => 'failed',
                    'error_message' => 'Backup file not found.',
                    'completed_at' => now(),
                ]);

                return;
            }

            // Extract JSON from ZIP
            $zipFullPath = Storage::disk('local')->path($filePath);
            $zip = new \ZipArchive;
            if ($zip->open($zipFullPath) !== true) {
                $job->update([
                    'status' => 'failed',
                    'error_message' => 'Failed to open backup file.',
                    'completed_at' => now(),
                ]);

                return;
            }

            $jsonContent = $zip->getFromName('backup.json');
            $zip->close();

            if ($jsonContent === false) {
                $job->update([
                    'status' => 'failed',
                    'error_message' => 'Invalid backup file: missing data.',
                    'completed_at' => now(),
                ]);

                return;
            }

            $data = json_decode($jsonContent, true, 512);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $job->update([
                    'status' => 'failed',
                    'error_message' => 'Invalid backup file: corrupted data.',
                    'completed_at' => now(),
                ]);

                return;
            }

            // The report's messages and the mail that carries them are the user's to read, so both
            // are written in the user's language rather than the queue worker's.
            $locale = is_valid_language_code($job->user?->language_code) ? $job->user->language_code : 'en';

            $service = new BackupImporter;
            $report = $this->withLocale($locale, fn () => $service->importSchedules($data, $this->selectedIndices, $job->user_id, $job));

            $job->update([
                'status' => 'completed',
                'report' => $report,
                'completed_at' => now(),
            ]);

            // Clean up uploaded file
            Storage::disk('local')->delete($filePath);
            $job->update(['file_path' => null]);

            // Telling the user is not part of the import, so it has a catch of its own, as the
            // export's has: the schedules are in, and "Import failed. Please try again." because a
            // mail server did not answer had them imported a second time.
            try {
                Mail::to($job->user->email)->locale($locale)->send(
                    new BackupImportComplete($report)
                );

                OneSignalService::pushToUser($job->user, [
                    'title_key' => 'messages.push_backup_import_title',
                    'body_key' => 'messages.push_backup_import_body',
                    'url' => app_url(route('profile.edit', [], false)).'#section-backup',
                ], null);
            } catch (\Throwable $notificationFailure) {
                report($notificationFailure);
            }

        } catch (\Exception $e) {
            report($e);
            $job->update([
                'status' => 'failed',
                'error_message' => 'Import failed. Please try again.',
                'completed_at' => now(),
            ]);

            if ($job->file_path) {
                Storage::disk('local')->delete($job->file_path);
                $job->update(['file_path' => null]);
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        report($e);

        $job = BackupJob::find($this->backupJobId);
        if ($job && $job->status !== 'completed') {
            $job->update([
                'status' => 'failed',
                'error_message' => 'Import failed. Please try again.',
                'completed_at' => now(),
            ]);

            if ($job->file_path) {
                Storage::disk('local')->delete($job->file_path);
                $job->update(['file_path' => null]);
            }
        }
    }
}
