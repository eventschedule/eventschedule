<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A day's total for each schedule of the page loads that would have counted as views had the rule
     * been one second and not five (App\Services\Analytics\OneSecondViews, which says when it goes).
     *
     * No foreign key to `roles`, on purpose: this is written for every page opened, and a key would
     * have each write hold the schedule's own row. The totals of a schedule that is gone are never
     * read, and app:prune-personal-data deletes them with the rest of their day.
     *
     * One statement, so that a deploy cannot fail between the table and its index.
     */
    public function up(): void
    {
        DB::statement('CREATE TABLE IF NOT EXISTS one_second_views_daily (
            role_id BIGINT UNSIGNED NOT NULL,
            date DATE NOT NULL,
            desktop_views INT UNSIGNED NOT NULL DEFAULT 0,
            mobile_views INT UNSIGNED NOT NULL DEFAULT 0,
            tablet_views INT UNSIGNED NOT NULL DEFAULT 0,
            unknown_views INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (date, role_id)
        ) ENGINE = InnoDB');
    }

    public function down(): void
    {
        Schema::dropIfExists('one_second_views_daily');
    }
};
