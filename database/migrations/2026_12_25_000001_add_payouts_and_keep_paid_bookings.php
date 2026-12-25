<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Records money sent to garage owners, and keeps paid bookings after the driver's account is deleted. */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payout_ref')->nullable();
            $table->timestamp('paid_out_at')->nullable();
            $table->index(['paid_out_at', 'garage_id']);
            $table->dropForeign(['user_id']);
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('bookings')->whereNull('user_id')->delete();
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['paid_out_at', 'garage_id']);
            $table->dropColumn(['payout_ref', 'paid_out_at']);
            $table->dropForeign(['user_id']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
