<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The plan every schedule this account makes from now on starts on, granted for free
     * (App\Services\Plans\GrantedNewSchedules). Set by a platform admin on a schedule's plan card;
     * null, the usual case, means a new schedule starts on Free like everybody's.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('new_schedule_plan', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('new_schedule_plan');
        });
    }
};
