<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Models\Group;
use App\Services\CustomFields\ApiCustomFieldValues;
use App\Services\Events\Occurrences;
use App\Services\Ticketing\TicketVolumeDiscount;
use App\Utils\UrlUtils;
use App\View\Events\EventCategory;
use Illuminate\Support\Collection;

/**
 * An event as the API describes it (the API's event resource, and the webhooks' payload). Moved
 * verbatim from App\Models\Event::toApiData() (REFACTOR_PLAN.md P-B); the model keeps a one-line
 * delegate, which WebhookService calls on every model it sends.
 */
final class EventApiData
{
    public function __construct(private Event $event) {}

    public function toApiData()
    {
        $data = new \stdClass;

        if (! $this->event->isPro()) {
            return $data;
        }

        $data->id = UrlUtils::encodeId($this->event->id);
        $data->url = $this->event->getGuestUrl();
        $data->name = $this->event->name;
        $data->short_description = $this->event->short_description;
        $data->description = $this->event->description;
        $data->starts_at = $this->event->starts_at;
        $data->duration = $this->event->duration;
        // Derived, never stored: the same fact as duration, for a client that thinks in end times.
        $data->ends_at = (new Occurrences($this->event))->endsAtUtc();
        $data->category_id = $this->event->category_id;
        $data->category_name = (new EventCategory($this->event))->resolveCategoryName();
        $data->category_color = (new EventCategory($this->event))->resolveCategoryColor();
        $data->is_private = (bool) $this->event->is_private;
        $data->is_draft = (bool) $this->event->is_draft;
        $data->is_internal = (bool) $this->event->is_internal;
        // Read-only here: an event is cancelled and restored through its own endpoints, which do
        // more than flip the flag (connected calendars, boosts, the people registered).
        $data->is_cancelled = (bool) $this->event->is_cancelled;
        $data->cancelled_at = $this->event->cancelled_at?->toIso8601String();
        // The id another system knows this event by (the API sets it; see ApiEventController).
        $data->external_id = $this->event->external_id;
        // By field name, the event's own schedule's fields only, never a private one (issue #141).
        $data->custom_field_values = (object) ApiCustomFieldValues::forApi($this->event);
        $data->is_password_protected = $this->event->isPasswordProtected();
        $data->event_url = $this->event->event_url;
        $data->registration_url = $this->event->registration_url;
        $data->venue_id = $this->event->venue ? UrlUtils::encodeId($this->event->venue->id) : null;
        // ownName(): a venue that is only an address has always read as no name here, and a client
        // that sends back what it read must not have a street looked up as a venue's name.
        $data->venue_name = $this->event->venue?->ownName();
        $data->venue_address1 = $this->event->venue?->address1;
        $data->venue_subdomain = $this->event->venue?->subdomain;

        // Flyer image URL
        $rawFlyer = $this->event->getAttributes()['flyer_image_url'] ?? null;
        $data->flyer_image_url = $rawFlyer ? $this->event->flyer_image_url : null;

        // Recurring config
        $data->schedule_type = $this->event->recurring_frequency ? 'recurring' : 'single';
        if ($this->event->recurring_frequency) {
            $data->recurring_frequency = $this->event->recurring_frequency;
            $data->recurring_interval = $this->event->recurring_interval;
            $data->days_of_week = $this->event->days_of_week;
            $data->recurring_end_type = $this->event->recurring_end_type;
            $data->recurring_end_value = $this->event->recurring_end_value;
        }

        // RSVP
        $data->rsvp_enabled = (bool) $this->event->rsvp_enabled;
        $data->rsvp_limit = $this->event->rsvp_limit;

        // Tickets
        $data->tickets_enabled = (bool) $this->event->tickets_enabled;
        // The schedule's ticket preset these tickets came from (Tickets > Ticket presets), if any.
        $data->ticket_preset_id = $this->event->ticket_preset_id ? UrlUtils::encodeId($this->event->ticket_preset_id) : null;
        // Encoded like every other user-visible id. Present but null on a general-admission event
        // so a subscriber can branch on it without special-casing a missing key.
        $data->seating_plan_id = $this->event->seating_plan_id ? UrlUtils::encodeId($this->event->seating_plan_id) : null;
        if ($this->event->tickets_enabled && $this->event->relationLoaded('tickets')) {
            $data->tickets = $this->event->tickets->map(function ($ticket) {
                $row = [
                    'id' => UrlUtils::encodeId($ticket->id),
                    'type' => $ticket->type,
                    'price' => $ticket->price,
                    'quantity' => $ticket->quantity,
                    'description' => $ticket->description,
                    'sales_start_at' => $ticket->sales_start_at ? $ticket->sales_start_at->toIso8601String() : null,
                    'sales_end_at' => $ticket->sales_end_at ? $ticket->sales_end_at->toIso8601String() : null,
                    'volume_discount' => TicketVolumeDiscount::toGuestPayload($ticket->volume_discount),
                    'is_pass' => (bool) $ticket->is_pass,
                ];

                // Allocated bands. `quantity` above is a derived mirror of the seat count, so a
                // subscriber reading it alone cannot tell an 80-seat band from an 80-cap standing
                // one, nor that the seats must be picked rather than counted.
                if ($ticket->seating_band) {
                    $row['seating_band'] = $ticket->seating_band;
                    $row['is_allocated'] = $ticket->setRelation('event', $this->event)->isAllocated();
                }

                if ($ticket->is_pass) {
                    $row['pass_usage_type'] = $ticket->pass_usage_type;
                    $row['pass_max_uses'] = $ticket->pass_max_uses ?: null;
                    $row['pass_valid_days'] = $ticket->pass_valid_days ?: null;
                    $row['pass_scope'] = $ticket->pass_scope;
                    $row['pass_allow_booking'] = (bool) $ticket->pass_allow_booking;
                    $row['pass_admits_per_event'] = $ticket->admitsPerEvent();
                    $row['pass_covered_count'] = $ticket->pass_scope === 'specific_events'
                        ? count($ticket->pass_event_ids ?? [])
                        : null;
                }

                return $row;
            })->values();

            if ($this->event->relationLoaded('addons')) {
                $data->addons = $this->event->addons->map(function ($addon) {
                    return [
                        'id' => UrlUtils::encodeId($addon->id),
                        'type' => $addon->type,
                        'price' => $addon->price,
                        'quantity' => $addon->quantity,
                        'description' => $addon->description,
                        'image_url' => $addon->image_url ?: null,
                        'url' => $addon->url ?: null,
                    ];
                })->values();
            }
        }

        $data->members = $this->event->members()->mapWithKeys(function ($member) {
            return [UrlUtils::encodeId($member->id) => [
                'name' => $member->name,
                'email' => $member->email,
                'youtube_url' => $member->getFirstVideoUrl(),
            ]];
        });

        [$data->event_parts, $data->faqs] = $this->rows();

        $data->ticket_currency_code = $this->event->ticket_currency_code;
        $data->payment_method = $this->event->payment_method;
        $data->terms_url = $this->event->terms_url;

        // Schedules associated with this event
        if ($this->event->relationLoaded('roles')) {
            // Batch-load groups to avoid N+1 queries on pivot->group
            $groupIds = $this->event->roles->pluck('pivot.group_id')->filter()->unique()->values();
            $groups = $groupIds->isNotEmpty()
                ? Group::whereIn('id', $groupIds)->get()->keyBy('id')
                : collect();

            $data->schedules = $this->event->roles->map(function ($role) use ($groups) {
                $schedule = [
                    'id' => UrlUtils::encodeId($role->id),
                    'subdomain' => $role->subdomain,
                    'name' => $role->name,
                    'type' => $role->type,
                ];

                if ($role->pivot && $role->pivot->group_id) {
                    $group = $groups->get($role->pivot->group_id);
                    if ($group) {
                        $schedule['group'] = [
                            'id' => UrlUtils::encodeId($group->id),
                            'name' => $group->name,
                            'slug' => $group->slug,
                        ];
                    }
                }

                return $schedule;
            })->values();
        }

        $data->created_at = $this->event->created_at ? $this->event->created_at->toIso8601String() : null;
        $data->updated_at = $this->event->updated_at ? $this->event->updated_at->toIso8601String() : null;

        return $data;
    }

    /**
     * The agenda and the FAQ as the API lists them. An FAQ row is its words and its address
     * (`anchor`, the page's `#faq-<anchor>`), never the rendered HTML; unanswered questions are
     * included, since an API client writes them too.
     *
     * @return array{0: Collection, 1: Collection}
     */
    private function rows(): array
    {
        $parts = $this->event->parts->map(fn ($part) => [
            'id' => UrlUtils::encodeId($part->id),
            'name' => $part->name,
            'description' => $part->description,
            'start_time' => $part->start_time,
            'end_time' => $part->end_time,
        ])->values();

        $faqs = $this->event->faqs->map(fn ($faq) => [
            'id' => UrlUtils::encodeId($faq->id),
            'question' => $faq->question,
            'answer' => $faq->answer,
            'anchor' => $faq->anchor,
        ])->values();

        return [$parts, $faqs];
    }
}
