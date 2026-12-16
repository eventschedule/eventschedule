<?php

namespace App\View\Events;

use App\Models\Role;
use App\Utils\UrlUtils;

/**
 * What the ticket types of the event form's Tickets tab start from
 * (resources/js/pages/event-edit/EventTicketTypes.vue): the list's words, whether a question asks for
 * its English name too, the deadlines a pass offers, the sub-schedules and the events a pass may
 * cover, whether every type starts open (after a save the server refused, so a message is never
 * inside a folded one) and where the count a new type is numbered by starts. The types themselves
 * are the form's (the data island's tickets, laid over by a refused save in event/edit), because the
 * tab's summary, the presets, the promo codes, the Seating row and the save bar read them too.
 */
final class TicketTypesEditor
{
    /**
     * @param  bool  $tabDrawn  whether the Tickets tab draws its own rows (someone shown the ticket
     *                          setup, and not a team member the preset switch binds): nothing is
     *                          read otherwise
     * @param  bool  $refused  whether the page comes back from a save the server refused
     */
    public function __construct(private Role $role, private bool $tabDrawn, private bool $refused) {}

    /**
     * The component's values, under one key of the island (its lines are a budget). Names somebody
     * else can write (a sub-schedule's, an event's) are in it, so the view prints it with its
     * options spelled out.
     *
     * @param  int  $typeCount  how many types the page opens with
     */
    public function setup(int $typeCount): ?array
    {
        if (! $this->tabDrawn) {
            return null;
        }

        $role = $this->role;
        $passGroupOptions = $role->groups->map(fn ($g) => ['id' => UrlUtils::encodeId($g->id), 'name' => $g->name])->values()->all();
        $passEventOptions = $role->events()->whereNotNull('events.starts_at')->orderBy('events.starts_at', 'desc')->limit(200)->get()->map(fn ($e) => ['id' => UrlUtils::encodeId($e->id), 'name' => $e->name])->unique('id')->values()->all();

        return [
            'words' => $this->words([
                'add_another_ticket_type', 'auto_translated_placeholder', 'close', 'combined_total',
                'combined_total_help', 'description_optional', 'edit', 'english_name', 'events_covered',
                'field_name', 'field_name_required', 'field_options', 'field_required', 'field_type',
                'fixed_amount', 'free', 'individual_quantities', 'individual_quantities_help', 'max_per_order',
                'max_per_order_help', 'name', 'no_events_found', 'options_placeholder',
                'pass_admits_people_including_holder', 'pass_admits_per_event', 'pass_admits_per_event_help',
                'pass_allow_booking_help', 'pass_allow_booking_label', 'pass_cancel_anytime',
                'pass_cancel_cutoff_help', 'pass_cancel_cutoff_label', 'pass_cancel_until_start',
                'pass_coverage', 'pass_coverage_help', 'pass_late_cancel_block', 'pass_late_cancel_forfeit',
                'pass_late_cancel_policy_help', 'pass_late_cancel_policy_label', 'pass_max_uses',
                'pass_max_uses_help', 'pass_no_events_warning', 'pass_no_sub_schedules',
                'pass_or_subscription', 'pass_scope_all_events', 'pass_scope_all_events_help',
                'pass_scope_specific_events', 'pass_scope_sub_schedule', 'pass_seats_per_occurrence',
                'pass_seats_per_occurrence_help', 'pass_shared_capacity_warning', 'pass_type_festival',
                'pass_type_membership', 'pass_type_season', 'pass_type_visit_pass', 'pass_valid_days',
                'pass_valid_days_help', 'percentage', 'price', 'pro', 'quantity', 'remove', 'remove_type',
                'sales_dates', 'search_events', 'seating_band', 'seating_band_none',
                'seating_band_ticket_help', 'seating_quantity_from_plan', 'select_sub_schedule',
                'subscription_toggle_help', 'subscription_type', 'ticket_chip_description',
                'ticket_chip_discount', 'ticket_chip_field', 'ticket_chip_limit', 'ticket_chip_sales_dates',
                'ticket_sales_end_at', 'ticket_sales_start_at', 'ticket_type_placeholder',
                'ticket_type_required', 'ticket_types', 'time', 'type', 'type_date', 'type_dropdown',
                'type_multiline_string', 'type_multiselect', 'type_string', 'type_switch', 'unlimited',
                'volume_discount', 'volume_discount_min_quantity', 'volume_discount_value',
                'tickets_capacity_line', 'sold_reserved', 'seating_seats', 'pass_type_visit_pass_help',
                'pass_type_membership_help', 'pass_type_festival_help', 'pass_type_season_help',
                'pass_cancel_hours_before',
            ]) + [
                'ticket_type_number' => __('messages.ticket_type_number', ['number' => '__N__']),
                'custom_fields_per_ticket' => __('messages.custom_fields').' ('.__('messages.per_ticket').')',
            ],
            // A schedule not in English asks for each question's English name too.
            'englishName' => $role->language_code !== 'en',
            // The deadlines a pass's advance booking offers besides "any time" and "until it starts".
            'cutoffs' => array_map(fn (int $hours) => ['hours' => $hours, 'label' => __('messages.pass_cancel_hours_before', ['hours' => $hours])], [12, 24, 48, 72, 168]),
            'groups' => $passGroupOptions,
            'events' => $passEventOptions,
            'startOpen' => $this->refused,
            'uidCounter' => max(1, $typeCount),
        ];
    }

    /** @param  list<string>  $keys */
    private function words(array $keys): array
    {
        return array_combine($keys, array_map(fn (string $key) => __('messages.'.$key), $keys));
    }
}
