<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a visitor asked us to set up, in their own words and pictures, and how far it has come
     * (App\Models\SetupRequest, which says what each column holds).
     *
     * A table of its own, and nothing on `roles`: that table is at MySQL's row limit. The request
     * outlives the account or the schedule it made, so both are emptied and not followed.
     *
     * One statement, written out, so that a deploy cannot fail between the table and its indexes.
     */
    public function up(): void
    {
        DB::statement('CREATE TABLE IF NOT EXISTS setup_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            secret VARCHAR(40) NOT NULL,
            email VARCHAR(255) NULL,
            words MEDIUMTEXT NULL,
            refused_words MEDIUMTEXT NULL,
            language_code VARCHAR(10) NOT NULL,
            timezone VARCHAR(64) NULL,
            door VARCHAR(20) NOT NULL,
            address VARCHAR(45) NULL,
            status VARCHAR(20) NOT NULL,
            screen JSON NULL,
            pictures JSON NULL,
            setup JSON NULL,
            setup_hash CHAR(64) NULL,
            result JSON NULL,
            model_use JSON NULL,
            role_id BIGINT UNSIGNED NULL,
            user_id BIGINT UNSIGNED NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            refused_changes TINYINT UNSIGNED NOT NULL DEFAULT 0,
            confirmed_at TIMESTAMP NULL,
            started_at TIMESTAMP NULL,
            finished_at TIMESTAMP NULL,
            live_at TIMESTAMP NULL,
            told_at TIMESTAMP NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL,
            PRIMARY KEY (id),
            UNIQUE INDEX setup_requests_secret_unique (secret),
            INDEX setup_requests_email_index (email),
            INDEX setup_requests_address_index (address),
            INDEX setup_requests_status_created_at_index (status, created_at),
            INDEX setup_requests_role_id_index (role_id),
            INDEX setup_requests_user_id_index (user_id),
            CONSTRAINT setup_requests_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE SET NULL,
            CONSTRAINT setup_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_requests');
    }
};
