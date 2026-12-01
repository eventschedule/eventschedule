<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support chat for selfhost admins (App\Http\Controllers\Api\SelfhostSupportController).
 *
 * A selfhosted install asks from its own server, signed with a key pair of its own
 * (support_installs), never federation's: minting federation's id would stop the federation
 * invitation on that install, and support must not depend on federation being switched on.
 *
 * An install has ONE conversation (support_install_id is unique; MySQL lets any number of NULLs
 * sit beside it, so account and visitor rows are unaffected). The admin's name and the address
 * they want answers at ride on the conversation's guest_name / guest_email.
 *
 * support_messages.logs is what the admin reviewed and chose to attach, already scrubbed on the
 * install; app:prune-personal-data empties it 30 days after it was sent. client_id makes a send
 * idempotent, so a retry or a replayed request never adds the message twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_installs', function (Blueprint $table) {
            $table->id();
            $table->char('instance_id', 36)->unique();
            $table->text('secret');
            $table->string('site_url');
            $table->string('app_version', 32)->nullable();
            $table->string('php_version', 32)->nullable();
            $table->string('locale', 8)->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('blocked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('support_conversations', function (Blueprint $table) {
            $table->foreignId('support_install_id')->nullable()->unique()->constrained()->cascadeOnDelete();
        });

        Schema::table('support_messages', function (Blueprint $table) {
            $table->mediumText('logs')->nullable();
            $table->char('client_id', 36)->nullable();
            $table->unique(['support_conversation_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::table('support_messages', function (Blueprint $table) {
            $table->dropUnique(['support_conversation_id', 'client_id']);
            $table->dropColumn(['logs', 'client_id']);
        });

        // An install's conversation has no account to fall back on; support_messages cascade.
        DB::table('support_conversations')->whereNotNull('support_install_id')->delete();

        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('support_install_id');
        });

        Schema::dropIfExists('support_installs');
    }
};
