<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What people who described their schedule asked for and the app does not do, one row a request and
 * topic (App\Services\Setups\SetupTopics). It outlives the request: no word of anybody's is in it, and
 * an account only for somebody who ticked "email me if this is added", until that mail has gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setup_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic', 40);
            $table->boolean('wants_mail')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();

            $table->unique(['setup_request_id', 'topic'], 'setup_topics_once_a_request');
            $table->index(['topic', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_topics');
    }
};
