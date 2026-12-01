<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An FAQ answer's HTML can be many times its Markdown: a 5,000-character answer of short bare
 * addresses autolinks to some 70 KB, past a TEXT column's 65,535 bytes, and the save failed. The
 * rendered columns are MEDIUMTEXT; the answers themselves stay capped at 5,000 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_faqs', function (Blueprint $table) {
            $table->mediumText('answer_html')->nullable()->change();
            $table->mediumText('answer_html_en')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('event_faqs', function (Blueprint $table) {
            $table->text('answer_html')->nullable()->change();
            $table->text('answer_html_en')->nullable()->change();
        });
    }
};
