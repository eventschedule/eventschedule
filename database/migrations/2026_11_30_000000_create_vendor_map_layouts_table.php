<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved layouts of a vendor map (App\Services\VendorMaps\VendorMapLayouts): a venue with
 * flexible spaces sets the room up three or four ways, and keeps each so the map can be switched
 * to one when an event needs it instead of redrawing. A layout is the drawing only (areas, spots,
 * landmarks, You are here, the tracing picture), never a vendor or a name on a stall: those
 * belong to an event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_map_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_map_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // VendorMapLayouts::snapshot(): width, height, here, areas, spots, landmarks.
            $table->json('structure');
            // Its own private copy of the tracing picture, so deleting the map's picture or
            // another layout's never takes this one's.
            $table->string('background_path')->nullable();
            $table->boolean('background_public')->default(false);
            $table->timestamps();

            $table->index(['vendor_map_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_map_layouts');
    }
};
