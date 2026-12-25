<?php

namespace App\Http\Controllers;

use App\Support\Garage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class YourParkingController extends Controller
{
    public function index(Request $request)
    {
        $garages = $this->search($request, DB::table('parking_details')->where('usr_id', session('user_id')));

        return view('your_parking', [...compact('garages'), 'ratings' => Garage::ratings($garages->pluck('garage_id'))]);
    }

    public function adminIndex(Request $request)
    {
        // Left join: garages stay visible after their owner's account is deleted.
        $garages = $this->search($request, DB::table('parking_details')
            ->leftJoin('users', 'parking_details.usr_id', '=', 'users.id')
            ->orderByRaw('case when approved then 2 when rejected_reason is not null then 1 else 0 end') // Garages waiting for approval come first.
            ->select('garage_id', 'usr_id', 'area', 'division', 'rent', 'approved', 'rejected_reason', 'users.name as owner_name', 'users.phone as owner_phone'));

        return view('admin_parking', compact('garages'));
    }

    private function search(Request $request, Builder $query)
    {
        // Shown as "no match" rather than an error: redirecting back from a bad search address can loop forever.
        $field = $request->search_field;
        $value = $request->search_value;

        if (is_string($value) && $value !== '') {
            $columns = ['garage_id', 'area', 'division', 'nid'];
            $query->where(function ($query) use ($field, $value, $columns) {
                foreach (in_array($field, $columns, true) ? [$field] : $columns as $column) {
                    $column === 'garage_id'
                        ? $query->orWhere('garage_id', $this->searchedId($value))
                        : $query->orWhereLike($column, "%{$value}%"); // Ignores case on every supported database.
                }
            });
        }

        return $query->orderByDesc('garage_id')->paginate(25)->withQueryString();
    }
}
