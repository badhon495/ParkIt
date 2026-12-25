<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_details', function (Blueprint $table) {
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->decimal('weekend_rent', 10, 2)->nullable();
            $table->decimal('peak_rent', 10, 2)->nullable();
            $table->unsignedTinyInteger('peak_from')->nullable();
            $table->unsignedTinyInteger('peak_to')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            $table->dropColumn(['start_time', 'end_time']); // Never used; opening hours are in slots.
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('commission', 10, 2)->default(0);
            $table->index('booking_date');
            $table->dropColumn('tranx_id'); // Replaced by trxn.
        });
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
        });
        Schema::create('closed_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('garage_id');
            $table->date('date');
            $table->unique(['garage_id', 'date']);
            $table->foreign('garage_id')->references('garage_id')->on('parking_details')->cascadeOnDelete();
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->unique();
            $table->unsignedBigInteger('garage_id')->index();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('garage_id')->references('garage_id')->on('parking_details')->cascadeOnDelete();
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->id();
            $table->string('admin_name'); // Copied, so the entry outlives the account.
            $table->text('action');
            $table->timestamp('created_at');
        });
        Schema::dropIfExists('usr_user'); // The first version's users. Accounts are in users.
    }

    public function down(): void
    {
        Schema::create('usr_user', function (Blueprint $table) {
            $table->id('user_id');
        });
        Schema::dropIfExists('admin_log');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('closed_days');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('suspended_at');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['booking_date']);
            $table->dropColumn('commission');
            $table->string('tranx_id')->nullable();
        });
        Schema::table('parking_details', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'weekend_rent', 'peak_rent', 'peak_from', 'peak_to', 'rejected_reason']);
            $table->string('start_time')->nullable();
            $table->string('end_time')->nullable();
        });
    }
};
