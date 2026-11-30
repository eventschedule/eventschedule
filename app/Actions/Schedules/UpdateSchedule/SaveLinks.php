<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Schedules\ScheduleFormFields;

/**
 * A step of UpdateSchedule: the schedule's video, social and payment links, each list only when the form sent it.
 */
final class SaveLinks
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        if ($input->youtubeLinksSent) {
            $role->youtube_links = ScheduleFormFields::sanitizeLinksJson($input->youtubeLinks);
        }
        if ($input->socialLinksSent) {
            $role->social_links = ScheduleFormFields::sanitizeLinksJson($input->socialLinks, true);
        }
        if ($input->paymentLinksSent) {
            $role->payment_links = ScheduleFormFields::sanitizeLinksJson($input->paymentLinks);
        }
    }
}
