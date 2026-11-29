<?php

namespace App\Services\Ticketing;

use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Sale;
use App\Utils\UrlUtils;

/**
 * Two halves of a new sale row that a checkout leg and an RSVP write alike: where the buyer came
 * from, and their answers to the event's own questions. Were two copies, one in OpenLegSale and
 * one in TicketController::rsvp() (docs/REFACTOR_PLAN.md, Stage 4).
 */
final class SaleIdentity
{
    /** The UTM attribution the door read (the session's, else the cookie's), onto the sale. */
    public static function attribute(Sale $sale, array $utmParams): void
    {
        $sale->utm_source = $utmParams['utm_source'] ?? null;
        $sale->utm_medium = $utmParams['utm_medium'] ?? null;
        $sale->utm_campaign = $utmParams['utm_campaign'] ?? null;
        if (($utmParams['utm_source'] ?? null) === 'boost' && ($utmParams['utm_campaign'] ?? null)) {
            // Verify the campaign exists before assigning it: sales.boost_campaign_id
            // carries a foreign key, so a crafted utm_campaign that decodes to an unknown
            // id would fail the INSERT and take the whole checkout down with it.
            $sale->boost_campaign_id = BoostCampaign::whereKey(
                UrlUtils::decodeId($utmParams['utm_campaign'])
            )->value('id');
        }
        if (($utmParams['utm_source'] ?? null) === 'newsletter' && ($utmParams['utm_campaign'] ?? null)) {
            $sale->newsletter_id = UrlUtils::decodeId($utmParams['utm_campaign']);
        }
    }

    /**
     * Event-level custom field answers, stored by each field's stable index, with the iteration
     * order as the fallback for fields saved before indices existed.
     *
     * @param  mixed  $eventCustomValues  field key => answer, as posted
     */
    public static function answers(Sale $sale, Event $event, $eventCustomValues): void
    {
        $eventCustomFields = $event->custom_fields ?? [];
        $fallbackIndex = 1;
        foreach ($eventCustomFields as $fieldKey => $fieldConfig) {
            $index = $fieldConfig['index'] ?? $fallbackIndex;
            $fallbackIndex++;
            if ($index >= 1 && $index <= 10) {
                $value = $eventCustomValues[$fieldKey] ?? null;
                // Handle multiselect values (submitted as array)
                if (is_array($value)) {
                    $value = implode(', ', array_map('trim', $value));
                }
                // Sanitize custom field values to prevent stored XSS
                if ($value !== null) {
                    $value = trim(strip_tags($value));
                }
                $sale->{"custom_value{$index}"} = $value;
            }
        }
    }
}
