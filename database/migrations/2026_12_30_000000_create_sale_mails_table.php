<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which paid sales owe their buyer a mail, and which have had it queued
     * (App\Services\Ticketing\BuyersMail).
     *
     * A row is written in the transaction that makes a sale paid, so a sale with no row owes nothing:
     * everything paid before this table existed, everything the version before this one pays while a
     * deploy is rolling, and every sale of a door that mails nobody. That is why nothing is filled in
     * here, and why it is a table and not a column on `sales`: a column would have to be told about
     * every old sale, and about those the old version goes on making after this has run.
     *
     * (done_at, owed_at) is what the sweep reads: what is not done, by when it was owed.
     *
     * No foreign key to `sales`, on purpose. Making one waits for every transaction open on `sales`,
     * and every checkout that comes after waits behind it: seconds, measured, for one slow payment. So
     * this touches no table that is in use, and a row whose sale is gone is ignored by the sweep and
     * deleted by app:prune-personal-data.
     *
     * One statement, written out: Schema::create() adds the index in a second one, and a deploy that
     * failed between the two would leave a table without it, which this would then skip.
     */
    public function up(): void
    {
        DB::statement('CREATE TABLE IF NOT EXISTS sale_mails (
            sale_id BIGINT UNSIGNED NOT NULL,
            owed_at DATETIME NOT NULL,
            done_at DATETIME NULL,
            tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (sale_id),
            INDEX sale_mails_done_at_owed_at_index (done_at, owed_at)
        ) ENGINE = InnoDB');
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_mails');
    }
};
