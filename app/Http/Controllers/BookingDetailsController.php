<?php

namespace App\Http\Controllers;

use App\Support\AdminLog;
use App\Support\Booking;
use App\Support\Contact;
use App\Support\Garage;
use App\Support\Hours;
use App\Support\SslCommerz;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingDetailsController extends Controller
{
    public function show(Request $request, $garage_id)
    {
        $garage = $this->findBookableGarage($garage_id);
        $owner = DB::table('users')->select('name')->where('id', $garage->usr_id)->first();

        $takenHours = Booking::active(DB::table('bookings'))
            ->where('garage_id', $garage_id)
            ->where('booking_date', '>=', today()->toDateString())
            ->get(['booking_date', 'booked_slots'])
            ->groupBy(fn ($booking) => substr($booking->booking_date, 0, 10))
            ->map(fn ($bookings) => $bookings->flatMap(fn ($booking) => Hours::list($booking->booked_slots))->values());
        $closedDays = DB::table('closed_days')->where('garage_id', $garage_id)->where('date', '>=', today()->toDateString())
            ->pluck('date')->map(fn ($date) => substr($date, 0, 10));

        // Late in the day, when no open hour is left, start on tomorrow.
        $lastHour = max([-1, ...Hours::list($garage->slots)]);
        $firstDate = ($lastHour < now()->hour ? today()->addDay() : today())->toDateString();

        // "Book again" brings the earlier booking's vehicle and hours. A search brings its date and hours.
        $again = DB::table('bookings')->where('booking_id', $this->searchedId($request->again))
            ->where('user_id', session('user_id'))->where('garage_id', $garage_id)->first();
        $search = self::searchedTime($request);
        $chosen = ['date' => max($search['date'] ?? $firstDate, $firstDate), 'hours' => $search['hours'] ?: Hours::list($again?->booked_slots)];

        return view('booking_details', [
            ...compact('garage', 'owner', 'takenHours', 'closedDays', 'firstDate', 'again', 'chosen'),
            'rating' => Garage::ratings([$garage_id])->first(), 'reviews' => Garage::reviews($garage_id),
        ]);
    }

    /**
     * The date and hours typed into a search. Anything that makes no sense is left out.
     *
     * @return array{date: ?string, hours: list<int>}
     */
    public static function searchedTime(Request $request): array
    {
        $date = is_string($request->date) && Carbon::hasFormat($request->date, 'Y-m-d')
            && $request->date >= today()->toDateString() && $request->date <= today()->addYear()->toDateString() ? $request->date : null;
        $from = filter_var($request->from, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 23]]);
        $to = filter_var($request->to, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 24]]);

        return ['date' => $date, 'hours' => $from === false ? [] : range($from, max($from, ($to ?: $from + 1) - 1))];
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

        return $this->place($garage_id, $data['booking_date'], $hours, Arr::only($data, ['driver_name', 'driver_phone', 'vehicle_type', 'vehicle_model', 'vehicle_details']));
    }

    /** Books the hour after a paid booking, as a booking of its own that is paid separately. */
    public function extend($booking_id)
    {
        $booking = DB::table('bookings')->where('booking_id', $booking_id)->where('user_id', session('user_id'))->first();
        abort_if(! $booking, 404);
        $garage = Garage::listed(DB::table('parking_details'))->where('garage_id', $booking->garage_id)->first();
        $hour = $this->nextHour($booking, $garage);
        try {
            return $hour === null
                ? back()->with('error', 'The next hour is not free any more.')
                : $this->place($booking->garage_id, substr($booking->booking_date, 0, 10), [$hour], Arr::only((array) $booking, ['driver_name', 'driver_phone', 'vehicle_type', 'vehicle_model', 'vehicle_details']));
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /** The hour after a paid booking that has not ended, if the driver can still add it. */
    private function nextHour(object $booking, ?object $garage): ?int
    {
        $hour = max([-1, ...Hours::list($booking->booked_slots)]) + 1;
        $date = substr($booking->booking_date, 0, 10);

        return $garage && $booking->trxn && ! Booking::over($booking) && in_array($hour, Hours::list($garage->slots), true)
            && ! Garage::closedOn($garage->garage_id, $date) && ! in_array($hour, Booking::takenHours($garage->garage_id, $date), true) ? $hour : null;
    }

    /** @param  list<int>  $hours */
    private function place(int|string $garage_id, string $date, array $hours, array $details)
    {
        if ($date === today()->toDateString() && $hours[0] < now()->hour) {
            throw ValidationException::withMessages(['booking_slots' => 'One of those hours has already passed today.']);
        }

        $bookingId = DB::transaction(function () use ($garage_id, $date, $hours, $details) {
            // Locking the garage row makes two bookings for the same garage wait for each other.
            $garage = Garage::listed(DB::table('parking_details'))->where('garage_id', $garage_id)->lockForUpdate()->first();
            abort_if(! $garage, 404);

            if (array_diff($hours, Hours::list($garage->slots))) {
                throw ValidationException::withMessages(['booking_slots' => 'The garage is closed for one of those hours.']);
            }
            if (Garage::closedOn($garage_id, $date)) {
                throw ValidationException::withMessages(['booking_date' => 'The garage is closed that day. Choose another date.']);
            }

            if (array_intersect($hours, Booking::takenHours($garage_id, $date))) {
                throw ValidationException::withMessages(['booking_slots' => 'Someone has just booked one of those hours. Choose another.']);
            }

            DB::table('users')->where('id', session('user_id'))->lockForUpdate()->first(); // Counts one booking at a time.
            $unpaid = DB::table('bookings')->where('user_id', session('user_id'))->where('trxn', '')
                ->where('created_at', '>', now()->subMinutes(config('parkit.hold_minutes')))->count();
            if ($unpaid >= config('parkit.max_unpaid')) {
                throw ValidationException::withMessages(['booking_slots' => "You have {$unpaid} bookings waiting for payment. Pay for one or release its hours first."]);
            }

            $total = Garage::total($garage, $date, $hours);

            return DB::table('bookings')->insertGetId([
                ...$details,
                'garage_id' => $garage_id,
                'user_id' => session('user_id'),
                'owner_name' => session('user_name'),
                'owner_phone' => session('user_phone'),
                'booked_slots' => json_encode($hours),
                'total_cost' => $total,
                'commission' => round($total * config('parkit.commission') / 100, 2),
                'trxn' => '',
                'booking_date' => $date,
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
            ->select('bookings.*', 'parking_details.area', 'parking_details.division', 'parking_details.location', 'parking_details.latitude', 'parking_details.longitude', 'parking_details.usr_id')
            ->first();
        abort_if(! $booking, 404);

        if ($request->isMethod('post')) {
            abort_if(SslCommerz::enabled(), 404); // With a gateway, only the gateway can mark a booking paid.
            $data = $request->validate(['trxn' => 'required|string|max:100|not_in:0']);
            DB::transaction(function () use ($booking, $booking_id, $data) {
                DB::table('parking_details')->where('garage_id', $booking->garage_id)->lockForUpdate()->first();
                $booking = DB::table('bookings')->where('booking_id', $booking_id)->first(); // It may have been cancelled a moment ago.
                abort_if(! $booking, 404);
                if ($booking->paid_out_at) {
                    throw ValidationException::withMessages(['trxn' => 'This booking is settled, so its transaction ID can no longer change.']);
                }
                if (DB::table('bookings')->where('booking_id', '<>', $booking_id)
                    ->whereAny(['trxn', 'refund_ref', 'refunded_ref'], $data['trxn'])->exists()) {
                    throw ValidationException::withMessages(['trxn' => 'That transaction ID is already used for another booking.']);
                }

                // A late payment still counts, unless someone else has booked the released hours.
                if (! $booking->trxn && Booking::lost($booking)) {
                    throw ValidationException::withMessages(['trxn' => 'The hold ran out and these hours are no longer free. If you already paid, call '.config('parkit.support_phone').'.']);
                }
                DB::table('bookings')->where('booking_id', $booking_id)->update([...$data, 'updated_at' => now()]);
            }, 5);

            return redirect()->route('previous-parking')->with('success', 'Transaction ID saved.');
        }

        $garage = Garage::listed(DB::table('parking_details'))->where('garage_id', $booking->garage_id)->first();
        $nextHour = $this->nextHour($booking, $garage);

        return view('order_confirmation', [
            'booking' => $booking,
            'lost' => ! $booking->trxn && Booking::lost($booking),
            'nextHour' => $nextHour,
            'nextPrice' => $nextHour === null ? null : Garage::price($garage, $booking->booking_date, $nextHour),
            'review' => DB::table('reviews')->where('booking_id', $booking_id)->first(),
        ]);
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
            ->where('bookings.user_id', session('user_id'))
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->leftJoin('users', 'parking_details.usr_id', '=', 'users.id')
            ->leftJoin('reviews', 'reviews.booking_id', '=', 'bookings.booking_id')
            ->select(
                'bookings.*',
                'parking_details.area',
                'parking_details.division',
                'parking_details.location',
                'reviews.rating',
                'users.name as garage_owner',
                'users.email as garage_email',
                'users.phone as garage_phone'
            )
            ->orderByDesc('booking_date')
            ->orderByDesc('bookings.booking_id')
            ->paginate(20);

        return view('previous_parking', compact('bookings'));
    }

    public function adminBookings(Request $request)
    {
        $attention = fn ($query) => $query->whereNotNull('refund_ref')->orWhere('risky', true);
        $bookings = DB::table('bookings')
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->select('bookings.*', 'parking_details.area')
            ->when($request->boolean('attention'), fn ($query) => $query->where($attention))
            ->when($request->filled('search_id'), fn ($query) => $query->where('booking_id', $this->searchedId($request->search_id)))
            ->orderByDesc('booking_id')
            ->paginate(25)->withQueryString();

        return view('admin_bookings', ['bookings' => $bookings, 'attention' => DB::table('bookings')->where($attention)->count()]);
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
            'driver_phone' => 'nullable|string|max:20', // Empty once the driver's account is deleted.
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
        if ($request->boolean('not_sent')) {
            $data += ['payout_ref' => null, 'paid_out_at' => null];
        }
        $data['trxn'] ??= ''; // New bookings start with '' too, and the unpaid limit looks for it.
        // Saving an old copy of the form would erase a payment that arrived after it was opened.
        $saved = $request->input('seen') == $booking->updated_at && DB::transaction(function () use ($booking, $data) {
            DB::table('parking_details')->where('garage_id', $booking->garage_id)->lockForUpdate()->first();
            if ($data['trxn'] === '' && $booking->paid_out_at && ! array_key_exists('paid_out_at', $data)) {
                throw ValidationException::withMessages(['trxn' => 'The owner has been sent the money for this booking, so it must stay paid.']);
            }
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

        AdminLog::add("Edited booking {$booking_id}: ".AdminLog::changes($booking, $data));

        return redirect()->route('admin.bookings')->with('success', "Booking {$booking_id} saved.");
    }

    public function adminDeleteBooking($booking_id)
    {
        $booking = DB::table('bookings')->where('booking_id', $booking_id)->first();
        abort_if(! $booking, 404);
        // The conditions repeat in the delete, because a payment may arrive in between.
        if (! DB::table('bookings')->where('booking_id', $booking_id)->where(fn ($query) => $query->where('trxn', '')->orWhereNull('trxn'))->whereNull('refund_ref')->delete()) {
            return back()->with('error', $booking->refund_ref
                ? 'Send the refund and tick it off first. Deleting this booking would lose track of the money.'
                : 'This booking is paid, so it stays on record. If the payment is not real, clear its transaction ID and save. Then you can delete it.');
        }

        AdminLog::add("Deleted booking {$booking_id}");

        return redirect()->route('admin.bookings')->with('success', "Booking {$booking_id} deleted.");
    }

    private function findBookableGarage($garage_id): object
    {
        $garage = Garage::listed(DB::table('parking_details'))->where('garage_id', $garage_id)->first();
        abort_if(! $garage, 404);

        return $garage;
    }
}
