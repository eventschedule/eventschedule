<?php

namespace App\Services\Marketing;

use App\Services\Plans\PlatformPricing;

/**
 * The two figures of our own that the marketing copy assembled in PHP quotes: the Pro (or
 * Enterprise) monthly price and the trial length, both as the installation sets them.
 * The comparison and replacement data and the user guide's search index share them.
 */
trait PlanFigures
{
    /**
     * A plan's monthly price, for the comparison and replacement copy built from these figures.
     *
     * The views get $proMonthly/$entMonthly from AppServiceProvider's composer, but these pages
     * assemble their tables, FAQs and JSON-LD in PHP arrays here, where that composer has not run
     * yet - which is how ~94 quotes of the old $5/mo survived a price change and shipped beside
     * an offers block already emitting the new one. Same source, read directly.
     *
     * Returns a float: the amounts are admin-settable to two decimal places, and the (int) cast
     * this used to carry would quote 14.50 as 14. plan_price() formats either shape.
     */
    protected static function planPrice(bool $enterprise = false): float
    {
        return PlatformPricing::amount($enterprise ? 'enterprise' : 'pro', 'monthly');
    }

    /**
     * The length of the free trial, in days, as the installation sets it (TRIAL_DAYS), for the
     * same tables and FAQs. They used to type a week, whatever it was set to.
     */
    protected static function trialDays(): int
    {
        return (int) config('app.trial_days', 7);
    }
}
