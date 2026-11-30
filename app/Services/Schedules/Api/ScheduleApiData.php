<?php

namespace App\Services\Schedules\Api;

use App\Models\Role;
use App\Utils\UrlUtils;

/**
 * A schedule as data: the API's schedule resource and the webhooks' payload (toApiData()), and the
 * row the event form's pickers carry (toData()). Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); the model keeps a one-line delegate for each.
 */
final class ScheduleApiData
{
    public function __construct(private Role $role) {}

    public function toData()
    {
        $url = $this->role->getGuestUrl();
        $youtubeUrl = $this->role->getFirstVideoUrl();

        $data = $this->role->toArray();
        $data['id'] = UrlUtils::encodeId($data['id']);
        $data['user_id'] = UrlUtils::encodeId($data['user_id']);
        $data['url'] = $url;
        $data['youtube_url'] = $youtubeUrl;

        return $data;
    }

    /**
     * @param  bool  $whateverThePlan  true only where the schedule is being handed to the person
     *                                 who has just made it: POST /api/schedules creates a Free
     *                                 schedule on hosted, and answering that with an empty object
     *                                 told the caller neither its subdomain nor its address.
     */
    public function toApiData(bool $whateverThePlan = false)
    {
        $data = new \stdClass;

        if (! $whateverThePlan && ! $this->role->isPro()) {
            return $data;
        }

        $data->id = UrlUtils::encodeId($this->role->id);
        $data->subdomain = $this->role->subdomain;
        $data->url = $this->role->getGuestUrl();
        $data->type = $this->role->type;
        $data->name = $this->role->name;
        $data->email = $this->role->email;
        $data->phone = $this->role->phone;
        $data->show_phone = $this->role->show_phone;
        $data->website = $this->role->website;
        $data->description = $this->role->description;
        $data->short_description = $this->role->short_description;
        $data->timezone = $this->role->timezone;
        $data->language_code = $this->role->language_code;

        // Profile image URL
        $rawProfileImage = $this->role->getAttributes()['profile_image_url'] ?? null;
        $data->profile_image_url = $rawProfileImage ? $this->role->profile_image_url : null;

        $data->address1 = $this->role->address1;
        $data->city = $this->role->city;
        $data->state = $this->role->state;
        $data->postal_code = $this->role->postal_code;
        $data->country_code = $this->role->country_code;

        $data->created_at = $this->role->created_at ? $this->role->created_at->toIso8601String() : null;
        $data->updated_at = $this->role->updated_at ? $this->role->updated_at->toIso8601String() : null;

        if ($this->role->relationLoaded('groups')) {
            $data->groups = $this->role->groups->map(function ($group) {
                return [
                    'id' => UrlUtils::encodeId($group->id),
                    'name' => $group->name,
                    'slug' => $group->slug,
                    'color' => $group->color,
                ];
            })->values();
        }

        return $data;
    }
}
