<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Garages and accounts from before these checks existed stay as they were: visible, and able to sign in. */
    public function up(): void
    {
        Schema::table('parking_details', function (Blueprint $table) {
            $table->boolean('approved')->default(false);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
        });
        DB::table('parking_details')->update(['approved' => true]);
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('cancelled_at');
        });
        Schema::table('parking_details', function (Blueprint $table) {
            $table->dropColumn('approved');
        });
    }
};
