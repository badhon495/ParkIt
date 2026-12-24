<?php

namespace Database\Seeders;

use App\Support\Booking;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Invented accounts, garages and bookings for showing the site. Safe to run again: it restores the
 * demo accounts and garages, moves the demo bookings to current dates, and leaves other data alone.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'parkit-demo';

    public function run(): void
    {
        $owners = [
            $this->user('Rafiq Hasan (demo)', 'owner@parkit.test', '01700000001', 'owner'),
            $this->user('Shirin Akter (demo)', 'owner2@parkit.test', '01700000002', 'owner'),
        ];
        $drivers = [
            $this->user('Nadia Islam (demo)', 'driver@parkit.test', '01700000003', 'user'),
            $this->user('Tanvir Ahmed (demo)', 'driver2@parkit.test', '01700000004', 'user'),
        ];

        // owner, area, division, address, rent, place, indoor, camera, guard, opens, closes
        $garages = [
            [0, 'mohakhali', 'Dhaka', 'Demo House 14, Road 3', 80, 'residential', 'indoor', true, true, 7, 23],
            [0, 'badda', 'Dhaka', 'Demo House 52, Link Road', 60, 'residential', 'outdoor', false, true, 8, 20],
            [1, 'adabor', 'Dhaka', 'Demo Market, Ring Road', 120, 'market', 'indoor', true, true, 0, 24],
            [1, 'mohakhali', 'Dhaka', 'Demo Plaza basement', 200, 'market', 'indoor', true, false, 9, 22],
            [0, 'adabor', 'Dhaka', 'Demo House 7, Road 11', 50, 'residential', 'outdoor', false, false, 6, 18],
            [1, 'badda', 'Dhaka', 'Demo Tower, Progoti Sarani', 350, 'market', 'indoor', true, true, 0, 24],
        ];
        foreach ($garages as $i => $garage) {
            $garages[$i] = $this->garage($owners[$garage[0]], $garage, $i);
        }

        DB::table('bookings')->whereIn('user_id', $drivers)->where('trxn', 'like', 'DEMO%')->delete();
        // garage, driver, days from today, hours, vehicle, model, color
        foreach ([
            [0, 0, -9, [9, 10], 'Car', 'Toyota Axio', 'White'],
            [2, 1, -4, [17, 18, 19], 'Bike', 'Bajaj Pulsar', 'Black'],
            [0, 1, 0, [18, 19], 'Car', 'Toyota Premio', 'Silver'],
            [0, 1, 1, [9, 10, 11], 'Car', 'Toyota Premio', 'Silver'],
            [0, 0, 1, [15, 16], 'Car', 'Toyota Axio', 'White'],
            [1, 0, 2, [10, 11], 'Car', 'Toyota Axio', 'White'],
            [3, 1, 2, [12, 13], 'Car', 'Toyota Premio', 'Silver'],
            [5, 0, 3, [8, 9, 10, 11], 'Car', 'Toyota Axio', 'White'],
        ] as $i => [$garage, $driver, $days, $hours, $vehicle, $model, $details]) {
            $this->booking($garages[$garage], $drivers[$driver], $days, $hours, $vehicle, $model, $details, $i + 1);
        }
    }

    private function user(string $name, string $email, string $phone, string $type): int
    {
        DB::table('users')->updateOrInsert(['email' => $email], [
            'name' => $name, 'phone' => $phone, 'type' => $type, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now(),
        ]);

        return DB::table('users')->where('email', $email)->value('id');
    }

    private function garage(int $owner, array $garage, int $index): int
    {
        [, $area, $division, $address, $rent, $place, $indoor, $camera, $guard, $opens, $closes] = $garage;

        $photos = [];
        foreach ([$index % 4 + 1, ($index + 1) % 4 + 1] as $number) {
            // Each garage gets its own copy, so deleting one garage's photo leaves the others.
            $photos[] = $path = "uploads/garage_photos/demo-{$index}-{$number}.webp";
            Storage::disk('public')->put($path, file_get_contents(__DIR__."/photos/demo-{$number}.webp"));
        }

        DB::table('parking_details')->updateOrInsert(['usr_id' => $owner, 'location' => $address], [
            'area' => $area, 'division' => $division, 'rent' => $rent, 'parking_type' => $place,
            'indoor' => $indoor, 'camera' => $camera, 'guard' => $guard,
            'slots' => json_encode(range($opens, $closes - 1)), 'images' => json_encode($photos),
            'nid' => '0000000000', 'utility_bill' => '000000', 'payment_method' => 'BKash', 'approved' => true,
        ]);

        return DB::table('parking_details')->where(['usr_id' => $owner, 'location' => $address])->value('garage_id');
    }

    private function booking(int $garageId, int $driverId, int $days, array $hours, string $vehicle, string $model, string $details, int $number): void
    {
        $date = today()->addDays($days)->toDateString();
        if (array_intersect($hours, Booking::takenHours($garageId, $date))) {
            return; // A visitor has booked these hours.
        }

        $driver = DB::table('users')->find($driverId);
        $garage = DB::table('parking_details')->where('garage_id', $garageId)->first();
        DB::table('bookings')->insert([
            'garage_id' => $garageId, 'user_id' => $driverId,
            'driver_name' => $driver->name, 'driver_phone' => $driver->phone,
            'owner_name' => $driver->name, 'owner_phone' => $driver->phone,
            'booked_slots' => json_encode($hours),
            'vehicle_type' => $vehicle, 'vehicle_model' => $model, 'vehicle_details' => $details,
            'total_cost' => $garage->rent * count($hours), 'trxn' => sprintf('DEMO%04d', $number),
            'booking_date' => $date, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
