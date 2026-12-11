<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // When the customer sent the request. Older bookings never recorded it and stay null.
            $table->timestamp('requested_at')->nullable()->after('status')->index();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['requested_at']);
            $table->dropColumn('requested_at');
        });
    }
};
