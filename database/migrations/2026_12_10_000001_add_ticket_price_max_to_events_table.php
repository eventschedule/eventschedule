<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The top of a price range for tickets sold elsewhere ("60 - 80": presale and door, or several
     * ticket types on another site). Null is one price, ticket_price alone.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->decimal('ticket_price_max', 13, 3)->nullable()->after('ticket_price');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('ticket_price_max');
        });
    }
};
