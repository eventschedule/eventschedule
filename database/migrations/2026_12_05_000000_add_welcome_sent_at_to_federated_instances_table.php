<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the federation welcome was handed to the mail server, beside welcomed_at (when it was
 * QUEUED, which is the claim). The admin screen said "queued 3 weeks ago" for mail that had
 * gone out a minute after it was queued, and an operator could not tell the two apart.
 *
 * Set by SendFederationWelcome once the send returns, and only while the row still holds that
 * job's claim, so a resend reads as queued again until it too has gone.
 *
 * Existing welcomes are backfilled: a send that fails every retry hands its claim back
 * (SendFederationWelcome::failed()), so a welcomed_at that is still set and older than the
 * queue's few minutes of latency belongs to a mail the server accepted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('federated_instances', function (Blueprint $table) {
            // No ->after(): column order is cosmetic.
            $table->timestamp('welcome_sent_at')->nullable();
        });

        DB::table('federated_instances')
            ->whereNotNull('welcomed_at')
            ->where('welcomed_at', '<', now()->subMinutes(15))
            ->update(['welcome_sent_at' => DB::raw('welcomed_at')]);
    }

    public function down(): void
    {
        Schema::table('federated_instances', function (Blueprint $table) {
            $table->dropColumn('welcome_sent_at');
        });
    }
};
