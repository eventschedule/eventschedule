<?php

namespace App\View\Marketing;

use App\Models\Role;
use App\Services\Marketing\TicketFees;
use App\Services\Plans\PlanRateCard;
use App\Services\Plans\PlatformPricing;

/**
 * What /pricing shows in the daylight look (marketing/daylight/pricing), worked out before its view.
 *
 * Nothing here is typed twice. A plan's prices are PlatformPricing's, what each plan includes is
 * PlanRateCard's, and every figure of the ticket comparison is TicketFees' own formula, so the page
 * is right with no script and resources/js/pages/daylight/pricing.js recomputes it from the same
 * rates (data-rates).
 */
class PricingPage
{
    /** The platforms a visitor can set us against, the first one shown when the page opens. */
    public const RIVALS = ['eventbrite', 'luma', 'ticketleap'];

    /** The seven things that decide a plan, and the row of the rate card that answers each. */
    private const NEEDS = [
        'free' => ['Free events', 'Free registration with a capacity limit'],
        'sell' => ['Paid tickets', 'Sell tickets that carry a price'],
        'book' => ['Paid bookings', 'Charge for an appointment booking'],
        'brand' => ['No branding', 'Remove Event Schedule branding'],
        'seats' => ['Seat maps', 'Reserved seating for venue schedules'],
        'team' => ['A team', 'Team members'],
        'domain' => ['My own domain', 'Custom domain, Internal and Unlisted events'],
    ];

    /** @return array<string, mixed> */
    public static function data(): array
    {
        $rates = TicketFees::rates();
        $tickets = TicketFees::EXAMPLE_TICKETS;
        $price = TicketFees::EXAMPLE_PRICE;
        $rows = PlanRateCard::rows();

        return [
            'trialDays' => (int) config('app.trial_days', 7),
            'trialNewsletters' => Role::FREE_NEWSLETTER_LIMIT,
            'prices' => self::prices(),
            'needs' => self::needs($rows),
            // Compare plans prints what differs; what every plan has is said in the line above it.
            'rows' => array_values(array_filter($rows, fn ($row) => $row[1] !== $row[2] || $row[2] !== $row[3])),
            'tickets' => $tickets,
            'price' => $price,
            'rivals' => array_map(fn ($key) => ['key' => $key, 'name' => $rates[$key]['name'], 'label' => $rates[$key]['label']], self::RIVALS),
            'rates' => TicketFees::forScript(array_merge(['eventschedule'], self::RIVALS), $rates),
            'cut' => self::cut($rates, self::RIVALS[0], $tickets, $price),
        ];
    }

    /** @return array<string, array<string, string>> */
    private static function prices(): array
    {
        $all = PlatformPricing::all();
        $prices = [];

        foreach (['pro' => ['proMonthly', 'proYearly'], 'enterprise' => ['entMonthly', 'entYearly']] as $plan => [$monthly, $yearly]) {
            $prices[$plan] = [
                'month' => plan_price($all[$monthly]),
                'year' => plan_price($all[$yearly]),
                'saves' => plan_price($all[$monthly] * 12 - $all[$yearly]),
            ];
        }

        return $prices + ['most' => ['saves' => plan_price(max($all['proMonthly'] * 12 - $all['proYearly'], $all['entMonthly'] * 12 - $all['entYearly']))]];
    }

    /**
     * Which plan each need takes, read off the rate card: Free where Free's own cell says yes, and
     * otherwise the first plan whose cell is not Free's. A need whose row has gone is not offered.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array<int, array{key: string, label: string, plan: string}>
     */
    private static function needs(array $rows): array
    {
        $byLabel = array_column($rows, null, 0);
        $needs = [];

        foreach (self::NEEDS as $key => [$label, $rowLabel]) {
            $row = $byLabel[$rowLabel] ?? null;
            $plan = match (true) {
                $row === null => null,
                PlanRateCard::includes($row[1]) => 'free',
                $row[2] !== $row[1] => 'pro',
                $row[3] !== $row[1] => 'enterprise',
                default => null,
            };

            if ($plan !== null) {
                $needs[] = ['key' => $key, 'label' => $label, 'plan' => $plan];
            }
        }

        return $needs;
    }

    /**
     * One event on the other platform and here: what a ticket is cut into, and how the night settles.
     *
     * @param  array<string, array<string, mixed>>  $rates
     * @return array<string, mixed>
     */
    public static function cut(array $rates, string $rival, int $tickets, int|float $price): array
    {
        $sales = $tickets * $price;
        $theirs = TicketFees::parts($rival, $tickets, $price, $rates);
        $ours = TicketFees::parts('eventschedule', $tickets, $price, $rates);
        $ahead = TicketFees::aheadFrom($rival, $tickets, $price, $rates);
        $theirTake = $theirs['fees'] + $theirs['plan'];

        return [
            'rival' => $rates[$rival]['name'],
            'label' => $rates[$rival]['label'],
            'sales' => $sales,
            'theirs' => $theirs,
            'ours' => $ours,
            'gap' => $theirs['total'] - $ours['total'],
            'ahead' => $ahead,
            // One ticket, to the cent, and the three parts always come to its price.
            'theirKeep' => $theirKeep = round($price - $theirs['total'] / $tickets, 2),
            'theirTake' => $theirEach = round($theirTake / $tickets, 2),
            'theirCard' => $price - $theirKeep - $theirEach,
            'ourKeep' => $ourKeep = round($price - $ours['total'] / $tickets, 2),
            'ourPlan' => $ourEach = round($ours['plan'] / $tickets, 2),
            'ourCard' => $price - $ourKeep - $ourEach,
            'theirTakeShare' => $theirTake / $sales * 100,
            'theirCardShare' => $theirs['processing'] / $sales * 100,
            'ourCardShare' => $ours['processing'] / $sales * 100,
            'theirShare' => min(100, $theirs['total'] / $sales * 100),
            'ourShare' => min(100, $ours['total'] / $sales * 100),
            'theirWorth' => (int) ceil(round($theirs['total'] / $price, 6)),
            'ourWorth' => (int) ceil(round($ours['total'] / $price, 6)),
        ];
    }

    /** Calculator dollars: what platforms publish, so always US dollars. */
    public static function usd(float $amount, bool $short = false): string
    {
        $cents = $short && round($amount, 2) == round($amount) ? 0 : 2;

        return (round($amount, 2) < 0 ? '−' : '').'$'.number_format(abs($amount), $cents);
    }
}
