<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Remembers a refunded payment, so reporting it again does not ask for a second refund. */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('refunded_ref')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('refunded_ref');
        });
    }
};
