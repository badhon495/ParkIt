<?php

namespace App\Http\Controllers;

use App\Support\Booking;
use App\Support\SslCommerz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function start($booking_id)
    {
        $booking = DB::table('bookings')
            ->join('parking_details', 'bookings.garage_id', '=', 'parking_details.garage_id')
            ->where('booking_id', $booking_id)
            ->where('user_id', session('user_id'))
            ->select('bookings.*', 'parking_details.division')
            ->first();
        abort_if(! $booking || ! SslCommerz::enabled(), 404);

        if ($booking->trxn || $booking->refund_ref) {
            return redirect()->route('order-confirmation', $booking_id);
        }
        if (Booking::lost($booking)) {
            return back()->with('error', 'The hold ran out and these hours are no longer free. Nothing was charged. Book another time.');
        }

        try {
            $url = SslCommerz::checkoutUrl($booking, DB::table('users')->find(session('user_id')));
        } catch (\Exception $e) {
            report($e);
            $url = null;
        }

        return $url
            ? redirect()->away($url)
            : back()->with('error', 'The payment page did not open. Nothing was charged. Try again in a minute.');
    }

    /** Where the gateway sends the driver's browser, whether the payment worked, failed or was cancelled. */
    public function finish(Request $request, $booking_id)
    {
        $notice = 'unpaid';
        if (is_string($request->val_id)) {
            try {
                $notice = $this->settle($request->val_id) ? null : 'unpaid';
            } catch (\Exception $e) {
                report($e);
                $notice = 'checking';
            }
        }

        // 303 turns the gateway's POST into a normal page visit that carries the driver's session again.
        return redirect()->to(route('order-confirmation', ['booking_id' => $booking_id, 'payment' => $notice], false), 303);
    }

    /** The gateway's own server calls this, so a payment counts even if the driver closes the browser. */
    public function ipn(Request $request)
    {
        // An exception here answers 500, which leaves the payment unconfirmed instead of silently accepted.
        $settled = is_string($request->val_id) && $this->settle($request->val_id);

        return response($settled ? 'OK' : 'Ignored');
    }

    /** Safe to call twice for one payment: the browser and the gateway's server both report it. */
    private function settle(string $valId): bool
    {
        $payment = SslCommerz::enabled() ? SslCommerz::verify($valId) : null;
        if (! $payment) {
            return false;
        }

        return DB::transaction(function () use ($payment) {
            $booking = DB::table('bookings')->where('booking_id', $payment['booking_id'])->first();
            if (! $booking || $booking->total_cost > $payment['amount'] + 0.01) {
                Log::error('SSLCommerz payment does not match a booking', $payment);

                return false;
            }

            DB::table('parking_details')->where('garage_id', $booking->garage_id)->lockForUpdate()->first();
            $booking = DB::table('bookings')->where('booking_id', $booking->booking_id)->first();
            $known = $booking ? explode(', ', "{$booking->trxn}, {$booking->refund_ref}, {$booking->refunded_ref}") : [];
            if (! $booking || in_array($payment['bank_id'], $known, true)) {
                return (bool) $booking;
            }

            // Paid twice, or paid after the hours were gone: keep the reference so it can be refunded.
            if ($booking->trxn || Booking::lost($booking)) {
                Log::warning('SSLCommerz payment needs a refund', $payment);
                $change = ['refund_ref' => Booking::addReference($booking->refund_ref, $payment['bank_id'])];
            } else {
                $change = ['trxn' => $payment['bank_id'], 'risky' => $payment['risky']];
            }
            DB::table('bookings')->where('booking_id', $booking->booking_id)->update([...$change, 'updated_at' => now()]);

            return true;
        }, 5);
    }
}
