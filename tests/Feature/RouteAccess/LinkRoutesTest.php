<?php

namespace Tests\Feature\RouteAccess;

use App\Models\EventInterest;
use App\Models\GiftCard;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\RoleSubscriber;
use App\Models\RoleTransfer;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\SaleInstallmentPlan;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Services\Appointments\AppointmentService;
use App\Services\Mail\NotificationEmailService;
use App\Services\Mail\UnsubscribeLinks;
use App\Services\Newsletters\NewsletterService;
use App\Services\Ticketing\PassBookingService;
use App\Services\VendorMaps\VendorMapKinds;
use App\Services\VendorMaps\VendorMapStructure;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/**
 * Pages opened by a link and no account: a ticket, a booking, a gift card, a payment plan, the links at
 * the foot of a mail. Each is asked with the link the server wrote, and with ones that are not it: made
 * up, or the right secret of something else of the same organizer's.
 */
class LinkRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config(['services.google.wallet_issuer_id' => 'one']);
    }

    protected function furnish(World $world): void
    {
        $role = $world->role;
        DB::table('users')->whereIn('id', [$world->owner->id, $world->removed->id])->update(['stripe_account_id' => 'acct_1', 'stripe_completed_at' => now()]);
        DB::table('roles')->where('id', $role->id)->update(['feedback_enabled' => true, 'notification_email' => "box-{$world->name}@people.dev", 'notification_email_verified_at' => null]);
        $over = $this->createEvent($role, ['name' => 'Last week', 'creator_role_id' => $role->id, 'starts_at' => now()->subWeek()->format('Y-m-d H:i:s')]);
        $world->free = $this->createSale($world->event, $role, ['name' => $world->secret('rsvp'), 'payment_method' => 'rsvp']);
        $world->came = $this->createSale($over, $role, ['name' => $world->secret('guest')]);
        DB::table('sales')->where('id', $world->sale->id)->update(['order_id' => $world->sale->id]);

        $pass = $this->createTicket($world->event, ['type' => 'Pass', 'quantity' => 100, 'price' => 50, 'is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_scope' => 'this_event', 'pass_allow_booking' => true]);
        $world->pass = $this->createSale($world->event, $role, ['name' => $world->secret('holder')], $pass);

        $type = $this->createAppointmentType($role, ['name' => 'Lesson', 'requires_approval' => false, 'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']])]);
        $slots = app(AppointmentService::class)->availableSlots($type, Carbon::now($type->timezone())->addDays(5)->format('Y-m-d'), 1)['days'];
        [$first, $world->otherSlot] = array_column(reset($slots), 'utc');
        $world->booked = Sale::findOrFail(app(AppointmentService::class)->book($type, $role, ['name' => $world->secret('pupil'), 'email' => $world->secret('pupil').'@people.dev', 'slot' => $first, 'guest_timezone' => 'UTC'])->id);

        $world->card = GiftCard::create(['role_id' => $role->id, 'code' => strtoupper($world->name).'CARD', 'secret' => str_repeat($world->name[0], 32), 'amount' => 50, 'remaining_amount' => 30, 'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash', 'purchaser_name' => $world->secret('giver'), 'purchaser_email' => 'g@people.dev', 'recipient_name' => $world->secret('given'), 'recipient_email' => 'r@people.dev']);
        $world->plan = SaleInstallmentPlan::create(['sale_id' => $world->sale->id, 'currency' => 'USD', 'total_amount' => 10, 'amount_paid' => 0, 'installment_count' => 2, 'status' => 'active', 'secret' => str_repeat($world->name[1], 32)]);
        foreach ([1, 2] as $n) {
            SaleInstallment::create(['sale_installment_plan_id' => $world->plan->id, 'sequence' => $n, 'amount' => 5, 'due_at' => now()->addMonths($n), 'status' => 'scheduled']);
        }

        $newsletter = Newsletter::create(['role_id' => $role->id, 'user_id' => $world->owner->id, 'subject' => 'News', 'status' => 'sent', 'blocks' => []]);
        $world->reader = NewsletterRecipient::create(['newsletter_id' => $newsletter->id, 'email' => $world->secret('reader').'@people.dev', 'token' => "reader{$world->name}", 'status' => 'sent']);
        $world->asked = RoleSubscriber::create(['role_id' => $role->id, 'email' => $world->secret('asked').'@people.dev', 'token' => "asked{$world->name}", 'confirm_token' => "confirm{$world->name}"]);
        $world->hears = RoleSubscriber::create(['role_id' => $role->id, 'email' => $world->secret('hears').'@people.dev', 'token' => "hears{$world->name}", 'confirmed_at' => now()]);
        User::factory()->create(['email' => $world->hears->email, 'password' => null]);
        $world->interest = EventInterest::create(['event_id' => $world->event->id, 'event_date' => '', 'email' => $world->secret('keen').'@people.dev', 'token' => "keen{$world->name}", 'confirmed_at' => now(), 'source' => 'event_page']);
        $world->transfer = RoleTransfer::create(['role_id' => $role->id, 'from_user_id' => $world->owner->id, 'to_email' => 'next@people.dev', 'token' => "transfer{$world->name}", 'status' => 'pending', 'keep_previous_owner' => true, 'expires_at' => now()->addWeek()]);
        $this->market($world);
    }

    private function market(World $world): void
    {
        $market = $this->createEvent($world->role, ['name' => 'Market', 'creator_role_id' => $world->role->id, 'days_of_week' => '0000010', 'recurring_frequency' => 'weekly', 'duration' => 6, 'starts_at' => Carbon::now()->addWeek()->next(Carbon::FRIDAY)->setTime(15, 0)->format('Y-m-d H:i:s')]);
        $world->map = VendorMap::create(['role_id' => $world->role->id, 'kind' => 'market', 'event_id' => $market->id]);
        $world->map->forceFill(['claim_token' => "claim{$world->name}", 'enabled' => true, 'claims_open' => true])->save();
        VendorMapStructure::save($world->map, ['revision' => 0, 'areas' => [], 'landmarks' => [], 'spots' => [['label' => '1', 'x' => 70, 'y' => 40, 'w' => 60, 'h' => 40], ['label' => '2', 'x' => 170, 'y' => 40, 'w' => 60, 'h' => 40]]]);
        $world->spots = VendorMapSpot::where('vendor_map_id', $world->map->id)->orderBy('id')->pluck('id')->all();
        $vendor = $this->createRole($world->follower, 'talent', ['subdomain' => "stall{$world->name}", 'name' => 'Stall']);
        $world->stall = VendorMapOccupant::create(['vendor_map_id' => $world->map->id, 'spot_id' => $world->spots[0], 'event_date' => '*', 'kind' => 'present', 'status' => 'approved', 'vendor_role_id' => $vendor->id]);
    }

    public static function asks(): array
    {
        // The address names a row and its secret; wrong is a made-up one, and another row's.
        $of = fn (string $key, string $other, array $more = [], ?string $id = null) => function (World $at, World $its) use ($key, $other, $more, $id): array {
            $id ??= 'event_id';

            return [
                'to' => [$id => UrlUtils::encodeId($id === 'event_id' ? $its->{$key}->event_id : $its->{$key}->id), 'secret' => $its->{$key}->secret],
                'wrong' => ['made up' => ['to' => ['secret' => str_repeat('x', 32)]], "another row's" => ['to' => ['secret' => $its->{$other}->secret]]],
            ] + $more;
        };
        $token = fn (string $key, array $more = [], string $as = 'token') => fn (World $at, World $its) => ['to' => ['token' => $its->{$key}->{$as}], 'wrong' => ['made up' => ['to' => ['token' => 'nobody']]]] + $more;
        $box = function (array $more = [], bool $signed = true) {
            return function (World $at, World $its) use ($more, $signed): array {
                $link = parse_url($signed ? NotificationEmailService::verifyUrl($its->role->fresh()) : NotificationEmailService::unsubscribeUrl($its->role->fresh()));
                parse_str($link['query'] ?? '', $query);
                [$role, $token] = array_slice(explode('/', $link['path']), -2);

                return [
                    'to' => ['role' => $role, 'token' => $token], 'query' => $query,
                    'wrong' => ['made up' => ['to' => ['token' => str_repeat('0', strlen($token))]]] + ($signed ? ['not signed' => ['query' => ['signature' => 'no']]] : []),
                ] + $more;
            };
        };
        $mail = fn (string $whose, array $more = []) => fn (World $at, World $its) => [
            'with' => ['email' => base64_encode($its->{$whose}->email), 'sig' => UnsubscribeLinks::signEmail(base64_encode($its->{$whose}->email))],
            'wrong' => ['not signed' => ['with' => ['sig' => 'no']], "another's" => ['with' => ['email' => base64_encode('else@people.dev')]]],
        ] + $more;
        $page = 'https://elsewhere.example.org/page';
        $click = fn (World $its) => ['token' => $its->reader->token, 'encodedUrl' => rtrim(strtr(base64_encode($page), '+/', '-_'), '='), 'signature' => NewsletterService::clickSignature($its->reader->token, $page)];
        $spot = fn (array $more = []) => fn (World $at, World $its) => ['names' => [$its->owner->name], 'to' => ['subdomain' => $its->sub(), 'token' => $its->map->claim_token], 'wrong' => ['made up' => ['to' => ['token' => 'nobody']]]] + $more;
        $away = fn (array $more = []) => fn (World $at, World $its) => [
            'names' => [$its->owner->name],
            'to' => ['subdomain' => $its->sub(), 'occupant' => $its->hash('stall'), 'hash' => $its->stall->fresh()->stateHash()], 'wrong' => ['made up' => ['to' => ['hash' => 'nobody']]],
        ] + $more;
        $friday = fn () => Carbon::now()->addWeek()->next(Carbon::FRIDAY)->format('Y-m-d');
        $seat = fn (World $its) => ['book_event_id' => $its->hash('event'), 'date' => substr((string) $its->event->starts_at, 0, 10)];

        return [
            // A ticket, an order, a pass, a card, a plan.
            'GET /ticket/view/{event_id}/{secret}' => $of('sale', 'came', ['gives' => 'buyer-of-']),
            'GET /ticket/status/{event_id}/{secret}' => $of('sale', 'came', ['gives' => 'paid']),
            'GET /ticket/qr_code/{event_id}/{secret}' => $of('sale', 'came', ['gives' => 'PNG']),
            'GET /ticket/wallet/google/{event_id}/{secret}' => $of('sale', 'came', ['gives' => '/ticket/view/']),
            'GET /ticket/order/{order_id}/{secret}' => $of('sale', 'came', ['gives' => 'Alder night'], 'order_id'),
            'POST /rsvp/cancel/{sale_id}' => fn (World $at, World $its) => [
                'to' => ['sale_id' => $its->hash('free')], 'with' => ['secret' => $its->free->secret],
                'wrong' => ['made up' => ['with' => ['secret' => 'x']], "another row's" => ['with' => ['secret' => $its->sale->secret]]],
            ],
            'POST /ticket/book/{event_id}/{secret}' => fn (World $at, World $its) => $of('pass', 'came', ['with' => $seat($its)])($at, $its),
            'POST /ticket/cancel-booking/{event_id}/{secret}' => fn (World $at, World $its) => $of('pass', 'came', [
                'with' => $seat($its), 'first' => fn () => app(PassBookingService::class)->book($its->pass->fresh(), $its->event->id, $seat($its)['date']),
            ])($at, $its),
            'GET /gift-card/view/{gift_card_id}/{secret}' => $of('card', 'sale', ['gives' => 'ALDERCARD'], 'gift_card_id'),
            'GET /installment/view/{plan_id}/{secret}' => $of('plan', 'sale', ['gives' => 'Alder night'], 'plan_id'),
            'POST /installment/pay/{plan_id}/{secret}' => $of('plan', 'sale', ['with' => ['mode' => 'update_card']], 'plan_id'),
            'GET /feedback/{event_id}/{secret}' => $of('came', 'sale', ['gives' => 'rating']),
            'POST /feedback/{event_id}/{secret}' => $of('came', 'sale', ['with' => ['rating' => 5]]),

            // A booking.
            'GET /appointment/view/{event_id}/{secret}' => $of('booked', 'sale', ['gives' => 'Lesson']),
            'GET /appointment/ical/{event_id}/{secret}' => $of('booked', 'sale', ['gives' => 'BEGIN:VEVENT']),
            'GET /appointment/reschedule/{event_id}/{secret}' => $of('booked', 'sale', ['gives' => 'reschedule']),
            'GET /appointment/reschedule/{event_id}/{secret}/slots' => $of('booked', 'sale', ['gives' => '"days"']),
            'POST /appointment/reschedule/{event_id}/{secret}' => fn (World $at, World $its) => $of('booked', 'sale', ['with' => ['slot' => $its->otherSlot], 'json' => true])($at, $its),
            'POST /appointment/cancel/{event_id}/{secret}' => $of('booked', 'sale'),
            'POST /appointment/pay/{event_id}/{secret}' => fn (World $at, World $its) => $of('booked', 'sale', [
                'first' => function () use ($its): void {
                    DB::table('sales')->where('id', $its->booked->id)->update(['status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 10]);
                    DB::table('events')->where('id', $its->booked->event_id)->update(['payment_method' => 'stripe', 'ticket_currency_code' => 'USD']);
                },
                'gives' => 'stripe.test',
            ])($at, $its),

            // At the foot of a mail.
            'GET /nl/u/{token}' => $token('reader', ['gives' => 'Alder venue']),
            'POST /nl/u/{token}' => $token('reader'),
            'GET /nl/c/{token}/{signature}/{encodedUrl}' => fn (World $at, World $its) => ['to' => $click($its), 'wrong' => ['made up' => ['to' => ['signature' => str_repeat('0', 32)]], "another's" => ['to' => ['token' => 'nobody']]]],
            'GET /nl/c/{token}/{encodedUrl}' => fn (World $at, World $its) => ['to' => ['encodedUrl' => rtrim(strtr(base64_encode('https://eventschedule.test/'.$its->sub()), '+/', '-_'), '=')] + $click($its), 'wrong' => ['to an address of nobody here' => ['to' => $click($its)], 'made up' => ['to' => ['token' => 'nobody']]]],
            'GET /sub/c/{token}' => $token('asked', ['gives' => 'Alder venue'], 'confirm_token'),
            'POST /sub/c/{token}' => $token('asked', [], 'confirm_token'),
            'GET /sub/m/{token}' => $token('hears', ['gives' => 'hears-of-']),
            'POST /sub/m/{token}' => $token('hears'),
            'GET /sub/u/{token}' => $token('hears', ['gives' => 'Alder venue']),
            'POST /sub/u/{token}' => $token('hears'),
            'GET /int/u/{token}' => $token('interest', ['gives' => 'Alder night']),
            'POST /int/u/{token}' => $token('interest'),
            'GET /ne/c/{role}/{token}' => $box(['gives' => 'box-alder']),
            'POST /ne/c/{role}/{token}' => $box(),
            'GET /ne/u/{role}/{token}' => $box(['gives' => 'Alder venue'], signed: false),
            'POST /ne/u/{role}/{token}' => $box([], signed: false),
            'POST /unsubscribe/one-click' => $mail('role'),
            'POST /user/unsubscribe' => $mail('owner'),
            'GET /schedule-transfer/{token}' => $token('transfer', ['gives' => 'Alder venue']),

            // A place at a market.
            'GET /{subdomain}/spot/{token}' => $spot(['gives' => '"spots"']),
            'POST /{subdomain}/spot/{token}' => fn (World $at, World $its) => $spot(['json' => true, 'with' => ['action' => 'send_code', 'email' => 'new@people.dev', 'spot' => $its->spots[1], 'name' => 'Bread', 'categories' => [VendorMapKinds::categoriesFor('market')[0]]]])($at, $its),
            'POST /{subdomain}/spot/{token}/photo' => $spot(['files' => ['photo' => UploadedFile::fake()->image('p.jpg', 60, 60)], 'gives' => '"ref"']),
            'POST /{subdomain}/spot/{token}/home' => fn (World $at, World $its) => $spot(['json' => true, 'with' => ['action' => 'absent', 'date' => $friday()], 'may' => ['follower'], 'not' => ['guest', 'stranger', 'viewer', 'rival']])($at, $its),
            'GET /{subdomain}/vendor-away/{occupant}/{hash}' => $away(['gives' => 'name="dates[]"']),
            'POST /{subdomain}/vendor-away/{occupant}/{hash}' => fn (World $at, World $its) => $away(['with' => ['dates' => [$friday()]]])($at, $its),
        ];
    }
}
