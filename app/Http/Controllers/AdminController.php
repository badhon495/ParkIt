<?php

namespace App\Http\Controllers;

use App\Support\Booking;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function overview()
    {
        $paid = fn () => DB::table('bookings')->where('trxn', '<>', '');
        $month = $paid()->whereBetween('booking_date', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString().' 23:59:59'])
            ->selectRaw('count(*) as bookings, sum(total_cost) as total, sum(commission) as share')->first();
        $days = $paid()->whereBetween('booking_date', [today()->subDays(13)->toDateString(), today()->toDateString().' 23:59:59'])
            ->groupBy('booking_date')->selectRaw('booking_date, count(*) as bookings')->get()
            ->groupBy(fn ($day) => substr($day->booking_date, 0, 10))->map->sum('bookings');

        return view('admin_overview', [
            'waiting' => [
                ['Garages to approve', DB::table('parking_details')->where('approved', false)->whereNull('rejected_reason')->whereNotNull('usr_id')->count(), '/admin/parking'],
                ['Refunds to send', DB::table('bookings')->whereNotNull('refund_ref')->count(), '/admin/bookings?attention=1'],
                ['Payments to check', DB::table('bookings')->where('risky', true)->count(), '/admin/bookings?attention=1'],
                ['Garages to pay', Booking::payable(DB::table('bookings'))->distinct()->count('garage_id'), '/admin/payouts'],
            ],
            'month' => [
                'Paid bookings' => $month->bookings,
                'Paid by drivers' => '৳'.number_format($month->total ?? 0, 2),
                'ParkIt’s share' => '৳'.number_format($month->share ?? 0, 2),
                'New accounts' => DB::table('users')->where('created_at', '>=', today()->startOfMonth())->count(),
            ],
            'days' => collect(range(13, 0))->mapWithKeys(fn ($ago) => [$day = today()->subDays($ago)->toDateString() => (int) ($days[$day] ?? 0)]),
        ]);
    }

    public function log()
    {
        return view('admin_log', ['entries' => DB::table('admin_log')->orderByDesc('id')->paginate(50)]);
    }
}
