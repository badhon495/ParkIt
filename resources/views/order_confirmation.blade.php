@extends('layouts.app')
@section('title', $booking->trxn ? 'Booking confirmed' : 'Pay for your booking')
@section('content')
    @php
        $online = \App\Support\SslCommerz::enabled();
        $expired = \App\Support\Booking::expired($booking);
        $notice = $booking->trxn || $booking->refund_ref || $booking->cancelled_at ? null : request('payment');
    @endphp
    <div class="wrap narrow page">
        @if ($notice === 'checking')
            <p class="notice" role="status">We could not reach the payment service to check your payment. If money left your account, do not pay again. Reload this page in a few minutes.</p>
        @elseif ($notice === 'unpaid')
            <p class="notice is-error" role="alert">The payment did not go through, so this booking is not paid yet.</p>
        @endif

        <h1>
            @if ($booking->trxn)
                Booking confirmed
            @elseif ($booking->cancelled_at)
                Booking cancelled
            @elseif ($booking->refund_ref)
                We owe you a refund
            @else
                {{ $lost ? 'This booking has ended' : 'Pay ৳'.($booking->total_cost + 0).' to finish' }}
            @endif
        </h1>
        <p style="margin-block: 1rem 2rem">
            @if ($booking->cancelled_at)
                @if ($booking->refund_ref)
                    We will refund your payment in full. To ask about it, call <a href="tel:{{ config('parkit.support_phone') }}">{{ config('parkit.support_phone') }}</a> and give this reference: <strong>{{ $booking->refund_ref }}</strong>
                @else
                    Your refund has been sent. Reference <strong>{{ $booking->refunded_ref }}</strong>
                @endif
            @elseif ($booking->refund_ref)
                {{ $booking->trxn ? 'You paid twice for this booking.' : 'Your payment arrived after the hold ended, when these hours were no longer free.' }}
                Call <a href="tel:{{ config('parkit.support_phone') }}">{{ config('parkit.support_phone') }}</a> and give this reference: <strong>{{ $booking->refund_ref }}</strong>
            @elseif ($booking->trxn)
                Paid. Transaction ID <strong>{{ $booking->trxn }}</strong>
            @else
                @unless ($online || $lost)
                    Send the total to <strong>{{ config('parkit.payment_phone') }}</strong>, then enter the transaction ID from your receipt.
                @endunless
                @if ($lost)
                    <strong>The {{ config('parkit.hold_minutes') }}-minute hold has ended</strong> and these hours are no longer free. If you already paid, call <a href="tel:{{ config('parkit.support_phone') }}">{{ config('parkit.support_phone') }}</a>.
                @elseif ($expired)
                    <strong>The {{ config('parkit.hold_minutes') }}-minute hold has ended,</strong> so someone else can now book these hours. You can still finish if they are free.
                @else
                    Your hours are held until <strong>{{ \App\Support\Booking::heldUntil($booking)->format('H:i') }}</strong>.
                @endif
            @endif
        </p>
        <dl class="facts" style="margin-bottom: 2rem">
            <dt>Booking</dt><dd>{{ $booking->booking_id }}</dd>
            <dt>Garage</dt><dd>{{ $booking->location ? "$booking->location, " : '' }}{{ config("parkit.areas.$booking->area", $booking->area) }}</dd>
            <dt>Date</dt><dd>{{ \Illuminate\Support\Carbon::parse($booking->booking_date)->format('D j M Y') }}</dd>
            <dt>Hours</dt><dd>{{ \App\Support\Hours::label($booking->booked_slots) }}</dd>
            <dt>Driver</dt><dd>{{ $booking->driver_name }}, {{ $booking->driver_phone }}</dd>
            <dt>Vehicle</dt><dd>{{ implode(', ', array_filter([$booking->vehicle_type, $booking->vehicle_model, $booking->vehicle_details])) }}</dd>
            <dt>Total</dt><dd>৳{{ $booking->total_cost + 0 }}</dd>
        </dl>
        @if ($booking->trxn)
            <p class="no-print" style="margin-bottom: 2rem; display: flex; flex-wrap: wrap; gap: 0.75rem">
                <button class="button" type="button" data-print hidden>Print receipt</button>
                @if ($directions = \App\Support\Garage::directions($booking))<a class="button is-plain" href="{{ $directions }}" target="_blank" rel="noopener">Directions</a>@endif
            </p>
        @endif
        @if ($nextHour !== null)
            <form class="no-print" method="POST" action="{{ route('booking.extend', $booking->booking_id) }}" style="margin-bottom: 2rem">
                @csrf
                <button class="button is-plain">Add {{ sprintf('%02d:00–%02d:00', $nextHour, ($nextHour + 1) % 24) }} for ৳{{ $nextPrice }}</button>
                <p class="hint">The next hour is still free. It becomes a new booking that you pay for separately.</p>
            </form>
        @endif
        @if (\App\Support\Booking::reviewable($booking))
            <form class="form section no-print" method="POST" action="{{ route('review.store', $booking->booking_id) }}" style="margin-bottom: 2rem" id="review">
                @csrf
                <h2>{{ $review ? 'Your review' : 'Rate this garage' }}</h2>
                <x-field name="rating" label="Rating" :value="$review?->rating" :options="[5 => '5, very good', 4 => '4, good', 3 => '3, fine', 2 => '2, poor', 1 => '1, very poor']" required />
                <x-field name="comment" label="What should other drivers know?" type="textarea" :value="$review?->comment" maxlength="500" optional />
                <button class="button">{{ $review ? 'Save review' : 'Send review' }}</button>
                <p class="hint">Everyone can read it, with the driver’s name on this booking.</p>
            </form>
        @endif
        @if ($lost && ! $booking->refund_ref)
            @if ($booking->usr_id)
                <a class="button" href="{{ route('booking-details', $booking->garage_id) }}">Book other hours</a>
            @else
                <a class="button" href="/find-parking">Find another garage</a>
            @endif
        @elseif ($online && ! $booking->trxn && ! $booking->refund_ref)
            <form class="form" method="POST" action="{{ route('payment.start', $booking->booking_id) }}">
                @csrf
                <button class="button">Pay ৳{{ $booking->total_cost + 0 }}</button>
                <p class="hint">You will pay on SSLCommerz.@if (config('services.sslcommerz.sandbox')) This is a test checkout: no real money moves.@endif</p>
            </form>
        @elseif (! $online && ! $booking->cancelled_at && ! $booking->paid_out_at)
            <form class="form" method="POST" action="{{ route('order-confirmation', $booking->booking_id) }}">
                @csrf
                <x-field name="trxn" label="Transaction ID" :value="$booking->trxn" maxlength="100" autocomplete="off" required />
                <button class="button">Save transaction ID</button>
            </form>
        @else
            <a class="button" href="/previous-parking">See your bookings</a>
        @endif
        @if (\App\Support\Booking::cancellable($booking))
            <form method="POST" action="{{ route('booking.cancel', $booking->booking_id) }}" style="margin-top: 2rem" data-confirm="Cancel this booking? You get a full refund, and other drivers can book these hours at once.">
                @csrf
                <button class="button is-danger">Cancel booking</button>
                <p class="hint">You get a full refund if you cancel before the booking starts.</p>
            </form>
        @endif
        @if (! $booking->trxn && ! $booking->refund_ref && ! $expired)
            <form method="POST" action="{{ route('booking.release', $booking->booking_id) }}" style="margin-top: 2rem" data-confirm="Give up these hours? Other drivers can book them at once.">
                @csrf
                <button class="button is-plain">Release these hours</button>
            </form>
        @endif
    </div>
@endsection
