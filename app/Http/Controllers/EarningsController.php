<?php

namespace App\Http\Controllers;

use App\Support\AdminLog;
use App\Support\Booking;
use App\Support\Hours;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EarningsController extends Controller
{
    public const TABS = ['upcoming' => 'Upcoming', 'past' => 'Past', 'earnings' => 'Earnings', 'ended' => 'Cancelled'];

    /** What the owner gets from a booking. */
    private const SHARE = 'total_cost - commission';

    public function dashboard(Request $request)
    {
        $garages = DB::table('parking_details')->where('usr_id', session('user_id'))->orderBy('garage_id')
            ->get(['garage_id', 'area', 'location'])->keyBy('garage_id');
        // Anything else typed into the address shows the first tab, or all garages.
        $tab = is_string($request->tab) && isset(self::TABS[$request->tab]) ? $request->tab : 'upcoming';
        $garageId = $garages->has($id = $this->searchedId($request->garage)) ? $id : null;

        $all = fn () => DB::table('bookings')->whereIn('bookings.garage_id', $garageId ? [$garageId] : $garages->keys());
        $sums = [
            'Earned this month' => Booking::earned($all())->where('booking_date', '>=', today()->startOfMonth()->toDateString())->sum(DB::raw(self::SHARE)),
            'Earned in total' => Booking::earned($all())->sum(DB::raw(self::SHARE)),
            'Sent to you' => $all()->whereNotNull('paid_out_at')->sum(DB::raw(self::SHARE)),
            'Paid for coming days' => $all()->where('trxn', '<>', '')->where('booking_date', '>=', today()->toDateString())->sum(DB::raw(self::SHARE)),
            'Waiting for payment' => Booking::active($all())->where('trxn', '')->sum(DB::raw(self::SHARE)),
        ];

        return view('owner_dashboard', [
            'garages' => $garages, 'garageId' => $garageId, 'tab' => $tab, 'sums' => $sums,
            ...$tab === 'earnings' ? $this->earnings($all) : ['bookings' => $this->bookings($all(), $tab)],
        ]);
    }

    private function bookings(Builder $query, string $tab)
    {
        $holdStart = now()->subMinutes(config('parkit.hold_minutes'));
        match ($tab) {
            // Soonest first. An unpaid hold belongs here even in the minutes after midnight.
            'upcoming' => Booking::active($query)->where(fn ($query) => $query->where('booking_date', '>=', today()->toDateString())->orWhere('trxn', ''))->orderBy('booking_date'),
            'past' => Booking::earned($query)->orderByDesc('booking_date'),
            'ended' => $query->where(fn ($query) => $query->where('trxn', '')->orWhereNull('trxn'))
                ->where(fn ($query) => $query->where('bookings.created_at', '<=', $holdStart)->orWhereNull('bookings.created_at'))
                ->orderByDesc('booking_date'),
        };

        $bookings = $query->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->select('bookings.*', 'parking_details.area', 'parking_details.location')
            ->orderByDesc('booking_id')->paginate(25)->withQueryString();
        if ($tab === 'upcoming') { // Within a day, the earliest hour comes first.
            $bookings->setCollection($bookings->getCollection()->sortBy(fn ($booking) => [$booking->booking_date, Hours::list($booking->booked_slots)[0] ?? 0])->values());
        }

        return $bookings;
    }

    /** @param  callable(): Builder  $all */
    private function earnings(callable $all): array
    {
        $days = Booking::earned($all())->groupBy('booking_date')->orderByDesc('booking_date')
            ->selectRaw('booking_date, count(*) as bookings, sum('.self::SHARE.') as earned')->get();

        return [
            'months' => $days->groupBy(fn ($day) => substr($day->booking_date, 0, 7))
                ->map(fn ($days) => ['bookings' => $days->sum('bookings'), 'earned' => $days->sum('earned')]),
            'perGarage' => Booking::earned($all())->groupBy('garage_id')->orderByDesc('earned')
                ->selectRaw('garage_id, count(*) as bookings, sum('.self::SHARE.') as earned, sum(case when paid_out_at is null then '.self::SHARE.' else 0 end) as due')->get(),
            'payouts' => $all()->whereNotNull('paid_out_at')->groupBy('payout_ref', 'paid_out_at')->orderByDesc('paid_out_at')
                ->selectRaw('payout_ref, paid_out_at, count(*) as bookings, sum('.self::SHARE.') as amount')->limit(50)->get(),
        ];
    }

    /** Every booking an owner has earned from, for a spreadsheet. */
    public function download()
    {
        $bookings = Booking::earned(DB::table('bookings'))->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->where('usr_id', session('user_id'))->orderBy('booking_date')->orderBy('booking_id')
            ->select('bookings.*', 'area', 'location');

        return response()->streamDownload(function () use ($bookings) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\u{FEFF}"); // Excel then reads the file as UTF-8.
            // A cell that starts with one of these would run as a formula.
            $row = fn (array $cells) => fputcsv($file, array_map(fn ($cell) => preg_replace('/^(?=[=+\-@\t\r])/', "'", (string) $cell), $cells), escape: '');
            $row(['Date', 'Hours', 'Area', 'Address', 'Vehicle', 'Paid by driver', 'ParkIt share', 'You get', 'Sent on', 'Reference']);
            foreach ($bookings->lazy() as $booking) {
                $row([
                    substr($booking->booking_date, 0, 10), Hours::label($booking->booked_slots), config("parkit.areas.$booking->area", $booking->area), $booking->location,
                    $booking->vehicle_type, $booking->total_cost + 0, $booking->commission + 0, round($booking->total_cost - $booking->commission, 2),
                    substr((string) $booking->paid_out_at, 0, 10), $booking->payout_ref,
                ]);
            }
        }, 'parkit-earnings.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** One row per garage, because each garage names its own way to be paid. */
    public function adminPayouts()
    {
        $due = Booking::payable(DB::table('bookings'))->groupBy('garage_id')
            ->selectRaw('garage_id, count(*) as bookings, sum('.self::SHARE.') as amount')
            ->orderByDesc('amount')->orderBy('garage_id')->paginate(25);
        $garages = DB::table('parking_details')->leftJoin('users', 'parking_details.usr_id', '=', 'users.id')
            ->whereIn('garage_id', $due->pluck('garage_id'))
            ->get(['garage_id', 'area', 'payment_method', 'bank_details', 'users.name as owner_name', 'users.phone as owner_phone'])->keyBy('garage_id');
        // So the admin can match each payment before sending the money on.
        $bookings = Booking::payable(DB::table('bookings'))->whereIn('garage_id', $due->pluck('garage_id'))->orderBy('booking_date')
            ->get(['booking_id', 'garage_id', 'booking_date', 'trxn', DB::raw(self::SHARE.' as share')])->groupBy('garage_id');
        $unchecked = Booking::earned(DB::table('bookings'))->whereNull('paid_out_at')->where('risky', true)->orderBy('booking_id')->pluck('booking_id');

        return view('admin_payouts', compact('due', 'garages', 'bookings', 'unchecked'));
    }

    public function adminPay(Request $request, $garage_id)
    {
        $data = $request->validateWithBag("garage{$garage_id}", ['reference' => 'required|string|max:100', 'amount' => 'required|numeric']);
        $paid = DB::transaction(function () use ($garage_id, $data) {
            abort_if(! DB::table('parking_details')->where('garage_id', $garage_id)->lockForUpdate()->first(), 404);
            $due = Booking::payable(DB::table('bookings')->where('garage_id', $garage_id));
            // The admin sent the amount on the page. If more is due by now, or it was already recorded, marking it all would be wrong.
            if (! $due->exists() || abs($due->sum(DB::raw(self::SHARE)) - $data['amount']) > 0.001) {
                return false;
            }

            return $due->update(['payout_ref' => $data['reference'], 'paid_out_at' => now(), 'updated_at' => now()]);
        }, 5);

        if ($paid) {
            AdminLog::add("Recorded ৳{$data['amount']} sent for garage {$garage_id}, reference {$data['reference']}");
        }

        return redirect()->route('admin.payouts')->with(...$paid
            ? ['success', "Payment for garage {$garage_id} recorded. The owner can see it now."]
            : ['error', "The amount due for garage {$garage_id} has changed, so nothing was recorded. Check the new amount."]);
    }
}
