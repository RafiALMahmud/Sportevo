<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Wrong guesses per account, so changing IP address does not grant fresh attempts.
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('verification_code_attempts')->default(0)->after('verification_code_expires_at');
            $table->unsignedTinyInteger('password_reset_code_attempts')->default(0)->after('password_reset_code_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['verification_code_attempts', 'password_reset_code_attempts']);
        });
    }
};
