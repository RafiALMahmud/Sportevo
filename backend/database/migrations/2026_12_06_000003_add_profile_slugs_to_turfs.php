<?php

use App\Models\Turf;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Shareable profile links: sportevo.games/c/{slug}. Slugs never change once issued.
    public function up(): void
    {
        Schema::table('turfs', function (Blueprint $table) {
            $table->string('slug', 120)->nullable()->unique()->after('name');
        });
        DB::table('turfs')->orderBy('id')->select(['id', 'name'])->lazyById(200)->each(function ($turf) {
            DB::table('turfs')->where('id', $turf->id)->update(['slug' => Turf::uniqueSlug($turf->name, $turf->id)]);
        });
    }

    public function down(): void
    {
        Schema::table('turfs', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
