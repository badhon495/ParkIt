<?php

namespace App\Http\Controllers;

use App\Support\Booking;
use App\Support\Contact;
use App\Support\Hours;
use App\Support\SslCommerz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingDetailsController extends Controller
{
    public function show($garage_id)
    {
        $garage = $this->findBookableGarage($garage_id);
        $owner = DB::table('users')->select('name')->where('id', $garage->usr_id)->first();

        $takenHours = Booking::active(DB::table('bookings'))
            ->where('garage_id', $garage_id)
            ->whereDate('booking_date', '>=', today())
            ->get(['booking_date', 'booked_slots'])
            ->groupBy(fn ($booking) => substr($booking->booking_date, 0, 10))
            ->map(fn ($bookings) => $bookings->flatMap(fn ($booking) => Hours::list($booking->booked_slots))->values());

        // Late in the day, when no open hour is left, start on tomorrow.
        $lastHour = max([-1, ...Hours::list($garage->slots)]);
        $firstDate = ($lastHour < now()->hour ? today()->addDay() : today())->toDateString();

        return view('booking_details', compact('garage', 'owner', 'takenHours', 'firstDate'));
    }

    public function store(Request $request, $garage_id)
    {
        $this->findBookableGarage($garage_id);
        $request->merge(['driver_phone' => Contact::phone($request->driver_phone)]);
        $data = $request->validate([
            'booking_date' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+1 year',
            'booking_slots' => 'required|array',
            'booking_slots.*' => 'integer|between:0,23',
            'driver_name' => 'required|string|max:100',
            'driver_phone' => ['required', 'string', Contact::PHONE_RULE],
            'vehicle_type' => ['required', Rule::in(array_keys(config('parkit.vehicle_types')))],
            'vehicle_model' => 'nullable|required_if:vehicle_type,Car|string|max:100',
            'vehicle_details' => 'required|string|max:255',
        ], [
            'booking_slots.required' => 'Choose at least one hour.',
            'vehicle_model.required_if' => 'Enter the car model.',
        ]);

        $hours = array_values(array_unique(array_map('intval', $data['booking_slots'])));
        sort($hours);

        if ($data['booking_date'] === today()->toDateString() && $hours[0] < now()->hour) {
            throw ValidationException::withMessages(['booking_slots' => 'One of those hours has already passed today.']);
        }

        $bookingId = DB::transaction(function () use ($garage_id, $data, $hours) {
            // Locking the garage row makes two bookings for the same garage wait for each other.
            $garage = DB::table('parking_details')->where('garage_id', $garage_id)->lockForUpdate()->first();
            abort_if(! $garage?->usr_id, 404);

            if (array_diff($hours, Hours::list($garage->slots))) {
                throw ValidationException::withMessages(['booking_slots' => 'The garage is closed for one of those hours.']);
            }

            if (array_intersect($hours, Booking::takenHours($garage_id, $data['booking_date']))) {
                throw ValidationException::withMessages(['booking_slots' => 'Someone has just booked one of those hours. Choose another.']);
            }

            DB::table('users')->where('id', session('user_id'))->lockForUpdate()->first(); // Counts one booking at a time.
            $unpaid = DB::table('bookings')->where('user_id', session('user_id'))->where('trxn', '')
                ->where('created_at', '>', now()->subMinutes(config('parkit.hold_minutes')))->count();
            if ($unpaid >= config('parkit.max_unpaid')) {
                throw ValidationException::withMessages(['booking_slots' => "You have {$unpaid} bookings waiting for payment. Pay for one or release its hours first."]);
            }

            return DB::table('bookings')->insertGetId([
                'garage_id' => $garage_id,
                'user_id' => session('user_id'),
                'driver_name' => $data['driver_name'],
                'driver_phone' => $data['driver_phone'],
                'owner_name' => session('user_name'),
                'owner_phone' => session('user_phone'),
                'booked_slots' => json_encode($hours),
                'vehicle_type' => $data['vehicle_type'],
                'vehicle_model' => $data['vehicle_model'] ?? null,
                'vehicle_details' => $data['vehicle_details'],
                'total_cost' => $garage->rent * count($hours),
                'trxn' => '',
                'booking_date' => $data['booking_date'],
                'created_at' => now(),
                'updated_at' => now(),
            ], 'booking_id');
        }, 5); // Retries when the database is busy with someone else's booking.

        return redirect()->route('order-confirmation', ['booking_id' => $bookingId]);
    }

    public function confirmation(Request $request, $booking_id)
    {
        $booking = DB::table('bookings')
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->where('booking_id', $booking_id)
            ->where('user_id', session('user_id'))
            ->select('bookings.*', 'parking_details.area', 'parking_details.location', 'parking_details.usr_id')
            ->first();
        abort_if(! $booking, 404);

        if ($request->isMethod('post')) {
            abort_if(SslCommerz::enabled(), 404); // With a gateway, only the gateway can mark a booking paid.
            $data = $request->validate(['trxn' => 'required|string|max:100|not_in:0']);
            DB::transaction(function () use ($booking, $booking_id, $data) {
                DB::table('parking_details')->where('garage_id', $booking->garage_id)->lockForUpdate()->first();

                // A late payment still counts, unless someone else has booked the released hours.
                if (! $booking->trxn && Booking::lost($booking)) {
                    throw ValidationException::withMessages(['trxn' => 'The hold ran out and these hours are no longer free. If you already paid, call '.config('parkit.support_phone').'.']);
                }
                DB::table('bookings')->where('booking_id', $booking_id)->update([...$data, 'updated_at' => now()]);
            }, 5);

            return redirect()->route('previous-parking')->with('success', 'Transaction ID saved.');
        }

        return view('order_confirmation', ['booking' => $booking, 'lost' => ! $booking->trxn && Booking::lost($booking)]);
    }

    /** Ends the hold early. The booking stays, so a payment already on its way is still matched to it. */
    public function release($booking_id)
    {
        $released = DB::table('bookings')->where('booking_id', $booking_id)->where('user_id', session('user_id'))->where('trxn', '')
            ->where('created_at', '>', $ended = now()->subMinutes(config('parkit.hold_minutes')))
            ->update(['created_at' => $ended, 'updated_at' => now()]);

        return redirect()->route('previous-parking')->with(...$released
            ? ['success', 'Those hours are free for other drivers again.']
            : ['error', 'Nothing was released. The booking is already paid, or its hold has ended.']);
    }

    /** Gives up a paid booking. The payment becomes a refund that an admin sends and then ticks off. */
    public function cancel($booking_id)
    {
        $cancelled = DB::transaction(function () use ($booking_id) {
            $query = DB::table('bookings')->where('booking_id', $booking_id)->where('user_id', session('user_id'));
            abort_if(! $garageId = $query->value('garage_id'), 404);
            DB::table('parking_details')->where('garage_id', $garageId)->lockForUpdate()->first(); // A second payment may be arriving.
            $booking = $query->first();

            return $booking && Booking::cancellable($booking) && $query->update([
                'trxn' => '',
                'refund_ref' => Booking::addReference($booking->refund_ref, $booking->trxn),
                'cancelled_at' => now(),
                'created_at' => now()->subMinutes(config('parkit.hold_minutes')), // Frees the hours at once.
                'updated_at' => now(),
            ]);
        }, 5);

        return redirect()->route('order-confirmation', $booking_id)->with(...$cancelled
            ? ['success', 'Booking cancelled.']
            : ['error', 'This booking can no longer be cancelled.']);
    }

    public function previous()
    {
        $bookings = DB::table('bookings')
            ->where('user_id', session('user_id'))
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->leftJoin('users', 'parking_details.usr_id', '=', 'users.id')
            ->select(
                'bookings.*',
                'parking_details.area',
                'parking_details.division',
                'parking_details.location',
                'users.name as garage_owner',
                'users.email as garage_email',
                'users.phone as garage_phone'
            )
            ->orderByDesc('booking_date')
            ->orderByDesc('booking_id')
            ->paginate(20);

        return view('previous_parking', compact('bookings'));
    }

    public function adminBookings(Request $request)
    {
        $bookings = DB::table('bookings')
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->select('bookings.*', 'parking_details.area')
            ->when($request->filled('search_id'), fn ($query) => $query->where('booking_id', $this->searchedId($request->search_id)))
            ->orderByDesc('booking_id')
            ->paginate(25)->withQueryString();

        return view('admin_bookings', compact('bookings'));
    }

    public function adminBookingForm($booking_id)
    {
        $booking = DB::table('bookings')->where('booking_id', $booking_id)->first();
        abort_if(! $booking, 404);

        return view('admin_edit_booking', compact('booking'));
    }

    public function adminEditBooking(Request $request, $booking_id)
    {
        $data = $request->validate([
            'driver_name' => 'required|string|max:100',
            'driver_phone' => 'required|string|max:20',
            'owner_name' => 'required|string|max:100',
            'owner_phone' => 'nullable|string|max:20',
            'vehicle_type' => ['required', Rule::in(array_keys(config('parkit.vehicle_types')))],
            'vehicle_model' => 'nullable|string|max:100',
            'vehicle_details' => 'nullable|string|max:255',
            'trxn' => 'nullable|string|max:100|not_in:0',
        ]);
        $booking = DB::table('bookings')->where('booking_id', $booking_id)->first();
        abort_if(! $booking, 404);
        if ($booking->refund_ref && $request->boolean('refunded')) {
            $data += ['refund_ref' => null, 'refunded_ref' => Booking::addReference($booking->refunded_ref, $booking->refund_ref)];
        }
        if ($request->boolean('checked')) {
            $data['risky'] = false;
        }
        $data['trxn'] ??= ''; // New bookings start with '' too, and the unpaid limit looks for it.
        // Saving an old copy of the form would erase a payment that arrived after it was opened.
        $saved = $request->input('seen') == $booking->updated_at && DB::transaction(function () use ($booking, $data) {
            DB::table('parking_details')->where('garage_id', $booking->garage_id)->lockForUpdate()->first();
            if ($data['trxn'] !== '' && $booking->cancelled_at) {
                throw ValidationException::withMessages(['trxn' => 'The driver cancelled this booking, so it cannot be marked paid.']);
            }
            if ($data['trxn'] !== '' && ! $booking->trxn && Booking::expired($booking) && Booking::rebooked($booking)) {
                throw ValidationException::withMessages(['trxn' => 'Another driver now has these hours, so this booking cannot be marked paid.']);
            }

            return DB::table('bookings')->where('booking_id', $booking->booking_id)->where('updated_at', $booking->updated_at)
                ->update([...$data, 'updated_at' => now()]);
        }, 5);
        if (! $saved) {
            return redirect()->route('admin.bookings.form', $booking_id)
                ->with('error', 'This booking changed while you had it open, so nothing was saved. Check it and save again.');
        }

        return redirect()->route('admin.bookings')->with('success', "Booking {$booking_id} saved.");
    }

    public function adminDeleteBooking($booking_id)
    {
        abort_if(! DB::table('bookings')->where('booking_id', $booking_id)->delete(), 404);

        return redirect()->route('admin.bookings')->with('success', "Booking {$booking_id} deleted.");
    }

    public function ownerDashboard()
    {
        $query = DB::table('bookings')
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->where('parking_details.usr_id', session('user_id'));

        // total_cost is the price agreed at booking time, so later rent changes do not alter it.
        $paid = (clone $query)->where('trxn', '<>', '')->sum('total_cost');
        $unpaid = Booking::active(clone $query)->sum('total_cost') - $paid;

        $bookings = $query
            ->select('bookings.*', 'parking_details.area', 'parking_details.location')
            ->orderByDesc('booking_date')
            ->orderByDesc('booking_id')
            ->paginate(25);

        return view('owner_dashboard', compact('bookings', 'paid', 'unpaid'));
    }

    private function findBookableGarage($garage_id): object
    {
        $garage = DB::table('parking_details')->where('garage_id', $garage_id)->whereNotNull('usr_id')->where('approved', true)->first();
        abort_if(! $garage, 404);

        return $garage;
    }
}
