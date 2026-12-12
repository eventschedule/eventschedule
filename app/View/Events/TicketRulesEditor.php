<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\Ticketing\EventSelling;
use Illuminate\Support\Arr;
use Illuminate\Support\ViewErrorBag;

/**
 * What the Checkout (Registration form) and Sales rules rows of the event form's Tickets tab start
 * from (resources/js/pages/event-edit/EventCheckout.vue and EventSalesRules.vue): their words, what
 * the server refused in them, and the schedule's own settings they need. The event's fields, the
 * per-order questions and whether unpaid tickets expire are the form's (the data island's event,
 * eventCustomFields and showExpireUnpaid, laid over by a refused save in event/edit), because the
 * rows' summaries and the presets read them too.
 */
final class TicketRulesEditor
{
    public function __construct(private Role $role, private ViewErrorBag $errors) {}

    /** Both components' values, under one key of the island (its lines are a budget). */
    public function setup(): array
    {
        return ['checkout' => $this->checkout(), 'salesRules' => $this->salesRules()];
    }

    private function checkout(): array
    {
        return [
            // A schedule not in English asks for each question's English name too.
            'englishName' => $this->role->language_code !== 'en',
            'contentDir' => content_dir($this->role),
            'variablesUrl' => marketing_url('/docs/creating-schedules#available-variables'),
            // Donations are paid only through a gateway that charges the whole order online, and
            // the amounts checkout offers when none are typed depend on the currency chosen.
            'donationGateways' => Event::DONATION_GATEWAYS,
            'defaultDonationAmounts' => EventSelling::allDefaultDonationAmounts(),
            'errors' => [
                'donation_amounts' => Arr::flatten($this->errors->get('donation_amounts.*')),
                'donation_line' => $this->errors->get('donation_line'),
                'terms_url' => $this->errors->get('terms_url'),
            ],
            'words' => $this->words([
                'donations_need_tickets', 'donations_toggle', 'pro', 'donations_help', 'donations_need_online_payment', 'payment',
                'donation_suggested_amounts', 'donation_suggested_amounts_help', 'donation_custom', 'donation_line',
                'label_optional_suffix', 'donation_line_placeholder', 'ask_for_phone_number', 'ask_for_phone_number_help',
                'field_required', 'country_code', 'order_fields_help', 'field_name', 'field_name_required', 'field_type',
                'type_string', 'type_multiline_string', 'type_switch', 'type_date', 'type_dropdown', 'type_multiselect',
                'english_name', 'auto_translated_placeholder', 'field_options', 'options_placeholder', 'remove', 'add_field',
                'individual_tickets', 'individual_tickets_description', 'individual_tickets_off_for_passes', 'ticket_see_pro',
                'individual_ticket_fields', 'individual_ticket_fields_description', 'terms_url', 'terms_url_help',
                'ticket_notes', 'registration_notes', 'ticket_notes_help', 'show_available_variables',
            ]) + [
                'custom_fields_per_order' => __('messages.custom_fields').' ('.__('messages.per_order').')',
            ],
        ];
    }

    private function salesRules(): array
    {
        return [
            'errors' => [
                'expire_unpaid_tickets' => $this->errors->get('expire_unpaid_tickets'),
            ],
            'words' => $this->words([
                'sell_after_start', 'sell_after_start_help', 'show_unavailable_tickets', 'show_unavailable_tickets_help',
                'expire_unpaid_tickets', 'expire_unpaid_tickets_help', 'after_number_of_hours',
            ]) + [
                'sales_dates_on_ticket_types' => __('messages.sales_dates_on_ticket_types', ['button' => __('messages.add_sales_dates')]),
            ],
        ];
    }

    /** @param  list<string>  $keys */
    private function words(array $keys): array
    {
        $words = [];
        foreach ($keys as $key) {
            $words[$key] = __('messages.'.$key);
        }

        return $words;
    }
}
