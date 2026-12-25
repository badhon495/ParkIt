<?php

namespace App\Http\Controllers;

use App\Support\Garage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FindParkingController extends Controller
{
    /** Half-open ranges, [from, below), so every price belongs to exactly one. */
    public const PRICE_RANGES = [
        '4' => ['Under ৳100', 0, 100],
        '1' => ['৳100 to ৳199', 100, 200],
        '2' => ['৳200 to ৳299', 200, 300],
        '3' => ['৳300 to ৳499', 300, 500],
        '5' => ['৳500 and up', 500, null],
    ];

    public function home()
    {
        if (session('user_type') === 'admin') {
            return redirect()->route('admin.overview');
        }
        if (session('user_type') === 'owner') {
            return redirect()->route('owner.dashboard');
        }

        return view('welcome', [
            'garages' => $garages = $this->listings()->limit(4)->get(),
            'ratings' => Garage::ratings($garages->pluck('garage_id')),
            'reviews' => DB::table('reviews')->join('bookings', 'reviews.booking_id', '=', 'bookings.booking_id')
                ->join('parking_details', 'reviews.garage_id', '=', 'parking_details.garage_id')
                ->whereNotNull('comment')->orderByDesc('reviews.id')->limit(3)->get(['rating', 'comment', 'driver_name', 'area']),
        ]);
    }

    public function index(Request $request)
    {
        $filters = array_filter(
            $request->only('division', 'area', 'price_range', 'place_type', 'guard', 'cc_camera', 'date', 'from', 'to'),
            fn ($value) => is_string($value) && $value !== ''
        );

        $query = $this->listings();
        foreach (['division' => 'division', 'area' => 'area', 'place_type' => 'parking_type', 'guard' => 'guard', 'cc_camera' => 'camera'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, in_array($filter, ['guard', 'cc_camera']) ? $filters[$filter] === '1' : $filters[$filter]);
            }
        }
        if ([, $from, $below] = self::PRICE_RANGES[$filters['price_range'] ?? ''] ?? null) {
            $query->where('rent', '>=', $from)->when($below, fn ($query) => $query->where('rent', '<', $below));
        }

        $time = BookingDetailsController::searchedTime($request);
        if ($time['date'] === today()->toDateString() && $time['hours'] && $time['hours'][0] < now()->hour) {
            $query->whereRaw('1 = 0'); // Those hours have passed.
        }
        $garages = Garage::freeAt($query, $time['date'], $time['hours'])->paginate(12)->withQueryString();

        return view('findParking', [
            'garages' => $garages,
            'ratings' => Garage::ratings($garages->pluck('garage_id')),
            'filters' => $filters,
            'time' => $time,
        ]);
    }

    /** Only public columns, and only approved garages whose owner has an active account. */
    private function listings()
    {
        return Garage::listed(DB::table('parking_details'))
            ->select('garage_id', 'images', 'rent', 'weekend_rent', 'peak_rent', 'peak_from', 'peak_to', 'parking_type', 'area', 'division', 'camera', 'guard', 'indoor', 'slots')
            ->orderByDesc('garage_id');
    }
}
