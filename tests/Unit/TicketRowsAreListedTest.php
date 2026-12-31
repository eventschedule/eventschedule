<?php

namespace Tests\Unit;

use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Feature\TicketDoorsLockOrderTest;

/**
 * Everything in app/ that locks an event's orders, tickets or seats, or writes what is sold of them and
 * the date they are for, with the path in SellsASeatedNight::doors() that runs it.
 *
 * TicketDoorsLockOrderTest records what a path takes, but only a path that somebody listed: a calendar
 * that moved an event was on no list, took the tickets before the orders and left a buyer on the old
 * date. So a new lock or write fails here first. Give its path a door and name the door, or say here why
 * it needs none.
 */
class TicketRowsAreListedTest extends TestCase
{
    /** The models whose locks count. A lock on another model is somebody else's; one on nothing that says its name counts. */
    private const ROWS = ['Sale', 'SaleTicket', 'Ticket', 'Event', 'SeatingSeat', 'EventSeatingMap', 'PromoCode', 'GiftCard'];

    private const TABLES = ['sales', 'sale_tickets', 'tickets', 'events', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'];

    /** What is sold, and the date it is for. */
    private const COLUMNS = ['sold', 'rsvp_sold', 'event_date', 'starts_at'];

    private const LOCKS = ['lockForUpdate', 'sharedLock', 'lock'];

    /** Methods that write the row whose columns they are given. */
    private const WRITES = ['update', 'updateQuietly', 'forceFill', 'fill', 'insert', 'insertGetId', 'insertOrIgnore', 'upsert', 'create', 'forceCreate', 'updateOrCreate', 'firstOrCreate'];

    /** file => [what it does, how often], and the doors that run it or, as a sentence, why none does. */
    private const LISTED = [
        'app/Actions/Appointments/CancelBooking.php' => [['locks' => 1], ['an appointment cancelled']],
        'app/Actions/Carpools/OfferRide.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Actions/Events/Save/FillEvent.php' => [['writes starts_at' => 1], ['the event saved', 'the event moved']],
        'app/Actions/Events/Save/SyncFaqs.php' => [['locks' => 1], ['the event saved']],
        'app/Actions/Events/SubmitBookingRequest.php' => [['writes starts_at' => 1], 'an event being made: nobody has bought anything yet'],
        'app/Actions/GiftCards/CancelGiftCard.php' => [['locks' => 1], 'one gift card and nothing else'],
        'app/Actions/GiftCards/RefundGiftCard.php' => [['locks' => 1], 'one gift card and nothing else'],
        'app/Actions/GiftCards/SettleGiftCard.php' => [['locks' => 1], ['a gift card paid']],
        'app/Actions/Polls/EditPoll.php' => [['locks' => 1], 'the votes of one poll'],
        'app/Actions/Seating/SaveSeatingDesign.php' => [['locks' => 1], 'the drawing\'s seats, then their map, as every claim of a seat; no order is taken after them'],
        'app/Actions/Ticketing/CheckOut.php' => [['writes event_date' => 2], ['an order', 'an order across two events', 'an order by API']],
        'app/Actions/Ticketing/CorrectSalesBooks.php' => [['locks' => 2, 'writes rsvp_sold' => 1, 'writes sold' => 1], 'one ticket type or one event, and nothing after it'],
        'app/Actions/Ticketing/ExpireSale.php' => [['locks' => 1], ['the buyer backs out', 'the payment page is left', 'time runs out']],
        'app/Actions/Ticketing/ImportAttendees.php' => [['locks' => 3, 'writes event_date' => 1], ['an import']],
        'app/Actions/Ticketing/Rsvp.php' => [['counts' => 1, 'locks' => 1, 'writes event_date' => 3], ['a registration']],
        'app/Actions/VendorMaps/CreateMarketEvent.php' => [['writes starts_at' => 1], 'an event being made: nobody has bought anything yet'],
        'app/Console/Commands/SendAppointmentReminders.php' => [['locks' => 1], 'one sale, to say that it was reminded'],
        'app/Http/Controllers/AdminSaleController.php' => [['locks' => 1], ['approved', 'a mismatch refunded']],
        'app/Http/Controllers/EventAiController.php' => [['writes starts_at' => 1], 'a copy to look at, never stored'],
        'app/Http/Controllers/EventInterestController.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Http/Controllers/FeedbackController.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Http/Controllers/TicketCheckoutController.php' => [['locks' => 1], ['an order', 'an order across two events', 'a registration', 'the buyer backs out', 'the payment page is left', 'a registration cancelled']],
        'app/Http/Controllers/WaitlistController.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Models/Event.php' => [['locks' => 1, 'writes rsvp_sold' => 1], ['a registration', 'a registration cancelled']],
        'app/Models/EventFeedback.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Models/Sale.php' => [['writes event_date' => 1], 'what a page or an answer is given, not the row'],
        'app/Models/SaleTicket.php' => [['counts' => 1], ['an order', 'an order across two events', 'an order by API', 'an import', 'an invoice paid', 'an appointment booked', 'the desk sells']],
        'app/Models/Ticket.php' => [['locks' => 1, 'writes sold' => 1], ['an order', 'an order across two events', 'an order by API', 'an import', 'the buyer backs out', 'the payment page is left', 'time runs out', 'an order across two events cancelled', 'cancelled', 'refunded', 'deleted', 'a mismatch refunded', 'an invoice paid', 'an appointment booked', 'an appointment cancelled', 'the desk sells', 'the desk gives a seat back']],
        'app/Observers/EventObserver.php' => [['writes event_date' => 1, 'writes rsvp_sold' => 1, 'writes sold' => 1], ['an appointment moved', 'the event moved', 'Google moves it', 'Outlook moves it', 'CalDAV moves it', 'its feed moves it']],
        'app/Observers/SaleObserver.php' => [['counts' => 2, 'locks' => 2], ['an order across two events', 'the buyer backs out', 'the payment page is left', 'time runs out', 'a registration cancelled', 'an order across two events cancelled', 'marked paid', 'cancelled', 'refunded', 'deleted', 'approved', 'a mismatch refunded', 'a payment', 'a part paid', 'an invoice paid', 'an appointment cancelled']],
        'app/Queries/Events/GraphicEvents.php' => [['writes starts_at' => 1], 'a copy to look at, never stored'],
        'app/Services/Appointments/AppointmentService.php' => [['locks' => 2, 'writes event_date' => 1, 'writes starts_at' => 2], ['an appointment booked', 'an appointment moved', 'an appointment cancelled']],
        'app/Services/Backups/BackupImages.php' => [['writes event_date' => 1], 'a backup, restored as a schedule of its own'],
        'app/Services/Backups/BackupImporter.php' => [['writes event_date' => 6, 'writes rsvp_sold' => 1, 'writes sold' => 2], 'a backup, restored as a schedule of its own'],
        'app/Services/Backups/SaleRestore.php' => [['writes event_date' => 1], 'a backup, restored as a schedule of its own'],
        'app/Services/Backups/SeatingRestore.php' => [['writes event_date' => 1], 'a backup, restored as a schedule of its own'],
        'app/Services/Calendars/CalDAVService.php' => [['writes starts_at' => 2], ['CalDAV moves it']],
        'app/Services/Calendars/GoogleCalendarService.php' => [['writes starts_at' => 4], ['Google moves it']],
        'app/Services/Calendars/MicrosoftCalendarService.php' => [['writes starts_at' => 2], ['Outlook moves it']],
        'app/Services/Dashboard/SetupGuide.php' => [['locks' => 1], 'the account\'s own row'],
        'app/Services/Demo/DemoService.php' => [['writes event_date' => 2, 'writes starts_at' => 2], 'the demo schedules, made again from nothing'],
        'app/Services/Events/AgendaHandoff.php' => [['writes starts_at' => 1], 'an event being made: nobody has bought anything yet'],
        'app/Services/Events/Api/EventApiData.php' => [['writes starts_at' => 1], 'what a page or an answer is given, not the row'],
        'app/Services/Events/FlyerHandoff.php' => [['writes starts_at' => 1], 'an event being made: nobody has bought anything yet'],
        'app/Services/Events/PollVotes.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Services/Events/SaveMovedEvent.php' => [['locks' => 3], ['the event saved', 'the event moved', 'Google moves it', 'Outlook moves it', 'CalDAV moves it', 'its feed moves it']],
        'app/Services/Feeds/FeedEventWriter.php' => [['writes starts_at' => 2], ['its feed moves it']],
        'app/Services/Feeds/FeedImporter.php' => [['writes starts_at' => 2], 'the feed\'s own row; its event is FeedEventWriter\'s'],
        'app/Services/Payments/Gateways/InvoiceNinjaGateway.php' => [['locks' => 4], ['an invoice paid']],
        'app/Services/Promotions/BoostPartnerService.php' => [['locks' => 1], 'one event, so that two adverts are not bought for it at once'],
        'app/Services/Seating/BoxOfficeSeatingService.php' => [['counts' => 1, 'locks' => 10, 'writes event_date' => 1], ['the desk sells', 'the desk gives a seat back', 'the desk moves somebody', 'the desk holds a seat', 'the desk frees a held seat']],
        'app/Services/Seating/SeatHoldService.php' => [['locks' => 6], ['an order', 'an order by API', 'an import', 'a pass booked', 'the buyer backs out', 'the payment page is left', 'time runs out', 'cancelled', 'refunded', 'deleted', 'a mismatch refunded', 'a seat picked', 'the picked seats let go']],
        'app/Services/Seating/SeatingMapService.php' => [['locks' => 2, 'writes event_date' => 2], ['the event saved', 'the event moved', 'Google moves it', 'Outlook moves it', 'CalDAV moves it', 'its feed moves it']],
        'app/Services/Seating/SeatingStructureService.php' => [['locks' => 1], 'the drawing\'s seats, then their map, as every claim of a seat; no order is taken after them'],
        'app/Services/Ticketing/BuyersMail.php' => [['locks' => 1], ['an order across two events', 'a registration', 'approved', 'a payment', 'a part paid', 'an invoice paid', 'an appointment booked']],
        'app/Services/Ticketing/Checkout/LegStock.php' => [['locks' => 4], ['an order', 'an order across two events', 'an order by API']],
        'app/Services/Ticketing/Checkout/LegsNow.php' => [['locks' => 2], ['an order', 'an order across two events', 'an order by API']],
        'app/Services/Ticketing/Checkout/PriceLeg.php' => [['locks' => 2, 'writes event_date' => 1], ['an order', 'an order across two events', 'an order by API']],
        'app/Services/Ticketing/EventTickets.php' => [['locks' => 1], ['an order', 'an order across two events', 'an order by API', 'an import', 'a pass booked', 'a pass booking given back', 'the buyer backs out', 'the payment page is left', 'time runs out', 'an order across two events cancelled', 'cancelled', 'refunded', 'deleted', 'a mismatch refunded', 'an invoice paid', 'an appointment cancelled', 'the desk sells', 'the desk gives a seat back', 'the desk moves somebody', 'the event saved', 'the event moved', 'Google moves it', 'Outlook moves it', 'CalDAV moves it', 'its feed moves it']],
        'app/Services/Ticketing/InstallmentService.php' => [['locks' => 2], ['a part paid', 'a part paid, the sale paid before', 'a plan cancelled']],
        'app/Services/Ticketing/PassBookingService.php' => [['locks' => 7], ['a pass booked', 'a pass booking given back']],
        'app/Services/Ticketing/PassRedemptionService.php' => [['locks' => 2], ['a pass scanned']],
        'app/Services/Ticketing/SaleLines.php' => [['counts' => 1, 'locks' => 2], ['a ticket scanned', 'the buyer backs out', 'the payment page is left', 'time runs out', 'an order across two events cancelled', 'cancelled', 'refunded', 'deleted', 'a mismatch refunded', 'an appointment cancelled', 'the desk gives a seat back', 'the desk moves somebody']],
        'app/Services/Ticketing/SaleRefundService.php' => [['locks' => 2], ['refunded', 'a mismatch refunded']],
        'app/Services/Ticketing/SaleSettlementService.php' => [['locks' => 1], ['an order across two events', 'a payment', 'a payment that does not match', 'an invoice paid']],
        'app/Services/Ticketing/TicketScanService.php' => [['locks' => 2], ['a ticket scanned']],
        'app/Services/VendorMaps/VendorMapClaims.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/Traits/HandlesSaleStatusActions.php' => [['counts' => 1, 'locks' => 4], ['an order across two events cancelled', 'marked paid', 'cancelled', 'refunded', 'deleted']],
        'app/Traits/HasFanSubmitter.php' => [['writes event_date' => 1], 'a row of its own that names the date; it holds nobody\'s stock'],
        'app/View/Events/ChangeNoticePreview.php' => [['writes starts_at' => 1], 'a copy to look at, never stored'],
        'app/View/Events/EventFormPage.php' => [['writes starts_at' => 1], 'a copy to look at, never stored'],
    ];

    public function test_every_lock_and_every_write_is_listed(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && $does = self::does(file_get_contents($file->getPathname()))) {
                $found[substr($file->getPathname(), strlen($root) + 1)] = $does;
            }
        }
        $listed = array_map(fn ($entry) => $entry[0], self::LISTED);
        $differs = array_filter($found + $listed, fn ($does, $file) => ($found[$file] ?? null) !== ($listed[$file] ?? null), ARRAY_FILTER_USE_BOTH);

        $this->assertSame(array_intersect_key($listed, $differs), array_intersect_key($found, $differs), 'a lock or a write that is not listed as it stands: see the note at the top of this test');
    }

    public function test_every_door_named_here_is_one_that_is_run(): void
    {
        $named = array_merge(...array_values(array_filter(array_column(self::LISTED, 1), 'is_array')));

        $this->assertSame([], array_values(array_diff($named, array_keys(TicketDoorsLockOrderTest::everyDoor()))));
    }

    /** The shapes it knows, and what is not one of them. */
    public function test_what_counts_as_a_lock_and_a_write(): void
    {
        foreach ([
            'Sale::whereKey($id)->lockForUpdate()->first();' => ['locks' => 1],
            '$event->tickets()->orderBy("id")->sharedLock()->get();' => ['locks' => 1],
            "DB::table('sales')->lockForUpdate()->first();" => ['locks' => 1],
            "DB::select('select id from sales for update');" => ['locks' => 1],
            'EventTickets::lock($event->id);' => ['locks' => 1],
            '$line->ticket?->updateSold($date, -1);' => ['counts' => 1],
            '$event->starts_at = $start;' => ['writes starts_at' => 1],
            "\$event->fill(['name' => \$name, 'starts_at' => \$start])->save();" => ['writes starts_at' => 1],
            "Sale::where('event_id', 1)->update(['event_date' => \$to]);" => ['writes event_date' => 1],
            "DB::table('roles')->lockForUpdate()->first();" => [],
            'GiftCard::find(1); Role::whereKey($id)->lockForUpdate()->first();' => [],
            "// Sale::lockForUpdate()\n\$at = \$event->starts_at; \$rules = ['starts_at' => 'required'];" => [],
        ] as $source => $does) {
            $this->assertSame($does, self::does('<?php '.$source), $source);
        }
    }

    /** @return array<string, int> what the file does with these rows, and how often */
    private static function does(string $source): array
    {
        // The opening tag is kept, so that every other token has one before it.
        $tokens = array_values(array_filter(PhpToken::tokenize($source), fn (PhpToken $t) => $t->is(T_OPEN_TAG) || ! $t->isIgnorable()));
        $does = [];

        foreach ($tokens as $i => $t) {
            $what = self::lock($tokens, $i) ?? self::counter($tokens, $i) ?? self::column($tokens, $i);
            if ($what) {
                $does[$what] = ($does[$what] ?? 0) + 1;
            }
        }
        ksort($does);

        return $does;
    }

    private static function lock(array $tokens, int $i): ?string
    {
        $t = $tokens[$i];
        if ($t->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
            return preg_match('/\b(for update|for share|lock in share mode)\b/i', $t->text) ? 'locks' : null;
        }
        if (! $t->is(T_STRING) || ($tokens[$i + 1]->text ?? '') !== '(' || ! $tokens[$i - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
            return null;
        }
        if ($t->text === 'lock' || $t->text === 'lockIds') {
            return in_array($tokens[$i - 2]->text, ['EventTickets', 'SaleLines'], true) ? 'locks' : null;
        }
        if (! in_array($t->text, self::LOCKS, true)) {
            return null;
        }

        // The model or the table named last in the statement before it.
        for ($j = $i; $j >= 0 && ! in_array($tokens[$j]->text, [';', '{', '}'], true); $j--) {
            if ($tokens[$j]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && ($tokens[$j + 1]->text ?? '') === '::' && $tokens[$j]->text !== 'DB') {
                return in_array(basename(str_replace('\\', '/', $tokens[$j]->text)), self::ROWS, true) ? 'locks' : null;
            }
            if ($tokens[$j]->is(T_CONSTANT_ENCAPSED_STRING) && in_array($tokens[$j - 2]->text ?? '', ['table', 'from'], true)) {
                return in_array(trim($tokens[$j]->text, '\'"'), self::TABLES, true) ? 'locks' : null;
            }
        }

        return 'locks';
    }

    /** updateSold() and updateRsvpSold(), which lock the row they count on. */
    private static function counter(array $tokens, int $i): ?string
    {
        return $tokens[$i]->is(T_STRING) && $tokens[$i - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) && (in_array($tokens[$i]->text, ['updateSold', 'updateRsvpSold'], true) || ($tokens[$i]->text === 'putBack' && $tokens[$i - 2]->text === 'SaleLines')) ? 'counts' : null;
    }

    private static function column(array $tokens, int $i): ?string
    {
        $t = $tokens[$i];
        // $sale->event_date = ...
        if ($t->is(T_STRING) && in_array($t->text, self::COLUMNS, true) && $tokens[$i - 1]->is(T_OBJECT_OPERATOR) && ($tokens[$i + 1]->text ?? '') === '=') {
            return "writes {$t->text}";
        }
        $name = trim($t->text, '\'"');
        // Sale::...->update(['event_date' => ...])
        if (! $t->is(T_CONSTANT_ENCAPSED_STRING) || ! in_array($name, self::COLUMNS, true) || ! ($tokens[$i + 1] ?? null)?->is(T_DOUBLE_ARROW)) {
            return null;
        }
        for ($j = $i - 1, $depth = 0; $j > 0; $j--) {
            if (in_array($tokens[$j]->text, [')', ']', '}'], true)) {
                $depth++;
            } elseif (in_array($tokens[$j]->text, ['(', '[', '{'], true) && $depth-- === 0) {
                if ($tokens[$j]->text === '[') {
                    $depth = 0;

                    continue;
                }

                return in_array($tokens[$j - 1]->text, self::WRITES, true) ? "writes {$name}" : null;
            }
        }

        return null;
    }
}
