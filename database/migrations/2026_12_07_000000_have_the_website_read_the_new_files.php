<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Changes no table: it has the website read the files an update just replaced.
     *
     * The updater of v1.0.153 and before does not tell PHP's opcache about them, so for the seconds
     * until it looks again (opcache.revalidate_freq) a page was drawn by old classes and new views,
     * and the one the admin landed on after the update was often a 500. That updater is the version
     * being replaced and cannot be changed, but it runs the new version's migrations in the
     * website's own process right after the copy, and this is one. From v1.0.154 on the updater
     * does it itself. On the command line there is nothing to reset: its opcache is its own.
     */
    public function up(): void
    {
        try {
            if (PHP_SAPI !== 'cli' && function_exists('opcache_reset')) {
                // @: a host may keep it from all but its own scripts (opcache.restrict_api).
                @opcache_reset();
            }
        } catch (Throwable) {
            // Never worth failing a migration for.
        }
    }

    public function down(): void {}
};
