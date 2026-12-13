<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ticket status of an event sold on another site ("Tickets elsewhere"), as its organizer
     * sets it: null is On sale, 'not_started' or 'sold_out' (App\Services\Ticketing\ElsewhereSaleState).
     * The next migration marks the interest lists already on such events as told.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('external_sale_state', 16)->nullable()->after('ticket_price_from');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('external_sale_state');
        });
    }
};
