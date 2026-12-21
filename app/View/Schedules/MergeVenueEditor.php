<?php

namespace App\View\Schedules;

use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * What the schedule form's Merge venue section starts from (role/edit.blade.php,
 * resources/js/pages/role-edit/merge-venue.js): whether it is drawn (a venue nobody has claimed, when the
 * person editing it runs another venue: App\View\Schedules\EditSchedulePage::mergeCandidates()), the
 * address that says what a merge would move, and the words of its question and its messages.
 */
final class MergeVenueEditor
{
    /** @param  Collection<int, Role>|null  $candidates */
    public function __construct(private Role $role, private ?Collection $candidates) {}

    public function on(): bool
    {
        return $this->role->isVenue() && ! $this->role->isClaimed() && $this->candidates !== null && $this->candidates->count() > 0;
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        if (! $this->on()) {
            return ['mergeVenueOn' => false];
        }

        return [
            'mergeVenueOn' => true,
            'mergePreviewUrl' => route('role.merge_preview', ['subdomain' => $this->role->subdomain]).'?target_subdomain=',
            't' => [
                'please_select' => __('messages.please_select'),
                'an_error_occurred' => __('messages.an_error_occurred'),
                'confirm_merge_venue' => __('messages.confirm_merge_venue'),
                'merge_overlap_warning' => __('messages.merge_overlap_warning'),
            ],
        ];
    }
}
