<?php

use App\Support\Garage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The first version kept links to identity documents in columns of their own.
        foreach (Garage::DOCUMENTS as $document) {
            DB::table('parking_details')->whereNull($document)->update([$document => DB::raw("{$document}_url")]);
        }
        Schema::table('parking_details', fn (Blueprint $table) => $table->dropColumn(array_map(fn ($document) => "{$document}_url", Garage::DOCUMENTS)));

        DB::table('bookings')->whereNull('trxn')->update(['trxn' => '']); // Unpaid is always '' now.
        if (DB::getDriverName() === 'sqlite') { // It keeps dates as typed, and some older rows have a time as well.
            DB::table('bookings')->whereRaw('length(booking_date) > 10')->update(['booking_date' => DB::raw('substr(booking_date, 1, 10)')]);
        }

        // Nothing runs in the background, so Laravel's queue tables stayed empty.
        foreach (['jobs', 'job_batches', 'failed_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        Schema::table('parking_details', function (Blueprint $table) {
            foreach (Garage::DOCUMENTS as $document) {
                $table->text("{$document}_url")->nullable();
            }
        });
        // The queue tables need no return: the migration that made them skips missing ones.
    }
};
