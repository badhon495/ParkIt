<?php

namespace App\Http\Controllers;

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
            return redirect()->route('admin.bookings');
        }
        if (session('user_type') === 'owner') {
            return redirect()->route('owner.dashboard');
        }

        return view('welcome', ['garages' => $this->listings()->limit(4)->get()]);
    }

    public function index(Request $request)
    {
        $filters = array_filter(
            $request->only('division', 'area', 'price_range', 'place_type', 'guard', 'cc_camera'),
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

        return view('findParking', [
            'garages' => $query->paginate(12)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    /** Only public columns, and only approved garages whose owner still has an account. */
    private function listings()
    {
        return DB::table('parking_details')
            ->select('garage_id', 'images', 'rent', 'parking_type', 'area', 'division', 'camera', 'guard', 'indoor', 'slots')
            ->whereNotNull('usr_id')
            ->where('approved', true)
            ->orderByDesc('garage_id');
    }
}
