<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a schedule's new events are given (Settings > New events), one row per schedule whose owner
 * has saved the switch. A table of its own, not columns on `roles`, because `roles` sits at MySQL's
 * 65,535-byte row limit (see 2026_10_07_000005_create_venue_map_settings_table.php). The next
 * per-schedule switch about new events goes here too.
 *
 * No row reads as every default below (Role::newEventSetting() has the same defaults), so no
 * schedule changes when this table is made.
 *
 * add_performers: the event form offers performers, Duplicate copies them and the AI import links
 * them (App\Services\Events\PerformerAdding).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A short lock wait (the foreign key takes a metadata lock on `roles`), and safe to run
        // again after a run that stopped half way, as 2026_12_03_000000 is.
        $previous = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS value')->value;
        DB::statement('SET SESSION lock_wait_timeout = 10');

        try {
            if (Schema::hasTable('new_event_settings')) {
                return;
            }

            try {
                Schema::create('new_event_settings', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('role_id')->unique()->constrained()->cascadeOnDelete();
                    $table->boolean('add_performers')->default(true);
                    $table->timestamps();
                });
            } catch (Throwable $e) {
                DB::statement('SET SESSION lock_wait_timeout = '.(int) $previous);
                try {
                    Schema::dropIfExists('new_event_settings');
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
        Schema::dropIfExists('new_event_settings');
    }
};
