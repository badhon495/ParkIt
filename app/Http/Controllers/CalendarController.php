<?php

namespace App\Http\Controllers;

use App\Support\Booking;
use App\Support\Hours;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CalendarController extends Controller
{
    private const MAX_DAYS = 60;

    public function show(Request $request)
    {
        $garages = DB::table('parking_details')->where('usr_id', session('user_id'))->orderBy('garage_id')
            ->get(['garage_id', 'area', 'location', 'slots'])->keyBy('garage_id');
        $garage = $garages[$this->searchedId($request->garage)] ?? $garages->first();
        if (! $garage) {
            return view('owner_calendar', compact('garages', 'garage'));
        }

        $week = is_string($request->week) && Carbon::hasFormat($request->week, 'Y-m-d') ? Carbon::parse($request->week) : today();
        // A week far in the past or future has nothing to show.
        $week = $week->max(today()->subYear())->min(today()->addYear())->startOfWeek(Carbon::SUNDAY);
        $days = collect(range(0, 6))->map(fn ($day) => $week->copy()->addDays($day)->toDateString());

        $booked = [];
        $bookings = Booking::active(DB::table('bookings'))->where('garage_id', $garage->garage_id)
            ->whereBetween('booking_date', [$days->first(), $days->last().' 23:59:59'])->get();
        foreach ($bookings as $booking) {
            foreach (Hours::list($booking->booked_slots) as $hour) {
                $booked[substr($booking->booking_date, 0, 10)][$hour] = $booking;
            }
        }
        $open = Hours::list($garage->slots);
        $hours = collect($booked)->flatMap(fn ($day) => array_keys($day))->merge($open)->unique()->sort()->values();
        $closed = DB::table('closed_days')->where('garage_id', $garage->garage_id)->where('date', '>=', min(today()->toDateString(), $days->first()))
            ->orderBy('date')->pluck('date')->map(fn ($date) => substr($date, 0, 10));

        return view('owner_calendar', compact('garages', 'garage', 'week', 'days', 'hours', 'open', 'booked', 'closed'));
    }

    /** Closes days to new bookings. Bookings already made stay. */
    public function close(Request $request, $garage_id)
    {
        $this->ownGarage($garage_id);
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+1 year',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ], ['to.after_or_equal' => 'The last day must be the same as the first day, or later.']);
        $from = Carbon::parse($data['from']);
        $days = (int) $from->diffInDays(Carbon::parse($data['to'] ?? $data['from'])) + 1;
        if ($days > self::MAX_DAYS) {
            return back()->withInput()->withErrors(['to' => 'Close up to '.self::MAX_DAYS.' days at a time.']);
        }

        $dates = array_map(fn ($day) => $from->copy()->addDays($day)->toDateString(), range(0, $days - 1));
        $kept = DB::transaction(function () use ($garage_id, $dates) {
            DB::table('parking_details')->where('garage_id', $garage_id)->lockForUpdate()->first(); // No booking can slip in meanwhile.
            DB::table('closed_days')->insertOrIgnore(array_map(fn ($date) => ['garage_id' => $garage_id, 'date' => $date], $dates));

            return Booking::active(DB::table('bookings'))->where('garage_id', $garage_id)
                ->whereBetween('booking_date', [$dates[0], end($dates).' 23:59:59'])->count();
        }, 5);

        return $this->back($garage_id, $data['from'], 'Closed to new bookings.'.($kept ? " Bookings already made on those days still stand: {$kept}." : ''));
    }

    public function open(Request $request, $garage_id)
    {
        $this->ownGarage($garage_id);
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];
        DB::table('closed_days')->where('garage_id', $garage_id)->where('date', $date)->delete();

        return $this->back($garage_id, $date, 'Open again on '.Carbon::parse($date)->format('D j M').'.');
    }

    private function ownGarage($garage_id): void
    {
        abort_if(DB::table('parking_details')->where('garage_id', $garage_id)->where('usr_id', session('user_id'))->doesntExist(), 404);
    }

    private function back($garage_id, string $date, string $message)
    {
        return redirect()->route('owner.calendar', ['garage' => $garage_id, 'week' => $date])->with('success', $message);
    }
}
