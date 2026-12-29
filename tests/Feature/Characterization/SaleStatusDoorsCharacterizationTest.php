<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Jobs\SendWebhook;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleRefund;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Admin\AuditService;
use App\Services\Mail\EmailService;
use App\Services\Ticketing\SaleRefundResult;
use App\Services\Ticketing\SaleRefundService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the two doors that change a sale's status do, pinned before each action becomes an Action
 * shared by both (docs/REFACTOR_PLAN.md, lane 14j): the Sales page's POST /sales/action/{id}
 * (SaleAdminController::handleAction) and the API's PUT and DELETE /api/sales/{id}.
 *
 * Per action and door: the status and reference written, the audit row (action, values, detail),
 * the webhooks, the mail (both doors tell an appointment's guest and remind its owner of money
 * taken, and send the tickets on mark paid; the API mailed nobody until 2026-12-06), and the answer. The
 * refund's outcomes are driven through a mocked SaleRefundService, which the doors resolve from the
 * container, so each of its statuses is reached without a gateway.
 *
 * The doors differ, and these tests hold each difference as it is: a mark paid or a cancel that
 * finds nothing to change is a success on the Sales page and a 422 in the API; a refund whose rail
 * cannot send money back after some legs were refunded is a success on the Sales page and a 422 in
 * the API. The API's DELETE is the Sales page's delete (the owner's decision of 2026-12-03).
 *
 * Planted but invisible: turning off the money rule (userMayMoveMoneyOn()) on either door, because
 * since GHSA-4pvq-gfvr-g847 the read gate before it (canViewEventData()) lets through no one that
 * Event::scopeManagedBy() refuses; the eager loads of the API's sale and the load before its
 * answer, because refresh() reloads the relations; the status a change is recorded from and the
 * status a refusal quotes, which differ from the copy read
 * before the request only when something else changes the sale in between; and the filter that
 * keeps a null message out of the Sales page's answer, because PHP's own array_filter() drops it
 * too.
 */
class SaleStatusDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Queue::fake();
        Bus::fake([SendWebhook::class]);

        $this->owner = $this->createOwner();
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();
        $this->key = $raw;

        $this->role = $this->createRole($this->owner);
        $this->event = $this->createEvent($this->role, ['tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'payment_method' => 'cash']);
        Webhook::create(['user_id' => $this->owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);
    }

    private function prop(object $object, string $name): mixed
    {
        return (new \ReflectionProperty($object, $name))->getValue($object);
    }

    private function sale(array $attrs = [], ?Event $event = null): Sale
    {
        $event ??= $this->event;
        $ticket = $event->tickets()->first() ?? $this->createTicket($event, ['price' => 20]);

        return $this->createSale($event, $this->role, $attrs + ['email' => 'buyer@gmail.com', 'payment_method' => 'cash', 'payment_amount' => 20], $ticket);
    }

    private function appointmentEvent(): Event
    {
        $type = $this->createAppointmentType($this->role);

        return $this->createEvent($this->role, ['tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'appointment_type_id' => $type->id]);
    }

    private function web(Sale $sale, array $body, bool $ajax = true)
    {
        return $this->actingAs($this->owner)->post(
            route('sales.action', ['sale_id' => UrlUtils::encodeId($sale->id)]),
            $body,
            $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []
        );
    }

    private function api(Sale $sale, array $body)
    {
        return $this->withHeaders(['X-API-Key' => $this->key])->putJson('/api/sales/'.UrlUtils::encodeId($sale->id), $body);
    }

    private function apiDelete(Sale $sale)
    {
        return $this->withHeaders(['X-API-Key' => $this->key])->deleteJson('/api/sales/'.UrlUtils::encodeId($sale->id));
    }

    /** @return list<array> action, user, model id, old values, new values, detail */
    private function audits(): array
    {
        return AuditLog::orderBy('id')->get()
            ->map(fn ($row) => [$row->action, $row->user_id, $row->model_id, $row->old_values, $row->new_values, $row->metadata])
            ->all();
    }

    private function hooks(): array
    {
        return Bus::dispatchedAfterResponse(SendWebhook::class)
            ->map(fn ($job) => [$this->prop($job, 'eventType'), json_decode(json_encode($this->prop($job, 'payload')), true)['data']['id'] ?? null])
            ->values()->all();
    }

    private function queuedMail(): int
    {
        return Queue::pushed(SendQueuedEmail::class)->count();
    }

    private function refundReturns(SaleRefundResult $result, ?float $amount = null, ?string $key = null): void
    {
        $this->mock(SaleRefundService::class, function ($mock) use ($result, $amount, $key) {
            $mock->shouldReceive('refund')->once()
                ->with(Mockery::type(Sale::class), $amount, $this->owner->id, null, null, $key)
                ->andReturn($result);
        });
    }

    private function refundRow(Sale $sale, float $amount): SaleRefund
    {
        $refund = new SaleRefund;
        $refund->forceFill(['sale_id' => $sale->id, 'amount' => $amount, 'gateway' => 'stripe', 'status' => 'succeeded', 'idempotency_key' => 'k'.Str::random(8)]);

        return $refund;
    }

    // ---- mark paid -------------------------------------------------------------------------

    public function test_the_sales_page_marks_paid_audits_announces_and_sends_the_tickets(): void
    {
        $sale = $this->sale(['status' => 'unpaid']);
        $id = UrlUtils::encodeId($sale->id);

        $this->web($sale, ['action' => 'mark_paid'])->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(['paid', __('messages.manual_payment')], [$sale->fresh()->status, $sale->fresh()->transaction_reference]);
        $this->assertSame([[AuditService::SALE_CHECKIN, $this->owner->id, $sale->id, ['status' => 'unpaid'], ['status' => 'paid'], 'mark_paid:event_id:'.$this->event->id]], $this->audits());
        $this->assertSame([['sale.paid', $id]], $this->hooks());
        $this->assertGreaterThan(0, $this->queuedMail(), 'the tickets go to the buyer');

        // The reference is written in the language of whoever marked it.
        $this->owner->forceFill(['language_code' => 'de'])->saveQuietly();
        $other = $this->sale(['status' => 'unpaid', 'email' => 'other@gmail.com']);
        $this->web($other, ['action' => 'mark_paid'])->assertOk();
        $this->assertSame('Manuelle Zahlung', $other->fresh()->transaction_reference);
    }

    public function test_the_sales_page_says_done_when_mark_paid_finds_nothing_to_change(): void
    {
        $sale = $this->sale(['status' => 'paid']);

        $this->web($sale, ['action' => 'mark_paid'])->assertOk()->assertExactJson(['success' => true]);
        $this->from('/sales')->web($sale, ['action' => 'mark_paid'], ajax: false)
            ->assertRedirect('/sales')->assertSessionHas('message', __('messages.action_completed'));

        $this->assertSame([], $this->audits());
        $this->assertSame([], $this->hooks());
        $this->assertSame(0, $this->queuedMail());
    }

    public function test_the_api_marks_paid_with_its_own_reference_and_sends_the_tickets(): void
    {
        $sale = $this->sale(['status' => 'unpaid']);
        $id = UrlUtils::encodeId($sale->id);

        $response = $this->api($sale, ['action' => 'mark_paid'])->assertOk();

        $this->assertSame('Sale updated successfully', $response->json('meta.message'));
        $this->assertSame([$id, 'paid'], [$response->json('data.id'), $response->json('data.status')]);
        $this->assertSame(['paid', 'Manual payment (API)'], [$sale->fresh()->status, $sale->fresh()->transaction_reference]);
        $this->assertSame([[AuditService::SALE_CHECKIN, $this->owner->id, $sale->id, ['status' => 'unpaid'], ['status' => 'paid'], 'mark_paid:event_id:'.$this->event->id]], $this->audits());
        $this->assertSame([['sale.paid', $id]], $this->hooks());
        $this->assertGreaterThan(0, $this->queuedMail(), 'the tickets go to the buyer');
    }

    public function test_the_api_refuses_a_mark_paid_that_finds_nothing_to_change(): void
    {
        $sale = $this->sale(['status' => 'cancelled']);

        $this->api($sale, ['action' => 'mark_paid'])->assertStatus(422)
            ->assertExactJson(['error' => 'Action "mark_paid" cannot be performed on a sale with status "cancelled"']);
        $this->api($sale, ['action' => 'cancel'])->assertStatus(422)
            ->assertExactJson(['error' => 'Action "cancel" cannot be performed on a sale with status "cancelled"']);
        $this->assertSame([], $this->audits());
        $this->assertSame([], $this->hooks());
        $this->assertSame(0, $this->queuedMail());
    }

    // ---- cancel and delete ------------------------------------------------------------------

    public function test_the_sales_page_cancels_a_paid_booking_telling_the_guest_and_the_owner(): void
    {
        $emails = $this->spy(EmailService::class);
        $sale = $this->sale(['status' => 'paid', 'payment_amount' => 30], $this->appointmentEvent());
        $id = UrlUtils::encodeId($sale->id);

        $this->from('/sales')->web($sale, ['action' => 'cancel'], ajax: false)
            ->assertRedirect('/sales')->assertSessionHas('message', __('messages.action_completed'));

        $this->assertSame('cancelled', $sale->fresh()->status);
        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->once();
        $emails->shouldHaveReceived('sendAppointmentOwnerCancellation')->once()->with(Mockery::type(Sale::class), true);
        $this->assertSame([[AuditService::SALE_CHECKIN, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'cancelled'], 'cancel:event_id:'.$sale->event_id]], $this->audits());
        $this->assertSame([['sale.cancelled', $id]], $this->hooks());
    }

    public function test_the_sales_page_tells_nobody_of_a_cancelled_ticket_that_is_not_a_booking(): void
    {
        $emails = $this->spy(EmailService::class);
        $cancelled = $this->sale(['status' => 'paid', 'payment_amount' => 30, 'email' => 'a@gmail.com']);
        $deleted = $this->sale(['status' => 'paid', 'payment_amount' => 30, 'email' => 'b@gmail.com']);

        $this->web($cancelled, ['action' => 'cancel'])->assertOk();
        $this->web($deleted, ['action' => 'delete'])->assertOk();

        $this->assertSame(['cancelled', true], [$cancelled->fresh()->status, (bool) $deleted->fresh()->is_deleted]);
        $emails->shouldNotHaveReceived('sendAppointmentGuestCancellation');
        $emails->shouldNotHaveReceived('sendAppointmentOwnerCancellation');
    }

    public function test_the_sales_page_reminds_nobody_of_money_an_unpaid_or_free_booking_never_took(): void
    {
        $emails = $this->spy(EmailService::class);
        $event = $this->appointmentEvent();
        $unpaid = $this->sale(['status' => 'unpaid', 'payment_amount' => 30, 'email' => 'a@gmail.com'], $event);
        $free = $this->sale(['status' => 'paid', 'payment_amount' => 0, 'email' => 'b@gmail.com'], $event);

        $this->web($unpaid, ['action' => 'cancel'])->assertOk();
        $this->web($free, ['action' => 'cancel'])->assertOk();

        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->twice();
        $emails->shouldNotHaveReceived('sendAppointmentOwnerCancellation');
    }

    public function test_the_api_cancels_a_paid_booking_telling_the_guest_and_the_owner(): void
    {
        $emails = $this->spy(EmailService::class);
        $sale = $this->sale(['status' => 'paid', 'payment_amount' => 30], $this->appointmentEvent());
        $id = UrlUtils::encodeId($sale->id);

        $this->api($sale, ['action' => 'cancel'])->assertOk()->assertJsonPath('data.status', 'cancelled');

        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->once();
        $emails->shouldHaveReceived('sendAppointmentOwnerCancellation')->once()->with(Mockery::type(Sale::class), true);
        $this->assertSame([[AuditService::SALE_CHECKIN, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'cancelled'], 'cancel:event_id:'.$sale->event_id]], $this->audits());
        $this->assertSame([['sale.cancelled', $id]], $this->hooks());
    }

    public function test_the_sales_page_deletes_telling_a_live_bookings_guest_and_no_released_ones(): void
    {
        $emails = $this->spy(EmailService::class);
        $event = $this->appointmentEvent();
        $live = $this->sale(['status' => 'paid', 'payment_amount' => 30, 'email' => 'a@gmail.com'], $event);
        $gone = [];
        foreach (['cancelled', 'refunded', 'expired'] as $n => $status) {
            $gone[] = $this->sale(['status' => $status, 'payment_amount' => 30, 'email' => "g$n@gmail.com"], $event);
        }

        $this->web($live, ['action' => 'delete'])->assertOk()->assertExactJson(['success' => true]);
        foreach ($gone as $sale) {
            $this->web($sale, ['action' => 'delete'])->assertOk();
        }

        $this->assertTrue((bool) $live->fresh()->is_deleted);
        $this->assertSame([true, true, true], array_map(fn ($s) => (bool) $s->fresh()->is_deleted, $gone));
        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->once();
        $emails->shouldHaveReceived('sendAppointmentOwnerCancellation')->once()->with(Mockery::type(Sale::class), true);
        $this->assertSame([
            [AuditService::SALE_CHECKIN, $this->owner->id, $live->id, ['status' => 'paid'], ['status' => 'cancelled'], 'delete:event_id:'.$event->id],
            [AuditService::SALE_CHECKIN, $this->owner->id, $gone[0]->id, ['status' => 'cancelled'], ['status' => 'cancelled'], 'delete:event_id:'.$event->id],
            [AuditService::SALE_CHECKIN, $this->owner->id, $gone[1]->id, ['status' => 'refunded'], ['status' => 'refunded'], 'delete:event_id:'.$event->id],
            [AuditService::SALE_CHECKIN, $this->owner->id, $gone[2]->id, ['status' => 'expired'], ['status' => 'expired'], 'delete:event_id:'.$event->id],
        ], $this->audits());
        $this->assertSame([], $this->hooks(), 'a delete announces nothing');
    }

    /** Money that did not match the price is with the provider all the same. */
    public function test_deleting_a_booking_under_review_reminds_the_owner_of_the_money(): void
    {
        $emails = $this->spy(EmailService::class);
        $sale = $this->sale(['status' => 'amount_mismatch', 'payment_amount' => 30, 'email' => 'a@gmail.com'], $this->appointmentEvent());

        $this->web($sale, ['action' => 'delete'])->assertOk();

        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->once();
        $emails->shouldHaveReceived('sendAppointmentOwnerCancellation')->once()->with(Mockery::type(Sale::class), true);
    }

    public function test_the_api_deletes_as_the_sales_page_does(): void
    {
        $sale = $this->sale(['status' => 'paid']);

        $this->apiDelete($sale)->assertOk()->assertExactJson(['data' => ['message' => 'Sale deleted successfully']]);

        $this->assertTrue((bool) $sale->fresh()->is_deleted);
        $this->assertSame([[AuditService::SALE_CHECKIN, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'cancelled'], 'delete:event_id:'.$this->event->id]], $this->audits());
        $this->assertSame([], $this->hooks());
    }

    public function test_the_api_deletes_and_refunds_a_booking_telling_its_guest(): void
    {
        $emails = $this->spy(EmailService::class);
        $event = $this->appointmentEvent();
        $deleted = $this->sale(['status' => 'paid', 'payment_amount' => 30, 'email' => 'a@gmail.com'], $event);
        $refunded = $this->sale(['status' => 'paid', 'payment_amount' => 30, 'email' => 'b@gmail.com'], $event);
        $told = fn (Sale $sale) => Mockery::on(fn ($mailed) => $mailed->id === $sale->id);

        $this->apiDelete($deleted)->assertOk();
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, 'Marked as refunded'));
        $this->api($refunded, ['action' => 'refund'])->assertOk();

        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->with($told($deleted))->once();
        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->with($told($refunded))->once();
        // Whoever refunds is already handling the money; a delete leaves it to be handled.
        $emails->shouldHaveReceived('sendAppointmentOwnerCancellation')->with($told($deleted), true)->once();
        $emails->shouldNotHaveReceived('sendAppointmentOwnerCancellation', [$told($refunded), true]);
    }

    /** Somebody else's delete of the row landed in between: the answer is the same, and nothing was done. */
    public function test_the_api_audits_no_delete_that_found_no_sale(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        Sale::retrieved(function (Sale $read) use ($sale) {
            if ($read->id === $sale->id) {
                DB::table('sales')->where('id', $sale->id)->delete();
            }
        });

        $this->apiDelete($sale)->assertOk()->assertExactJson(['data' => ['message' => 'Sale deleted successfully']]);

        $this->assertNull(Sale::find($sale->id));
        $this->assertSame([], $this->audits());
    }

    public function test_a_guest_seat_of_a_party_is_refused_its_own_status_change(): void
    {
        $lead = $this->sale(['status' => 'paid']);
        $lead->forceFill(['group_id' => $lead->id])->saveQuietly();
        $guest = $this->sale(['status' => 'paid', 'group_id' => $lead->id, 'email' => 'guest@gmail.com']);

        foreach (['mark_paid', 'refund', 'cancel', 'delete'] as $action) {
            $this->web($guest, ['action' => $action])->assertStatus(403)->assertExactJson(['error' => __('messages.error')]);
        }
        $this->api($guest, ['action' => 'cancel'])->assertStatus(403)->assertExactJson(['error' => 'Cannot modify non-primary grouped sales']);
        $this->apiDelete($guest)->assertStatus(403)->assertExactJson(['error' => 'Cannot delete non-primary grouped sales']);
        $this->assertSame('paid', $guest->fresh()->status);
        $this->assertSame([], $this->audits());

        // The party's own lead is the one that may be changed, on both doors.
        $this->web($lead, ['action' => 'cancel'])->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame('cancelled', $lead->fresh()->status);
        $this->api($lead, ['action' => 'cancel'])->assertStatus(422);
        $this->apiDelete($lead)->assertOk();
    }

    public function test_an_unknown_action_on_the_sales_page_changes_nothing_and_says_done(): void
    {
        $sale = $this->sale(['status' => 'paid']);

        $this->web($sale, ['action' => 'archive'])->assertOk()->assertExactJson(['success' => true]);
        $this->api($sale, ['action' => 'archive'])->assertStatus(422)->assertJsonPath('error', 'Validation failed');

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame([], $this->audits());
    }

    public function test_a_stranger_is_turned_away_whatever_the_action(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $stranger = $this->createOwner();

        foreach (['archive', 'cancel'] as $action) {
            $this->actingAs($stranger)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($sale->id)]), ['action' => $action], ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertStatus(403)->assertExactJson(['error' => __('messages.unauthorized')]);
        }
        $this->assertSame('paid', $sale->fresh()->status);
    }

    public function test_the_api_turns_away_a_stranger_and_a_deleted_sale_first(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $gone = $this->sale(['status' => 'paid', 'email' => 'gone@gmail.com', 'is_deleted' => true]);
        $stranger = $this->createOwner();
        $raw = 'testapikey_'.Str::random(24);
        $stranger->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();
        $as = fn () => $this->withHeaders(['X-API-Key' => $raw]);

        $as()->putJson('/api/sales/'.UrlUtils::encodeId($sale->id), ['action' => 'bogus'])->assertStatus(403)->assertExactJson(['error' => 'Unauthorized']);
        $as()->deleteJson('/api/sales/'.UrlUtils::encodeId($sale->id))->assertStatus(403)->assertExactJson(['error' => 'Unauthorized']);
        $this->api($gone, ['action' => 'cancel'])->assertStatus(404)->assertExactJson(['error' => 'Sale not found']);
        $this->apiDelete($gone)->assertStatus(404)->assertExactJson(['error' => 'Sale not found']);

        $this->assertSame(['paid', false], [$sale->fresh()->status, (bool) $sale->fresh()->is_deleted]);
        $this->assertSame([], $this->audits());
    }

    public function test_the_api_turns_away_a_schedule_that_is_not_pro(): void
    {
        config(['app.hosted' => true]);
        $free = $this->createFreeRole($this->owner);
        $this->assertFalse($free->fresh()->isPro());
        $event = $this->createEvent($free, ['tickets_enabled' => true, 'creator_role_id' => $free->id]);
        $sale = $this->createSale($event, $free, ['status' => 'paid', 'email' => 'buyer@gmail.com']);

        $this->api($sale, ['action' => 'bogus'])->assertStatus(403)->assertExactJson(['error' => 'API usage is limited to Pro accounts']);
        $this->apiDelete($sale)->assertStatus(403)->assertExactJson(['error' => 'API usage is limited to Pro accounts']);
        $this->assertFalse((bool) $sale->fresh()->is_deleted);
    }

    // ---- refund -----------------------------------------------------------------------------

    public function test_a_refund_hands_the_amount_user_and_key_to_the_service_and_announces_it(): void
    {
        $emails = $this->spy(EmailService::class);
        $sale = $this->sale(['status' => 'paid', 'payment_amount' => 30], $this->appointmentEvent());
        $id = UrlUtils::encodeId($sale->id);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::REFUNDED, null, 'Refunded in full'), 12.5, 'retry-1');

        $this->web($sale, ['action' => 'refund', 'refund_amount' => '12.5', 'idempotency_key' => 'retry-1'])
            ->assertOk()->assertExactJson(['success' => true, 'message' => 'Refunded in full']);

        // The mocked service moved nothing, so the sale still reads paid when it is audited.
        $this->assertSame([[AuditService::SALE_REFUND, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'paid'], 'refund:event_id:'.$sale->event_id]], $this->audits());
        $this->assertSame([['sale.refunded', $id]], $this->hooks());
        $emails->shouldHaveReceived('sendAppointmentGuestCancellation')->once();
        $emails->shouldNotHaveReceived('sendAppointmentOwnerCancellation');
    }

    public function test_a_refund_without_an_amount_or_key_passes_nulls(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::REFUNDED, null, null));

        $this->from('/sales')->web($sale, ['action' => 'refund'], ajax: false)
            ->assertRedirect('/sales')->assertSessionHas('message', __('messages.action_completed'));
        $this->assertSame(0, $this->queuedMail(), 'only a mark paid sends the tickets');
    }

    public function test_the_api_refund_answers_with_the_sale(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $id = UrlUtils::encodeId($sale->id);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::REFUNDED, null, 'Refunded in full'), 7.0, 'api-1');

        $response = $this->api($sale, ['action' => 'refund', 'amount' => 7, 'idempotency_key' => 'api-1'])->assertOk();

        $this->assertSame(['Sale updated successfully', $id], [$response->json('meta.message'), $response->json('data.id')]);
        $this->assertSame([[AuditService::SALE_REFUND, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'paid'], 'refund:event_id:'.$this->event->id]], $this->audits());
        $this->assertSame([['sale.refunded', $id]], $this->hooks());
        $this->assertSame(0, $this->queuedMail());
    }

    public function test_a_refund_of_a_mismatched_sale_records_the_status_it_was_issued_against(): void
    {
        $sale = $this->sale(['status' => 'amount_mismatch']);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::REFUNDED, null, 'Refunded in full'));
        $this->web($sale, ['action' => 'refund'])->assertOk();
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::REFUNDED, null, 'Refunded in full'));
        $this->api($sale, ['action' => 'refund'])->assertOk();

        $row = [AuditService::SALE_REFUND, $this->owner->id, $sale->id, ['status' => 'amount_mismatch'], ['status' => 'amount_mismatch'], 'refund:event_id:'.$this->event->id];
        $this->assertSame([$row, $row], $this->audits());
    }

    public function test_a_partial_refund_is_audited_on_its_own_and_announced_to_nobody(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $refund = $this->refundRow($sale, 5);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::PARTIALLY_REFUNDED, $refund, 'Partly refunded'), 5.0);

        $this->web($sale, ['action' => 'refund', 'refund_amount' => 5])->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Partly refunded']);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::PARTIALLY_REFUNDED, $refund, 'Partly refunded'), 5.0);
        $this->from('/sales')->web($sale, ['action' => 'refund', 'refund_amount' => 5], ajax: false)
            ->assertRedirect('/sales')->assertSessionHas('message', 'Partly refunded');

        $partial = [AuditService::SALE_REFUND, $this->owner->id, $sale->id, null, ['refunded' => 5], 'partial_refund:event_id:'.$this->event->id];
        $this->assertSame([$partial, $partial], $this->audits());
        $this->assertSame([], $this->hooks());
    }

    public function test_the_api_partial_refund_answers_with_its_own_words(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $refund = $this->refundRow($sale, 5);
        // What the service writes reaches the answer: the door reads the sale again.
        $this->mock(SaleRefundService::class, function ($mock) use ($refund) {
            $mock->shouldReceive('refund')->once()->andReturnUsing(function (Sale $sale) use ($refund) {
                Sale::whereKey($sale->id)->update(['name' => 'Written by the refund']);

                return new SaleRefundResult(SaleRefundResult::PARTIALLY_REFUNDED, $refund, 'Partly refunded');
            });
        });

        $response = $this->api($sale, ['action' => 'refund', 'amount' => 5])->assertOk();

        $this->assertSame(['Partial refund sent', 'paid', 'Written by the refund'], [$response->json('meta.message'), $response->json('data.status'), $response->json('data.name')]);
        $this->assertSame([[AuditService::SALE_REFUND, $this->owner->id, $sale->id, null, ['refunded' => 5], 'partial_refund:event_id:'.$this->event->id]], $this->audits());
        $this->assertSame([], $this->hooks());
    }

    public function test_a_rail_that_holds_no_money_is_refunded_by_status_alone(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $id = UrlUtils::encodeId($sale->id);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, 'Marked as refunded'));

        $this->web($sale, ['action' => 'refund'])->assertOk()->assertExactJson(['success' => true, 'message' => 'Marked as refunded']);

        $this->assertSame('refunded', $sale->fresh()->status);
        $this->assertSame([[AuditService::SALE_REFUND, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'refunded'], 'refund:event_id:'.$this->event->id]], $this->audits());
        $this->assertSame([['sale.refunded', $id]], $this->hooks());
    }

    public function test_the_api_refunds_a_rail_that_holds_no_money_by_status_alone(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, 'Marked as refunded'));

        $this->api($sale, ['action' => 'refund'])->assertOk()->assertJsonPath('data.status', 'refunded');

        $this->assertSame([[AuditService::SALE_REFUND, $this->owner->id, $sale->id, ['status' => 'paid'], ['status' => 'refunded'], 'refund:event_id:'.$this->event->id]], $this->audits());
    }

    public function test_a_status_only_refund_of_a_sale_that_is_not_paid_differs_by_door(): void
    {
        $sale = $this->sale(['status' => 'unpaid']);
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, 'Marked as refunded'));
        $this->web($sale, ['action' => 'refund'])->assertOk()->assertExactJson(['success' => true, 'message' => 'Marked as refunded']);

        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, 'Marked as refunded'));
        $this->api($sale, ['action' => 'refund'])->assertStatus(422)
            ->assertExactJson(['error' => 'Action "refund" cannot be performed on a sale with status "unpaid"']);

        $this->assertSame('unpaid', $sale->fresh()->status);
        $this->assertSame([], $this->audits());
        $this->assertSame([], $this->hooks());
    }

    public function test_a_rail_that_cannot_refund_after_some_money_went_back_differs_by_door(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $this->refundRow($sale, 5)->save();

        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, 'Cannot refund the rest'));
        $this->web($sale, ['action' => 'refund'])->assertOk()->assertExactJson(['success' => true, 'message' => 'Cannot refund the rest']);

        $this->refundReturns(new SaleRefundResult(SaleRefundResult::UNSUPPORTED, null, null));
        $this->api($sale, ['action' => 'refund'])->assertStatus(422)->assertExactJson(['error' => 'Refund failed']);

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame([], $this->audits());
    }

    public function test_a_refund_that_did_not_move_money_is_refused_with_its_status(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $cases = [
            [SaleRefundResult::FAILED, 'Card declined', 422],
            [SaleRefundResult::NEEDS_RECONCILIATION, 'Check the gateway', 409],
            [SaleRefundResult::IN_PROGRESS, null, 409],
            [SaleRefundResult::NOT_REFUNDABLE, null, 422],
        ];

        foreach ($cases as [$status, $message, $code]) {
            $this->refundReturns(new SaleRefundResult($status, null, $message));
            $this->web($sale, ['action' => 'refund'])->assertStatus($code)->assertExactJson(['error' => $message ?? __('messages.error')]);

            $this->refundReturns(new SaleRefundResult($status, null, $message));
            $this->api($sale, ['action' => 'refund'])->assertStatus($code)->assertExactJson(['error' => $message ?? 'Refund failed']);
        }

        $this->refundReturns(new SaleRefundResult(SaleRefundResult::FAILED, null, 'Card declined'));
        $this->from('/sales')->web($sale, ['action' => 'refund'], ajax: false)
            ->assertRedirect('/sales')->assertSessionHas('error', 'Card declined');
        $this->refundReturns(new SaleRefundResult(SaleRefundResult::FAILED, null, null));
        $this->from('/sales')->web($sale, ['action' => 'refund'], ajax: false)
            ->assertRedirect('/sales')->assertSessionHas('error', __('messages.error'));

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame([], $this->audits());
        $this->assertSame([], $this->hooks());
    }

    public function test_a_malformed_refund_amount_or_key_is_refused_before_the_service(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $this->mock(SaleRefundService::class, fn ($mock) => $mock->shouldNotReceive('refund'));

        foreach ([['refund_amount' => 'abc'], ['refund_amount' => [100]], ['refund_amount' => 0], ['idempotency_key' => "bad key\n"], ['idempotency_key' => str_repeat('a', 65)]] as $body) {
            $this->web($sale, ['action' => 'refund'] + $body)->assertStatus(422)
                ->assertExactJson(['error' => __('messages.refund_amount_invalid')]);
        }
        foreach ([['amount' => 'abc'], ['idempotency_key' => 'bad key']] as $body) {
            $this->api($sale, ['action' => 'refund'] + $body)->assertStatus(422)->assertJsonPath('error', 'Validation failed');
        }

        $this->assertSame([], $this->audits());
    }
}
