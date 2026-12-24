<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveParkingRequest;
use Illuminate\Support\Facades\DB;

class RegisterParkingController extends Controller
{
    public function register(SaveParkingRequest $request)
    {
        DB::table('parking_details')->insert([
            ...$request->columns(),
            'usr_id' => session('user_id'),
            'created_at' => now(),
        ]);

        return redirect()->route('your-parking')->with('success', 'Garage sent for approval. Drivers can book it once we have checked your documents.');
    }
}
