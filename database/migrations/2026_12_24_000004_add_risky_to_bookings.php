<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Set when the gateway marks a payment high risk, until an admin has checked it. */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('risky')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('risky');
        });
    }
};
