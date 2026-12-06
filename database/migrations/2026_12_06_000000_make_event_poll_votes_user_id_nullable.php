<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A restored schedule's votes have no voter: a backup names none. NULLs are not equal in the
     * unique key (event_poll_id, user_id, event_date), so it still holds everyone who votes here
     * to one vote a date.
     */
    public function up(): void
    {
        Schema::table('event_poll_votes', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('event_poll_votes')->whereNull('user_id')->delete();

        Schema::table('event_poll_votes', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
