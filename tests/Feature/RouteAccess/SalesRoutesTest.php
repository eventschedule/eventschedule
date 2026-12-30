<?php

namespace Tests\Feature\RouteAccess;

use App\Models\EventFeedback;
use App\Models\GiftCard;
use App\Models\TicketWaitlist;
use Carbon\Carbon;
use Tests\Support\RouteAccess\World;

/** Who sees and handles what buyers left: sales, the waitlist, feedback, gift cards, the door. */
class SalesRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'install@people.dev']);
    }

    protected function furnish(World $world): void
    {
        foreach ([$world->role, $world->curator, $world->talent] as $role) {
            $role->fresh()->forceFill(['feedback_enabled' => true, 'gift_cards_enabled' => true, 'email_settings' => ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => 'hall@people.dev', 'from_name' => 'Hall']])->save();
        }
        $world->person = $world->secret('waiting');
        $world->waiting = TicketWaitlist::create(['event_id' => $world->event->id, 'event_date' => $world->sale->event_date, 'name' => $world->person, 'email' => $world->person.'@people.dev', 'subdomain' => $world->role->subdomain, 'status' => 'waiting']);
        $world->card = GiftCard::create(['role_id' => $world->role->id, 'code' => strtoupper($world->name).'CARD', 'secret' => str_repeat($world->name[0], 32), 'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash', 'purchaser_name' => $world->secret('giver'), 'purchaser_email' => $world->secret('giver').'@people.dev', 'recipient_name' => 'Rae', 'recipient_email' => $world->secret('taker').'@people.dev']);

        // Tonight, for the door.
        $world->today = $this->createEvent($world->role, ['name' => ucfirst($world->name).' today', 'creator_role_id' => $world->role->id, 'user_id' => $world->removed->id, 'tickets_enabled' => true, 'starts_at' => Carbon::now()->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $world->todays = $this->createSale($world->today, $world->role, ['name' => $world->secret('early'), 'email' => $world->secret('early').'@people.dev'], $this->createTicket($world->today, ['price' => 10]));

        // A night that is over, with a buyer who was not asked about it yet and one who answered.
        $world->past = $this->createEvent($world->role, ['name' => 'Last night', 'creator_role_id' => $world->role->id, 'user_id' => $world->removed->id, 'tickets_enabled' => true, 'starts_at' => Carbon::now()->subDays(2)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $ticket = $this->createTicket($world->past, ['price' => 10]);
        $world->guest = $this->createSale($world->past, $world->role, ['name' => $world->secret('guest'), 'email' => $world->secret('guest').'@people.dev'], $ticket);
        $answered = $this->createSale($world->past, $world->role, ['name' => $world->secret('critic'), 'email' => $world->secret('critic').'@people.dev'], $ticket);
        EventFeedback::create(['event_id' => $world->past->id, 'sale_id' => $answered->id, 'event_date' => $answered->event_date, 'rating' => 5, 'comment' => $world->secret('praise')]);
    }

    public static function asks(): array
    {
        $sale = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['sale_id' => $its->hash('sale')]] + $more;
        $card = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['gift_card_id' => $its->hash('card')]] + $more;
        $own = fn (string $what, array $more = []) => fn (World $at, World $its) => ['mine' => true, 'gives' => $its->secret($what)] + $more;

        return [
            'POST /sales/action/{sale_id}' => $sale(['with' => ['action' => 'cancel']]),
            'POST /sales/resend-email/{sale_id}' => $sale(),
            'POST /sales/resend-feedback/{sale_id}' => fn (World $at, World $its) => ['to' => ['sale_id' => $its->hash('guest')]],
            'POST /sales/send-feedback-now' => fn () => ['mine' => true],
            'POST /sales/cancel-feedback' => fn () => ['mine' => true],
            'POST /sales/import' => fn (World $at, World $its) => ['with' => [
                'event_id' => $its->hash('event'), 'ticket_id' => $its->hash('ticket'), 'event_date' => $its->sale->event_date, 'default_status' => 'paid',
                'entries' => [['name' => 'New', 'email' => 'new@people.dev', 'quantity' => 1]],
            ]],
            'POST /gift-cards/action/{gift_card_id}' => $card(['with' => ['action' => 'cancel']]),
            'POST /gift-cards/resend-email/{gift_card_id}' => $card(),
            'POST /waitlist/remove/{id}' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('waiting')]],
            'POST /ticket/view/{event_id}/{secret}' => fn (World $at, World $its) => [
                'to' => ['event_id' => $its->hash('today'), 'secret' => $its->todays->secret],
                'no' => __('messages.you_are_not_authorized_to_scan_this_ticket'),
            ],

            'GET /sales' => $own('buyer'),
            'GET /sales/export' => $own('buyer'),
            'GET /sales/export-feedback' => $own('praise'),
            'GET /sales/import' => fn (World $at, World $its) => ['with' => ['role_id' => $its->hash('role'), 'event_id' => $its->hash('event')], 'mine' => true, 'gives' => ucfirst($its->name).' night'],
            'GET /waitlist' => $own('waiting'),
            'GET /scan' => fn (World $at, World $its) => ['mine' => true, 'gives' => ucfirst($its->name).' today'],
            'GET /checkin' => fn (World $at, World $its) => ['mine' => true, 'gives' => ucfirst($its->name).' today'],
            'GET /checkin/{event_id}/stats' => fn (World $at, World $its) => ['to' => ['event_id' => $its->hash('event')], 'gives' => 'total_sold'],
            'GET /checkin/{event_id}/search' => fn (World $at, World $its) => ['to' => ['event_id' => $its->hash('event')], 'with' => ['q' => 'buyer', 'date' => $its->sale->event_date], 'gives' => $its->secret('buyer')],
        ];
    }
}
