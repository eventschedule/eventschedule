<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Utils\UrlUtils;

/**
 * What a copy of an event starts from: the `cloned_event` session payload that EventFormPage::forNew()
 * reads, for the Duplicate action and the event templates (docs/REFACTOR_PLAN.md S3.1, from EventRepo).
 */
final class ClonePayload
{
    /**
     * Serialize an event into the `cloned_event` session payload shape consumed by
     * EventFormPage::forNew(). Shared by the Clone action and Event Templates so
     * the two can't drift. The caller decides where the payload goes (session for a
     * one-off clone, a persisted EventTemplate row for a template).
     */
    public static function of(Event $event): array
    {
        $event->loadMissing(['tickets', 'addons', 'roles', 'curators', 'parts', 'faqs']);

        // Copy fillable fields (skip id/slug)
        $clonedEventData = [];
        foreach ($event->getFillable() as $field) {
            if (! in_array($field, ['id', 'slug'])) {
                $clonedEventData[$field] = $event->$field;
            }
        }

        // Recurrence columns are NOT in $fillable, so the getFillable() loop above
        // skips them - without this the day-of-week pattern and date exceptions would
        // be silently dropped (the form keys recurrence off $event->days_of_week).
        $clonedEventData['days_of_week'] = $event->days_of_week;
        // Not fillable either. Carried so the clone's form prefills custom_field_values only when
        // they are keyed by the cloning schedule's fields (CustomFieldDisplay::customFieldValuesBelongTo()):
        // create() stamps the clone's creator as the cloning schedule, which would otherwise make
        // another schedule's answers look like its own. Older templates without it fall back to
        // that creator, as before.
        $clonedEventData['custom_field_values_role_id'] = $event->custom_field_values_role_id ?? $event->creator_role_id;
        $clonedEventData['recurring_include_dates'] = $event->recurring_include_dates;
        $clonedEventData['recurring_exclude_dates'] = $event->recurring_exclude_dates;
        // Not fillable. Carried so a copy made by a team member the preset switch binds keeps the
        // preset (EventFormPage::forNew() keeps it only if it is the copying schedule's own).
        $clonedEventData['ticket_preset_id'] = $event->ticket_preset_id;
        // Not fillable. A copy keeps the translations a person corrected by hand (the name_en and
        // friends ride in the fillable loop above): the create form posts them back as corrections,
        // dated against the source's original (EventTranslationEdits, translation_basis).
        $clonedEventData['translation_overrides'] = $event->translationOverrides() ?: null;

        // Reset fields that shouldn't be carried to a new event
        $clonedEventData['flyer_image_url'] = null;
        $clonedEventData['sponsor_logos'] = null;
        // "This event's own" without the logos is a copy that shows no sponsors at all.
        if (($clonedEventData['sponsor_mode'] ?? null) === 'custom') {
            $clonedEventData['sponsor_mode'] = 'default';
        }
        $clonedEventData['rsvp_sold'] = 0;
        // The photo gallery (GalleryImage) is deliberately not carried either: its photos are of
        // the event being copied, and a clone's form starts with an empty gallery to fill.

        // Capture the source flyer's raw filename (not the accessor URL) so it can be
        // copied to a new physical file when the new event is saved. Demo flyers live
        // in public/images/demo/ (not in Storage), so they're skipped.
        $rawFlyer = $event->getAttributes()['flyer_image_url'] ?? null;
        $clonedFlyer = ($rawFlyer && ! str_starts_with($rawFlyer, 'demo_')) ? $rawFlyer : null;

        // Clone tickets (reset sold quantities; field list lives in Ticket::toClonePayload)
        $clonedTickets = [];
        foreach ($event->tickets as $ticket) {
            $clonedTickets[] = $ticket->toClonePayload();
        }
        if (empty($clonedTickets)) {
            // Represent "no tickets" as a single empty-fields array (rehydrated into a
            // blank Ticket by create()) - never a model instance, so it round-trips as JSON.
            $clonedTickets = [[]];
        }

        // Clone add-ons (reset sold quantities)
        $clonedAddons = [];
        foreach ($event->addons as $addon) {
            $clonedAddons[] = [
                'type' => $addon->type,
                'quantity' => $addon->quantity,
                'price' => $addon->price,
                'description' => $addon->description,
            ];
        }

        // Prepare venue and members
        $venue = $event->venue;
        $selectedMembers = [];
        foreach ($event->roles as $each) {
            if ($each->isTalent()) {
                $selectedMembers[] = $each->toData();
            }
        }

        // Prepare curator data
        $curatorIds = [];
        $curatorGroups = [];
        foreach ($event->curators as $curator) {
            $curatorId = UrlUtils::encodeId($curator->id);
            $curatorIds[] = $curatorId;
            $groupId = $event->getGroupIdForSubdomain($curator->subdomain);
            if ($groupId) {
                $curatorGroups[$curatorId] = UrlUtils::encodeId($groupId);
            }
        }

        // Clone event parts
        $clonedParts = [];
        foreach ($event->parts as $part) {
            $clonedParts[] = [
                'name' => $part->name,
                'description' => $part->description,
                'start_time' => $part->start_time,
                'end_time' => $part->end_time,
            ];
        }

        return [
            'event' => $clonedEventData,
            'tickets' => $clonedTickets,
            'addons' => $clonedAddons,
            'venue_id' => $venue ? UrlUtils::encodeId($venue->id) : null,
            'selected_members' => $selectedMembers,
            'curators' => $curatorIds,
            'curator_groups' => $curatorGroups,
            'parts' => $clonedParts,
            // The FAQ without ids or anchors: the copy's questions are new, and get addresses of
            // their own at its first save.
            'faqs' => $event->faqs->map(fn ($faq) => ['question' => $faq->question, 'answer' => $faq->answer])->values()->all(),
            'flyer_image_filename' => $clonedFlyer,
        ];
    }
}
