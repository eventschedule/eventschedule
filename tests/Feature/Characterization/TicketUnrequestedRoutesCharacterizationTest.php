<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendFeedbackEmail;
use App\Jobs\SendQueuedEmail;
use App\Mail\FeedbackRequest;
use App\Mail\TicketPurchase;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Media\QrCodeUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The TicketController routes no test requested (S0.6's list on 2026-11-29), each requested once
 * before S2.9 splits the controller (docs/REFACTOR_PLAN.md). A split moves the method and changes
 * only the class in the route, so what these hold is that each address still reaches its method,
 * with the response and the one effect it had.
 *
 * The Sales tab's send-feedback-now and cancel-feedback buttons, a sale's resend ticket and resend
 * feedback buttons, the ticket's QR image and the pass page's resend-link form.
 *
 * Each runs on a selfhost install with a real mail transport named (`smtp`, never sent: Mail and
 * the queue are faked), because phpunit.xml forces MAIL_MAILER=array, which every one of these
 * reads as "mail is not set up", and app.hosted comes from the .env (true here, false on CI).
 */
class TicketUnrequestedRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
    }

    /** A protected property of a queued job, as the job will read it. */
    private function prop(object $job, string $name): mixed
    {
        return (new \ReflectionProperty($job, $name))->getValue($job);
    }

    /**
     * An owner, their schedule with feedback on, and an event that ended three days ago, so a
     * sale for it is past the 24-hour delay and inside the 30-day window.
     *
     * @return array{User, Role, Event}
     */
    private function endedEvent(): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['feedback_enabled' => true]);
        $event = $this->createEvent($role, [
            'creator_role_id' => $role->id,
            'starts_at' => Carbon::now()->subDays(3)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);

        return [$owner, $role, $event];
    }

    public function test_send_feedback_now_queues_one_feedback_mail_per_ended_sale(): void
    {
        Queue::fake();
        [$owner, $role, $event] = $this->endedEvent();
        $ended = $this->createSale($event, $role, ['email' => 'ended@gmail.com']);
        $alsoEnded = $this->createSale($event, $role, ['email' => 'also-ended@gmail.com']);

        // An event that has not ended yet is left for the scheduler. Three sales reach the end-time
        // check, which reads each event's schedule: QueryGuard holds that it is one query.
        $future = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $notYet = $this->createSale($future, $role, ['email' => 'future@gmail.com']);

        $this->actingAs($owner)->post(route('sales.send_feedback_now'))
            ->assertRedirect(route('sales', ['tab' => 'feedback']))
            ->assertSessionHas('message', __('messages.feedback_sent_count', ['count' => 2]));

        $this->assertNotNull($ended->fresh()->feedback_sent_at);
        $this->assertNotNull($alsoEnded->fresh()->feedback_sent_at);
        $this->assertNull($notYet->fresh()->feedback_sent_at);

        Queue::assertPushed(SendFeedbackEmail::class, 2);
        Queue::assertPushed(SendFeedbackEmail::class, fn ($job) => $this->prop($job, 'saleId') === $ended->id
            && $this->prop($job, 'eventId') === $event->id
            && $this->prop($job, 'roleId') === $role->id
            && $this->prop($job, 'locale') === 'en');
    }

    public function test_cancel_feedback_stamps_the_sentinel_date_on_each_pending_ended_sale(): void
    {
        Queue::fake();
        [$owner, $role, $event] = $this->endedEvent();
        $ended = $this->createSale($event, $role, ['email' => 'ended@gmail.com']);
        $alsoEnded = $this->createSale($event, $role, ['email' => 'also-ended@gmail.com']);
        $future = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $notYet = $this->createSale($future, $role, ['email' => 'future@gmail.com']);

        $this->actingAs($owner)->post(route('sales.cancel_feedback'))
            ->assertRedirect(route('sales', ['tab' => 'feedback']))
            ->assertSessionHas('message', __('messages.feedback_cancelled_count', ['count' => 2]));

        $this->assertSame('2000-01-01 00:00:00', Carbon::parse($ended->fresh()->feedback_sent_at)->format('Y-m-d H:i:s'));
        $this->assertSame('2000-01-01 00:00:00', Carbon::parse($alsoEnded->fresh()->feedback_sent_at)->format('Y-m-d H:i:s'));
        $this->assertNull($notYet->fresh()->feedback_sent_at);
        Queue::assertNothingPushed();
    }

    public function test_resend_email_sends_the_ticket_now_and_refuses_an_outsider(): void
    {
        // The queue is faked too: the button sends at once (queue: false), and on the suite's sync
        // queue a queued send would reach Mail just the same.
        Mail::fake();
        Queue::fake();
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $ticket = $this->createTicket($event);
        $sale = $this->createSale($event, $role, ['email' => 'buyer@gmail.com'], $ticket);
        $url = route('sales.resend_email', ['sale_id' => UrlUtils::encodeId($sale->id)]);

        $this->actingAs($this->createOwner())->postJson($url)
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.unauthorized')]);
        Mail::assertNothingSent();

        $this->actingAs($owner)->postJson($url)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => __('messages.email_sent_successfully')]);
        Mail::assertSent(TicketPurchase::class, fn ($mail) => $mail->hasTo('buyer@gmail.com'));
        Queue::assertNothingPushed();
    }

    public function test_resend_feedback_mails_one_attendee_and_restamps_the_sale(): void
    {
        Mail::fake();
        [$owner, $role, $event] = $this->endedEvent();
        $sale = $this->createSale($event, $role, [
            'email' => 'attendee@gmail.com',
            'feedback_sent_at' => Carbon::now()->subDay(),
        ]);
        $before = $sale->feedback_sent_at;

        $this->actingAs($owner)->postJson(route('sales.resend_feedback', ['sale_id' => UrlUtils::encodeId($sale->id)]))
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => __('messages.email_sent_successfully')]);

        Mail::assertSent(FeedbackRequest::class, fn ($mail) => $mail->hasTo('attendee@gmail.com'));
        $this->assertTrue(Carbon::parse($sale->fresh()->feedback_sent_at)->greaterThan(Carbon::parse($before)));
    }

    /**
     * The nosniff header is asserted but cannot tell the method's own line from SecurityHeaders,
     * which sets it on every response; the bytes and the content type are the method's.
     */
    public function test_the_qr_code_is_a_png_of_the_tickets_own_address(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $sale = $this->createSale($event, $role, ['secret' => 'qrsecretqrsecretqrsecretqrsecret'], $this->createTicket($event));
        $eventId = UrlUtils::encodeId($event->id);

        $response = $this->get(route('ticket.qr_code', ['event_id' => $eventId, 'secret' => $sale->secret]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $expected = QrCodeUtils::png(canonical_url(route('ticket.view', ['event_id' => $eventId, 'secret' => $sale->secret], false)));
        $this->assertSame($expected, $response->getContent());

        $this->get(route('ticket.qr_code', ['event_id' => $eventId, 'secret' => 'not-the-secret']))->assertNotFound();
    }

    public function test_resend_pass_link_queues_the_ticket_mail_for_a_paid_pass_and_says_the_same_either_way(): void
    {
        Queue::fake();
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $pass = $this->createTicket($event, ['is_pass' => true, 'price' => 100]);
        $sale = $this->createSale($event, $role, ['email' => 'holder@gmail.com'], $pass);
        $from = route('home');

        $this->from($from)->post(route('pass.resend_link'), ['event_id' => UrlUtils::encodeId($event->id), 'email' => 'nobody@gmail.com'])
            ->assertRedirect($from)
            ->assertSessionHas('message', __('messages.pass_link_sent_if_found'));
        Queue::assertNothingPushed();

        $this->from($from)->post(route('pass.resend_link'), ['event_id' => UrlUtils::encodeId($event->id), 'email' => 'holder@gmail.com'])
            ->assertRedirect($from)
            ->assertSessionHas('message', __('messages.pass_link_sent_if_found'));
        Queue::assertPushed(SendQueuedEmail::class, 1);
        Queue::assertPushed(SendQueuedEmail::class, fn ($job) => $this->prop($job, 'recipient') === 'holder@gmail.com'
            && $this->prop($job, 'mailable') instanceof TicketPurchase
            && $this->prop($this->prop($job, 'mailable'), 'sale')->is($sale));
    }
}
