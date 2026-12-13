<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * With a ticket status, an event sold on another site that is On sale (the default) is due the
     * "tickets are on sale" mail (app:send-event-interest-mail), which it never was: everyone who
     * asked about one would be mailed on the first run, about tickets that may have been on sale for
     * months. So the people already on those lists are marked as told, as a capture on a selling
     * event is (EventInterestController). Only the rows the mail would pick up: an event sold
     * elsewhere now (a link, no tickets sold here, no sign-up), and a row not yet told.
     */
    public function up(): void
    {
        $soldElsewhere = DB::table('events')->select('id')
            ->whereNotNull('registration_url')->where('registration_url', '<>', '')
            ->where(fn ($q) => $q->where('tickets_enabled', false)->orWhereNull('tickets_enabled'))
            ->where(fn ($q) => $q->where('rsvp_enabled', false)->orWhereNull('rsvp_enabled'));

        DB::table('event_interests')
            ->whereNull('tickets_notified_at')
            ->whereIn('event_id', $soldElsewhere)
            ->update(['tickets_notified_at' => now()]);
    }

    public function down(): void
    {
        // The stamps cannot be told from the ones the mail wrote, and are left.
    }
};
