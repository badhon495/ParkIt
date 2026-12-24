<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_details', function (Blueprint $table) {
            $table->string('nid_photo')->nullable();
            $table->string('bill_photo')->nullable();
            $table->string('passport_photo')->nullable();
            $table->index('usr_id');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['garage_id', 'booking_date']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['garage_id', 'booking_date']);
            $table->dropIndex(['user_id']);
        });

        Schema::table('parking_details', function (Blueprint $table) {
            $table->dropIndex(['usr_id']);
            $table->dropColumn(['nid_photo', 'bill_photo', 'passport_photo']);
        });
    }
};
