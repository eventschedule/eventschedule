<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking details: what a schedule's team keeps about one of the people on its events (a band, a
 * speaker, a guest preacher), private to that team (issue #142).
 *
 * A booking belongs to the PAIR: role_id is the schedule whose record it is, participant_id the
 * participant's own schedule. Nothing here is ever written onto the participant's row: most
 * participants are placeholders the schedule only follows, so a claim would hand notes and fees to
 * the artist, and two schedules booking the same act would overwrite each other.
 *
 * participant_id is nullable and set to NULL when the participant's schedule goes, so an artist
 * erasing their account does not take a venue's files and notes with them; `name` keeps saying
 * who it was. A NULL participant is also a booking made by name for someone not on an event yet
 * (so nothing public is made while they are being negotiated). MySQL allows many NULLs under the
 * unique key, which is what both cases need.
 *
 * No column is named email, user_id or added_by: these are a schedule's records about other
 * people, listed in PersonalDataExportService::NOT_EXPORTED.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participant_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('name');
            $table->string('name_normalized')->nullable();
            $table->text('promo_text')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();

            $table->unique(['role_id', 'participant_id']);
            $table->index(['role_id', 'name_normalized']);
        });

        Schema::create('participant_booking_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_booking_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100)->nullable();
            $table->string('name')->nullable();
            $table->string('organisation')->nullable();
            $table->string('email_address')->nullable();
            $table->string('phone', 100)->nullable();
            $table->string('website', 1000)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // A file (upload), a link, or a photo. A file or link always has a label ("Tech rider");
        // viewers_can_see is on for photos and off by default for files and links, where
        // contracts and fees go. path and thumb_path are on the private disk
        // (ParticipantFiles), never on the public store.
        Schema::create('participant_booking_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_booking_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('label', 100)->nullable();
            $table->string('url', 2000)->nullable();
            $table->boolean('viewers_can_see')->default(false);
            $table->string('path')->nullable();
            $table->string('thumb_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['participant_booking_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participant_booking_items');
        Schema::dropIfExists('participant_booking_contacts');
        Schema::dropIfExists('participant_bookings');
    }
};
