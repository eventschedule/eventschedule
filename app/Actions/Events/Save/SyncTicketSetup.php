<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\PromoCode;
use App\Models\SeatingPlan;
use App\Models\Ticket;
use App\Services\SeatingMapService;
use App\Services\TicketVolumeDiscount;
use App\Services\TranslationGlossary;
use App\Utils\GeminiUtils;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The Tickets tab's three lists as an event save writes them: the ticket types (their passes,
 * sales dates, volume discounts and seating bands), the add-ons with their pictures, and the promo
 * codes, each left alone for someone who may not change them (a step of
 * App\Actions\Events\SaveEvent). Moved from SaveEvent, where the three methods read the request:
 * they read a TicketSetup now, which answers input() for the same four keys.
 */
final class SyncTicketSetup
{
    public function handle(TicketSetup $setup, Event $event, $currentRole, bool $mayEditTickets, bool $ticketExtrasAllowed, bool $seatingAllowed): void
    {
        $this->syncTickets($setup, $event, $currentRole, $mayEditTickets, $ticketExtrasAllowed, $seatingAllowed);

        $this->syncAddons($setup, $event, $mayEditTickets, $ticketExtrasAllowed);

        $this->syncPromoCodes($setup, $event, $mayEditTickets, $ticketExtrasAllowed);
    }

    private function syncTickets(TicketSetup $setup, Event $event, $currentRole, bool $mayEditTickets, bool $ticketExtrasAllowed, bool $seatingAllowed): void
    {
        if (! $mayEditTickets) {
            // Not theirs to change: see $mayEditTickets at the top.
        } elseif ($event->tickets_enabled) {
            $ticketData = StoredRows::layOver($setup->input('tickets', []), fn () => $event->tickets()->get(), fn (Ticket $row) => StoredRows::ticket($row));
            $ticketIds = [];
            $hasPassTicket = false;
            // Fetched at most once per save, not once per ticket.
            $seatingPlanForBands = null;

            foreach ($ticketData as $data) {
                // Process custom_fields with name_en translation
                $ticketCustomFields = isset($data['custom_fields']) ? json_decode($data['custom_fields'], true) : null;

                if (! empty($ticketCustomFields)) {
                    foreach ($ticketCustomFields as $fieldKey => $fieldData) {
                        if (isset($fieldData['options'])) {
                            $ticketCustomFields[$fieldKey]['options'] = implode(',', array_map('trim', explode(',', $fieldData['options'])));
                        }
                    }
                }

                if (! empty($ticketCustomFields) && $currentRole && $currentRole->offersTranslation()) {
                    $existingTicket = ! empty($data['id']) ? Ticket::find($data['id']) : null;
                    $existingCustomFields = $existingTicket && $existingTicket->custom_fields ? $existingTicket->custom_fields : [];
                    $fieldsNeedingTranslation = [];

                    foreach ($ticketCustomFields as $fieldKey => $fieldData) {
                        if (empty($fieldData['name'])) {
                            continue;
                        }

                        if (empty($fieldData['name_en'])) {
                            $existingField = $existingCustomFields[$fieldKey] ?? null;
                            $existingName = $existingField['name'] ?? null;
                            $existingNameEn = $existingField['name_en'] ?? null;

                            if ($existingNameEn && $existingName === $fieldData['name']) {
                                $ticketCustomFields[$fieldKey]['name_en'] = $existingNameEn;
                            } else {
                                $fieldsNeedingTranslation[$fieldKey] = $fieldData['name'];
                            }
                        }
                    }

                    if (! empty($fieldsNeedingTranslation)) {
                        try {
                            $translations = GeminiUtils::translateCustomFieldNames(
                                array_values($fieldsNeedingTranslation),
                                $currentRole->language_code,
                                $currentRole->translation_language_code,
                                TranslationGlossary::relevant(TranslationGlossary::forRole($currentRole), array_values($fieldsNeedingTranslation))
                            );

                            foreach ($fieldsNeedingTranslation as $fieldKey => $fieldName) {
                                if (isset($translations[$fieldName])) {
                                    $ticketCustomFields[$fieldKey]['name_en'] = $translations[$fieldName];
                                }
                            }
                        } catch (\Exception $e) {
                            \Log::error('Failed to translate ticket custom field names: '.$e->getMessage());
                        }
                    }
                }

                // De-duplicate indices as a safety net
                if (! empty($ticketCustomFields)) {
                    $usedIndices = [];
                    foreach ($ticketCustomFields as $fieldKey => $fieldData) {
                        $index = $fieldData['index'] ?? null;
                        if ($index && ! in_array($index, $usedIndices)) {
                            $usedIndices[] = $index;
                        } elseif ($index) {
                            for ($i = 1; $i <= 10; $i++) {
                                if (! in_array($i, $usedIndices)) {
                                    $ticketCustomFields[$fieldKey]['index'] = $i;
                                    $usedIndices[] = $i;
                                    break;
                                }
                            }
                        }
                    }
                }

                $salesStartAt = ! empty($data['sales_start_at']) ? $data['sales_start_at'] : null;
                $salesEndAt = ! empty($data['sales_end_at']) ? $data['sales_end_at'] : null;

                $volumeDiscount = null;
                if (array_key_exists('volume_discount', $data)) {
                    $volumeDiscountRaw = null;
                    if (! empty($data['volume_discount'])) {
                        $volumeDiscountRaw = is_string($data['volume_discount'])
                            ? json_decode($data['volume_discount'], true)
                            : $data['volume_discount'];
                    }
                    $volumeDiscount = TicketVolumeDiscount::normalizeRule(is_array($volumeDiscountRaw) ? $volumeDiscountRaw : null);
                } elseif (! empty($data['id'])) {
                    $existingVolTicket = Ticket::find($data['id']);
                    if ($existingVolTicket && $existingVolTicket->event_id == $event->id) {
                        $volumeDiscount = $existingVolTicket->volume_discount;
                    }
                }

                // Pass / subscription configuration. A pass is a single redeemable
                // unit valid across one or more events; it is now allowed on any
                // event (not only recurring), so subscriptions can be sold on a
                // dedicated "Subscriptions" event.
                //
                // Passes are Pro (see $ticketExtrasAllowed). Scrubbed rather than rejected, so a
                // hand-posted flag on a free schedule saves as an ordinary ticket instead of failing
                // the whole event. An existing pass ticket keeps its stored flag: this only refuses
                // to turn one ON, so a lapsed Pro schedule does not have its sold passes rewritten.
                $isPass = (bool) ($data['is_pass'] ?? false);
                if ($isPass && ! $ticketExtrasAllowed) {
                    // Gate on the STORED value, not on whether an id was posted. The previous
                    // `empty($data['id'])` test only caught brand-new rows, and the edit form always
                    // posts an id for existing ones - so a free schedule could create an ordinary
                    // ticket and flip it into a pass on the very next save. An existing pass keeps
                    // its flag, so a lapsed Pro schedule's sold passes are never rewritten.
                    $existing = ! empty($data['id'])
                        ? Ticket::where('event_id', $event->id)->find($data['id'])
                        : null;
                    $isPass = (bool) $existing?->is_pass;
                }
                $hasPassTicket = $hasPassTicket || $isPass;

                $passUsageType = $isPass ? ($data['pass_usage_type'] ?? 'per_occurrence') : 'per_occurrence';
                $passScope = $isPass ? ($data['pass_scope'] ?? 'this_event') : 'this_event';

                // per_occurrence (legacy season pass) only applies to recurring
                // events and is always scoped to this event.
                if ($passUsageType === 'per_occurrence' && empty($event->days_of_week)) {
                    $passUsageType = 'total';
                }
                if ($passUsageType === 'per_occurrence') {
                    $passScope = 'this_event';
                }

                $passMaxUses = ($isPass && $passUsageType === 'total' && ! empty($data['pass_max_uses']))
                    ? max(1, (int) $data['pass_max_uses'])
                    : null;
                $passValidDays = ($isPass && ! empty($data['pass_valid_days']))
                    ? max(1, (int) $data['pass_valid_days'])
                    : null;
                $passScopeGroupId = ($isPass && $passScope === 'sub_schedule' && ! empty($data['pass_scope_group_id']))
                    ? UrlUtils::decodeId($data['pass_scope_group_id'])
                    : null;
                $passEventIds = null;
                if ($isPass && $passScope === 'specific_events' && ! empty($data['pass_event_ids'])) {
                    $rawIds = is_string($data['pass_event_ids'])
                        ? json_decode($data['pass_event_ids'], true)
                        : $data['pass_event_ids'];
                    if (is_array($rawIds)) {
                        $decodedIds = array_values(array_filter(array_map(
                            fn ($id) => UrlUtils::decodeId($id),
                            $rawIds
                        )));

                        // Tenant isolation: a pass may only cover events in its own
                        // schedule. Drop ids that don't belong to the current
                        // schedule (defends against forged/cross-tenant ids). With no
                        // schedule context, keep the decoded ids - Ticket::covers()
                        // still scopes coverage to the home schedule at redemption.
                        if (! empty($decodedIds) && $currentRole) {
                            $passEventIds = $currentRole->events()
                                ->whereIn('events.id', $decodedIds)
                                ->pluck('events.id')
                                ->map(fn ($id) => (int) $id)
                                ->values()
                                ->all();
                        } else {
                            $passEventIds = $decodedIds;
                        }
                    }
                }

                // Advance booking: holders reserve a seat for a specific occurrence
                // ahead of time (drawing from the shared pool), with an optional
                // per-occurrence cap protecting walk-up inventory.
                $passAllowBooking = $isPass && ! empty($data['pass_allow_booking']);
                $passSeatsPerOccurrence = ($passAllowBooking && ! empty($data['pass_seats_per_occurrence']))
                    ? max(1, (int) $data['pass_seats_per_occurrence'])
                    : null;

                // Cancellation deadline for advance bookings. Not empty(): 0 is a
                // valid cutoff ("credited until the event starts"), '' means none.
                // Gated on $isPass, NOT $passAllowBooking: toggling advance
                // booking off must not erase the configured policy (it stays
                // stored, inert, and still governs leftover bookings).
                $passCancelCutoffHours = ($isPass
                    && isset($data['pass_cancel_cutoff_hours'])
                    && $data['pass_cancel_cutoff_hours'] !== '')
                    ? max(0, (int) $data['pass_cancel_cutoff_hours'])
                    : null;
                $passLateCancelPolicy = in_array($data['pass_late_cancel_policy'] ?? null, ['forfeit', 'block'], true)
                    ? $data['pass_late_cancel_policy']
                    : 'forfeit';

                // People admitted per event (holder plus any guests), always at
                // least 1. Lets the holder bring guests without consuming extra
                // visits; the QR is scanned once per admitted person.
                $passAdmitsPerEvent = $isPass ? max(1, (int) ($data['pass_admits_per_event'] ?? 1)) : null;

                // A pass is one redeemable unit per sale, so cap it at 1 per order.
                $maxPerOrder = $isPass
                    ? 1
                    : (! empty($data['max_per_order']) ? (int) $data['max_per_order'] : null);

                $passAttributes = [
                    'is_pass' => $isPass,
                    'pass_usage_type' => $passUsageType,
                    'pass_max_uses' => $passMaxUses,
                    'pass_valid_days' => $passValidDays,
                    'pass_scope' => $passScope,
                    'pass_scope_group_id' => $passScopeGroupId,
                    'pass_event_ids' => $passEventIds,
                    'pass_allow_booking' => $passAllowBooking,
                    'pass_seats_per_occurrence' => $passSeatsPerOccurrence,
                    'pass_cancel_cutoff_hours' => $passCancelCutoffHours,
                    'pass_late_cancel_policy' => $passLateCancelPolicy,
                    'pass_admits_per_event' => $passAdmitsPerEvent,
                ];

                // A blank price field posts '' (ConvertEmptyStringsToNull normally turns that
                // into null, but the decimal column must never see '' if that ever changes).
                $ticketPrice = ($data['price'] ?? '') === '' ? null : $data['price'];

                // Allocated seating: a ticket may name the band it sells. Only meaningful while a
                // plan is attached and the schedule is Enterprise, and never on a pass - a pass
                // draws on its own pool.
                //
                // The QUANTITY is derived from the plan rather than taken from the form, because
                // the two would otherwise drift: the organizer sets the price, the plan decides how
                // many seats exist. The field is rendered read-only for a banded ticket for the
                // same reason.
                // Preserve what is already stored unless the form actually posted a band. Two ways
                // this used to wipe live seating: a schedule whose Enterprise lapsed (the band
                // select stops rendering, so nothing is posted) and a plan that was soft-deleted.
                // Either way the next unrelated save nulled every band while the event kept its
                // plan and its sold seats - the same reason seating_plan_id is preserved above.
                $existingTicket = ! empty($data['id'])
                    ? Ticket::where('event_id', $event->id)->find($data['id'])
                    : null;

                $seatingBand = $existingTicket?->seating_band;
                $ticketQuantity = $data['quantity'] ?? null;
                $rawBand = $data['seating_band'] ?? null;

                if (! array_key_exists('seating_band', $data)) {
                    // Not posted at all: leave the stored value alone.
                } elseif (! $seatingAllowed || ! $event->seating_plan_id || $isPass) {
                    // Posted but not permitted: also leave it alone rather than clearing it.
                } elseif (! is_scalar($rawBand) || trim((string) $rawBand) === '') {
                    // Explicitly cleared by the organizer.
                    $seatingBand = null;
                }

                if ($seatingAllowed && $event->seating_plan_id && ! $isPass && is_scalar($rawBand)) {
                    $band = mb_substr(trim((string) $rawBand), 0, 100);

                    if ($band !== '') {
                        $seatingBand = $band;
                        // fall through to derive the quantity from the plan
                        $seatingPlanForBands ??= SeatingPlan::where('is_deleted', false)
                            ->find($event->seating_plan_id);

                        if ($seatingPlanForBands) {
                            // Seated bands count seats; a standing band counts its capacity. Zero
                            // for either means the band no longer exists in the plan, so the posted
                            // quantity is left alone rather than silently zeroing a live ticket.
                            $derived = $seatingPlanForBands->seatCountForBand($band)
                                ?: $seatingPlanForBands->standingCapacityForBand($band);

                            if ($derived > 0) {
                                $ticketQuantity = $derived;
                            }
                        }
                    }
                }

                if (! empty($data['id'])) {
                    $ticket = Ticket::find($data['id']);
                    // Guard before dereferencing: a bogus id used to 500 mid-save, after the event
                    // row had already been written.
                    if ($ticket && $ticket->event_id == $event->id) {
                        $ticketIds[] = $ticket->id;
                        $ticket->update(array_merge([
                            'type' => $data['type'] ?? null,
                            'quantity' => $ticketQuantity,
                            'seating_band' => $seatingBand,
                            'max_per_order' => $maxPerOrder,
                            'price' => $ticketPrice,
                            'description' => $data['description'] ?? null,
                            'sales_start_at' => $salesStartAt,
                            'sales_end_at' => $salesEndAt,
                            'custom_fields' => $ticketCustomFields,
                            'volume_discount' => $volumeDiscount,
                        ], $passAttributes));
                    }
                } else {
                    $ticket = Ticket::create(array_merge([
                        'event_id' => $event->id,
                        'type' => $data['type'] ?? null,
                        'quantity' => $ticketQuantity,
                        'seating_band' => $seatingBand,
                        'max_per_order' => $maxPerOrder,
                        'price' => $ticketPrice,
                        'description' => $data['description'] ?? null,
                        'sales_start_at' => $salesStartAt,
                        'sales_end_at' => $salesEndAt,
                        'custom_fields' => $ticketCustomFields,
                        'volume_discount' => $volumeDiscount,
                    ], $passAttributes));
                    $ticketIds[] = $ticket->id;
                }
            }

            $event->tickets()
                ->whereNotIn('id', $ticketIds)
                ->update(['is_deleted' => true]);

            // Re-point every already-snapshotted date at the new mapping. Without this a recurring
            // event's existing maps keep the ticket ids they were copied under, so renaming a band,
            // adding a ticket or deleting one would leave older dates selling at the old price -
            // or at no price at all. Cheap: one UPDATE per band, not per section.
            if ($event->seating_plan_id) {
                app(SeatingMapService::class)->applyBandMapping($event->fresh());
            }

            // Subscriptions are single redeemable units; per-person individual
            // ticketing doesn't apply, so disable it when a pass is present.
            if ($hasPassTicket && $event->individual_tickets) {
                $event->individual_tickets = false;
                $event->save();
            }
        } else {
            $event->tickets()->update(['is_deleted' => true]);
        }
    }

    private function syncAddons(TicketSetup $setup, Event $event, bool $mayEditTickets, bool $ticketExtrasAllowed): void
    {
        // Save add-ons (Pro; see $ticketExtrasAllowed)
        if (! $mayEditTickets) {
            // Not theirs to change: see $mayEditTickets at the top.
        } elseif ($event->tickets_enabled && $ticketExtrasAllowed) {
            $addonData = StoredRows::layOver($setup->input('addons', []), fn () => $event->addons()->get(), fn (Ticket $row) => StoredRows::addon($row));
            $addonImageData = $setup->input('addon_image_data', []);
            $addonIds = [];

            foreach ($addonData as $index => $data) {
                if (empty($data['type'])) {
                    continue;
                }

                if (! empty($data['id'])) {
                    $addon = Ticket::find($data['id']);
                    if ($addon && $addon->event_id == $event->id && $addon->is_addon) {
                        $addon->update([
                            'type' => $data['type'] ?? null,
                            'quantity' => $data['quantity'] ?? null,
                            'max_per_order' => ! empty($data['max_per_order']) ? (int) $data['max_per_order'] : null,
                            'price' => $data['price'] ?? null,
                            'description' => $data['description'] ?? null,
                            'url' => $data['url'] ?? null,
                        ]);
                        $addonIds[] = $addon->id;
                    }
                } else {
                    $addon = Ticket::create([
                        'event_id' => $event->id,
                        'type' => $data['type'] ?? null,
                        'quantity' => $data['quantity'] ?? null,
                        'max_per_order' => ! empty($data['max_per_order']) ? (int) $data['max_per_order'] : null,
                        'price' => $data['price'] ?? null,
                        'description' => $data['description'] ?? null,
                        'url' => $data['url'] ?? null,
                        'is_addon' => true,
                    ]);
                    $addonIds[] = $addon->id;
                }

                // Handle addon image removal
                if (! empty($data['remove_image'])) {
                    $rawImageUrl = $addon->getAttributes()['image_url'] ?? null;
                    if ($rawImageUrl) {
                        $path = $rawImageUrl;
                        if (config('filesystems.default') == 'local') {
                            $path = 'public/'.$path;
                        }
                        Storage::delete($path);
                    }
                    $addon->update(['image_url' => null]);
                }

                // Handle addon image from base64 data URL
                if (isset($addonImageData[$index]) && str_starts_with($addonImageData[$index], 'data:image/')) {
                    $dataUrl = $addonImageData[$index];
                    $commaPos = strpos($dataUrl, ',');

                    if ($commaPos !== false) {
                        $header = substr($dataUrl, 0, $commaPos);
                        $base64Data = substr($dataUrl, $commaPos + 1);

                        if (preg_match('/^data:image\/(jpe?g|png|gif|webp);base64$/', $header, $matches)) {
                            $extension = ($matches[1] === 'jpeg' || $matches[1] === 'jpg') ? 'jpg' : $matches[1];
                            $content = base64_decode($base64Data, true);

                            if ($content !== false) {
                                $imageInfo = @getimagesizefromstring($content);
                                if ($imageInfo !== false) {
                                    $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                                    if (in_array($imageInfo['mime'], $allowedMimeTypes)) {
                                        // Delete old image if exists
                                        $rawImageUrl = $addon->getAttributes()['image_url'] ?? null;
                                        if ($rawImageUrl) {
                                            $path = $rawImageUrl;
                                            if (config('filesystems.default') == 'local') {
                                                $path = 'public/'.$path;
                                            }
                                            Storage::delete($path);
                                        }

                                        $filename = strtolower('addon_'.Str::random(32).'.'.$extension);
                                        Storage::put(
                                            config('filesystems.default') == 'local' ? 'public/'.$filename : $filename,
                                            $content
                                        );
                                        $addon->update(['image_url' => $filename]);
                                    }
                                }
                            }
                        }
                    }
                }
            }

            // Clean up images for addons being soft-deleted
            $addonsToDelete = $event->addons()
                ->whereNotIn('id', $addonIds)
                ->whereNotNull('image_url')
                ->get();
            foreach ($addonsToDelete as $addonToDelete) {
                $rawImageUrl = $addonToDelete->getAttributes()['image_url'] ?? null;
                if ($rawImageUrl) {
                    $path = $rawImageUrl;
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }
            }

            $event->addons()
                ->whereNotIn('id', $addonIds)
                ->update(['is_deleted' => true]);
        } elseif ($ticketExtrasAllowed) {
            // Only wipe add-ons when the schedule is actually allowed to manage them. Without the
            // $ticketExtrasAllowed guard, a free schedule saving any event would fall in here and
            // silently destroy the add-ons a previously-Pro schedule still owns. Dormant is correct;
            // deleted is not, and they come back on upgrade.

            // Clean up images for all addons before soft-deleting
            $addonsWithImages = $event->addons()
                ->whereNotNull('image_url')
                ->get();
            foreach ($addonsWithImages as $addonToDelete) {
                $rawImageUrl = $addonToDelete->getAttributes()['image_url'] ?? null;
                if ($rawImageUrl) {
                    $path = $rawImageUrl;
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }
            }

            $event->addons()->update(['is_deleted' => true]);
        }
    }

    private function syncPromoCodes(TicketSetup $setup, Event $event, bool $mayEditTickets, bool $ticketExtrasAllowed): void
    {
        // Save promo codes (Pro; see $ticketExtrasAllowed)
        if (! $mayEditTickets) {
            // Not theirs to change: see $mayEditTickets at the top.
        } elseif ($event->tickets_enabled && $ticketExtrasAllowed) {
            $promoData = $setup->input('promo_codes', []);
            $promoIds = [];

            foreach ($promoData as $data) {
                if (empty($data['code'])) {
                    continue;
                }

                $ticketIds = null;
                if (! empty($data['ticket_ids'])) {
                    $decoded = is_string($data['ticket_ids']) ? json_decode($data['ticket_ids'], true) : $data['ticket_ids'];
                    $ticketIds = ! empty($decoded) ? $decoded : null;
                }

                $promoFields = [
                    'event_id' => $event->id,
                    'code' => strtoupper(trim($data['code'])),
                    'type' => $data['type'] ?? 'percentage',
                    'value' => $data['value'] ?? 0,
                    'max_uses' => ! empty($data['max_uses']) ? $data['max_uses'] : null,
                    'expires_at' => ! empty($data['expires_at']) ? $data['expires_at'] : null,
                    'is_active' => ! empty($data['is_active']),
                    'ticket_ids' => $ticketIds,
                ];

                if (! empty($data['id'])) {
                    $promoCode = PromoCode::find($data['id']);
                    if ($promoCode && $promoCode->event_id == $event->id) {
                        $promoCode->update($promoFields);
                        $promoIds[] = $promoCode->id;
                    }
                } else {
                    $promoCode = PromoCode::create($promoFields);
                    $promoIds[] = $promoCode->id;
                }
            }

            PromoCode::where('event_id', $event->id)
                ->whereNotIn('id', $promoIds)
                ->delete();

            // Clear cached IN subscription so it gets recreated with updated promo code
            if ($event->invoiceninja_subscription_id) {
                $event->invoiceninja_subscription_id = null;
                $event->invoiceninja_subscription_url = null;
                $event->save();
            }
        }
    }
}
