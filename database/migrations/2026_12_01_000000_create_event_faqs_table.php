<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An event's FAQ (App\Models\EventFaq): questions and answers shown on the event page, each answer
 * with an address of its own (`#faq-<anchor>`). The anchor is set at the first save and never
 * changes, because organizers send those links; `events.faq_anchor_seq` is the counter behind the
 * `q<n>` anchors of questions whose words make no slug, and it only goes up, so a deleted question's
 * link never opens another answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('question', 255);
            $table->string('question_en', 255)->nullable();
            $table->text('answer')->nullable();
            $table->text('answer_en')->nullable();
            $table->text('answer_html')->nullable();
            $table->text('answer_html_en')->nullable();
            $table->string('anchor', 64);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedSmallInteger('translation_attempts')->default(0);
            $table->timestamp('last_translated_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'anchor']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->unsignedSmallInteger('faq_anchor_seq')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('faq_anchor_seq');
        });

        Schema::dropIfExists('event_faqs');
    }
};
