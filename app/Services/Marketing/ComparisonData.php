<?php

namespace App\Services\Marketing;

use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;

/**
 * The data behind each comparison page (/eventbrite-alternative and its siblings) and the /compare
 * hub's summaries (ComparisonHub), keyed by competitor. tests/fixtures/comparison_data.json pins the
 * result byte for byte (MarketingDataCharacterizationTest).
 *
 * Each page's data is a file of its own, resources/data/comparisons/<key>.php, which for() requires
 * from inside this class so that its plan figures and fee helpers are `self::` there.
 * GenerateSitemapLastmod dates each comparison page by its file.
 */
class ComparisonData
{
    use PlanFigures;

    public static function for(string $competitor): array
    {
        $file = self::file($competitor);

        if ($file === null) {
            throw new \InvalidArgumentException("There is no comparison page for {$competitor}.");
        }

        return require $file;
    }

    /**
     * The data file of a competitor's page (resources/data/comparisons/<key>.php), or null when
     * there is none. GenerateSitemapLastmod dates each comparison page by this file.
     */
    public static function file(string $competitor): ?string
    {
        $path = resource_path('data/comparisons/'.$competitor.'.php');

        return preg_match('/^[a-z0-9-]+$/', $competitor) === 1 && is_file($path) ? $path : null;
    }

    /**
     * One month of ticket sales priced on each platform, for a comparison page's "fees, worked
     * out" table. The totals are worked out here from each platform's published rates rather than
     * typed, so a changed rate or plan price cannot leave a sum behind. Every ticket is its own
     * order, which is what makes a processor's fixed fee count once per ticket.
     *
     * A row: name, charges (the sentence shown), platform_percent, platform_fixed (per ticket),
     * processing_percent, processing_fixed (per order), monthly (subscription), ours.
     */
    private static function feeExample(int $tickets, float $price, array $rows): array // @phpstan-ignore method.unused (called from the page files for() requires)
    {
        $sales = $tickets * $price;

        return array_map(function (array $row) use ($tickets, $price, $sales) {
            $total = $tickets * ($price * ($row['platform_percent'] ?? 0) + ($row['platform_fixed'] ?? 0))
                + $sales * ($row['processing_percent'] ?? 0)
                + $tickets * ($row['processing_fixed'] ?? 0)
                + ($row['monthly'] ?? 0);
            $total = round($total, 2);

            return [
                'name' => $row['name'],
                'charges' => $row['charges'],
                // Our row includes the plan price, which is in the installation's currency.
                'total' => ! empty($row['ours']) ? plan_price($total) : '$'.number_format($total, fmod($total, 1) ? 2 : 0),
                'ours' => ! empty($row['ours']),
            ];
        }, $rows);
    }

    /**
     * A feeExample() row for a platform whose published rates TicketFees::rates() records, so a
     * comparison page's worked month and /ticket-fee-calculator cannot quote different rates.
     * A platform that runs the payment itself ('stripe' => false) carries its own processing
     * fee; one that settles into the organizer's own account pays Stripe's on top.
     */
    private static function ratesFeeRow(string $key, ?string $name = null): array // @phpstan-ignore method.unused (called from the page files for() requires)
    {
        $rates = TicketFees::rates();
        $rate = $rates[$key];
        $stripe = $rates['stripe'];
        $ownProcessing = ($rate['stripe'] ?? true) === false;

        return [
            'name' => $name ?? $rate['name'],
            'charges' => $rate['label'].($ownProcessing ? '' : ', and Stripe\'s own fee'),
            'platform_percent' => $rate['percent'] ?? 0,
            'platform_fixed' => $rate['fixed'] ?? 0,
            'processing_percent' => $ownProcessing ? $rate['processing'] : $stripe['percent'],
            'processing_fixed' => $ownProcessing ? 0 : $stripe['fixed'],
        ];
    }

    /**
     * Our own row of a worked month: no platform fee, Stripe's fee, and the Pro subscription.
     */
    private static function ourFeeRow(): array
    {
        $stripe = TicketFees::rates()['stripe'];

        return [
            'name' => 'Event Schedule Pro',
            'charges' => '0% platform fee, Stripe\'s own fee, and Pro at '.plan_price(self::planPrice()).'/mo',
            'processing_percent' => $stripe['percent'],
            'processing_fixed' => $stripe['fixed'],
            'monthly' => self::planPrice(),
            'ours' => true,
        ];
    }

    /**
     * What one ticket costs its seller in fees on a row, platform and processing together.
     */
    private static function feePerTicket(array $row, float $price): float
    {
        return $price * (($row['platform_percent'] ?? 0) + ($row['processing_percent'] ?? 0))
            + ($row['platform_fixed'] ?? 0) + ($row['processing_fixed'] ?? 0);
    }

    /**
     * How many tickets at $price a month take before Pro costs less than the platform's
     * per-ticket fees: past this many, the row with the subscription is the cheaper one.
     */
    private static function feeBreakEven(array $theirs, float $price): int // @phpstan-ignore method.unused (called from the page files for() requires)
    {
        $ours = self::ourFeeRow();
        $saved = self::feePerTicket($theirs, $price) - self::feePerTicket($ours, $price);

        return $saved > 0 ? (int) floor(self::planPrice() / $saved) : 0;
    }

    /**
     * ", and buyers can also add it to Apple Wallet or Google Wallet", naming only the wallets this
     * install has configured (both are off until the operator sets them up), or nothing at all.
     */
    private static function walletClause(): string // @phpstan-ignore method.unused (called from the page files for() requires)
    {
        $wallets = array_keys(array_filter([
            'Apple Wallet' => AppleWalletService::isConfigured(),
            'Google Wallet' => GoogleWalletService::isConfigured(),
        ]));

        return $wallets ? ', and buyers can also add it to '.implode(' or ', $wallets) : '';
    }
}
