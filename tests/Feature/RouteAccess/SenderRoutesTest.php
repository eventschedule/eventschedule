<?php

namespace Tests\Feature\RouteAccess;

use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/** What another service tells the app (a payment, a changed calendar): only a message it signed does anything. */
class SenderRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config([
            'services.stripe.webhook_secret' => 'whsec_walk', 'cashier.webhook.secret' => 'whsec_walk',
            'services.microsoft.webhook_secret' => 'ms_walk', 'services.microsoft.client_id' => 'ms', 'services.microsoft.client_secret' => 'ms',
            'services.meta.app_secret' => 'meta_walk',
        ]);
    }

    protected function furnish(World $world): void
    {
        $payee = $world->removed; // the event's maker is who is paid
        $payee->forceFill(['invoiceninja_webhook_secret' => "ninja-{$world->name}", 'stripe_account_id' => "acct_{$world->name}", 'stripe_completed_at' => now()])->save();
        DB::table('users')->where('id', $world->owner->id)->update(['microsoft_token' => encrypt('t', false), 'microsoft_token_expires_at' => now()->addHour()]);
        DB::table('roles')->where('id', $world->role->id)->update(['stripe_id' => "cus_{$world->name}", 'microsoft_webhook_id' => "sub-{$world->name}", 'microsoft_sync_direction' => 'from']);
        foreach (['stripe' => "pi_{$world->name}", 'invoiceninja' => "inv_{$world->name}"] as $by => $reference) {
            $world->{$by} = $this->createSale($world->event, $world->role, ['name' => 'Payer', 'email' => "{$by}-{$world->name}@people.dev", 'status' => 'unpaid', 'payment_method' => $by, 'payment_amount' => 10, 'transaction_reference' => $reference], $world->ticket);
        }
        $world->boost = BoostCampaign::create(['event_id' => $world->event->id, 'role_id' => $world->role->id, 'user_id' => $world->owner->id, 'channel' => 'meta', 'name' => 'Boost', 'status' => 'active', 'billing_status' => 'charged', 'user_budget' => 100, 'total_charged' => 100, 'meta_campaign_id' => 'meta-'.$world->name, 'currency_code' => 'USD']);
        $world->partner = new BoostPartner;
        $world->partner->forceFill(['user_id' => $world->owner->id, 'enabled_at' => now(), 'connection_method' => BoostPartner::METHOD_LOGIN, 'meta_token' => 'token', 'meta_user_id' => "meta-{$world->name}"])->save();
    }

    public static function asks(): array
    {
        $stripe = function (array $says, array $more = []): array {
            $time = time();

            return [
                'json' => true, 'with' => $says, 'headers' => ['Stripe-Signature' => "t={$time},v1=".hash_hmac('sha256', $time.'.'.json_encode($says), 'whsec_walk')],
                'wrong' => ['another key' => ['headers' => ['Stripe-Signature' => "t={$time},v1=".hash_hmac('sha256', $time.'.'.json_encode($says), 'whsec_other')]], 'not signed' => ['headers' => ['Stripe-Signature' => '']]],
            ] + $more;
        };
        $ninja = fn (array $to, array $says, callable $first) => fn (World $at, World $its) => [
            'json' => true, 'to' => array_map(fn (string $row) => $its->hash($row), $to), 'with' => $says, 'headers' => ['X-Webhook-Secret' => "ninja-{$its->name}"], 'first' => fn () => $first($its),
            'wrong' => ['made up' => ['headers' => ['X-Webhook-Secret' => 'no']], 'none' => ['headers' => ['X-Webhook-Secret' => '']]],
        ];
        $page = fn (World $its) => DB::table('sales')->where('id', $its->invoiceninja->id)->update(['transaction_reference' => 'sub:one']);
        $meta = function (World $its): array {
            $encode = fn (string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $says = $encode((string) json_encode(['user_id' => "meta-{$its->name}"]));

            return [
                'with' => ['signed_request' => $encode(hash_hmac('sha256', $says, 'meta_walk', true)).'.'.$says],
                'wrong' => ['another key' => ['with' => ['signed_request' => $encode(hash_hmac('sha256', $says, 'other', true)).'.'.$says]]],
            ];
        };

        return [
            'POST /stripe/webhook' => fn (World $at, World $its) => $stripe(['id' => 'evt_1', 'object' => 'event', 'account' => 'acct_alder', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_alder', 'object' => 'payment_intent', 'amount' => 1000, 'currency' => 'usd', 'metadata' => []]]]),
            'POST /stripe/subscription-webhook' => fn (World $at, World $its) => $stripe(['id' => 'evt_2', 'object' => 'event', 'type' => 'customer.subscription.deleted', 'data' => ['object' => ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_alder']]]),
            'POST /invoiceninja/webhook/{secret?}' => $ninja([], ['paymentables' => [['invoice_id' => 'inv_alder', 'amount' => 10]]], fn () => null),
            'POST /invoiceninja/purchase-webhook/{sale}' => $ninja(['sale' => 'invoiceninja'], [], $page),
            'POST /invoiceninja/event-purchase-webhook/{event}' => $ninja(['event' => 'event'], ['client' => ['contacts' => [['email' => 'invoiceninja-alder@people.dev']]]], $page),
            'POST /microsoft-calendar/webhook' => fn () => [
                'json' => true, 'with' => ['value' => [['subscriptionId' => 'sub-alder', 'clientState' => 'ms_walk']]],
                'wrong' => ['made up' => ['with' => ['value' => [['clientState' => 'no']]]], 'none' => ['with' => ['value' => [['clientState' => '']]]]],
            ],
            'POST /webhooks/meta' => fn (World $at, World $its) => [
                'json' => true, 'with' => $says = ['entry' => [['changes' => [['field' => 'campaign', 'value' => ['id' => $its->boost->meta_campaign_id, 'effective_status' => 'COMPLETED']]]]]],
                'headers' => ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', json_encode($says), 'meta_walk')],
                'wrong' => ['another key' => ['headers' => ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', json_encode($says), 'other')]], 'not signed' => ['headers' => ['X-Hub-Signature-256' => '']]],
            ],
            'POST /webhooks/meta/deauthorize' => fn (World $at, World $its) => $meta($its),
            'POST /webhooks/meta/data-deletion' => fn (World $at, World $its) => $meta($its),
        ];
    }
}
