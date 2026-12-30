<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\ScheduleForm;
use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Schedules\SponsorUtils;
use App\Services\Storage\PendingFiles;
use Illuminate\Support\Str;

/** A step of UpdateSchedule: the sponsors of a Pro schedule as the form listed them, with their logos, put on the schedule, which its own save then writes. */
final class SaveSponsors
{
    /** The error that refuses the save, or null: a disk that would not take a logo. */
    public function handle(UpdateScheduleInput $input, ScheduleForm $request, Role $role, PendingFiles $files): ?array
    {
        // Handle sponsor logos (Pro feature). Only on a save that carries the sponsor list: the
        // block rebuilds the stored list from existing_sponsors and deletes every logo file the
        // rebuilt list drops, so read with a default of '[]' a save from anywhere else - an API
        // client, a form that never drew the Sponsors row - deleted every sponsor and its files.
        if ($role->isPro() && ! $input->demoMode && $request->has('existing_sponsors')) {
            $oldSponsors = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
            $oldLogoFiles = array_filter(array_column($oldSponsors, 'logo'));

            // Process existing sponsors (reordered via drag-and-drop). The browser builds this
            // list, so a logo in it is kept only when this schedule already holds it.
            $existingSponsorsJson = $request->input('existing_sponsors', '[]');
            $sponsors = SponsorUtils::keepStoredLogos(json_decode($existingSponsorsJson, true), $oldLogoFiles);

            // Process new sponsor uploads
            $newFiles = $request->file('new_sponsor_logos', []);
            $newNames = $request->input('new_sponsor_names', []);
            $newUrls = $request->input('new_sponsor_urls', []);
            $newTiers = $request->input('new_sponsor_tiers', []);

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            $maxSponsors = config('app.max_sponsors');

            foreach ($newFiles as $index => $file) {
                if (count($sponsors) >= $maxSponsors) {
                    break;
                }

                $extension = strtolower($file->getClientOriginalExtension());
                if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                    continue;
                }

                $filename = strtolower('sponsor_'.Str::random(32).'.'.$extension);
                if (! $files->add($file, $filename)) {
                    return ['new_sponsor_logos' => __('messages.an_error_occurred')];
                }

                $sponsors[] = [
                    'name' => $newNames[$index] ?? '',
                    'logo' => $filename,
                    'url' => ! empty($newUrls[$index]) ? $newUrls[$index] : null,
                    'tier' => $newTiers[$index] ?? '',
                ];
            }

            $sponsors = array_slice($sponsors, 0, $maxSponsors);

            // The files of logos no longer on the list
            $currentLogoFiles = array_filter(array_column($sponsors, 'logo'));
            $orphanedFiles = array_diff($oldLogoFiles, $currentLogoFiles);
            foreach ($orphanedFiles as $orphanedFile) {
                $files->replace($orphanedFile);
            }

            $role->sponsor_logos = ! empty($sponsors) ? json_encode(array_values($sponsors)) : null;

            // "Hidden" is about sponsors that exist. With none left the switch is no longer drawn
            // (role/edit), so left off it stayed off unseen: the next sponsors an owner added were
            // saved hidden, the row said "2", and nothing on the form said they were not showing.
            if (empty($sponsors)) {
                $role->show_sponsors = true;
            }
        }

        return null;
    }
}
