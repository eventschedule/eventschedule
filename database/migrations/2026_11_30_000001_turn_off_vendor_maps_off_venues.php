<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vendor maps are a venue's (8a5709b70): v1.0.149 also let a curator set one up, and from then on
 * every owner door answers a curator with a 404 or sends it off the tab, while the map's public
 * doors ask only that it is switched on. A curator's map from those days would stay public and
 * take claims that nobody can approve, so it is switched off. Every public door (the map, its
 * picture, the guest page's band, the claim, a vendor's own page) asks `enabled`, and only an
 * owner door can switch it on again, so nothing reopens it. Nothing is deleted.
 *
 * down() is a no-op: which of these maps were on before cannot be told afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('vendor_maps')
            ->where('enabled', true)
            ->whereIn('role_id', DB::table('roles')->select('id')->where('type', '!=', 'venue'))
            ->update(['enabled' => false]);
    }

    public function down(): void {}
};
