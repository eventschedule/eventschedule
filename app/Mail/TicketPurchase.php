<?php

namespace App\Mail;

use App\Mail\Concerns\RepliesToEventSupport;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Calendars\IcsUtils;
use App\Services\Events\Faq\FaqMailLinks;
use App\Services\Media\QrCodeUtils;
use App\Services\Ticketing\TicketInvite;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use App\Utils\UrlUtils;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketPurchase extends Mailable
{
    use Queueable, RepliesToEventSupport, SerializesModels;

    protected $sale;

    protected $event;

    protected $role;

    /**
     * Create a new message instance.
     */
    public function __construct(Sale $sale, Event $event, ?Role $role = null)
    {
        $this->sale = $sale;
        $this->event = $event;
        $this->role = $role;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $fromAddress = config('mail.from.address');
        $fromName = config('mail.from.name');

        // If role has email settings, use those for from address
        if ($this->role && $this->role->hasEmailSettings()) {
            $emailSettings = $this->role->getEmailSettings();
            if (! empty($emailSettings['from_address'])) {
                $fromAddress = $emailSettings['from_address'];
            }
            if (! empty($emailSettings['from_name'])) {
                $fromName = $emailSettings['from_name'];
            }
        }

        // A gift-card-covered order is a purchase, not a free reservation
        $subjectKey = $this->sale->payment_amount == 0 && $this->sale->groupTotalGiftCard() == 0
            ? 'messages.ticket_reservation_confirmation'
            : 'messages.ticket_purchase_confirmation';

        return new Envelope(
            subject: __($subjectKey).' - '.$this->sale->eventAsRead($this->event)->name,
            from: new Address($fromAddress, $fromName),
            replyTo: $this->eventSupportReplyTo($this->event->user?->email),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $ticketUrl = $this->ticketUrl();

        // Our own route, not a signed pay.google.com link: the JWT behind one is short-lived and
        // building it calls Google, neither of which belongs inside a queued mailable. Null when
        // no provider is configured or this sale cannot be offered as a pass, which is what the
        // template branches on.
        $googleWalletUrl = GoogleWalletService::canOffer($this->sale, $this->event)
            ? canonical_url(route('ticket.wallet.google', [
                'event_id' => UrlUtils::encodeId($this->event->id),
                'secret' => $this->sale->secret,
            ], false))
            : null;

        $googleWalletBadge = $googleWalletUrl
            ? public_path('images/wallet/google/'.GoogleWalletService::badgeLocale().'.png')
            : null;

        // Apple's pass is the .pkpass itself, built on tap by our own route (AppleWalletService).
        $appleWalletUrl = AppleWalletService::canOffer($this->sale, $this->event)
            ? canonical_url(route('ticket.wallet.apple', [
                'event_id' => UrlUtils::encodeId($this->event->id),
                'secret' => $this->sale->secret,
            ], false))
            : null;
        $appleWalletBadge = $appleWalletUrl && ($badge = AppleWalletService::badge('png'))
            ? public_path($badge)
            : null;

        // Gift card feedback for the buyer: their deduction plus the balance left on the
        // card at send time (the live balance stays on the card page).
        $giftCardAmount = $this->sale->legTotalGiftCard();
        $giftCard = $this->sale->giftCard;
        if (! $giftCard && $giftCardAmount > 0 && $this->sale->group_id) {
            $giftCard = Sale::where('group_id', $this->sale->group_id)
                ->whereNotNull('gift_card_id')->first()?->giftCard;
        }

        return new Content(
            view: 'emails.ticket_purchase',
            text: 'emails.ticket_purchase_text',
            with: [
                'sale' => $this->sale,
                // In the language the guest bought in: its name, and the calendar links the
                // event block builds from it.
                'event' => $this->sale->eventAsRead($this->event),
                'lang' => $this->sale->linkLanguage($this->role, $this->event),
                'role' => $this->role,
                'ticketUrl' => $ticketUrl,
                'googleWalletUrl' => $googleWalletUrl,
                'googleWalletBadge' => $googleWalletBadge,
                'appleWalletUrl' => $appleWalletUrl,
                'appleWalletBadge' => $appleWalletBadge,
                'giftCardAmount' => $giftCardAmount,
                'giftCard' => $giftCard,
                // "Questions? Read the FAQ", when the event has an answered question.
                'faq' => FaqMailLinks::for($this->sale, $this->event, $this->role, $this->sale->linkLanguage($this->role, $this->event)),
            ]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        // The ticket's QR code, attached rather than shown in the body. The user guide and the
        // marketing pages promise a QR code with every confirmation email, free registrations
        // included. It used to ride along as an inline image stranded in an HTML comment after the
        // body's QR block was hidden (cd43333dc): nothing showed in the body, but mail clients still
        // listed the image. Now it is deliberate, a named attachment every client shows, and the
        // body stays as that commit decided.
        $attachments = [
            Attachment::fromData(fn () => QrCodeUtils::png($this->ticketUrl(false)), 'ticket-qr-code.png')->withMime('image/png'),
        ];

        // The calendar invitation: the mail app shows it with its own add button, and the change
        // and cancellation mails later move it or take it off (TicketInvite).
        $invite = TicketInvite::forSale($this->sale, $this->event, $this->role, 'REQUEST');
        if ($invite !== null) {
            $attachments[] = IcsUtils::attachment($invite, 'REQUEST', 'event.ics');
        }

        return $attachments;
    }

    /**
     * $withLanguage: the link a guest presses opens in the language they bought in. The QR code
     * keeps the bare address, which is what the door reads.
     */
    private function ticketUrl(bool $withLanguage = true): string
    {
        $url = canonical_url(route('ticket.view', [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'secret' => $this->sale->secret,
        ], false));

        return $withLanguage ? Sale::withLanguage($url, $this->sale->linkLanguage($this->role, $this->event)) : $url;
    }
}
