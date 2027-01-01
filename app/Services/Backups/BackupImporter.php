<?php

namespace App\Services\Backups;

use App\Actions\Events\Save\ApplyRecurrence;
use App\Actions\Events\Save\RecurrenceChoice;
use App\Models\AppointmentType;
use App\Models\AudienceSetting;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventFeedback;
use App\Models\EventInterest;
use App\Models\EventPart;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\EventVideo;
use App\Models\GiftCard;
use App\Models\Group;
use App\Models\GuestPageSetting;
use App\Models\NewEventSetting;
use App\Models\NewsletterUnsubscribe;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\PromoCode;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\TicketReminderSetting;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Queries\Ticketing\SalesBooks;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Events\EventTranslations;
use App\Services\Events\EventUrls;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\PageDesign;
use App\Services\Links\WebAddresses;
use App\Services\Links\YouTubeLinks;
use App\Services\Participants\ParticipantBookings;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\Subdomains;
use App\Services\Ticketing\PromoterLinks;
use App\Services\Translation\TranslationGlossary;
use App\Utils\CountryUtils;
use App\Utils\CssUtils;
use App\Utils\JsonUtils;
use App\Utils\MarkdownUtils;
use App\Utils\SlugUtils;
use App\Utils\TextUtils;
use App\Utils\TimezoneUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Restoring a backup: each schedule in it comes back as a NEW schedule of the person restoring,
 * with its events, tickets, sales, audience and settings, every id remapped through the ids the
 * restore has just written. Rows are written quietly (saveQuietly(), withoutEvents()), so what a
 * saving hook would derive (the rendered descriptions, the normalized columns) is set here by
 * hand. The seats, the sales and the newsletters have classes of their own (SeatingRestore,
 * SaleRestore, NewsletterRestore), and so do the pictures (BackupImages). ProcessBackupImport runs it.
 */
final class BackupImporter
{
    private const MAX_EVENTS_PER_SCHEDULE = 10000;

    private const MAX_TICKETS_PER_EVENT = 10000;

    private const MAX_SALES_PER_SCHEDULE = 100000;

    private const MAX_RECIPIENTS_PER_SCHEDULE = 10000;

    private function importParticipantBooking(Role $role, array $data): void
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return;
        }
        $text = fn ($value, int $max) => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;

        $booking = ParticipantBookings::createByName($role, $name);
        $booking->promo_text = $text($data['promo_text'] ?? null, 20000);
        $booking->notes = $text($data['notes'] ?? null, 20000);
        $booking->hidden_at = ! empty($data['hidden']) ? now() : null;
        $booking->save();

        foreach (array_slice((array) ($data['contacts'] ?? []), 0, ParticipantBookingContact::MAX_PER_BOOKING) as $position => $row) {
            $row = (array) $row;
            $website = $text($row['website'] ?? null, 1000);
            $contact = new ParticipantBookingContact([
                'label' => $text($row['label'] ?? null, 100),
                'name' => $text($row['name'] ?? null, 255),
                'organisation' => $text($row['organisation'] ?? null, 255),
                'email_address' => filter_var($row['email_address'] ?? '', FILTER_VALIDATE_EMAIL) ? $text($row['email_address'], 255) : null,
                'phone' => $text($row['phone'] ?? null, 100),
                'website' => $website && preg_match('#^https?://#i', $website) ? $website : null,
                'position' => $position,
            ]);
            $contact->participant_booking_id = $booking->id;
            $contact->save();
        }

        foreach (array_slice((array) ($data['links'] ?? []), 0, ParticipantBookingItem::MAX_FILES_AND_LINKS) as $position => $row) {
            $row = (array) $row;
            $url = $text($row['url'] ?? null, 2000);
            $label = $text($row['label'] ?? null, 100);
            if (! $url || ! $label || ! preg_match('#^https?://#i', $url)) {
                continue;
            }
            $item = new ParticipantBookingItem([
                'kind' => ParticipantBookingItem::KIND_LINK,
                'label' => $label,
                'url' => $url,
                'viewers_can_see' => ! empty($row['viewers_can_see']),
                'position' => $position,
            ]);
            $item->participant_booking_id = $booking->id;
            $item->save();
        }
    }

    public function importSchedules(array $data, array $selectedIndices, int $userId, BackupJob $job): array
    {
        $report = [];
        $total = count($selectedIndices);
        $schedules = $data['schedules'];
        $includesImages = $data['meta']['includes_images'] ?? false;

        foreach ($selectedIndices as $step => $index) {
            if (! isset($schedules[$index])) {
                continue;
            }

            $scheduleData = $schedules[$index];
            $scheduleName = $scheduleData['role']['name'] ?? __('messages.unknown');

            $job->update(['progress' => [
                'current' => $step + 1,
                'total' => $total,
                'current_label' => $scheduleName,
            ]]);

            try {
                $scheduleReport = $this->importSchedule($scheduleData, $userId, $includesImages, $job);
                $report[] = array_merge(['name' => $scheduleName], $scheduleReport);
            } catch (\Exception $e) {
                report($e);
                $report[] = [
                    'name' => $scheduleName,
                    'error' => __('messages.backup_import_schedule_failed'),
                    'schedules' => ['success' => 0, 'failed' => 1, 'failures' => [__('messages.backup_import_item_failed', ['name' => $scheduleName])]],
                ];
            }
        }

        return $report;
    }

    /**
     * Whether this restore is for somebody whose restored audience the platform's mail would reach
     * unpaid (AudienceMailGuard): the waitlists and interest lists are then not restored as live.
     */
    private bool $restoreUnsolicited = false;

    private function importSchedule(array $scheduleData, int $userId, bool $includesImages, BackupJob $job): array
    {
        $restorer = User::find($userId);
        $this->restoreUnsolicited = config('app.hosted') && $restorer && ! $restorer->isAdmin()
            && ! AudienceMailGuard::ownerHasPaid($restorer);

        $report = [
            'schedules' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'sub_schedules' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'events' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'tickets' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'sales' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'promo_codes' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'newsletters' => ['success' => 0, 'failed' => 0, 'failures' => []],
            'warnings' => [],
        ];

        $idMap = [
            'groups' => [],
            'events' => [],
            'tickets' => [],
            'promo_codes' => [],
            'gift_cards' => [],
            'promoter_links' => [],
            'appointment_types' => [],
            'sales' => [],
            'parts' => [],
            'newsletters' => [],
            'segments' => [],
            'ab_tests' => [],
            'polls' => [],
            'seating_plans' => [],
            'seating_seats' => [],
            'sale_tickets' => [],
        ];

        return DB::transaction(function () use ($scheduleData, $userId, $includesImages, $job, &$report, &$idMap) {
            // Create Role + Groups
            $role = $this->importRole($scheduleData['role'] ?? [], $userId);
            $report['schedules']['success'] = 1;
            $report['subdomain'] = $role->subdomain;

            $this->importGroups($scheduleData, $role, $report, $idMap);

            $this->importWhatEventsReference($scheduleData, $role, $report, $idMap);

            $zip = $this->openArchive($includesImages, $job);

            // Import events
            $events = $scheduleData['events'] ?? [];
            if (count($events) > self::MAX_EVENTS_PER_SCHEDULE) {
                $report['warnings'][] = __('messages.backup_truncated_events', ['limit' => number_format(self::MAX_EVENTS_PER_SCHEDULE), 'total' => number_format(count($events))]);
                $events = array_slice($events, 0, self::MAX_EVENTS_PER_SCHEDULE);
            }

            $this->importEvents($events, $role, $userId, $includesImages, $zip, $report, $idMap);

            $this->countWhatTheSalesHold($idMap);

            $this->relinkSaleOrders($events, $idMap);

            $this->importSegments($scheduleData, $role, $idMap);

            $this->importNewsletters($scheduleData, $role, $userId, $report, $idMap);

            $this->relinkSaleNewsletters($events, $idMap);

            $this->importAudience($scheduleData, $role);

            // Import role images if included
            if ($includesImages && $zip) {
                BackupImages::importRoleImages($scheduleData['role'] ?? [], $role, $zip);
            }

            // Close ZIP after all image imports
            if ($zip) {
                $zip->close();
            }

            return $report;
        });
    }

    private function importGroups(array $scheduleData, Role $role, array &$report, array &$idMap): void
    {
        foreach ($scheduleData['groups'] ?? [] as $groupData) {
            try {
                $group = $this->importGroup($groupData, $role);
                if (isset($groupData['_ref_id'])) {
                    $idMap['groups'][$groupData['_ref_id']] = $group->id;
                }
                $report['sub_schedules']['success']++;
            } catch (\Exception $e) {
                report($e);
                $report['sub_schedules']['failed']++;
                $report['sub_schedules']['failures'][] = __('messages.backup_import_item_failed', ['name' => $groupData['name'] ?? __('messages.unknown')]);
            }
        }
    }

    private function importWhatEventsReference(array $scheduleData, Role $role, array &$report, array &$idMap): void
    {
        // Seating plans before events: importEvent() resolves seating_plan_id through this map,
        // and a map's snapshot points its seats back at the template they were copied from.
        foreach ($scheduleData['seating_plans'] ?? [] as $planData) {
            try {
                $plan = SeatingRestore::importSeatingPlan($planData, $role, $idMap);
                if (isset($planData['_ref_id'])) {
                    $idMap['seating_plans'][$planData['_ref_id']] = $plan->id;
                }
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Promoter links before events, too: sales reference them by promoter_link_id. A code
        // that does not fit is left out rather than failing the restore.
        foreach ($scheduleData['promoter_links'] ?? [] as $linkData) {
            try {
                $code = PromoterLinks::cleanCode($linkData['code'] ?? null);
                $name = trim((string) ($linkData['name'] ?? ''));
                if ($code === null || $name === '' || PromoterLinks::codeTaken($role, $code)) {
                    continue;
                }
                $link = new PromoterLink([
                    'role_id' => $role->id,
                    'name' => mb_substr($name, 0, 100),
                    'code' => $code,
                    'commission_percent' => is_numeric($linkData['commission_percent'] ?? null) ? max(0, min(100, (float) $linkData['commission_percent'])) : null,
                ]);
                $link->clicks = max(0, (int) ($linkData['clicks'] ?? 0));
                $link->first_click_at = ! empty($linkData['first_click_at']) ? Carbon::parse($linkData['first_click_at']) : null;
                $link->archived_at = ! empty($linkData['archived_at']) ? Carbon::parse($linkData['archived_at']) : null;
                $link->save();
                if (isset($linkData['_ref_id'])) {
                    $idMap['promoter_links'][$linkData['_ref_id']] = $link->id;
                }
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Booking details, unlinked: the backup carries no participants to point them at.
        foreach ($scheduleData['participant_bookings'] ?? [] as $bookingData) {
            try {
                $this->importParticipantBooking($role, (array) $bookingData);
            } catch (\Exception $e) {
                report($e);
            }
        }

        $this->importGiftCards($scheduleData, $role, $report, $idMap);

        // Import appointment types before events - appointment events reference them.
        foreach ($scheduleData['appointment_types'] ?? [] as $typeData) {
            try {
                $type = $this->importAppointmentType($typeData, $role);
                if (isset($typeData['_ref_id'])) {
                    $idMap['appointment_types'][$typeData['_ref_id']] = $type->id;
                }
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import AB Tests first (newsletters reference them)
        foreach ($scheduleData['newsletter_ab_tests'] ?? [] as $abTestData) {
            try {
                $abTest = NewsletterRestore::importAbTest($abTestData, $role);
                if (isset($abTestData['_ref_id'])) {
                    $idMap['ab_tests'][$abTestData['_ref_id']] = $abTest->id;
                }
            } catch (\Exception $e) {
                report($e);
            }
        }
    }

    /** Before events: sales reference gift cards by gift_card_id. */
    private function importGiftCards(array $scheduleData, Role $role, array &$report, array &$idMap): void
    {
        $newCodes = [];

        foreach ($scheduleData['gift_cards'] ?? [] as $giftCardData) {
            try {
                $giftCard = $this->importGiftCard($giftCardData, $role);
                if (isset($giftCardData['_ref_id'])) {
                    $idMap['gift_cards'][$giftCardData['_ref_id']] = $giftCard->id;
                }
                if ($giftCard->code !== $giftCardData['code']) {
                    $newCodes[] = (new GiftCard(['code' => $giftCardData['code']]))->formattedCode().' → '.$giftCard->formattedCode();
                }
            } catch (\Exception $e) {
                report($e);
            }
        }

        if ($newCodes) {
            $report['warnings'][] = __('messages.backup_gift_card_codes_changed', ['codes' => implode(', ', $newCodes)]);
        }
    }

    private function openArchive(bool $includesImages, BackupJob $job): ?\ZipArchive
    {
        // Open ZIP once for all image imports
        $zip = null;
        if ($includesImages) {
            $zipPath = $job->file_path;
            if ($zipPath && Storage::disk('local')->exists($zipPath)) {
                $zipFullPath = Storage::disk('local')->path($zipPath);
                $zip = new \ZipArchive;
                if ($zip->open($zipFullPath) !== true) {
                    $zip = null;
                }
            }
        }

        return $zip;
    }

    private function importTickets(array $eventData, Event $event, array &$report, array &$idMap): void
    {
        // Import tickets
        $tickets = $eventData['tickets'] ?? [];
        if (count($tickets) > self::MAX_TICKETS_PER_EVENT) {
            $report['warnings'][] = __('messages.backup_truncated_tickets', ['limit' => self::MAX_TICKETS_PER_EVENT, 'total' => count($tickets), 'event' => $eventData['name'] ?? '']);
            $tickets = array_slice($tickets, 0, self::MAX_TICKETS_PER_EVENT);
        }
        foreach ($tickets as $ticketData) {
            try {
                $ticket = $this->importTicket($ticketData, $event);
                if (isset($ticketData['_ref_id'])) {
                    $idMap['tickets'][$ticketData['_ref_id']] = $ticket->id;
                }
                $report['tickets']['success']++;
            } catch (\Exception $e) {
                report($e);
                $report['tickets']['failed']++;
                $report['tickets']['failures'][] = __('messages.backup_import_item_failed', ['name' => $ticketData['type'] ?? __('messages.unknown')]);
            }
        }
    }

    private function importPromoCodes(array $eventData, Event $event, array &$report, array &$idMap): void
    {
        // Import promo codes
        foreach ($eventData['promo_codes'] ?? [] as $promoData) {
            try {
                $promo = $this->importPromoCode($promoData, $event, $idMap);

                if (isset($promoData['_ref_id'])) {
                    $idMap['promo_codes'][$promoData['_ref_id']] = $promo->id;
                }
                $report['promo_codes']['success']++;
            } catch (\Exception $e) {
                report($e);
                $report['promo_codes']['failed']++;
                $report['promo_codes']['failures'][] = __('messages.backup_import_item_failed', ['name' => $promoData['code'] ?? __('messages.unknown')]);
            }
        }
    }

    private function importSales(array $eventData, Event $event, Role $role, int $userId, array &$report, array &$idMap, int &$salesCount, bool &$salesTruncated): void
    {
        // Import sales
        $sales = $eventData['sales'] ?? [];
        if (! $salesTruncated) {
            foreach ($sales as $saleData) {
                if ($salesCount >= self::MAX_SALES_PER_SCHEDULE) {
                    $salesTruncated = true;
                    break;
                }
                try {
                    $sale = SaleRestore::importSale($saleData, $event, $role, $userId, $idMap);
                    if (isset($saleData['_ref_id'])) {
                        $idMap['sales'][$saleData['_ref_id']] = $sale->id;
                    }
                    $report['sales']['success']++;
                    $salesCount++;

                    // Import sale tickets
                    foreach ($saleData['sale_tickets'] ?? [] as $stData) {
                        try {
                            $line = SaleRestore::importSaleTicket($stData, $sale, $idMap);
                            // Seats bind to the LINE, not just the sale, so the
                            // snapshot below needs this remap too.
                            if ($line && isset($stData['_ref_id'])) {
                                $idMap['sale_tickets'][$stData['_ref_id']] = $line->id;
                            }
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }
                } catch (\Exception $e) {
                    report($e);
                    $report['sales']['failed']++;
                    $report['sales']['failures'][] = __('messages.backup_import_item_failed', ['name' => $saleData['name'] ?? __('messages.unknown')]);
                }
            }
        }
    }

    private function importEventRecords(array $eventData, Event $event, Role $role, array &$idMap): void
    {
        // Import parts
        foreach ($eventData['parts'] ?? [] as $partData) {
            try {
                $part = $this->importPart($partData, $event);
                if (isset($partData['_ref_id'])) {
                    $idMap['parts'][$partData['_ref_id']] = $part->id;
                }
            } catch (\Exception $e) {
                report($e);
            }
        }

        // The FAQ, as a step of its own (FaqRestore).
        FaqRestore::import($eventData['faqs'] ?? [], $event);

        // Import polls
        foreach ($eventData['polls'] ?? [] as $pollData) {
            try {
                $poll = $this->importPoll($pollData, $event);
                if (isset($pollData['_ref_id'])) {
                    $idMap['polls'][$pollData['_ref_id']] = $poll->id;
                }
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import comments
        foreach ($eventData['comments'] ?? [] as $commentData) {
            try {
                $this->importComment($commentData, $event, $idMap);
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import videos
        foreach ($eventData['videos'] ?? [] as $videoData) {
            try {
                $this->importVideo($videoData, $event, $idMap);
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import feedbacks
        foreach ($eventData['feedbacks'] ?? [] as $feedbackData) {
            try {
                $this->importFeedback($feedbackData, $event, $idMap);
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import waitlists
        foreach ($eventData['waitlists'] ?? [] as $wlData) {
            try {
                $this->importWaitlist($wlData, $event, $role);
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import event-interest rows
        foreach ($eventData['interests'] ?? [] as $interestData) {
            try {
                $this->importInterest($interestData, $event);
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Seating snapshots LAST: every seat resolves a ticket, a sale and a sale line,
        // so all three have to be in the map already.
        foreach ($eventData['seating_maps'] ?? [] as $mapData) {
            try {
                SeatingRestore::importSeatingMap($mapData, $event, $idMap);
            } catch (\Exception $e) {
                report($e);
            }
        }
    }

    private function importEvents(array $events, Role $role, int $userId, bool $includesImages, ?\ZipArchive $zip, array &$report, array &$idMap): void
    {
        $salesCount = 0;
        $salesTruncated = false;
        foreach ($events as $eventData) {
            try {
                $event = $this->importEvent($eventData, $role, $userId, $idMap);
                if (isset($eventData['_ref_id'])) {
                    $idMap['events'][$eventData['_ref_id']] = $event->id;
                }
                $report['events']['success']++;

                $this->importTickets($eventData, $event, $report, $idMap);

                $this->importPromoCodes($eventData, $event, $report, $idMap);

                $this->importSales($eventData, $event, $role, $userId, $report, $idMap, $salesCount, $salesTruncated);

                $this->importEventRecords($eventData, $event, $role, $idMap);

                // Import images if included
                if ($includesImages && $zip) {
                    BackupImages::importEventImages($eventData, $event, $zip, $idMap);
                }

            } catch (\Exception $e) {
                report($e);
                $report['events']['failed']++;
                $report['events']['failures'][] = __('messages.backup_import_item_failed', ['name' => $eventData['name'] ?? __('messages.unknown')]);
            }
        }

        if ($salesTruncated) {
            $report['warnings'][] = __('messages.backup_truncated_sales', ['limit' => number_format(self::MAX_SALES_PER_SCHEDULE)]);
        }
    }

    /** What a restored ticket and event count is what the sales restored with them hold, by the nightly check's own rule. */
    private function countWhatTheSalesHold(array $idMap): void
    {
        $books = app(SalesBooks::class);

        // Every ticket and not only the held ones: each came with the count of the schedule it was saved from.
        $tickets = Ticket::whereKey(array_values($idMap['tickets']))->get(['id', 'is_pass']);
        $held = $books->ticketsHeld($tickets);
        foreach ($tickets as $ticket) {
            Ticket::where('id', $ticket->id)->update(['sold' => $this->storedCount($held[$ticket->id] ?? [])]);
        }

        foreach ($books->registered(array_values($idMap['events'])) as $eventId => $registered) {
            Event::where('id', $eventId)->update(['rsvp_sold' => $this->storedCount($registered)]);
        }
    }

    /** @param  array<string, int>  $byDate  a sale of no date, which only an old file has, is not counted */
    private function storedCount(array $byDate): ?string
    {
        unset($byDate['']);

        return $byDate ? json_encode($byDate) : null;
    }

    private function relinkSaleOrders(array $events, array $idMap): void
    {
        // Second pass: fix the Sale group_id and order_id self-references.
        //
        // order_id points at a sale that may live under a DIFFERENT event, and for a cart
        // spanning two schedules under a different schedule node entirely. Remapping only when
        // the target made it into $idMap is what stops a restored order pointing at a stale or
        // foreign id; a leg whose order primary was not in this archive is simply left
        // standalone, which is the same fallback group_id already takes.
        foreach ($events as $eventData) {
            foreach ($eventData['sales'] ?? [] as $saleData) {
                if (! isset($idMap['sales'][$saleData['_ref_id'] ?? null])) {
                    continue;
                }

                $newSaleId = $idMap['sales'][$saleData['_ref_id']];
                $updates = [];

                $groupRefId = $saleData['_group_ref_id'] ?? null;
                if ($groupRefId && ($newGroupId = $idMap['sales'][$groupRefId] ?? null)) {
                    $updates['group_id'] = $newGroupId;
                }

                $orderRefId = $saleData['_order_ref_id'] ?? null;
                if ($orderRefId && ($newOrderId = $idMap['sales'][$orderRefId] ?? null)) {
                    $updates['order_id'] = $newOrderId;
                }

                if ($updates) {
                    Sale::where('id', $newSaleId)->update($updates);
                }
            }
        }
    }

    private function importSegments(array $scheduleData, Role $role, array &$idMap): void
    {
        // Import segments (before newsletters, so segment_ids can be remapped)
        foreach ($scheduleData['newsletter_segments'] ?? [] as $segmentData) {
            try {
                $segment = NewsletterRestore::importSegment($segmentData, $role, $idMap);
                if (isset($segmentData['_ref_id'])) {
                    $idMap['segments'][$segmentData['_ref_id']] = $segment->id;
                }

                foreach ($segmentData['segment_users'] ?? [] as $userData) {
                    try {
                        NewsletterRestore::importSegmentUser($userData, $segment);
                    } catch (\Exception $e) {
                        report($e);
                    }
                }
            } catch (\Exception $e) {
                report($e);
            }
        }
    }

    private function importNewsletters(array $scheduleData, Role $role, int $userId, array &$report, array &$idMap): void
    {
        // Import newsletters
        $recipientCount = 0;
        $recipientsTruncated = false;
        foreach ($scheduleData['newsletters'] ?? [] as $nlData) {
            try {
                $newsletter = NewsletterRestore::importNewsletter($nlData, $role, $userId, $idMap);
                if (isset($nlData['_ref_id'])) {
                    $idMap['newsletters'][$nlData['_ref_id']] = $newsletter->id;
                }
                $report['newsletters']['success']++;

                // Import recipients
                if (! $recipientsTruncated) {
                    foreach ($nlData['recipients'] ?? [] as $recipientData) {
                        if ($recipientCount >= self::MAX_RECIPIENTS_PER_SCHEDULE) {
                            $recipientsTruncated = true;
                            break;
                        }
                        try {
                            NewsletterRestore::importRecipient($recipientData, $newsletter);
                            $recipientCount++;
                        } catch (\Exception $e) {
                            report($e);
                        }
                    }
                }
            } catch (\Exception $e) {
                report($e);
                $report['newsletters']['failed']++;
                $report['newsletters']['failures'][] = __('messages.backup_import_item_failed', ['name' => $nlData['subject'] ?? __('messages.unknown')]);
            }
        }

        if ($recipientsTruncated) {
            $report['warnings'][] = __('messages.backup_truncated_recipients', ['limit' => number_format(self::MAX_RECIPIENTS_PER_SCHEDULE)]);
        }
    }

    private function relinkSaleNewsletters(array $events, array $idMap): void
    {
        // Second pass: fix Sale newsletter_id references
        foreach ($events as $eventData) {
            foreach ($eventData['sales'] ?? [] as $saleData) {
                $nlRefId = $saleData['_newsletter_ref_id'] ?? null;
                if ($nlRefId && isset($idMap['sales'][$saleData['_ref_id'] ?? null]) && isset($idMap['newsletters'][$nlRefId])) {
                    $newSaleId = $idMap['sales'][$saleData['_ref_id']];
                    Sale::where('id', $newSaleId)->update(['newsletter_id' => $idMap['newsletters'][$nlRefId]]);
                }
            }
        }
    }

    private function importAudience(array $scheduleData, Role $role): void
    {
        if (! empty($scheduleData['audience_settings']['review_signups'])) {
            AudienceSetting::storeReviewSignups($role, true);
        }

        // Import unsubscribes
        foreach ($scheduleData['newsletter_unsubscribes'] ?? [] as $unsubData) {
            try {
                NewsletterUnsubscribe::withoutEvents(function () use ($role, $unsubData) {
                    NewsletterUnsubscribe::create([
                        'role_id' => $role->id,
                        'email' => $unsubData['email'],
                        'unsubscribed_at' => $unsubData['unsubscribed_at'] ?? now(),
                    ]);
                });
            } catch (\Exception $e) {
                report($e);
            }
        }

        // Import account-less subscribers. A fresh token per row: the exported one may still
        // be live in somebody's inbox pointing at the original schedule.
        foreach ($scheduleData['role_subscribers'] ?? [] as $subData) {
            try {
                RoleSubscriber::withoutEvents(function () use ($role, $subData) {
                    // forceFill, not create(): created_at is not in $fillable, so create()
                    // dropped it silently and every restored subscriber came back dated the
                    // restore - while exportSubscribers() has always written it, and the followers
                    // tab renders it as that subscriber's "Date". An explicitly set
                    // created_at survives updateTimestamps(), which only stamps when the
                    // column is not already dirty. The mutator on email still runs, because
                    // forceFill() goes through fill() and so through setAttribute().
                    (new RoleSubscriber)->forceFill([
                        'role_id' => $role->id,
                        'email' => $subData['email'],
                        'name' => $subData['name'] ?? null,
                        'locale' => $subData['locale'] ?? null,
                        'source' => $subData['source'] ?? 'import',
                        'confirmed_at' => $subData['confirmed_at'] ?? null,
                        'held_at' => ($subData['held_at'] ?? null) ?: null,
                        // Kept confirmed, so a migrating schedule keeps its list, and marked:
                        // a backup is a file its owner can edit, so a restored subscriber is
                        // mailed only once the owner has paid (AudienceMailGuard, rule A),
                        // and not by the automatic announcements before then either.
                        'origin' => 'restore',
                        'token' => RoleSubscriber::newToken(),
                        // ?? then ?:, not either alone: ?? misses an empty string (which a
                        // hand-edited backup can carry, and which Carbon would choke on),
                        // and a bare ?: warns on the absent key.
                        'created_at' => ($subData['created_at'] ?? null) ?: now(),
                    ])->save();
                });
            } catch (\Exception $e) {
                report($e);
            }
        }
    }

    /**
     * The value to assign when restoring an exported column onto a model.
     *
     * The exporters copy raw attributes, so a column with an `array` cast arrives as its JSON text.
     * Assigning that text as-is double-encodes it (Eloquent JSON-encodes any non-null value for a
     * JSON-cast attribute), and the restored row then reads back a string - which is what broke
     * restored custom fields and gift card amounts. Decode it first. Text that is not valid JSON
     * restores as null rather than failing the whole import.
     */
    private function restorableValue(Model $model, string $field, mixed $value): mixed
    {
        if (is_string($value) && $model->hasCast($field, ['array', 'json', 'object', 'collection'])) {
            return JsonUtils::decodeToArray($value);
        }

        return $value;
    }

    private function importRole(array $data, int $userId): Role
    {
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'timezone' => 'nullable|string|max:100',
            'language_code' => 'nullable|string|max:5',
            'translation_language_code' => 'nullable|string|max:5',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid schedule data: '.$validator->errors()->first());
        }

        [$baseSubdomain, $subdomain, $counter] = $this->uniqueSubdomain($data);

        if (config('app.hosted')) {
            $user = User::find($userId);
            if ($user && $user->owner()->count() >= 50) {
                throw new \Exception(__('messages.schedule_limit'));
            }
        }

        $role = new Role;
        $this->fillRole($role, $data);
        $role->subdomain = $subdomain;
        $role->user_id = $userId;

        $this->cleanRestoredRole($role);

        $this->saveRole($role, $baseSubdomain, $counter);

        // Auto-confirm email if it matches the importing user's verified email
        $user = User::find($userId);
        if ($role->email && $user && $user->email === $role->email && $user->email_verified_at) {
            $role->email_verified_at = now();
            $role->saveQuietly();
        }

        // Attach user as owner
        $role->users()->attach($userId, ['level' => 'owner']);

        $this->importRoleSettings($role, $data);

        return $role;
    }

    private function uniqueSubdomain(array $data): array
    {
        // Generate unique subdomain. cleanSubdomain() rather than a bare Str::slug(): the loop
        // below guarantees uniqueness but not non-emptiness, and "" is a perfectly unique first
        // value - a Hebrew-named schedule restored that way is reachable at no URL at all.
        $baseSubdomain = trim((string) ($data['subdomain'] ?? ''));

        // The backup's name is kept only where a new schedule could have been given it, the
        // same rules cleanSubdomain() applies. demo- is the demo's namespace, so demo-night
        // restores as demonight, the name a new "Demo Night" gets. Anything else cleanSubdomain()
        // would not hand out as it stands is rebuilt from the schedule's name like a missing one:
        // a reserved name, which belongs to an app route, and the upper case, the slash or the
        // two letters of a hand-edited file, which no schedule could otherwise be given.
        if (str_starts_with(strtolower($baseSubdomain), 'demo-')) {
            $baseSubdomain = Subdomains::cleanSubdomain($baseSubdomain);
        }

        if (! Subdomains::isCleanSubdomain($baseSubdomain)) {
            $baseSubdomain = Subdomains::cleanSubdomain($data['name'] ?? '', $data['name_en'] ?? null);
        }
        $subdomain = $baseSubdomain;
        $counter = 1;
        while (Role::where('subdomain', $subdomain)->exists()) {
            $subdomain = $baseSubdomain.'-'.$counter;
            $counter++;
        }

        return [$baseSubdomain, $subdomain, $counter];
    }

    private function fillRole(Role $role, array $data): void
    {
        foreach (BackupFields::ROLE_EXPORT_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $role->$field = $this->restorableValue($role, $field, $data[$field]);
            }
        }
        // A restore is a new schedule: it must not take over the public address of the graphic it
        // was copied from (GraphicLink), where both would draw over one picture. Read from the raw
        // value: a hand-edited file may hold anything there, and the accessor expects an array.
        $graphicSettings = $role->getAttributes()['graphic_settings'] ?? null;
        $graphicSettings = is_string($graphicSettings) ? json_decode($graphicSettings, true) : $graphicSettings;
        if (is_array($graphicSettings)) {
            // And the events taken off it are named by the ids they had there, and the pictures of a
            // built header, like the one picture across its top, by files of theirs:
            // importRoleImages() brings those under new names.
            unset($graphicSettings['link_enabled'], $graphicSettings['link_key'], $graphicSettings['events_off'], $graphicSettings['header_pictures'], $graphicSettings['header_image_url']);
            $role->graphic_settings = $graphicSettings;
        } else {
            $role->graphic_settings = null;
        }
        // Pre-feature backups have no header_style key; force null (resolves to the
        // "banner" style) so the model's "compact" default doesn't change a restored
        // schedule's appearance.
        $role->header_style = $data['header_style'] ?? null;
        // `background` is an ENUM: a value this install does not know (a hand-edited file, or a
        // type added after this release) would fail the INSERT and abort the whole restore.
        if (! in_array($role->getAttributes()['background'] ?? null, Role::BACKGROUNDS, true)) {
            $role->background = 'gradient';
        }
        // Import assigns without validation, so a hand-edited backup could carry any string;
        // keep only a design this install knows, or an over-long value would fail the INSERT
        // and abort the whole restore.
        $role->list_animation = in_array($data['list_animation'] ?? null, Role::LIST_ANIMATIONS, true)
            ? $data['list_animation']
            : null;
    }

    private function cleanRestoredRole(Role $role): void
    {
        // A backup taken before timezone aliases were canonicalized can carry Asia/Calcutta and the
        // like, which the schedule form's timezone select has no option for.
        if (is_string($role->timezone) && $role->timezone !== '') {
            $role->timezone = TimezoneUtils::canonicalize($role->timezone) ?? $role->timezone;
        }

        // Clear local image paths since they reference the source system. External URLs are
        // preserved, and local images are restored by importRoleImages() under new names if the
        // archive carries them. Read raw: the accessors turn a filename into a full URL, so this
        // used to see http on every value and keep them all - and a kept filename is shared with
        // whichever row on this install holds it, so the restored schedule's next image replace
        // or delete deleted that row's file.
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $imgField) {
            if (! BackupImages::isExternalImageUrl($role->getAttributes()[$imgField] ?? null)) {
                $role->$imgField = null;
            }
        }

        // The same for sponsor logos. The column is a JSON string with the file under 'logo', and
        // this read it as an array with an 'image' key, so it cleared nothing.
        $role->sponsor_logos = BackupImages::withoutLocalLogos($role->getAttributes()['sponsor_logos'] ?? null);

        // Regenerate HTML fields from markdown
        $role->description_html = MarkdownUtils::convertToHtml($role->description);
        $role->description_html_en = MarkdownUtils::convertToHtml($role->description_en);
        $role->banner_message_html = MarkdownUtils::convertToHtml($role->banner_message);
        $role->banner_message_html_en = MarkdownUtils::convertToHtml($role->banner_message_en);

        // saveQuietly() in saveRole() skips the Role saving hook, so re-apply its country_code
        // normalization here. An old or self-hosted backup can carry an alpha-3 value
        // ("ISR") that would otherwise persist un-normalized and crash the country picker.
        $role->country_code = CountryUtils::normalizeCountryCode($role->country_code);

        // Same reason: the hook is also where roles.website is unwrapped and clamped to its
        // varchar(255). A backup carrying a link-shim URL longer than that would be a 1406 on
        // restore, failing the whole import.
        $role->website = TextUtils::clamp(WebAddresses::normalizeWebsiteUrl($role->website), 255);
        $role->agenda_ai_prompt = TextUtils::clamp(TextUtils::normalizeNewlines($role->agenda_ai_prompt), 500);

        // And the hook is where a schedule with no name is named after its address, and where the
        // *_normalized columns the venue lookups and Role::withOwnName() read are kept.
        $role->fillNameFromAddress();
        foreach (['name', 'name_en', 'city', 'address1', 'address1_en'] as $source) {
            $normalized = NameMatch::normalizeForMatch($role->{$source});
            $role->{$source.'_normalized'} = $normalized === '' ? null : $normalized;
        }

        if ($role->custom_css) {
            $role->custom_css = CssUtils::sanitizeCss($role->custom_css);
        }
    }

    private function saveRole(Role $role, string $baseSubdomain, int $counter): void
    {
        // Retry on unique constraint violation (race condition with concurrent imports)
        $saved = false;
        $maxRetries = 100;
        while (! $saved) {
            try {
                $role->saveQuietly();
                $saved = true;
            } catch (QueryException $e) {
                if ($e->errorInfo[1] === 1062) {
                    if ($counter >= $maxRetries) {
                        throw new \RuntimeException('Failed to generate unique subdomain after '.$maxRetries.' attempts');
                    }
                    $role->subdomain = $baseSubdomain.'-'.$counter;
                    $counter++;
                } else {
                    throw $e;
                }
            }
        }
    }

    private function importRoleSettings(Role $role, array $data): void
    {
        // Aurora's palette, arrangement and motion, through the same door the form uses, which
        // keeps only what it understands.
        if (is_array($data['aurora_settings'] ?? null)) {
            $aurora = $data['aurora_settings'];
            Aurora::saveSettings(
                $role,
                is_string($aurora['palette'] ?? null) ? $aurora['palette'] : 'accent',
                is_string($aurora['colors'] ?? null) ? $aurora['colors'] : null,
                is_numeric($aurora['seed'] ?? null) ? (int) $aurora['seed'] : null,
                ! array_key_exists('motion', $aurora) || (bool) $aurora['motion'],
            );
        }

        if (is_array($data['guest_page_settings'] ?? null) && array_key_exists('show_next_event', $data['guest_page_settings'])) {
            GuestPageSetting::store($role, ['show_next_event' => (bool) $data['guest_page_settings']['show_next_event']]);
        }
        if (in_array($data['guest_page_settings']['page_mode'] ?? null, GuestPageSetting::MODES, true)) {
            GuestPageSetting::store($role, ['page_mode' => $data['guest_page_settings']['page_mode']]);
        }
        if (in_array($data['guest_page_settings']['list_image_size'] ?? null, GuestPageSetting::LIST_IMAGE_SIZES, true)) {
            GuestPageSetting::store($role, ['list_image_size' => $data['guest_page_settings']['list_image_size']]);
        }
        // One this install has, and only where it is not the default (which needs no row).
        $design = $data['guest_page_settings']['page_design'] ?? null;
        if ($design !== PageDesign::CLASSIC && PageDesign::exists($design)) {
            GuestPageSetting::store($role, ['page_design' => $design]);
        }

        if (is_array($data['ticket_reminder_settings'] ?? null)) {
            $reminders = $data['ticket_reminder_settings'];
            $values = [];
            if (isset($reminders['enabled'])) {
                $values['enabled'] = (bool) $reminders['enabled'];
            }
            if (in_array((int) ($reminders['hours_before'] ?? 0), TicketReminderSetting::HOURS_OPTIONS, true)) {
                $values['hours_before'] = (int) $reminders['hours_before'];
            }
            TicketReminderSetting::store($role, $values);
        }

        if (is_array($data['new_event_settings'] ?? null) && array_key_exists('add_performers', $data['new_event_settings'])) {
            NewEventSetting::store($role, ['add_performers' => (bool) $data['new_event_settings']['add_performers']]);
        }

        // save() cleans and caps the rows as the schedule form's are. Nothing to re-translate: a
        // restored schedule has no translations of its own yet.
        if (is_array($data['translation_glossary'] ?? null)) {
            TranslationGlossary::save($role, $data['translation_glossary']);
        }
    }

    private function importGroup(array $data, Role $role): Group
    {
        $group = new Group;
        $group->role_id = $role->id;
        $group->name = $data['name'] ?? '';
        $group->name_en = $data['name_en'] ?? null;
        // Cleaned rather than trusted: an older backup can carry an empty slug, and the
        // restored schedule needs its own uniqueness anyway.
        $group->slug = Group::cleanSlug($role->id, $group->name, $group->name_en, $data['slug'] ?? null);
        $group->color = $data['color'] ?? null;
        $group->saveQuietly();

        return $group;
    }

    private function importEvent(array $data, Role $role, int $userId, array &$idMap): Event
    {
        $validator = Validator::make($data, [
            'name' => 'required|string|max:1000',
            'starts_at' => 'required|date',
            'duration' => 'nullable|numeric|min:0|max:10080',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid event data: '.$validator->errors()->first());
        }

        $event = new Event;

        $this->fillEvent($event, $data);

        $this->cleanRestoredEvent($event);

        $event->creator_role_id = $role->id;
        $event->user_id = $userId;

        $this->restoreUnfillableFields($event, $data, $role);

        $this->restoreTranslationOverrides($event, $data);

        $this->linkAppointmentType($event, $data, $idMap);

        $this->giveSlug($event, $role);

        // Regenerate HTML fields
        $event->description_html = MarkdownUtils::convertToHtml($event->description);
        $event->description_html_en = MarkdownUtils::convertToHtml($event->description_en);
        $event->ticket_notes_html = MarkdownUtils::convertToHtml($event->ticket_notes);
        $event->payment_instructions_html = MarkdownUtils::convertToHtml($event->payment_instructions);

        // Excluded from the raw field walk on purpose; resolved through the plans imported just
        // above so the event points at ITS OWN restored plan, not whatever id used to be there.
        $planRefId = $data['_seating_plan_ref_id'] ?? null;
        $event->seating_plan_id = $planRefId ? ($idMap['seating_plans'][$planRefId] ?? null) : null;

        $this->clearLocalImages($event);

        $event->saveQuietly();

        $this->attachToSchedule($event, $role, $data, $idMap);

        return $event;
    }

    private function fillEvent(Event $event, array $data): void
    {
        $excludeFields = array_merge(BackupFields::EVENT_EXPORT_EXCLUDE, [
            '_ref_id', '_group_ref_id', '_order_ref_id', '_is_accepted', '_flyer_image',
            'tickets', 'promo_codes', 'sales', 'parts', 'faqs', 'polls',
            'comments', 'videos', 'feedbacks', 'waitlists', 'interests', 'photos',
            'days_of_week', 'recurring_include_dates', 'recurring_exclude_dates',
        ]);

        $fillable = $event->getFillable();
        foreach ($data as $field => $value) {
            if (str_starts_with($field, '_')) {
                continue;
            }
            if (in_array($field, $excludeFields)) {
                continue;
            }
            if (in_array($field, $fillable)) {
                $event->$field = $this->restorableValue($event, $field, $value);
            }
        }
    }

    private function cleanRestoredEvent(Event $event): void
    {
        // Re-assert the visibility invariant: is_internal implies is_draft (and excludes is_private).
        // saveQuietly() fires no model hooks, so a hand-edited or legacy backup carrying
        // is_internal=true without is_draft would otherwise restore an event that leaks through every
        // is_draft-keyed read gate.
        if ($event->is_internal) {
            $event->is_draft = true;
            $event->is_private = false;
        }

        // Same reason: the hook is also where the short varchar columns are normalized and clamped
        // to their widths. A backup carrying a value longer than its column - hand-edited, or taken
        // from an install whose schema differs - would be a 1406 on restore, failing the whole
        // import. Mirrors EventObserver::saving(), including which field gets newline handling.
        $event->agenda_ai_prompt = TextUtils::normalizeNewlines($event->agenda_ai_prompt);
        foreach (Event::CLAMPED_COLUMNS as $column => $width) {
            $event->{$column} = TextUtils::clamp($event->{$column}, $width);
        }
    }

    private function restoreUnfillableFields(Event $event, array $data, Role $role): void
    {
        // Handle non-fillable fields
        $this->restoreRecurrence($event, $data);

        // Cancellation state (not fillable; mirrors the export side so a cancelled event stays cancelled)
        $event->is_cancelled = (bool) ($data['is_cancelled'] ?? false);
        $event->cancelled_at = $data['cancelled_at'] ?? null;
        $event->ical_sequence = (int) ($data['ical_sequence'] ?? 0);
        // Only when the archive has one: an event without it does not name the column at all.
        // And only once per schedule: the id is unique for its owner, so an archive that names
        // the same one twice (edited by hand, or an older export) would otherwise stop the whole
        // restore on a duplicate key. The first event keeps it.
        if (isset($data['external_id']) && is_scalar($data['external_id']) && (string) $data['external_id'] !== '') {
            $externalId = TextUtils::clamp((string) $data['external_id'], 255);

            if (! Event::where('creator_role_id', $role->id)->where('external_id', $externalId)->exists()) {
                $event->external_id = $externalId;
            }
        }
        $event->rescheduled_at = $data['rescheduled_at'] ?? null;
        // ?? false keeps archives written before the column existed importable.
        $event->is_guest_submission = (bool) ($data['is_guest_submission'] ?? false);

        // Clamped by hand: importEvent() persists with saveQuietly(), so the model's clamping hook
        // never runs, and cleanRestoredEvent() only walks CLAMPED_COLUMNS. A hand-edited archive with an
        // over-long value would otherwise be a MySQL 1406 that fails the whole restore.
        $event->contact_name = TextUtils::clamp($data['contact_name'] ?? null, 255);
        $event->contact_email = TextUtils::clamp($data['contact_email'] ?? null, 255);
        $event->contact_phone = TextUtils::clamp($data['contact_phone'] ?? null, 255);

        // An address on another site, never the name of a file: the archive's own pictures come
        // back under new names (importEventImages()). One too long for the column is no address.
        $flyer = $data['flyer_image_url'] ?? null;
        if (BackupImages::isExternalImageUrl($flyer) && mb_strlen($flyer) <= 255) {
            $event->flyer_image_url = $flyer;
        }
    }

    /**
     * How the event repeats, by the rules every save writes: a file can be edited by hand, and an
     * interval of 0 or an end that is no date is a series nobody can ask for its next night.
     */
    private function restoreRecurrence(Event $event, array $data): void
    {
        $days = is_string($data['days_of_week'] ?? null) ? $data['days_of_week'] : '';
        $choice = array_filter(array_intersect_key($data, array_flip(RecurrenceChoice::KEYS)), is_scalar(...));
        $choice['schedule_type'] = $days === '' ? 'single' : 'recurring';

        foreach (str_split(substr($days, 0, 7)) as $index => $day) {
            if ($day === '1') {
                $choice['days_of_week_'.$index] = '1';
            }
        }

        foreach (['recurring_include_dates', 'recurring_exclude_dates'] as $list) {
            $choice[$list] = array_filter((array) ($data[$list] ?? []), is_string(...));
        }

        (new ApplyRecurrence)->handle(new RecurrenceChoice($choice, $choice, array_map(fn () => true, $choice)), $event);
    }

    /** The slug an archive left out, from the event's name; one of its own is kept as it came. */
    private function giveSlug(Event $event, Role $role): void
    {
        if (filled($event->slug)) {
            return;
        }

        $slug = EventUrls::storableSlug(Str::limit(SlugUtils::slugOrRomanize($event->name_en ?: $event->name, 'event'), 180, ''));
        $taken = fn (string $candidate) => Event::where('creator_role_id', $role->id)->where('slug', $candidate)->exists();

        $event->slug = $slug;
        for ($suffix = 2; $taken($event->slug); $suffix++) {
            $event->slug = $slug.'-'.$suffix;
        }
    }

    private function restoreTranslationOverrides(Event $event, array $data): void
    {
        // Corrections made by hand (not fillable), read back through the model so an archive edited
        // by hand cannot carry anything but known fields and hashes. Only where a translation came
        // back with it.
        $event->translation_overrides = null;
        if (is_array($data['translation_overrides'] ?? null)) {
            foreach (Event::HAND_TRANSLATABLE_FIELDS as $field) {
                $source = $data['translation_overrides'][$field]['source'] ?? null;
                if (isset($data['translation_overrides'][$field]) && is_string($source) && filled($event->{$field.'_en'})) {
                    $lang = $data['translation_overrides'][$field]['lang'] ?? null;
                    (new EventTranslations($event))->markTranslationManual($field, $source, is_string($lang) ? $lang : null);
                }
            }
        }
    }

    private function linkAppointmentType(Event $event, array $data, array $idMap): void
    {
        // Remap the appointment type (not fillable). Drop the link if the type didn't import.
        $apptRefId = $data['_appointment_type_ref_id'] ?? null;
        if ($apptRefId && isset($idMap['appointment_types'][$apptRefId])) {
            $event->appointment_type_id = $idMap['appointment_types'][$apptRefId];
        }

        // A booking is always unlisted, as Event's saving hook has it, and saveQuietly() skips that
        // hook. Keyed on the archive rather than the remap: a booking whose type did not come back
        // is still named after its guest.
        if ($apptRefId) {
            $event->setVisibilityState('unlisted');
        }
    }

    private function clearLocalImages(Event $event): void
    {
        // restoreUnfillableFields() takes an address on another site, and importEventImages() sets a
        // stored one, under a new name. Read raw, for the reason cleanRestoredRole() gives.
        if (! BackupImages::isExternalImageUrl($event->getAttributes()['flyer_image_url'] ?? null)) {
            $event->flyer_image_url = null;
        }

        // Sponsor logos are fillable, so fillEvent() restored the list as it came.
        $event->sponsor_logos = BackupImages::withoutLocalLogos($event->getAttributes()['sponsor_logos'] ?? null);
    }

    private function attachToSchedule(Event $event, Role $role, array $data, array $idMap): void
    {
        // Attach to role via pivot. Prefer the raw tri-state (null = pending approval) when present
        // so pending appointment bookings restore pending; fall back to the legacy bool.
        $pivotData = ['is_accepted' => array_key_exists('_is_accepted_raw', $data) ? $data['_is_accepted_raw'] : ($data['_is_accepted'] ?? true)];
        // A request restored as waiting is old news: without this the next request mail would
        // spell out every pending request in the backup as though it had just arrived.
        if ($pivotData['is_accepted'] === null) {
            $pivotData['request_notified_at'] = now();
        }
        $groupRefId = $data['_group_ref_id'] ?? null;
        if ($groupRefId && isset($idMap['groups'][$groupRefId])) {
            $pivotData['group_id'] = $idMap['groups'][$groupRefId];
        }
        $event->roles()->attach($role->id, $pivotData);
    }

    private function importTicket(array $data, Event $event): Ticket
    {
        $validator = Validator::make($data, [
            'type' => 'required|string|max:255',
            'quantity' => 'nullable|integer|min:0',
            'sold' => 'nullable',
            'price' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid ticket data: '.$validator->errors()->first());
        }

        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = $data['type'];
        $ticket->quantity = $data['quantity'] ?? null;
        $ticket->sold = $data['sold'] ?? null;
        $ticket->price = $data['price'] ?? 0;
        $ticket->description = $data['description'] ?? null;
        $ticket->sales_start_at = $data['sales_start_at'] ?? null;
        $ticket->sales_end_at = $data['sales_end_at'] ?? null;
        $ticket->custom_fields = $data['custom_fields'] ?? null;
        $ticket->seating_band = $data['seating_band'] ?? null;
        // Deliberately NOT plan-gated, unlike the equivalent scrub in SaveEvent. A
        // restore always lands on a schedule importRole() has just created, and ROLE_EXPORT_FIELDS
        // carries no plan columns, so roles.plan_type falls back to its 'free' default - meaning a
        // gate here fires on every hosted restore, including a paying customer reloading their own
        // backup, and quietly turns their sold passes into ordinary tickets. Restoring is not a way
        // to acquire the feature: PassBookingService::isBookable() still refuses to book a pass on a
        // free schedule, so the flag is inert until the schedule is Pro again.
        $ticket->is_pass = $data['is_pass'] ?? false;
        $ticket->pass_usage_type = $data['pass_usage_type'] ?? 'per_occurrence';
        $ticket->pass_max_uses = $data['pass_max_uses'] ?? null;
        $ticket->pass_valid_days = $data['pass_valid_days'] ?? null;
        $ticket->pass_scope = $data['pass_scope'] ?? 'this_event';
        $ticket->pass_scope_group_id = $data['pass_scope_group_id'] ?? null;
        $ticket->pass_event_ids = $data['pass_event_ids'] ?? null;
        $ticket->pass_allow_booking = $data['pass_allow_booking'] ?? false;
        $ticket->pass_seats_per_occurrence = $data['pass_seats_per_occurrence'] ?? null;
        $ticket->pass_cancel_cutoff_hours = $data['pass_cancel_cutoff_hours'] ?? null;
        $ticket->pass_late_cancel_policy = $data['pass_late_cancel_policy'] ?? 'forfeit';
        $ticket->pass_admits_per_event = $data['pass_admits_per_event'] ?? null;
        $ticket->description_html = MarkdownUtils::convertToHtml($data['description'] ?? null);
        $ticket->saveQuietly();

        return $ticket;
    }

    private function importPromoCode(array $data, Event $event, array &$idMap): PromoCode
    {
        // No plan gate here - see the note on is_pass in importTicket(). A restored schedule is
        // always brand new and therefore always free, so gating on it dropped every promo code from
        // every hosted restore. Imported-and-inert is the right outcome: PromoCode::isValid() already
        // refuses to apply one on a free schedule, and the codes light up again on upgrade.
        $validator = Validator::make($data, [
            'code' => 'required|string|max:50',
            'type' => 'required|in:percentage,fixed',
            'value' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid promo code data: '.$validator->errors()->first());
        }

        // Remap ticket_ids
        $ticketIds = $data['_ticket_ref_ids'] ?? [];
        $newTicketIds = [];
        if (is_array($ticketIds)) {
            foreach ($ticketIds as $refId) {
                if (isset($idMap['tickets'][$refId])) {
                    $newTicketIds[] = $idMap['tickets'][$refId];
                }
            }
        }

        $promo = new PromoCode;
        $promo->event_id = $event->id;
        $promo->code = $data['code'];
        $promo->type = $data['type'];
        $promo->value = $data['value'];
        $promo->max_uses = $data['max_uses'] ?? null;
        $promo->times_used = $data['times_used'] ?? 0;
        $promo->expires_at = $data['expires_at'] ?? null;
        $promo->is_active = $data['is_active'] ?? true;
        $promo->ticket_ids = ! empty($newTicketIds) ? $newTicketIds : null;
        $promo->saveQuietly();

        return $promo;
    }

    private function importGiftCard(array $data, Role $role): GiftCard
    {
        $validator = Validator::make($data, [
            'code' => 'required|string|max:12',
            'amount' => 'required|numeric|min:0',
            'currency_code' => 'required|string|size:3',
            'status' => 'required|in:unpaid,active,cancelled,refunded,amount_mismatch',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid gift card data: '.$validator->errors()->first());
        }

        $giftCard = new GiftCard;
        $giftCard->role_id = $role->id;
        // A code is unique on the whole install, and a restore usually lands beside the schedule it
        // was taken from, whose cards still hold theirs.
        $giftCard->code = GiftCard::where('code', $data['code'])->exists() ? GiftCard::generateCode() : $data['code'];
        // Preserve the secret so existing view links keep working; regenerate if absent
        $giftCard->secret = $data['secret'] ?? strtolower(Str::random(32));
        $giftCard->amount = $data['amount'];
        $giftCard->remaining_amount = $data['remaining_amount'] ?? $data['amount'];
        $giftCard->currency_code = $data['currency_code'];
        $giftCard->status = $data['status'];
        $giftCard->payment_method = $data['payment_method'] ?? 'cash';
        $giftCard->transaction_reference = $data['transaction_reference'] ?? null;
        $giftCard->purchaser_name = $data['purchaser_name'] ?? '';
        $giftCard->purchaser_email = $data['purchaser_email'] ?? '';
        $giftCard->recipient_name = $data['recipient_name'] ?? '';
        $giftCard->recipient_email = $data['recipient_email'] ?? '';
        $giftCard->message = $data['message'] ?? null;
        $giftCard->valid_days = $data['valid_days'] ?? null;
        $giftCard->activated_at = $data['activated_at'] ?? null;
        $giftCard->expires_at = $data['expires_at'] ?? null;
        $giftCard->saveQuietly();

        if (! empty($data['created_at'])) {
            GiftCard::where('id', $giftCard->id)->update(['created_at' => $data['created_at']]);
        }

        return $giftCard;
    }

    private function importAppointmentType(array $data, Role $role): AppointmentType
    {
        // No allowance gate here - see the note on is_pass in importTicket(). A restored schedule is
        // always brand new and therefore always free, so this dropped every type after the first on
        // every hosted restore. Worse, linkAppointmentType() only remaps appointment_type_id when the type
        // made it into $idMap, so the bookings for the dropped types came back as ORDINARY events -
        // out of the Bookings tab, into the normal listings, and counting against the ticket
        // allowance, which excludes bookings via whereNull('events.appointment_type_id').
        //
        // The gate is applied where it belongs: AppointmentType::isBookable() refuses a PRICED type
        // the restored schedule may not charge for, and Role::bookableAppointmentTypes() filters on
        // it, then clamps what is left to the free plan's one-type allowance. Everything restores
        // either way; what the plan cannot carry restores intact, stays unbookable, and lights up on
        // upgrade. The grandfather stamp is deliberately not exported.
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid appointment type data: '.$validator->errors()->first());
        }

        $type = new AppointmentType;
        $type->role_id = $role->id;
        $type->name = $data['name'];
        // Cleaned rather than trusted: a backup taken from an affected schedule carries an
        // empty slug, which `??` would happily restore. The column has no unique index, so a
        // collision is silent and the guest is booked onto the wrong type.
        $type->slug = AppointmentType::uniqueSlug($role, $data['name'], $data['slug'] ?? null);
        $type->description = $data['description'] ?? null;
        $type->duration_minutes = $data['duration_minutes'];
        $type->slot_interval_minutes = $data['slot_interval_minutes'] ?? null;
        $type->buffer_before_minutes = $data['buffer_before_minutes'] ?? 0;
        $type->buffer_after_minutes = $data['buffer_after_minutes'] ?? 0;
        $type->min_notice_hours = $data['min_notice_hours'] ?? 0;
        $type->max_advance_days = $data['max_advance_days'] ?? 60;
        $type->weekly_windows = $data['weekly_windows'] ?? [];
        $type->date_overrides = $data['date_overrides'] ?? null;
        $type->location_type = $data['location_type'] ?? 'in_person';
        $type->location_address = $data['location_address'] ?? null;
        $type->location_url = $data['location_url'] ?? null;
        $type->location_phone = $data['location_phone'] ?? null;
        $type->price = $data['price'] ?? 0;
        $type->currency_code = $data['currency_code'] ?? null;
        $type->payment_method = $data['payment_method'] ?? null;
        $type->requires_approval = $data['requires_approval'] ?? false;
        $type->capacity = $data['capacity'] ?? 1;
        $type->custom_fields = $data['custom_fields'] ?? null;
        $type->ask_phone = $data['ask_phone'] ?? false;
        $type->require_phone = $data['require_phone'] ?? false;
        $type->is_active = $data['is_active'] ?? true;
        $type->is_deleted = $data['is_deleted'] ?? false;
        $type->saveQuietly();

        if (! empty($data['created_at'])) {
            AppointmentType::where('id', $type->id)->update(['created_at' => $data['created_at']]);
        }

        return $type;
    }

    private function importPart(array $data, Event $event): EventPart
    {
        $part = new EventPart;
        $part->event_id = $event->id;
        $part->name = $data['name'] ?? '';
        $part->name_en = $data['name_en'] ?? null;
        $part->description = $data['description'] ?? null;
        $part->description_en = $data['description_en'] ?? null;
        $part->description_html = MarkdownUtils::convertToHtml($data['description'] ?? null);
        $part->description_html_en = MarkdownUtils::convertToHtml($data['description_en'] ?? null);
        $part->start_time = $data['start_time'] ?? null;
        $part->end_time = $data['end_time'] ?? null;
        $part->sort_order = $data['sort_order'] ?? 0;
        $part->saveQuietly();

        return $part;
    }

    private function importPoll(array $data, Event $event): EventPoll
    {
        $poll = new EventPoll;
        $poll->event_id = $event->id;
        $poll->question = $data['question'] ?? '';
        $poll->options = $data['options'] ?? [];
        $poll->is_active = $data['is_active'] ?? true;
        $poll->sort_order = $data['sort_order'] ?? 0;
        $poll->allow_user_options = $data['allow_user_options'] ?? false;
        $poll->require_option_approval = $data['require_option_approval'] ?? false;
        $poll->pending_options = $data['pending_options'] ?? null;
        $poll->saveQuietly();

        // A backup names no voter (exportPolls()), so the votes come back without one.
        foreach ($data['votes'] ?? [] as $voteData) {
            try {
                EventPollVote::withoutEvents(function () use ($poll, $voteData) {
                    EventPollVote::create([
                        'event_poll_id' => $poll->id,
                        'user_id' => null,
                        'option_index' => $voteData['option_index'],
                        'event_date' => $voteData['event_date'] ?? null,
                    ]);
                });
            } catch (\Exception $e) {
                report($e);
            }
        }

        return $poll;
    }

    private function importComment(array $data, Event $event, array &$idMap): void
    {
        $partRefId = $data['_event_part_ref_id'] ?? null;
        $partId = $partRefId ? ($idMap['parts'][$partRefId] ?? null) : null;

        EventComment::withoutEvents(function () use ($event, $partId, $data) {
            EventComment::create([
                'event_id' => $event->id,
                'event_part_id' => $partId,
                'event_date' => $data['event_date'] ?? null,
                'user_id' => null,
                'guest_name' => $data['guest_name'] ?? null,
                'comment' => $data['comment'] ?? '',
                'is_approved' => $data['is_approved'] ?? true,
            ]);
        });
    }

    private function importVideo(array $data, Event $event, array &$idMap): void
    {
        $partRefId = $data['_event_part_ref_id'] ?? null;
        $partId = $partRefId ? ($idMap['parts'][$partRefId] ?? null) : null;

        $youtubeUrl = $data['youtube_url'] ?? '';
        $youtubeUrl = YouTubeLinks::getCanonicalYouTubeUrl($youtubeUrl) ?? $youtubeUrl;

        EventVideo::withoutEvents(function () use ($event, $partId, $data, $youtubeUrl) {
            EventVideo::create([
                'event_id' => $event->id,
                'event_part_id' => $partId,
                'event_date' => $data['event_date'] ?? null,
                'user_id' => null,
                'guest_name' => $data['guest_name'] ?? null,
                'youtube_url' => $youtubeUrl,
                'is_approved' => $data['is_approved'] ?? true,
            ]);
        });
    }

    private function importFeedback(array $data, Event $event, array &$idMap): void
    {
        $saleRefId = $data['_sale_ref_id'] ?? null;
        $saleId = $saleRefId ? ($idMap['sales'][$saleRefId] ?? null) : null;

        if (! $saleId) {
            return;
        }

        EventFeedback::withoutEvents(function () use ($event, $saleId, $data) {
            EventFeedback::create([
                'event_id' => $event->id,
                'sale_id' => $saleId,
                'event_date' => $data['event_date'] ?? null,
                'rating' => $data['rating'] ?? null,
                'comment' => $data['comment'] ?? null,
            ]);
        });
    }

    private function importWaitlist(array $data, Event $event, Role $role): void
    {
        $validator = Validator::make($data, [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return;
        }

        TicketWaitlist::withoutEvents(function () use ($event, $data, $role) {
            TicketWaitlist::create([
                'event_id' => $event->id,
                'event_date' => $data['event_date'] ?? null,
                'name' => $data['name'] ?? '',
                'email' => $data['email'],
                'subdomain' => $role->subdomain,
                // Restored for an owner who has not paid (hosted): no longer waiting, so no
                // "tickets are available" mail goes to an address the file named.
                'status' => $this->restoreUnsolicited && in_array($data['status'] ?? 'waiting', ['waiting', 'notified'], true)
                    ? 'expired'
                    : ($data['status'] ?? 'waiting'),
                'locale' => $data['locale'] ?? null,
                'notified_at' => $data['notified_at'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
            ]);
        });
    }

    /**
     * withoutEvents() and a fresh token, matching importWaitlist().
     *
     * The two send-claim columns are carried across so a restore does not re-announce tickets that
     * went on sale months ago, or re-remind people about an event that has already happened - the
     * mailshot the pre-claim in EventInterestController exists to prevent, arriving by another
     * route.
     */
    private function importInterest(array $data, Event $event): void
    {
        $validator = Validator::make($data, [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return;
        }

        EventInterest::withoutEvents(function () use ($event, $data) {
            EventInterest::create([
                'event_id' => $event->id,
                'event_date' => $data['event_date'] ?? '',
                'email' => $data['email'],
                'name' => $data['name'] ?? null,
                'locale' => $data['locale'] ?? null,
                'source' => $data['source'] ?? 'event_page',
                // Restored for an owner who has not paid (hosted): unconfirmed, so no notice about
                // the event goes to an address the file named. Pruned with the unconfirmed sign-ups.
                'confirmed_at' => $this->restoreUnsolicited ? null : ($data['confirmed_at'] ?? null),
                'tickets_notified_at' => $data['tickets_notified_at'] ?? null,
                'reminder_sent_at' => $data['reminder_sent_at'] ?? null,
                'token' => EventInterest::newToken(),
            ]);
        });
    }
}
