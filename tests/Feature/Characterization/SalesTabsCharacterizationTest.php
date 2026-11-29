<?php

namespace Tests\Feature\Characterization;

use App\Models\EventFeedback;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\SaleInstallment;
use App\Models\SaleInstallmentPlan;
use App\Models\SaleTicket;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What each loader of the Sales tab hands its view, pinned before they become page view-models in
 * App\View\Sales (docs/REFACTOR_PLAN.md, Stage 4): the list (its order, sorts, page size, the
 * query string its page links keep, group sizes, primaries only), the waitlist count, and the gift
 * card, subscription, installment and feedback tabs, each over rows it must leave out.
 *
 * Planted but invisible: lower-casing the search, because MySQL's LIKE ignores case on these
 * columns.
 */
class SalesTabsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        $this->travelTo('2026-06-15 12:00:00');
    }

    private function sale($event, $ticket, array $attrs)
    {
        $sale = $this->createSale($event, $this->role, $attrs + ['payment_method' => 'cash', 'status' => 'paid']);
        if ($ticket) {
            SaleTicket::create(['sale_id' => $sale->id, 'ticket_id' => $ticket->id, 'quantity' => 1, 'seats' => json_encode([1 => null])]);
        }

        return $sale;
    }

    private function card(Role $role, array $attrs): GiftCard
    {
        $card = new GiftCard;
        $card->forceFill($attrs + [
            'role_id' => $role->id, 'code' => strtoupper(Str::random(12)), 'secret' => Str::random(32), 'amount' => 50,
            'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash',
            'purchaser_name' => 'Alice', 'purchaser_email' => 'alice@gmail.com', 'recipient_name' => 'Bob',
            'recipient_email' => 'bob@gmail.com', 'activated_at' => now(),
        ])->save();

        return $card;
    }

    private function page(array $query = [], bool $ajax = false)
    {
        return $this->actingAs($this->owner)
            ->get(route('sales', $query), $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : [])
            ->assertOk();
    }

    private function names($paginator): array
    {
        return collect($paginator->items())->pluck('name')->all();
    }

    public function test_the_list_its_order_sorts_pages_groups_and_waitlist(): void
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $gala = $this->createEvent($this->role, ['name' => 'Zebra Gala', 'slug' => 'a-first-by-slug', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'starts_at' => '2026-07-01 23:00:00']);
        $alpha = $this->createEvent($this->role, ['name' => 'Alpha Night', 'slug' => 'z-last-by-slug', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'starts_at' => '2026-07-02 23:00:00', 'individual_tickets' => true]);
        $ticket = $this->createTicket($gala, ['price' => 25]);
        $alphaTicket = $this->createTicket($alpha, ['price' => 15]);

        for ($i = 1; $i <= 22; $i++) {
            $this->sale($gala, $ticket, ['name' => sprintf('Buyer %02d', $i), 'email' => sprintf('b%02d@gmail.com', $i), 'created_at' => now()->subHours($i)]);
        }
        // Two at one moment: the later id first.
        $tieA = $this->sale($gala, $ticket, ['name' => 'Tie First', 'email' => 'tie1@gmail.com', 'created_at' => now()->subMinutes(5)]);
        $tieB = $this->sale($gala, $ticket, ['name' => 'Tie Second', 'email' => 'tie2@gmail.com', 'created_at' => now()->subMinutes(5)]);
        // A party: the lead, one live guest and one deleted guest.
        $lead = $this->sale($alpha, $alphaTicket, ['name' => 'Party Lead', 'email' => 'lead@gmail.com', 'created_at' => now()->subDays(3)]);
        $lead->forceFill(['group_id' => $lead->id])->save();
        $this->sale($alpha, $alphaTicket, ['name' => 'Party Guest', 'email' => 'guest@gmail.com', 'group_id' => $lead->id, 'created_at' => now()->subDays(3)]);
        $this->sale($alpha, $alphaTicket, ['name' => 'Gone Guest', 'email' => 'gone@gmail.com', 'group_id' => $lead->id, 'is_deleted' => true, 'created_at' => now()->subDays(3)]);

        foreach (['waiting', 'notified', 'purchased'] as $n => $status) {
            TicketWaitlist::create(['event_id' => $gala->id, 'event_date' => '2026-07-01', 'name' => 'W'.$n, 'email' => "w$n@gmail.com", 'subdomain' => $this->role->subdomain, 'status' => $status]);
        }

        $default = $this->page();
        $sales = $default->viewData('sales');
        $this->assertSame(20, $sales->perPage());
        $this->assertSame(25, $sales->total(), 'primaries and ungrouped only: the party is one row');
        $this->assertSame(25, $default->viewData('count'));
        $this->assertSame(['Tie Second', 'Tie First', 'Buyer 01'], array_slice($this->names($sales), 0, 3), 'newest first, a tie by the later id');
        $second = $this->page(['page' => 2]);
        $this->assertSame(['Buyer 19', 'Buyer 20', 'Buyer 21', 'Buyer 22', 'Party Lead'], $this->names($second->viewData('sales')));
        $this->assertSame([$lead->id => 1], $second->viewData('groupCounts')->all(), 'a group of its page, the deleted guest not counted');
        $this->assertSame([], $default->viewData('groupCounts')->all());
        $this->assertSame(2, $default->viewData('waitlistCount'));
        $this->assertSame(['', 'desc'], [$default->viewData('sortBy'), $default->viewData('sortDir')]);

        $byName = $this->page(['sort_by' => 'name']);
        $this->assertSame(['Tie Second', 'Tie First', 'Party Lead'], array_slice($this->names($byName->viewData('sales')), 0, 3), 'a sort with no direction runs descending');
        $this->assertSame(['name', 'desc'], [$byName->viewData('sortBy'), $byName->viewData('sortDir')]);

        $bogus = $this->page(['sort_by' => 'secret', 'sort_dir' => 'sideways']);
        $this->assertSame(array_slice($this->names($sales), 0, 5), array_slice($this->names($bogus->viewData('sales')), 0, 5));
        $this->assertSame(['', 'desc'], [$bogus->viewData('sortBy'), $bogus->viewData('sortDir')]);

        $byEvent = $this->page(['sort_by' => 'event_name', 'sort_dir' => 'asc']);
        $this->assertSame('Party Lead', $this->names($byEvent->viewData('sales'))[0], 'Alpha Night before Zebra Gala');

        $filtered = $this->page(['filter' => 'buyer'])->viewData('sales');
        $this->assertSame(22, $filtered->total());
        $this->assertStringContainsString('filter=buyer', $filtered->url(2), 'a page link keeps the search');

        $ajax = $this->page(['sort_by' => 'status'], true);
        $this->assertSame(['status', 'desc'], [$ajax->viewData('sortBy'), $ajax->viewData('sortDir')]);
    }

    public function test_the_gift_card_tab(): void
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $event = $this->createEvent($this->role, ['name' => 'Card Night', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'starts_at' => '2026-07-01 23:00:00']);
        $ticket = $this->createTicket($event, ['price' => 25]);
        $older = $this->card($this->role, ['remaining_amount' => 30]);
        $newer = $this->card($this->role, ['status' => 'amount_mismatch', 'purchaser_name' => 'Mismatch Buyer']);
        $this->card($this->createRole($this->createOwner()), ['purchaser_name' => 'Somebody Else']);
        $this->sale($event, $ticket, ['name' => 'Spender', 'email' => 's@gmail.com', 'gift_card_id' => $older->id, 'gift_card_amount' => 20]);
        $this->sale($event, $ticket, ['name' => 'Deleted Spender', 'email' => 'd@gmail.com', 'gift_card_id' => $older->id, 'gift_card_amount' => 5, 'is_deleted' => true]);

        $cards = $this->page()->viewData('giftCards');
        $this->assertSame([UrlUtils::encodeId($newer->id), UrlUtils::encodeId($older->id)], $cards->pluck('id')->all(), 'newest first, the owner\'s only');
        [$mismatch, $active] = $cards->all();
        $this->assertSame([true, true, false, false], [$mismatch['can_mark_paid'], $mismatch['can_cancel'], $mismatch['can_refund'], $mismatch['can_resend']]);
        $this->assertSame([false, true, true, true], [$active['can_mark_paid'], $active['can_cancel'], $active['can_refund'], $active['can_resend']]);
        $this->assertSame(30.0, (float) $active['remaining_amount']);
        $this->assertSame([['event' => 'Card Night', 'date' => 'Jun 15, 2026', 'amount' => 20.0, 'status' => 'paid']], $active['redemptions']->all());
        $this->assertSame(2, $this->page()->viewData('giftCardsCount'));
    }

    public function test_the_subscriptions_tab(): void
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $event = $this->createEvent($this->role, ['name' => 'Pass Night', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'starts_at' => '2026-07-01 23:00:00']);
        $pass = $this->createTicket($event, ['type' => 'Five Visits', 'price' => 90, 'is_pass' => true, 'pass_usage_type' => 'total', 'pass_max_uses' => 2]);
        $use = fn ($kind, $hours) => ['event_id' => $event->id, 'date' => '2026-07-01', 'at' => now()->subHours($hours)->timestamp, 'kind' => $kind];
        foreach ([['Mia Holder', 'paid', []], ['Zed Holder', 'paid', [$use('booking', 2)]], ['Amy Holder', 'paid', [$use('redemption', 3), $use('booking', 1)]], ['Unpaid Holder', 'unpaid', []]] as [$name, $status, $usages]) {
            $sale = $this->sale($event, null, ['name' => $name, 'email' => Str::slug($name).'@gmail.com', 'status' => $status]);
            SaleTicket::create(['sale_id' => $sale->id, 'ticket_id' => $pass->id, 'quantity' => 1, 'seats' => json_encode([1 => null]), 'pass_usages' => $usages, 'pass_expires_at' => '2027-01-01 00:00:00']);
        }

        $rows = $this->page()->viewData('subscriptions');
        $this->assertSame(['Amy Holder', 'Mia Holder', 'Zed Holder'], $rows->pluck('name')->all(), 'by name, paid only');
        $this->assertSame(['2 / 2', 'used_up'], [$rows[0]['limit_label'], $rows[0]['status']]);
        $this->assertSame(['1 / 2', 'active'], [$rows[2]['limit_label'], $rows[2]['status']]);
        $this->assertSame(['booked', 'attended'], $rows[0]['usages']->pluck('kind')->all(), 'newest use first');
        $this->assertSame(3, $this->page()->viewData('subscriptionsCount'));
    }

    public function test_the_installments_tab(): void
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $event = $this->createEvent($this->role, ['name' => 'Plan Night', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id, 'starts_at' => '2027-01-01 23:00:00']);
        $ticket = $this->createTicket($event, ['price' => 400]);
        $plan = function (string $name, string $saleStatus, string $planStatus, array $installments) use ($event, $ticket) {
            $sale = $this->sale($event, $ticket, ['name' => $name, 'email' => Str::slug($name).'@gmail.com', 'status' => $saleStatus, 'payment_method' => 'stripe']);
            $plan = SaleInstallmentPlan::create(['sale_id' => $sale->id, 'currency' => 'USD', 'total_amount' => 400, 'amount_paid' => 100,
                'installment_count' => 4, 'status' => $planStatus, 'secret' => Str::random(32)]);
            foreach ($installments as $n => [$due, $status]) {
                SaleInstallment::create(['sale_installment_plan_id' => $plan->id, 'sequence' => $n + 1, 'amount' => 100, 'due_at' => $due.' 12:00:00', 'status' => $status]);
            }
        };
        // Behind's next payment (May) reads after On Track's (Jun) as text, so only "overdue first"
        // puts it at the top.
        $plan('On Track', 'paid', 'active', [['2026-06-01', 'paid'], ['2026-06-20', 'scheduled'], ['2026-10-05', 'awaiting_customer'], ['2026-11-05', 'scheduled']]);
        $plan('Behind', 'paid', 'delinquent', [['2026-04-01', 'paid'], ['2026-05-10', 'failed'], ['2026-10-01', 'scheduled'], ['2026-11-01', 'scheduled']]);
        $plan('Abandoned', 'unpaid', 'active', [['2026-09-05', 'scheduled']]);

        $page = $this->page();
        $rows = $page->viewData('installments');
        $this->assertSame(['Behind', 'On Track'], $rows->pluck('name')->all(), 'overdue first, paid sales only');
        $this->assertSame(['overdue', '1 / 4'], [$rows[0]['status'], $rows[0]['progress']]);
        $this->assertSame(['active', '1 / 4'], [$rows[1]['status'], $rows[1]['progress']]);
        $this->assertSame(2, $page->viewData('installmentsCount'));

        $totals = $page->viewData('installmentTotals')->all();
        $this->assertSame([['currency' => 'USD', 'count' => 2, 'collected' => 200.0, 'outstanding' => 600.0]], $totals);

        $forecast = $page->viewData('installmentForecast');
        $this->assertSame(['May 2026', 'Jun 2026', 'Oct 2026', 'Nov 2026'], $forecast->pluck('label')->all(), 'by month, and a parked payment is still owed');
        $this->assertSame([100.0, 100.0, 200.0, 200.0], $forecast->pluck('amount')->map(fn ($a) => (float) $a)->all());
    }

    public function test_the_feedback_tab(): void
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['feedback_enabled' => true]);
        $alpha = $this->createEvent($this->role, ['name' => 'Alpha Show', 'creator_role_id' => $this->role->id, 'starts_at' => '2026-06-10 16:00:00']);
        $zulu = $this->createEvent($this->role, ['name' => 'Zulu Show', 'creator_role_id' => $this->role->id, 'starts_at' => '2026-06-11 16:00:00']);
        // Addresses that sort against the names, so the attendee sort is seen to read the name.
        $answer = function ($event, string $name, int $rating, int $daysAgo, bool $deleted = false) {
            $sale = $this->sale($event, null, ['name' => $name, 'email' => strrev(Str::slug($name)).'@gmail.com', 'is_deleted' => $deleted, 'feedback_sent_at' => now()->subDays(3)]);
            $feedback = new EventFeedback(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => $rating, 'comment' => $name]);
            $feedback->created_at = now()->subDays($daysAgo);
            $feedback->save();
        };
        $answer($zulu, 'Mid Answer', 3, 1);
        $answer($alpha, 'Zoe Answer', 5, 2);
        $answer($alpha, 'Abe Answer', 1, 3);
        $answer($zulu, 'Deleted Answer', 4, 1, true);

        $comments = fn (array $query) => collect($this->page(['tab' => 'feedback'] + $query, true)->viewData('feedbacks')->items())->pluck('comment')->all();
        $this->assertSame(['Mid Answer', 'Zoe Answer', 'Abe Answer'], $comments([]), 'newest first, the deleted sale\'s left out');
        $this->assertSame(['Abe Answer', 'Zoe Answer', 'Mid Answer'], $comments(['sort_by' => 'id', 'sort_dir' => 'asc']), 'an unknown sort is the default, and its direction kept');
        $this->assertSame(['Abe Answer', 'Mid Answer', 'Zoe Answer'], $comments(['sort_by' => 'attendee_name', 'sort_dir' => 'asc']));
        $this->assertSame(['Abe Answer', 'Mid Answer', 'Zoe Answer'], $comments(['sort_by' => 'rating', 'sort_dir' => 'asc']));
        $byEvent = $comments(['sort_by' => 'event_name', 'sort_dir' => 'asc']);
        $this->assertSame('Mid Answer', $byEvent[2], 'Alpha Show before Zulu Show');

        $tab = $this->page(['tab' => 'feedback'], true);
        $this->assertSame([3, 3.0], [$tab->viewData('feedbackCount'), (float) $tab->viewData('averageRating')]);
        $this->assertSame(['created_at', 'desc'], [$tab->viewData('sortBy'), $tab->viewData('sortDir')]);
    }

    public function test_the_feedback_tab_is_refused_without_a_paid_plan(): void
    {
        $this->role = $this->createFreeRole();
        $this->owner = User::find($this->role->user_id);

        $this->actingAs($this->owner)->get(route('sales', ['tab' => 'feedback']), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    }
}
