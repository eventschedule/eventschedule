<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHUNK = 5000;

    /**
     * Whether a schedule's link to an event carries rights over it (App\Services\Events\LinkRights):
     * null or 0 none, 1 somebody ran the schedule when the event was put on it, 2 the event's own
     * people agreed since.
     *
     * Who ran a schedule when an old link was made is not on record. A schedule somebody runs today
     * keeps the rights its links have, and one nobody runs has none to hand to whoever comes to run
     * it. Filled a few thousand rows at a time, and only where nothing is written yet, so that it can
     * stop anywhere and be run again.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('event_role', 'gives_rights')) {
            Schema::table('event_role', function (Blueprint $table) {
                $table->unsignedTinyInteger('gives_rights')->nullable();
            });
        }

        $last = (int) DB::table('event_role')->max('id');
        for ($from = 1; $from <= $last; $from += self::CHUNK) {
            DB::update(
                "update event_role set gives_rights = exists(
                    select 1 from role_user where role_user.role_id = event_role.role_id and role_user.level in ('owner', 'admin')
                ) where id between ? and ? and gives_rights is null",
                [$from, $from + self::CHUNK - 1]
            );
        }
    }

    public function down(): void
    {
        Schema::table('event_role', function (Blueprint $table) {
            $table->dropColumn('gives_rights');
        });
    }
};
