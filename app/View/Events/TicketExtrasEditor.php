<?php

namespace App\View\Events;

/**
 * What the promo codes and the add-ons of the event form's Tickets tab start from
 * (resources/js/pages/event-edit/EventPromoCodes.vue and EventAddons.vue): the address a code's
 * share link starts from, and the two components' words. The codes and the add-ons themselves are
 * the form's (the data island's promoCodesNow and addons, laid over by a refused save in
 * event/edit), because the Tickets row, the presets and the save bar read them too.
 */
final class TicketExtrasEditor
{
    /** @param  string|null  $linkBaseUrl  the event's guest page, or nothing for an event not yet saved */
    public function __construct(private ?string $linkBaseUrl) {}

    /** Both components' values, under one key of the island (its lines are a budget). */
    public function setup(): array
    {
        return ['promoCodes' => $this->promoCodes(), 'addons' => $this->addons()];
    }

    private function promoCodes(): array
    {
        return [
            'linkBaseUrl' => $this->linkBaseUrl,
            'words' => [
                'promo_code' => __('messages.promo_code'),
                'discount_type' => __('messages.discount_type'),
                'percentage' => __('messages.percentage'),
                'fixed_amount' => __('messages.fixed_amount'),
                'discount_value' => __('messages.discount_value'),
                'max_uses' => __('messages.max_uses'),
                'label_optional_suffix' => __('messages.label_optional_suffix'),
                'unlimited' => __('messages.unlimited'),
                'expires_at' => __('messages.expires_at'),
                'time' => __('messages.time'),
                'active' => __('messages.active'),
                'times_used' => __('messages.times_used'),
                'applies_to' => __('messages.applies_to'),
                'all_tickets' => __('messages.all_tickets'),
                'specific_tickets' => __('messages.specific_tickets'),
                'ticket' => __('messages.ticket'),
                'promo_share_link' => __('messages.promo_share_link'),
                'copied' => __('messages.copied'),
                'copy_link' => __('messages.copy_link'),
                'remove' => __('messages.remove'),
                'add_promo_code' => __('messages.add_promo_code'),
            ],
        ];
    }

    private function addons(): array
    {
        return [
            'words' => [
                'name' => __('messages.name'),
                'price' => __('messages.price'),
                'quantity' => __('messages.quantity'),
                'unlimited' => __('messages.unlimited'),
                'description' => __('messages.description'),
                'url' => __('messages.url'),
                'image' => __('messages.image'),
                'choose_file' => __('messages.choose_file'),
                'max_per_order' => __('messages.max_per_order'),
                'max_per_order_help' => __('messages.max_per_order_help'),
                'remove' => __('messages.remove'),
                'add_limit' => __('messages.add_limit'),
                'add_add_on' => __('messages.add_add_on'),
            ],
        ];
    }
}
