<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('turfs', function (Blueprint $table) {
            $table->text('description_bn')->nullable();
            $table->text('description_en')->nullable();
            $table->boolean('description_auto_translate')->default(true);
            $table->string('description_translation_status', 24)->nullable();
            $table->json('facilities')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('turfs', fn (Blueprint $table) => $table->dropColumn(['description_bn', 'description_en', 'description_auto_translate', 'description_translation_status', 'facilities']));
    }
};
