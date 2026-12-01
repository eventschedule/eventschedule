@php
    // A gift-card-covered order is a purchase, not a free reservation
    $isFreeReservation = $sale->payment_amount == 0 && ($giftCardAmount ?? 0) == 0;
@endphp
{{ $isFreeReservation ? __('messages.ticket_reservation_confirmation') : __('messages.ticket_purchase_confirmation') }}

{{ __('messages.hello') }} {{ $sale->name }},

{{ $isFreeReservation ? __('messages.thank_you_for_reserving_tickets') : __('messages.thank_you_for_purchasing_tickets') }}

{{ $event->name }}

{{ __('messages.date') }}: {{ $event->is_multi_day ? $event->getDateRangeDisplay($sale->event_date) : $event->getStartDateTime($sale->event_date, true)->localDate(true, false) }}
{{ __('messages.time') }}: {{ $event->getStartEndTime($sale->event_date) }}
{{ __('messages.attendee') }}: {{ $sale->name }}
{{ __('messages.number_of_attendees') }}: {{ $sale->quantity() }}

@php
$regularTickets = $sale->saleTickets->filter(fn($st) => $st->ticket && !$st->ticket->is_addon);
$addonTickets = $sale->saleTickets->filter(fn($st) => $st->ticket && $st->ticket->is_addon);
@endphp
{{ __('messages.ticket_details') }}
@foreach ($regularTickets as $saleTicket)
@php $seatLabels = $saleTicket->seatLabels(); @endphp
{{ $saleTicket->ticket->type ?: __('messages.ticket') }} x {{ $saleTicket->quantity }}
@if (count($seatLabels))
{{ implode(', ', $seatLabels) }}
@endif
@endforeach
@if ($addonTickets->count() > 0)

{{ __('messages.add_ons') }}
@foreach ($addonTickets as $saleTicket)
{{ $saleTicket->ticket->type ?: __('messages.add_on') }} x {{ $saleTicket->quantity }}
@if ($saleTicket->ticket->url)
{{ $saleTicket->ticket->url }}
@endif
@endforeach
@endif

@if ((float) ($sale->donation_amount ?? 0) > 0)
{{ __('messages.donation') }}: {{ \App\Utils\MoneyUtils::format($sale->donation_amount, $event->ticket_currency_code ?: 'USD') }}
{{ __('messages.donation_thanks', ['amount' => \App\Utils\MoneyUtils::format($sale->donation_amount, $event->ticket_currency_code ?: 'USD')]) }}

@endif
@if (($giftCardAmount ?? 0) > 0 && $giftCard)
{{ __('messages.gift_card_applied_summary') }}: -{{ \App\Utils\MoneyUtils::format($giftCardAmount, $giftCard->currency_code) }}
{{ __('messages.gift_card_remaining_balance') }}: {{ \App\Utils\MoneyUtils::format($giftCard->remaining_amount, $giftCard->currency_code) }}

@endif
{{ __('messages.view_your_tickets') }}: {{ $ticketUrl }}
@if ($appleWalletUrl ?? null)
{{ __('messages.add_to_apple_wallet') }}: {{ $appleWalletUrl }}
@endif
@if ($googleWalletUrl)
{{ __('messages.add_to_google_wallet') }}: {{ $googleWalletUrl }}
@endif

@php $ticketNotes = (new \App\View\Events\TicketNotes($event))->parsedTicketNotesText($sale->event_date, $role); @endphp
@if ($ticketNotes && trim($ticketNotes) !== '')
{{ __('messages.important_information') }}:
{{ $ticketNotes }}
@endif
@if (! empty($faq))

{{ __('messages.faq_mail_lead') }} {{ __('messages.faq_read') }}: {!! $faq['url'] !!}
@endif

{{ __('messages.event_support_contact') }}: {{ $event->user->email }}
