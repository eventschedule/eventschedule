<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // First time this person pressed Save on their FIRST event's form, whether the browser
            // or the server then refused it or not. Stamped once, never overwritten, the same shape
            // as ticket_paywall_viewed_at. Beside saved_event it separates "left the first-event
            // form without trying" from "tried, was refused, and gave up", which the funnel could
            // not tell apart (saved_schedule -> saved_event is its biggest drop before tickets).
            $table->timestamp('first_event_tried_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('first_event_tried_at');
        });
    }
};
