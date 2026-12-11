<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The backup tool names each schedule's type beside its name, in the export's list and in an
 * import's preview. Both printed the type as stored, so the standard schedule read "Talent" in the
 * one and "talent" in the other, a word no screen may say (App\Services\Schedules\ScheduleTypeLabel).
 */
class BackupScheduleTypeLabelTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_export_list_names_each_type_in_words(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent', ['name' => 'Quartet']);
        $this->createRole($owner, 'venue', ['name' => 'Hall']);

        $content = $this->actingAs($owner)->get('/settings')->assertOk()->getContent();

        $this->assertStringContainsString('"type_label":"'.__('messages.schedule_type_talent').'"', $content);
        $this->assertStringContainsString('"type_label":"'.__('messages.venue').'"', $content);
        $this->assertStringNotContainsString('"type_label":"Talent"', $content);
    }

    public function test_an_imports_preview_names_each_type_in_words(): void
    {
        Storage::fake('local');
        $owner = $this->createOwner();

        $zipPath = tempnam(sys_get_temp_dir(), 'bk').'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('backup.json', json_encode([
            'meta' => ['version' => '1.0', 'exported_at' => now()->toIso8601String(), 'includes_images' => false],
            'schedules' => [
                ['role' => ['subdomain' => 'quartet'.strtolower(Str::random(6)), 'name' => 'Quartet', 'type' => 'talent', 'email' => 'quartet@gmail.com', 'timezone' => 'UTC'],
                    'events' => [], 'groups' => [], 'newsletters' => [], 'segments' => []],
                ['role' => ['subdomain' => 'hall'.strtolower(Str::random(6)), 'name' => 'Hall', 'type' => 'curator', 'email' => 'hall@gmail.com', 'timezone' => 'UTC'],
                    'events' => [], 'groups' => [], 'newsletters' => [], 'segments' => []],
            ],
        ]));
        $zip->close();

        $upload = $this->actingAs($owner)->post(route('backup.upload'), [
            'file' => new UploadedFile($zipPath, 'backup.zip', 'application/zip', null, true),
        ])->assertOk();
        @unlink($zipPath);

        $this->assertSame([__('messages.schedule_type_talent'), __('messages.curator')], array_column($upload->json('preview'), 'type_label'));

        // The preview prints the words, not the stored type.
        $content = $this->actingAs($owner)->get('/settings')->getContent();
        $this->assertStringContainsString('({{ schedule.type_label }})', $content);
        $this->assertStringNotContainsString('{{ schedule.type }}', $content);
    }
}
