<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Starting price" for tickets sold elsewhere: the price typed is the lowest and no top is
     * known ("From 60", "60+", dynamic pricing). Only ever true beside a price above zero and no
     * ticket_price_max (App\Services\Ticketing\ElsewherePrice::settle()).
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('ticket_price_from')->default(false)->after('ticket_price_max');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('ticket_price_from');
        });
    }
};
