<?php

namespace App\View\Admin;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Federation\FederationService;
use App\Services\Marketing\HomeQuotes;
use App\Services\Plans\PlatformCurrency;
use App\Services\Plans\PlatformPricing;
use App\Services\Promotions\AdsService;
use App\Services\Promotions\Stay22Service;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Setups\DescribeIt;
use App\Support\HomeSchedule;
use App\Utils\MoneyUtils;

/**
 * The platform admin's site settings (/admin/settings): the values every card is drawn from (the
 * header and footer code, the currency and plan prices, the network card with its preview, the
 * schedule an install shows at its own address, monetization, Stay22, the homepage quotes, the live
 * view). A page view-model of AdminSettingsController::settings(), its body moved unchanged
 * (docs/REFACTOR_PLAN.md, lane 14h) but for what the door now reads and passes in: the signed-in
 * admin, the flag the dashboard's invitation leaves, and whether this is the demo account. Its one
 * array is the four arrays it already ran as, one per group of cards, in the same order.
 */
final class SettingsPage
{
    public function load(User $admin, $fromInvite, bool $demoMode): array
    {
        return $this->siteCodeAndPricing()
            + $this->network($admin, $fromInvite, $demoMode)
            + $this->monetization()
            + $this->affiliatesAndHomepage();
    }

    /**
     * The header and footer code, the currency and the plan prices.
     */
    private function siteCodeAndPricing(): array
    {
        return [
            'custom_header_code' => Setting::get('custom_header_code'),
            'custom_footer_code' => Setting::get('custom_footer_code'),
            // Always rendered: even a single-tenant selfhost, which has no plans to price,
            // uses this as the default currency for a new event.
            'platformCurrency' => PlatformCurrency::code(),
            // Gated, unlike the currency above. On a plain single-tenant selfhost nothing quotes
            // a plan price at all - marketing and docs live inside if (config('app.is_nexus')),
            // /referrals is hosted-only, the Plan tab is @if (config('app.hosted')) and
            // actualPlanTier() returns enterprise for everyone - so the card would change
            // nothing that renders. The currency card has a second job (the default currency for
            // a new event); plan amounts have none.
            'planPricingAvailable' => config('app.hosted') || config('app.is_nexus'),
            'planPricingStored' => [
                'pro_monthly' => PlatformPricing::stored('pro', 'monthly'),
                'pro_yearly' => PlatformPricing::stored('pro', 'yearly'),
                'enterprise_monthly' => PlatformPricing::stored('enterprise', 'monthly'),
                'enterprise_yearly' => PlatformPricing::stored('enterprise', 'yearly'),
            ],
            // The value actually in force, rendered as the field's placeholder so an operator
            // can tell "unset, falling back to .env" from "explicitly set to the same number".
            'planPricingEffective' => [
                'pro_monthly' => PlatformPricing::proMonthly(),
                'pro_yearly' => PlatformPricing::proYearly(),
                'enterprise_monthly' => PlatformPricing::enterpriseMonthly(),
                'enterprise_yearly' => PlatformPricing::enterpriseYearly(),
            ],
            'currencies' => MoneyUtils::currencies(),
        ];
    }

    /**
     * The network card (an install's, never the nexus's) with its preview, and the schedule
     * an install shows at its own address.
     */
    private function network(User $admin, $fromInvite, bool $demoMode): array
    {
        // The nexus never renders the federation card, so skip the queries that feed
        // it - federatableQuery() is two EXISTS subqueries plus three REGEXP predicates
        // over the whole events table, and it was running on every load for nothing.
        $federationAvailable = ! config('app.is_nexus');
        $federation = app(FederationService::class);

        // Resolved ahead of the view array so the "and N more" line below can decide
        // whether the extra count query is worth running at all.
        $federationPreviewSchedules = $federationAvailable ? $federation->previewSchedules(12) : collect();
        $federationPreview = $federationAvailable ? $federation->previewEvents(12) : collect();
        $federationTotals = $federationAvailable ? $federation->previewTotals() : ['total' => 0, 'sent' => 0];

        // The operator's own undecided schedules, offered as a checklist on the card so that
        // switching sharing on and choosing what to share are one save. Owned only: the card
        // lists several at once, and a schedule someone else owns is theirs to decide.
        $federationMySchedules = $federationAvailable && ! $demoMode
            ? $federation->ownedUndecidedSchedules($admin)
            : collect();
        $federationMyCounts = $federation->shareableCounts($federationMySchedules->pluck('id')->all());
        $federationMyHeldBack = $federation->heldBack($federationMySchedules)->pluck('id')->flip();

        return [
            // Federation is an instance-side feature; the nexus has the moderation
            // queue instead.
            'federationAvailable' => $federationAvailable,
            'federationEnabled' => (bool) Setting::get('federation_enabled'),
            // Prefilled with the operator's own address until the install first connects:
            // with no contact email the network cannot tell them they were approved, or send
            // the setup steps that come with it.
            'federationContactEmail' => Setting::get('federation_contact_email')
                ?? (Setting::get('federation_instance_id') ? null : $admin->email),
            'federationStatus' => $federation->status(),
            // Connected at least once. Before that there is no status worth a panel.
            'federationConnected' => (bool) Setting::get('federation_instance_id'),
            'federationLastSyncedAt' => Setting::get('federation_last_synced_at'),
            'federationLastError' => Setting::get('federation_last_error'),
            'federationListingsUrl' => Setting::get('federation_listings_url'),
            // Visits the network sent here in the last 30 days, as its last answer said. Null
            // until a network that counts them has answered.
            'federationVisits' => Setting::get('federation_visits_30d') === null ? null : (int) Setting::get('federation_visits_30d'),
            'federationFromInvite' => (bool) $fromInvite,
            // The schedule a selfhost install shows at its own address (App\Support\HomeSchedule).
            'homeScheduleAvailable' => HomeSchedule::available(),
            'homeScheduleId' => HomeSchedule::id(),
            'homeScheduleChoices' => HomeSchedule::available() ? HomeSchedule::choices() : collect(),
            // The network has this install at an older address: events wait until it has the new one.
            'federationAddressPending' => $federation->addressPending(),
            'federationNetworkUrl' => Setting::get('federation_network_url'),
            'federationOwnUrl' => $federation->ownUrl(),
            // The whole point of enabling this is knowing exactly what leaves your
            // install, so show it rather than describing it - including why a listed
            // event has not gone yet.
            'federationPreview' => $federationPreview,
            'federationPreviewStates' => $federationPreview->mapWithKeys(fn ($event) => [$event->id => $federation->previewState($event)]),
            'federationPreviewTotal' => $federationTotals['total'],
            'federationSentTotal' => $federationTotals['sent'],
            'federationMySchedules' => $federationMySchedules,
            'federationMyCounts' => $federationMyCounts,
            'federationMyHeldBack' => $federationMyHeldBack,
            // A listing carries the schedule's name and the address of its public page,
            // both of which the reviewing administrator sees, so name the schedules and
            // not only the event titles.
            'federationPreviewSchedules' => $federationPreviewSchedules,
            // Counted only when the capped list came back full: the count repeats
            // federatableQuery(), the expensive shape this page already runs several times,
            // and an install with 12 or fewer listed schedules never needs it.
            'federationPreviewSchedulesTotal' => $federationPreviewSchedules->count() >= 12
                ? $federation->previewScheduleCount()
                : $federationPreviewSchedules->count(),
            'federationUnverified' => $federationAvailable ? $federation->unverifiedScheduleCount() : 0,
            // The other reason the preview is shorter than the operator expects. Everyone
            // else's: the operator's own are the checklist above.
            'federationUndecided' => $federationAvailable ? $federation->undecidedScheduleCount($admin->id) : 0,
        ];
    }

    /**
     * The monetization card.
     */
    private function monetization(): array
    {
        return [
            // Monetization is off unless the deploy opted in via ADS_ENABLED, so the card
            // stays hidden entirely rather than offering a switch that does nothing.
            // Hosted-only, and not on the nexus - the same two conditions SchedulePlan::showAds() uses
            // to decide whether any page can carry an ad. Off-hosted, actualPlanTier() returns
            // 'enterprise' for every schedule, so there is no free tier and nothing can ever
            // render; the card previously accepted a publisher ID, saved it successfully, and
            // did nothing, with no indication why.
            'adsAvailable' => AdsService::isEnabled()
                && config('app.hosted')
                && ! config('app.is_nexus'),
            'adsAdsenseEnabled' => AdsService::boolSetting('adsense_enabled'),
            'adsAdsenseClientId' => AdsService::setting('adsense_client_id'),
            'adsAdsenseSlotId' => AdsService::setting('adsense_slot_id'),
            'adsPersonalized' => AdsService::boolSetting('personalized'),
            'adsNativeEnabled' => AdsService::boolSetting('native_enabled'),
            'adsNativePriority' => AdsService::boolSetting('native_priority'),
            'adsNativeCpm' => AdsService::setting('native_cpm'),
            'adsNativeCpc' => AdsService::setting('native_cpc'),
        ];
    }

    /**
     * Stay22, the homepage quotes and the live view.
     */
    private function affiliatesAndHomepage(): array
    {
        return [
            // Only the env master switch gates this card. Unlike monetization it is not
            // hosted-only and not nexus-excluded: a single-tenant selfhost can run it, and the
            // nexus is precisely the operator most likely to want a fallback affiliate ID.
            'stay22Available' => Stay22Service::isEnabled(),
            'stay22Aid' => Stay22Service::operatorAid(),
            // The homepage's quotes: the nexus serves the homepage they are printed on.
            'homeQuotesAvailable' => (bool) config('app.is_nexus'),
            'homeQuoteRows' => $this->homeQuoteRows(),
            'describeItAvailable' => DescribeIt::available(),
            'describeIt' => DescribeIt::chosen(),
            'describeItPerDay' => DescribeIt::perDay(),
            'describeItNeedsKey' => blank(config('services.google.gemini_key')),
            'realtimeEnabled' => RealtimeTracker::enabled(),
            'realtimeOwnerView' => RealtimeTracker::ownerViewSetting(),
        ];
    }

    /**
     * The quotes form's three rows, stored quotes first, each with its schedule's CURRENT
     * subdomain.
     *
     * @return list<array{role_id: ?int, subdomain: string, quote: string, title: string, name: string}>
     */
    private function homeQuoteRows(): array
    {
        $stored = HomeQuotes::stored();
        // A schedule deleted since shows an empty subdomain (a deletion renames it to a placeholder
        // no save would accept); the row's hidden role_id keeps the quote on its schedule.
        $subdomains = Role::whereIn('id', array_column($stored, 'role_id'))->where('is_deleted', false)->pluck('subdomain', 'id');

        $rows = [];
        foreach ($stored as $quote) {
            $rows[] = ['role_id' => $quote['role_id'], 'subdomain' => (string) ($subdomains[$quote['role_id']] ?? ''), 'quote' => $quote['quote'], 'title' => $quote['title'], 'name' => $quote['name']];
        }

        while (count($rows) < HomeQuotes::MAX) {
            $rows[] = ['role_id' => null, 'subdomain' => '', 'quote' => '', 'title' => '', 'name' => ''];
        }

        return $rows;
    }
}
