<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which design a schedule's public page is drawn in (Style > Page design): 'classic' (the page as
 * it has been) or 'lights' (the name lit up as a sign over the next events as posters,
 * App\Services\GuestPages\LightsDesign). On guest_page_settings, not `roles`, which is at MySQL's
 * row-size limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('guest_page_settings', 'page_design')) {
            return;
        }

        Schema::table('guest_page_settings', function (Blueprint $table) {
            $table->string('page_design', 16)->default('classic');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('guest_page_settings', 'page_design')) {
            Schema::table('guest_page_settings', function (Blueprint $table) {
                $table->dropColumn('page_design');
            });
        }
    }
};
