<?php

namespace Database\Seeders;

use App\Support\Booking;
use App\Support\Garage;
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

    /** By booking number: rating and comment. */
    private const REVIEWS = [
        1 => [5, 'Clean, well lit and the guard opened the gate as soon as I called.'],
        2 => [4, 'Easy to find from Ring Road. The ramp is a little steep.'],
        3 => [3, 'Fine for the price, but there is no roof, so the car was hot by noon.'],
        4 => [5, 'The guard already had my plate number when I arrived. I could see the free hours before paying, so there was no phoning around.'],
        5 => [5, 'I had a hospital visit and no idea where to leave the car. Booked two hours on my phone and drove straight in.'],
        6 => [4, 'I park my bike here on market days. The address was easy to find.'],
    ];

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

        // owner, area, division, address, rent, place, indoor, camera, guard, opens, closes, pin, weekend rent, busy hours
        $garages = [
            [0, 'mohakhali', 'Dhaka', 'Demo House 14, Road 3', 80, 'residential', 'indoor', true, true, 7, 23, [23.7778, 90.4057], 100],
            [0, 'badda', 'Dhaka', 'Demo House 52, Link Road', 60, 'residential', 'outdoor', false, true, 8, 20, [23.7805, 90.4267]],
            [1, 'adabor', 'Dhaka', 'Demo Market, Ring Road', 120, 'market', 'indoor', true, true, 0, 24, [23.7716, 90.3580]],
            [1, 'mohakhali', 'Dhaka', 'Demo Plaza basement', 200, 'market', 'indoor', true, false, 9, 22, [23.7812, 90.4001], null, [250, 17, 21]],
            [0, 'adabor', 'Dhaka', 'Demo House 7, Road 11', 50, 'residential', 'outdoor', false, false, 6, 18, [23.7689, 90.3553]],
            [1, 'badda', 'Dhaka', 'Demo Tower, Progoti Sarani', 350, 'market', 'indoor', true, true, 0, 24, [23.7856, 90.4255], 400, [450, 17, 20]],
        ];
        foreach ($garages as $i => $garage) {
            $garages[$i] = $this->garage($owners[$garage[0]], $garage, $i);
        }

        DB::table('bookings')->whereIn('user_id', $drivers)->where('trxn', 'like', 'DEMO%')->delete();
        // garage, driver, days from today, hours, vehicle, model, color
        foreach ([
            [0, 1, -70, [9, 10, 11], 'Car', 'Toyota Premio', 'Silver'],
            [2, 0, -65, [10, 11], 'Car', 'Toyota Axio', 'White'],
            [1, 0, -38, [12, 13], 'Car', 'Toyota Axio', 'White'],
            [5, 1, -35, [8, 9], 'Car', 'Toyota Premio', 'Silver'],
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
        [, $area, $division, $address, $rent, $place, $indoor, $camera, $guard, $opens, $closes, $pin] = $garage;
        [$peakRent, $peakFrom, $peakTo] = $garage[13] ?? [null, null, null];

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
            'latitude' => $pin[0], 'longitude' => $pin[1], 'weekend_rent' => $garage[12] ?? null,
            'peak_rent' => $peakRent, 'peak_from' => $peakFrom, 'peak_to' => $peakTo,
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
        $total = Garage::total($garage, $date, $hours);
        $id = DB::table('bookings')->insertGetId([
            'garage_id' => $garageId, 'user_id' => $driverId,
            'driver_name' => $driver->name, 'driver_phone' => $driver->phone,
            'owner_name' => $driver->name, 'owner_phone' => $driver->phone,
            'booked_slots' => json_encode($hours),
            'vehicle_type' => $vehicle, 'vehicle_model' => $model, 'vehicle_details' => $details,
            'total_cost' => $total, 'commission' => round($total * config('parkit.commission') / 100, 2), 'trxn' => sprintf('DEMO%04d', $number),
            'booking_date' => $date, 'created_at' => now(), 'updated_at' => now(),
            // Bookings over a month old show as already sent to the owner.
            'payout_ref' => $days < -30 ? 'DEMO-PAYOUT' : null, 'paid_out_at' => $days < -30 ? today()->addDays(-30) : null,
        ], 'booking_id');

        if ($days < 0 && isset(self::REVIEWS[$number])) {
            [$rating, $comment] = self::REVIEWS[$number];
            DB::table('reviews')->insert([
                'booking_id' => $id, 'garage_id' => $garageId, 'rating' => $rating, 'comment' => $comment,
                'created_at' => today()->addDays($days + 1), 'updated_at' => today()->addDays($days + 1),
            ]);
        }
    }
}
