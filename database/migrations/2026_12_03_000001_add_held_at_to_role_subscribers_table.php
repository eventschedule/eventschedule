<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sign-up held for the owner to look at (issue #144). Set when the schedule reviews its sign-ups
 * (audience_settings.review_signups): the row is kept, nothing is mailed, and the confirmation email
 * goes out only when the owner approves it on the Followers tab, which clears this.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('role_subscribers', 'held_at')) {
            return;
        }

        Schema::table('role_subscribers', function (Blueprint $table) {
            $table->timestamp('held_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('role_subscribers', 'held_at')) {
            return;
        }

        Schema::table('role_subscribers', function (Blueprint $table) {
            $table->dropColumn('held_at');
        });
    }
};
