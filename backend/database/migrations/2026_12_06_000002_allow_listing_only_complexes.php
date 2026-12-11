<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Admin-added listings have a name and location only: no owner account and no email yet.
    public function up(): void
    {
        Schema::table('turfs', function (Blueprint $table) {
            $table->unsignedBigInteger('turf_manager_id')->nullable()->change();
            $table->longText('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Refuse to roll back while listing-only complexes exist; they would violate the old constraints.
        if (Schema::hasTable('turfs') && \Illuminate\Support\Facades\DB::table('turfs')->whereNull('turf_manager_id')->orWhereNull('email')->exists()) {
            throw new RuntimeException('Link or remove listing-only complexes before rolling back.');
        }
        Schema::table('turfs', function (Blueprint $table) {
            $table->unsignedBigInteger('turf_manager_id')->nullable(false)->change();
            $table->longText('email')->nullable(false)->change();
        });
    }
};
