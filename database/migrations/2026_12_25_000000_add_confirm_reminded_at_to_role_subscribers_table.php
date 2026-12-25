<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a sign-up nobody confirmed was reminded, once and never again (app:remind-unconfirmed-subscribers).
 * It is the claim as well: the command sets it with a conditional UPDATE before it sends.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('role_subscribers', 'confirm_reminded_at')) {
            return;
        }

        Schema::table('role_subscribers', function (Blueprint $table) {
            $table->timestamp('confirm_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('role_subscribers', 'confirm_reminded_at')) {
            return;
        }

        Schema::table('role_subscribers', function (Blueprint $table) {
            $table->dropColumn('confirm_reminded_at');
        });
    }
};
