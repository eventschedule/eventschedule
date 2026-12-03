<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a schedule takes sign-ups from its public signup forms (the Followers tab, issue #144). A
 * table of its own, not columns on `roles`, because `roles` sits at MySQL's 65,535-byte row limit
 * (see 2026_10_07_000005_create_venue_map_settings_table.php).
 *
 * review_signups: hold every new sign-up for the owner to approve before the confirmation email
 * goes out. No row reads as off (App\Models\AudienceSetting::reviewsSignups()).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A short lock wait (the foreign key takes a metadata lock on `roles`), and safe to run
        // again after a run that stopped half way, as 2026_11_11_000000 is.
        $previous = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS value')->value;
        DB::statement('SET SESSION lock_wait_timeout = 10');

        try {
            if (Schema::hasTable('audience_settings')) {
                return;
            }

            try {
                Schema::create('audience_settings', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('role_id')->unique()->constrained()->cascadeOnDelete();
                    $table->boolean('review_signups')->default(false);
                    $table->timestamps();
                });
            } catch (Throwable $e) {
                DB::statement('SET SESSION lock_wait_timeout = '.(int) $previous);
                try {
                    Schema::dropIfExists('audience_settings');
                } catch (Throwable) {
                }

                throw $e;
            }
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = '.(int) $previous);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audience_settings');
    }
};
